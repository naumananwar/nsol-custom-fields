<?php
/**
 * REST API for post types, taxonomies, options pages and blocks (one controller for all four).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Rest;

use Nsol\CustomFields\Content\DefinitionRepository;
use Nsol\CustomFields\Content\KindRegistry;
use Nsol\CustomFields\Content\LocalRegistry;
use Nsol\CustomFields\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

final class DefinitionsController {

	public function register_routes(): void {
		$can   = array( $this, 'permission' );
		$kind  = array( 'kind' => array( 'type' => 'string', 'required' => true, 'enum' => array_keys( KindRegistry::all() ) ) );
		$id    = $kind + array( 'id' => array( 'type' => 'integer', 'required' => true ) );
		$base  = '/definitions/(?P<kind>post-types|taxonomies|options-pages|blocks)';

		register_rest_route( BuilderController::NAMESPACE, '/definitions/config', array( 'methods' => 'GET', 'callback' => array( $this, 'config' ), 'permission_callback' => $can ) );
		register_rest_route(
			BuilderController::NAMESPACE,
			$base,
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'index' ), 'permission_callback' => $can, 'args' => $kind ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'create' ), 'permission_callback' => $can, 'args' => $kind ),
			)
		);
		register_rest_route(
			BuilderController::NAMESPACE,
			$base . '/(?P<id>\d+)',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'show' ), 'permission_callback' => $can, 'args' => $id ),
				array( 'methods' => 'PUT,PATCH', 'callback' => array( $this, 'update' ), 'permission_callback' => $can, 'args' => $id ),
				array( 'methods' => 'DELETE', 'callback' => array( $this, 'destroy' ), 'permission_callback' => $can, 'args' => $id ),
			)
		);
		register_rest_route( BuilderController::NAMESPACE, $base . '/(?P<id>\d+)/duplicate', array( 'methods' => 'POST', 'callback' => array( $this, 'duplicate' ), 'permission_callback' => $can, 'args' => $id ) );
		register_rest_route(
			BuilderController::NAMESPACE,
			$base . '/(?P<id>\d+)/active',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'set_active' ),
				'permission_callback' => $can,
				'args'                => $id + array( 'active' => array( 'type' => 'boolean', 'required' => true ) ),
			)
		);
	}

	public function permission(): bool {
		return Capabilities::current_user_can_manage();
	}

	private function repo( \WP_REST_Request $request ): DefinitionRepository {
		return new DefinitionRepository( KindRegistry::get( (string) $request['kind'] ) );
	}

	/** The schema of every kind, for the generic form. */
	public function config(): \WP_REST_Response {
		$out = array();
		foreach ( KindRegistry::all() as $slug => $kind ) {
			$out[ $slug ] = array(
				'slug'       => $slug,
				'label'      => $kind->label(),
				'plural'     => $kind->plural_label(),
				'identifier' => $kind->identifier(),
				'sections'   => $kind->sections(),
				'defaults'   => $kind->defaults(),
			);
		}
		return new \WP_REST_Response( $out );
	}

	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		$kind = KindRegistry::get( (string) $request['kind'] );
		$out  = array();
		foreach ( $this->repo( $request )->all() as $def ) {
			$out[] = $this->summary( $kind->identifier(), $def );
		}
		// Registrations from code are listed too, read-only.
		foreach ( LocalRegistry::all( $kind->slug() ) as $def ) {
			$out[] = $this->summary( $kind->identifier(), $def );
		}
		return new \WP_REST_Response( $out );
	}

	/**
	 * @param array<string,mixed> $def Definition.
	 * @return array<string,mixed>
	 */
	private function summary( string $identifier, array $def ): array {
		return array(
			'id'         => $def['id'],
			'identifier' => $def[ $identifier ],
			'title'      => (string) ( $def['title'] ?? $def[ $identifier ] ),
			'active'     => (bool) $def['active'],
			'source'     => $def['source'],
			'modified'   => $def['modified'] ?? '',
		);
	}

	/** @return array<string,mixed>|\WP_Error */
	public function show( \WP_REST_Request $request ) {
		$def = $this->repo( $request )->find( (int) $request['id'] );
		return $def ?? new \WP_Error( 'nsol_def_not_found', __( 'Definition not found.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function create( \WP_REST_Request $request ) {
		$saved = $this->repo( $request )->save( $this->body( $request ) );
		return is_wp_error( $saved ) ? $saved : new \WP_REST_Response( $saved, 201 );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function update( \WP_REST_Request $request ) {
		$saved = $this->repo( $request )->save( $this->body( $request ), (int) $request['id'] );
		return is_wp_error( $saved ) ? $saved : new \WP_REST_Response( $saved );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function destroy( \WP_REST_Request $request ) {
		if ( ! $this->repo( $request )->delete( (int) $request['id'] ) ) {
			return new \WP_Error( 'nsol_def_not_found', __( 'Definition not found.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
		}
		return new \WP_REST_Response( array( 'deleted' => true ) );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function duplicate( \WP_REST_Request $request ) {
		$copy = $this->repo( $request )->duplicate( (int) $request['id'] );
		return is_wp_error( $copy ) ? $copy : new \WP_REST_Response( $copy, 201 );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function set_active( \WP_REST_Request $request ) {
		if ( ! $this->repo( $request )->set_active( (int) $request['id'], (bool) $request['active'] ) ) {
			return new \WP_Error( 'nsol_def_not_found', __( 'Definition not found.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
		}
		return new \WP_REST_Response( array( 'active' => (bool) $request['active'] ) );
	}

	/** @return array<string,mixed> */
	private function body( \WP_REST_Request $request ): array {
		$body = $request->get_json_params();
		return is_array( $body ) ? $body : array();
	}
}
