<?php
/**
 * REST API used by the field group builder.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Rest;

use Nsol\CustomFields\Core\Capabilities;
use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Location\RuleRegistry;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\FieldTree;

defined( 'ABSPATH' ) || exit;

/**
 * Namespace nsol/v1. Every route requires the plugin capability; cookie-authenticated requests
 * also need a valid REST nonce, which WordPress core enforces.
 */
final class BuilderController {

	public const NAMESPACE = 'nsol/v1';

	private FieldGroupRepository $groups;

	public function __construct( ?FieldGroupRepository $groups = null ) {
		$this->groups = $groups ?? new FieldGroupRepository();
	}

	public function register_routes(): void {
		$can = array( $this, 'permission' );

		register_rest_route( self::NAMESPACE, '/builder/config', array( 'methods' => 'GET', 'callback' => array( $this, 'config' ), 'permission_callback' => $can ) );

		register_rest_route(
			self::NAMESPACE,
			'/location/choices',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'location_choices' ),
				'permission_callback' => $can,
				'args'                => array( 'param' => array( 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ) ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/field-groups',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'index' ), 'permission_callback' => $can ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'create' ), 'permission_callback' => $can ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/field-groups/reorder',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reorder' ),
				'permission_callback' => $can,
				'args'                => array( 'ids' => array( 'required' => true, 'type' => 'array', 'items' => array( 'type' => 'integer' ) ) ),
			)
		);

		$id_arg = array( 'id' => array( 'type' => 'integer', 'required' => true ) );

		register_rest_route(
			self::NAMESPACE,
			'/field-groups/(?P<id>\d+)',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'show' ), 'permission_callback' => $can, 'args' => $id_arg ),
				array( 'methods' => 'PUT,PATCH', 'callback' => array( $this, 'update' ), 'permission_callback' => $can, 'args' => $id_arg ),
				array( 'methods' => 'DELETE', 'callback' => array( $this, 'destroy' ), 'permission_callback' => $can, 'args' => $id_arg ),
			)
		);

		register_rest_route( self::NAMESPACE, '/field-groups/(?P<id>\d+)/duplicate', array( 'methods' => 'POST', 'callback' => array( $this, 'duplicate' ), 'permission_callback' => $can, 'args' => $id_arg ) );

		register_rest_route(
			self::NAMESPACE,
			'/field-groups/(?P<id>\d+)/active',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'set_active' ),
				'permission_callback' => $can,
				'args'                => $id_arg + array( 'active' => array( 'required' => true, 'type' => 'boolean' ) ),
			)
		);
	}

	public function permission(): bool {
		return Capabilities::current_user_can_manage();
	}

	/**
	 * Everything the builder UI needs to render: field types with their settings, and location parameters.
	 */
	public function config(): \WP_REST_Response {
		$types = array();
		foreach ( FieldTypeRegistry::instance()->all() as $type ) {
			$types[] = array(
				'type'     => $type->type(),
				'label'    => $type->label(),
				'category' => $type->category(),
				'icon'     => $type->icon(),
				'defaults' => $type->defaults(),
				'schema'   => $type->settings_schema(),
				'supports' => array(
					'required'     => $type->supports( 'required' ),
					'instructions' => $type->supports( 'instructions' ),
					'logic'        => true,
					'stores'       => $type->stores_value(),
					'sub_fields'   => $type->uses_layouts() ? 'layouts' : ( $type->has_sub_fields() ? 'fields' : null ),
					'logic_source' => $type->stores_value() && ! $type->has_sub_fields(),
				),
			);
		}
		$params = array();
		foreach ( RuleRegistry::instance()->all() as $rule ) {
			$params[] = array( 'param' => $rule->param(), 'label' => $rule->label(), 'group' => $rule->group() );
		}
		return new \WP_REST_Response(
			array(
				'fieldTypes'     => $types,
				'locationParams' => $params,
				'woocommerce'    => class_exists( 'WooCommerce' ),
				'operators'      => array(
					array( 'value' => '==', 'label' => __( 'is equal to', 'nsol-custom-fields' ) ),
					array( 'value' => '!=', 'label' => __( 'is not equal to', 'nsol-custom-fields' ) ),
				),
			)
		);
	}

	public function location_choices( \WP_REST_Request $request ) {
		$rule = RuleRegistry::instance()->get( (string) $request['param'] );
		if ( null === $rule ) {
			return new \WP_Error( 'nsol_unknown_rule', __( 'Unknown location rule.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
		}
		return new \WP_REST_Response( $rule->choices() );
	}

	public function index(): \WP_REST_Response {
		$out = array();
		foreach ( $this->groups->all() as $group ) {
			$out[] = array(
				'id'         => $group['id'],
				'key'        => $group['key'],
				'title'      => $group['title'],
				'active'     => $group['active'],
				'menu_order' => $group['menu_order'],
				'modified'   => $group['modified'],
				'fieldCount' => $this->count_fields( $group['fields'] ),
				'location'   => $group['location'],
			);
		}
		return new \WP_REST_Response( $out );
	}

	public function show( \WP_REST_Request $request ) {
		$group = $this->groups->find( (int) $request['id'] );
		return $group ?? new \WP_Error( 'nsol_group_not_found', __( 'Field group not found.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
	}

	public function create( \WP_REST_Request $request ) {
		$saved = $this->groups->save( $this->body( $request ) );
		return is_wp_error( $saved ) ? $saved : new \WP_REST_Response( $saved, 201 );
	}

	public function update( \WP_REST_Request $request ) {
		$saved = $this->groups->save( $this->body( $request ), (int) $request['id'] );
		return is_wp_error( $saved ) ? $saved : new \WP_REST_Response( $saved );
	}

	public function destroy( \WP_REST_Request $request ) {
		if ( ! $this->groups->delete( (int) $request['id'] ) ) {
			return new \WP_Error( 'nsol_group_not_found', __( 'Field group not found.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
		}
		return new \WP_REST_Response( array( 'deleted' => true ) );
	}

	public function duplicate( \WP_REST_Request $request ) {
		$copy = $this->groups->duplicate( (int) $request['id'] );
		return is_wp_error( $copy ) ? $copy : new \WP_REST_Response( $copy, 201 );
	}

	public function set_active( \WP_REST_Request $request ) {
		if ( ! $this->groups->set_active( (int) $request['id'], (bool) $request['active'] ) ) {
			return new \WP_Error( 'nsol_group_not_found', __( 'Field group not found.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
		}
		return new \WP_REST_Response( array( 'active' => (bool) $request['active'] ) );
	}

	public function reorder( \WP_REST_Request $request ): \WP_REST_Response {
		$this->groups->reorder( array_map( 'intval', (array) $request['ids'] ) );
		return new \WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * @return array<string,mixed>
	 */
	private function body( \WP_REST_Request $request ): array {
		$body = $request->get_json_params();
		return is_array( $body ) ? $body : array();
	}

	/**
	 * @param array<int,array<string,mixed>> $fields Field tree.
	 */
	private function count_fields( array $fields ): int {
		return count( FieldTree::flatten( $fields ) );
	}
}
