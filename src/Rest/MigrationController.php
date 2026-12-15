<?php
/**
 * REST API of the ACF migration (the migration page drives a run by calling `step` until it is finished).
 *
 *   GET  /nsol/v1/migration/status             what ACF looks like here
 *   GET  /nsol/v1/migration/data-counts        how much ACF data exists (slower, cached)
 *   POST /nsol/v1/migration/inspect            what a source contains (for choosing groups / fields)
 *   POST /nsol/v1/migration/preview            what an import would do, validated, nothing written
 *   POST /nsol/v1/migration/runs               create a dry or live run
 *   GET  /nsol/v1/migration/runs               history
 *   GET  /nsol/v1/migration/runs/{id}          one run, with its plan summary and report
 *   POST /nsol/v1/migration/runs/{id}/step     do the next slice of work
 *   POST /nsol/v1/migration/runs/{id}/cancel   stop a run
 *   POST /nsol/v1/migration/runs/{id}/rollback undo a finished or interrupted run
 *   DELETE /nsol/v1/migration/runs/{id}        forget a run (its rollback ledger goes with it)
 *
 * Everything needs the plugin's management capability.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Rest;

use Nsol\CustomFields\Core\Capabilities;
use Nsol\CustomFields\Migration\Bundle;
use Nsol\CustomFields\Migration\ConfigImporter;
use Nsol\CustomFields\Migration\Detector;
use Nsol\CustomFields\Migration\Ledger;
use Nsol\CustomFields\Migration\Rollback;
use Nsol\CustomFields\Migration\Runner;
use Nsol\CustomFields\Migration\RunStore;

defined( 'ABSPATH' ) || exit;

final class MigrationController {

	public function register_routes(): void {
		$can  = array( $this, 'permission' );
		$ns   = BuilderController::NAMESPACE;
		$id   = array( 'id' => array( 'type' => 'integer', 'required' => true ) );
		$body = array(
			'mode'              => array( 'type' => 'string', 'enum' => array( 'dry', 'live' ), 'default' => 'dry' ),
			'sources'           => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'maxLength' => 40 ), 'maxItems' => 12, 'default' => array( 'database' ) ),
			'json_text'         => array( 'type' => 'string' ),
			'operations'        => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => Runner::OPERATIONS ), 'maxItems' => 12 ),
			'conflict'          => array( 'type' => 'string', 'enum' => ConfigImporter::CONFLICT_MODES, 'default' => 'skip' ),
			'selected_groups'   => array( 'type' => array( 'array', 'null' ), 'items' => array( 'type' => 'string' ), 'maxItems' => 2000 ),
			'selected_fields'   => array( 'type' => array( 'array', 'null' ), 'items' => array( 'type' => 'string' ), 'maxItems' => 2000 ),
			'selected_post_types'    => array( 'type' => array( 'array', 'null' ), 'items' => array( 'type' => 'string' ), 'maxItems' => 500 ),
			'selected_taxonomies'    => array( 'type' => array( 'array', 'null' ), 'items' => array( 'type' => 'string' ), 'maxItems' => 500 ),
			'selected_options_pages' => array( 'type' => array( 'array', 'null' ), 'items' => array( 'type' => 'string' ), 'maxItems' => 500 ),
			'target_group'      => array( 'type' => 'string', 'maxLength' => 200 ),
			'new_group_title'   => array( 'type' => 'string', 'maxLength' => 200 ),
			'repair_references' => array( 'type' => 'boolean', 'default' => false ),
			'backup_confirmed'  => array( 'type' => 'boolean', 'default' => false ),
		);

		register_rest_route( $ns, '/migration/status', array( 'methods' => 'GET', 'callback' => array( $this, 'status' ), 'permission_callback' => $can ) );
		register_rest_route( $ns, '/migration/data-counts', array( 'methods' => 'GET', 'callback' => array( $this, 'data_counts' ), 'permission_callback' => $can, 'args' => array( 'refresh' => array( 'type' => 'boolean', 'default' => false ) ) ) );
		register_rest_route( $ns, '/migration/inspect', array( 'methods' => 'POST', 'callback' => array( $this, 'inspect' ), 'permission_callback' => $can, 'args' => array_intersect_key( $body, array_flip( array( 'sources', 'json_text' ) ) ) ) );
		register_rest_route( $ns, '/migration/preview', array( 'methods' => 'POST', 'callback' => array( $this, 'preview' ), 'permission_callback' => $can, 'args' => $body ) );
		register_rest_route(
			$ns,
			'/migration/runs',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'history' ), 'permission_callback' => $can ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'create' ), 'permission_callback' => $can, 'args' => $body ),
			)
		);
		register_rest_route(
			$ns,
			'/migration/runs/(?P<id>\d+)',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'show' ), 'permission_callback' => $can, 'args' => $id ),
				array( 'methods' => 'DELETE', 'callback' => array( $this, 'destroy' ), 'permission_callback' => $can, 'args' => $id ),
			)
		);
		foreach ( array( 'step', 'cancel', 'rollback' ) as $action ) {
			register_rest_route( $ns, '/migration/runs/(?P<id>\d+)/' . $action, array( 'methods' => 'POST', 'callback' => array( $this, $action ), 'permission_callback' => $can, 'args' => $id ) );
		}
	}

	public function permission(): bool {
		return Capabilities::current_user_can_manage();
	}

	public function status(): \WP_REST_Response {
		return new \WP_REST_Response( Detector::status() );
	}

	public function data_counts( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response( Detector::data_counts( (bool) $request['refresh'] ) );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function inspect( \WP_REST_Request $request ) {
		$bundle = $this->bundle( $request );
		if ( is_wp_error( $bundle ) ) {
			return $bundle;
		}
		$groups = array();
		foreach ( $bundle['groups'] as $group ) {
			$fields = array();
			foreach ( is_array( $group['fields'] ?? null ) ? $group['fields'] : array() as $field ) {
				$fields[] = array( 'key' => (string) ( $field['key'] ?? '' ), 'name' => (string) ( $field['name'] ?? '' ), 'label' => (string) ( $field['label'] ?? '' ), 'type' => (string) ( $field['type'] ?? '' ) );
			}
			$groups[] = array(
				'key'    => (string) ( $group['key'] ?? '' ),
				'title'  => (string) ( $group['title'] ?? '' ),
				'active' => ! array_key_exists( 'active', $group ) || (bool) $group['active'],
				'origin' => (string) ( $group['_origin'] ?? '' ),
				'total_fields' => count( Bundle::flatten_fields( is_array( $group['fields'] ?? null ) ? $group['fields'] : array() ) ),
				'fields' => $fields,
			);
		}
		$list = static fn( array $items, string $id ): array => array_map( static fn( $i ) => array( 'id' => (string) ( $i[ $id ] ?? '' ), 'title' => (string) ( $i['title'] ?? $i['page_title'] ?? ( $i[ $id ] ?? '' ) ) ), $items );
		return new \WP_REST_Response(
			array(
				'groups'        => $groups,
				'post_types'    => $list( $bundle['post_types'], 'post_type' ),
				'taxonomies'    => $list( $bundle['taxonomies'], 'taxonomy' ),
				'options_pages' => $list( $bundle['options_pages'], 'menu_slug' ),
				'notes'         => $bundle['notes'],
				'target_groups' => array_map( static fn( $g ) => array( 'key' => $g['key'], 'title' => $g['title'] ), ( new \Nsol\CustomFields\Storage\FieldGroupRepository() )->all() ),
			)
		);
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function preview( \WP_REST_Request $request ) {
		$preview = Runner::preview( $this->params( $request ) );
		if ( is_wp_error( $preview ) ) {
			return $preview;
		}
		$preview['plan'] = Runner::plan_summary( $preview['plan'] );
		return new \WP_REST_Response( $preview );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function create( \WP_REST_Request $request ) {
		$run = Runner::create( $this->params( $request ) );
		return is_wp_error( $run ) ? $run : new \WP_REST_Response( $run, 201 );
	}

	public function history(): \WP_REST_Response {
		return new \WP_REST_Response( RunStore::history( 50 ) );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function show( \WP_REST_Request $request ) {
		$run = RunStore::find( (int) $request['id'] );
		if ( null === $run ) {
			return $this->not_found();
		}
		$view         = Runner::view( $run );
		$view['plan'] = Runner::plan_summary( $run['options']['plan'] ?? array() );
		$view['results'] = $run['cursor_state']['results'] ?? array();
		$view['ledger']  = 'dry' === $run['mode'] ? array() : Ledger::summary( (int) $run['id'] );
		return new \WP_REST_Response( $view );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function step( \WP_REST_Request $request ) {
		$run = Runner::step( (int) $request['id'] );
		return is_wp_error( $run ) ? $run : new \WP_REST_Response( $run );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function cancel( \WP_REST_Request $request ) {
		$run = Runner::cancel( (int) $request['id'] );
		return is_wp_error( $run ) ? $run : new \WP_REST_Response( $run );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function rollback( \WP_REST_Request $request ) {
		$result = Rollback::run( (int) $request['id'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new \WP_REST_Response( array( 'rollback' => $result, 'run' => Runner::view( RunStore::find( (int) $request['id'] ) ?? array() ) ) );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function destroy( \WP_REST_Request $request ) {
		$run = RunStore::find( (int) $request['id'] );
		if ( null === $run ) {
			return $this->not_found();
		}
		if ( RunStore::RUNNING === $run['status'] ) {
			return new \WP_Error( 'nsol_run_running', __( 'Cancel the run first.', 'nsol-custom-fields' ), array( 'status' => 409 ) );
		}
		if ( 'live' === $run['mode'] && in_array( $run['status'], array( RunStore::COMPLETE, RunStore::FAILED, RunStore::CANCELLED ), true ) && ! empty( Ledger::summary( (int) $run['id'] ) ) ) {
			return new \WP_Error( 'nsol_run_has_ledger', __( 'Forgetting this run would remove your ability to roll it back. Roll it back first, or keep it.', 'nsol-custom-fields' ), array( 'status' => 409 ) );
		}
		RunStore::delete( (int) $request['id'] );
		return new \WP_REST_Response( array( 'deleted' => true ) );
	}

	/**
	 * @return array<string,mixed>|\WP_Error
	 */
	private function bundle( \WP_REST_Request $request ) {
		return Runner::source_bundle( array( 'sources' => (array) $request['sources'], 'json_text' => $request['json_text'] ) );
	}

	/**
	 * @return array<string,mixed>
	 */
	private function params( \WP_REST_Request $request ): array {
		$out = array();
		foreach ( array( 'mode', 'sources', 'json_text', 'operations', 'conflict', 'selected_groups', 'selected_fields', 'selected_post_types', 'selected_taxonomies', 'selected_options_pages', 'target_group', 'new_group_title', 'repair_references', 'backup_confirmed' ) as $name ) {
			if ( null !== $request[ $name ] ) {
				$out[ $name ] = $request[ $name ];
			}
		}
		return $out;
	}

	private function not_found(): \WP_Error {
		return new \WP_Error( 'nsol_run_not_found', __( 'Migration run not found.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
	}
}
