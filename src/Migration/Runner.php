<?php
/**
 * Plans and runs a migration in small, resumable steps (driven by AJAX/REST calls).
 *
 * A run is a list of phases. Each step does as much work as fits in a few seconds, saves where it stopped after every
 * item, and can be repeated until the run says it is finished. A run that was interrupted (closed tab, timeout,
 * error) continues from the next unfinished item. A dry run walks the same phases without writing anything.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration;

use Nsol\CustomFields\Content\PostTypeRegistrar;
use Nsol\CustomFields\Content\TaxonomyRegistrar;
use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Core\Logger;
use Nsol\CustomFields\Migration\Sources\DatabaseSource;
use Nsol\CustomFields\Migration\Sources\JsonSource;
use Nsol\CustomFields\Migration\Sources\PhpSource;
use Nsol\CustomFields\Storage\FieldGroupRepository;

defined( 'ABSPATH' ) || exit;

final class Runner {

	/*
	 * Hook: do_action( 'nsol/migration/before_item', $phase, $offset, $run_id ) runs before each group, definition and
	 * options value is processed. Throwing from it interrupts the run (it can be resumed).
	 */

	/** Everything a run can be asked to do. */
	public const OPERATIONS = array( 'groups', 'fields', 'post_types', 'taxonomies', 'options_pages', 'options_data', 'data', 'repair' );

	/** Every phase, in the order they run. */
	public const PHASES = array( 'post_types', 'taxonomies', 'options_pages', 'groups', 'options_data', 'scan_posts', 'scan_users', 'scan_terms', 'scan_comments', 'scan_options', 'repair', 'verify' );

	/** Seconds one step may work before it hands back (the client calls again). */
	public const STEP_SECONDS = 4.0;

	public const SCAN_BATCH   = 500;
	public const REPAIR_BATCH = 300;

	/* ------------------------------------------------------------------------------------------ planning */

	/**
	 * Work out what a request would do, without creating a run or writing anything.
	 *
	 * @param array<string,mixed> $request Request (sources, operations, conflict, selections ...).
	 * @return array<string,mixed>|\WP_Error `plan`, `phases`, `sources`, `source_counts`, `notes`.
	 */
	public static function preview( array $request ) {
		$operations = array_values( array_intersect( self::OPERATIONS, array_map( 'strval', (array) ( $request['operations'] ?? array() ) ) ) );
		if ( ! $operations ) {
			return new \WP_Error( 'nsol_no_operations', __( 'Choose what to import.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		$conflict = in_array( $request['conflict'] ?? 'skip', ConfigImporter::CONFLICT_MODES, true ) ? (string) ( $request['conflict'] ?? 'skip' ) : 'skip';

		$bundle = self::source_bundle( $request );
		if ( is_wp_error( $bundle ) ) {
			return $bundle;
		}

		$opts     = $request + array( 'conflict' => $conflict );
		$importer = new ConfigImporter();
		$plan     = array( 'groups' => array(), 'fields' => array(), 'post_types' => array(), 'taxonomies' => array(), 'options_pages' => array() );
		if ( in_array( 'groups', $operations, true ) ) {
			$plan['groups'] = $importer->plan_groups( $bundle, $opts );
		}
		if ( in_array( 'fields', $operations, true ) ) {
			$plan['fields'] = $importer->plan_fields( $bundle, $opts );
		}
		foreach ( array( 'post_types', 'taxonomies', 'options_pages' ) as $list ) {
			if ( in_array( $list, $operations, true ) ) {
				$plan[ $list ] = $importer->plan_definitions( $list, $bundle, $opts );
			}
		}

		return array(
			'operations'    => $operations,
			'conflict'      => $conflict,
			'plan'          => $plan,
			'phases'        => self::phases( $operations ),
			'sources'       => explode( '+', (string) $bundle['source'] ),
			'source_counts' => array(
				'groups'        => count( $bundle['groups'] ),
				'fields'        => Bundle::count_fields( $bundle ),
				'post_types'    => count( $bundle['post_types'] ),
				'taxonomies'    => count( $bundle['taxonomies'] ),
				'options_pages' => count( $bundle['options_pages'] ),
			),
			'notes'         => $bundle['notes'],
		);
	}

	/**
	 * Create a run (dry or live) ready to be stepped.
	 *
	 * @param array<string,mixed> $request Request.
	 * @return array<string,mixed>|\WP_Error The run as the API shows it.
	 */
	public static function create( array $request ) {
		$mode = 'dry' === ( $request['mode'] ?? 'live' ) ? 'dry' : 'live';
		if ( 'live' === $mode && true !== filter_var( $request['backup_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) {
			return new \WP_Error( 'nsol_backup_required', __( 'Confirm that you have a database backup before a real import. A dry run needs no backup.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		$preview = self::preview( $request );
		if ( is_wp_error( $preview ) ) {
			return $preview;
		}
		$options = array(
			'operations'        => $preview['operations'],
			'conflict'          => $preview['conflict'],
			'repair_references' => (bool) filter_var( $request['repair_references'] ?? false, FILTER_VALIDATE_BOOLEAN ) || in_array( 'repair', $preview['operations'], true ),
			'backup_confirmed'  => 'live' === $mode,
			'phases'            => $preview['phases'],
			'plan'              => $preview['plan'],
			'source_counts'     => $preview['source_counts'],
			'sources'           => $preview['sources'],
			'notes'             => $preview['notes'],
		);
		$id = RunStore::create( implode( '+', $preview['sources'] ), $mode, $options );
		if ( $id <= 0 ) {
			return new \WP_Error( 'nsol_run_failed', __( 'The migration run could not be created.', 'nsol-custom-fields' ), array( 'status' => 500 ) );
		}
		Logger::debug( 'ACF migration run created', array( 'run' => $id, 'mode' => $mode, 'operations' => $preview['operations'] ) );
		return self::view( RunStore::find( $id ) ?? array() );
	}

	/**
	 * Merge the sources a request names into one bundle.
	 *
	 * @param array<string,mixed> $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function source_bundle( array $request ) {
		$sources = array_values( array_unique( array_map( 'strval', (array) ( $request['sources'] ?? array( 'database' ) ) ) ) );
		$bundles = array();
		foreach ( array( 'database', 'php' ) as $name ) {
			if ( in_array( $name, $sources, true ) ) {
				$bundles[] = 'database' === $name ? DatabaseSource::read() : PhpSource::read();
			}
		}
		foreach ( $sources as $source ) {
			if ( 0 === strpos( $source, 'json_dir:' ) ) {
				$dir = Detector::json_dir( substr( $source, 9 ) );
				if ( null === $dir ) {
					return new \WP_Error( 'nsol_unknown_json_dir', __( 'That JSON folder is not one this site offers.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
				}
				$bundles[] = JsonSource::from_directory( $dir['path'] );
			}
		}
		if ( in_array( 'json_text', $sources, true ) ) {
			$text = is_string( $request['json_text'] ?? null ) ? $request['json_text'] : '';
			if ( '' === trim( $text ) ) {
				return new \WP_Error( 'nsol_no_json', __( 'Paste or upload the ACF JSON.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
			}
			$bundles[] = JsonSource::from_string( $text, 'upload' );
		}
		if ( ! $bundles ) {
			return new \WP_Error( 'nsol_no_sources', __( 'Choose where to import from.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		return Bundle::merge( $bundles );
	}

	/**
	 * @param string[] $operations Operations.
	 * @return string[] Phase names.
	 */
	public static function phases( array $operations ): array {
		$out = array();
		foreach ( self::PHASES as $phase ) {
			$include = false;
			if ( 'groups' === $phase ) {
				$include = (bool) array_intersect( array( 'groups', 'fields' ), $operations );
			} elseif ( 0 === strpos( $phase, 'scan_' ) ) {
				$include = in_array( 'data', $operations, true );
			} elseif ( 'repair' === $phase ) {
				$include = in_array( 'repair', $operations, true );
			} elseif ( 'verify' === $phase ) {
				$include = true;
			} else {
				$include = in_array( $phase, $operations, true );
			}
			if ( $include ) {
				$out[] = $phase;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------------------------------ running */

	/**
	 * Do the next slice of work.
	 *
	 * @return array<string,mixed>|\WP_Error The run as the API shows it.
	 */
	public static function step( int $run_id ) {
		$run = RunStore::find( $run_id );
		if ( null === $run ) {
			return new \WP_Error( 'nsol_run_not_found', __( 'Migration run not found.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
		}
		if ( ! in_array( $run['status'], RunStore::RESUMABLE, true ) ) {
			return self::view( $run );
		}
		if ( RunStore::RUNNING !== $run['status'] ) {
			$run['cursor_state']['error'] = null;
			$run['cursor_state']['started_at'] = $run['cursor_state']['started_at'] ?? gmdate( 'c' );
			RunStore::update( $run_id, array( 'status' => RunStore::RUNNING, 'cursor_state' => $run['cursor_state'] ) );
			$run['status'] = RunStore::RUNNING;
		}

		$started = microtime( true );
		try {
			do {
				$finished = self::advance( $run );
			} while ( ! $finished && ( microtime( true ) - $started ) < self::STEP_SECONDS );
		} catch ( \Throwable $e ) {
			Logger::error( 'ACF migration step failed', array( 'run' => $run_id, 'error' => $e->getMessage(), 'file' => basename( $e->getFile() ), 'line' => $e->getLine() ) );
			$run['cursor_state']['error'] = $e->getMessage();
			RunStore::update( $run_id, array( 'status' => RunStore::FAILED, 'cursor_state' => $run['cursor_state'] ) );
			return self::view( RunStore::find( $run_id ) ?? $run );
		}
		return self::view( RunStore::find( $run_id ) ?? $run );
	}

	public static function cancel( int $run_id ) {
		$run = RunStore::find( $run_id );
		if ( null === $run ) {
			return new \WP_Error( 'nsol_run_not_found', __( 'Migration run not found.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
		}
		if ( in_array( $run['status'], array( RunStore::COMPLETE, RunStore::ROLLED_BACK ), true ) ) {
			return new \WP_Error( 'nsol_run_final', __( 'This run is already finished.', 'nsol-custom-fields' ), array( 'status' => 409 ) );
		}
		RunStore::update( $run_id, array( 'status' => RunStore::CANCELLED ) );
		return self::view( RunStore::find( $run_id ) ?? $run );
	}

	/**
	 * Advance by one chunk of work in the current phase. Returns true when the run is finished.
	 *
	 * @param array<string,mixed> $run Run (updated by reference with the new cursor).
	 */
	private static function advance( array &$run ): bool {
		$opts   = $run['options'];
		$cursor = $run['cursor_state'];
		$dry    = 'dry' === $run['mode'];
		$phase  = $opts['phases'][ (int) ( $cursor['phase'] ?? 0 ) ] ?? null;
		if ( null === $phase ) {
			return true;
		}

		$done_phase = false;
		switch ( $phase ) {
			case 'post_types':
			case 'taxonomies':
			case 'options_pages':
				$done_phase = self::definitions_chunk( $phase, $run, $cursor, $dry );
				break;
			case 'groups':
				$done_phase = self::groups_chunk( $run, $cursor, $dry );
				break;
			case 'options_data':
				$done_phase = self::options_chunk( $run, $cursor, $dry );
				break;
			case 'scan_posts':
			case 'scan_users':
			case 'scan_terms':
			case 'scan_comments':
			case 'scan_options':
				$done_phase = self::scan_chunk( substr( $phase, 5 ), $run, $cursor );
				break;
			case 'repair':
				$done_phase = self::repair_chunk( $run, $cursor, $dry );
				break;
			case 'verify':
				$report = Report::build( $run, $cursor );
				RunStore::update( $run['id'], array( 'status' => RunStore::COMPLETE, 'report' => $report, 'counts' => $report['counts'], 'cursor_state' => $cursor + array( 'finished_at' => gmdate( 'c' ) ) ) );
				$run['status'] = RunStore::COMPLETE;
				return true;
		}

		if ( $done_phase ) {
			$cursor['phase']   = (int) $cursor['phase'] + 1;
			$cursor['offset']  = 0;
			$cursor['last_id'] = 0;
			$cursor['sub']     = 0;
			unset( $cursor['total'] );
		}
		$run['cursor_state'] = $cursor;
		RunStore::update( $run['id'], array( 'cursor_state' => $cursor, 'counts' => Report::live_counts( $run, $cursor ) ) );
		return false;
	}

	/**
	 * Post types, taxonomies or options pages: one item per chunk.
	 *
	 * @param array<string,mixed> $run    Run.
	 * @param array<string,mixed> $cursor Cursor (by reference).
	 */
	private static function definitions_chunk( string $list, array $run, array &$cursor, bool $dry ): bool {
		$items  = $run['options']['plan'][ $list ] ?? array();
		$offset = (int) $cursor['offset'];
		if ( $offset >= count( $items ) ) {
			self::after_definitions( $list, $dry );
			return true;
		}
		do_action( 'nsol/migration/before_item', $list, $offset, (int) $run['id'] );
		$result = ( new ConfigImporter() )->apply_definition( $items[ $offset ], (int) $run['id'], $dry );
		$cursor['results'][ $list ][ $offset ] = array_intersect_key( $result['result'], array_flip( array( 'status', 'message', 'notes' ) ) );
		$cursor['offset'] = $offset + 1;
		return false;
	}

	/**
	 * Make new post types and taxonomies known right away, so taxonomies imported next can attach to them.
	 */
	private static function after_definitions( string $list, bool $dry ): void {
		if ( $dry ) {
			return;
		}
		try {
			if ( 'post_types' === $list ) {
				PostTypeRegistrar::register_all();
			} elseif ( 'taxonomies' === $list ) {
				TaxonomyRegistrar::register_all();
			}
		} catch ( \Throwable $e ) {
			Logger::warning( 'ACF migration: registering imported definitions failed', array( 'error' => $e->getMessage() ) );
		}
	}

	/**
	 * Field groups (and individually chosen fields): one item per chunk.
	 *
	 * @param array<string,mixed> $run    Run.
	 * @param array<string,mixed> $cursor Cursor (by reference).
	 */
	private static function groups_chunk( array $run, array &$cursor, bool $dry ): bool {
		$items  = self::group_items( $run['options'] );
		$offset = (int) $cursor['offset'];
		if ( $offset >= count( $items ) ) {
			Cache::flush();
			return true;
		}
		do_action( 'nsol/migration/before_item', 'groups', $offset, (int) $run['id'] );
		$result = ( new ConfigImporter() )->apply_group( $items[ $offset ], (int) $run['id'], $dry );
		$cursor['results']['groups'][ $offset ] = $result['result'];
		$cursor['offset'] = $offset + 1;
		return false;
	}

	/**
	 * @param array<string,mixed> $opts Run options.
	 * @return array<int,array<string,mixed>>
	 */
	public static function group_items( array $opts ): array {
		return array_merge( $opts['plan']['groups'] ?? array(), $opts['plan']['fields'] ?? array() );
	}

	/**
	 * Top level fields the run acts on (by name): the ones it imports, or, when it imports no groups, every stored one.
	 *
	 * @param array<string,mixed> $opts Run options.
	 * @return array<string,array<string,mixed>>
	 */
	public static function scope_fields( array $opts ): array {
		$fields = KnownKeys::top_level_by_name( $opts['plan'] ?? array() );
		if ( ! array_intersect( array( 'groups', 'fields' ), (array) ( $opts['operations'] ?? array() ) ) ) {
			$seen = array();
			foreach ( ( new FieldGroupRepository() )->all() as $group ) {
				foreach ( $group['fields'] as $field ) {
					$seen[ $field['name'] ][ $field['key'] ] = $field;
				}
			}
			foreach ( $seen as $name => $variants ) {
				if ( 1 === count( $variants ) ) {
					$fields[ $name ] = reset( $variants );
				}
			}
		}
		return $fields;
	}

	/**
	 * Options page values: copy a few fields per chunk.
	 *
	 * @param array<string,mixed> $run    Run.
	 * @param array<string,mixed> $cursor Cursor (by reference).
	 */
	private static function options_chunk( array $run, array &$cursor, bool $dry ): bool {
		$fields = array_values( self::scope_fields( $run['options'] ) );
		$offset = (int) $cursor['offset'];
		if ( $offset >= count( $fields ) ) {
			return true;
		}
		$field  = $fields[ $offset ];
		do_action( 'nsol/migration/before_item', 'options_data', $offset, (int) $run['id'] );
		$result = OptionsCopier::copy_field( $field, (string) $run['options']['conflict'], (int) $run['id'], $dry );
		if ( 'none' !== $result['status'] ) {
			$cursor['results']['options_data'][ $field['name'] ] = $result;
		}
		$cursor['offset'] = $offset + 1;
		return false;
	}

	/**
	 * Scan one store of existing data.
	 *
	 * @param array<string,mixed> $run    Run.
	 * @param array<string,mixed> $cursor Cursor (by reference).
	 */
	private static function scan_chunk( string $store, array $run, array &$cursor ): bool {
		if ( ! isset( $cursor['total'] ) ) {
			$cursor['total'] = DataScanner::total( $store );
			$cursor['scan'][ $store ] = array( 'objects' => DataScanner::objects_with_data( $store ), 'total' => $cursor['total'] );
		}
		$known  = new KnownKeys( $run['options']['plan'] ?? array() );
		$acc    = $cursor['scan'][ $store ]['acc'] ?? array();
		$result = DataScanner::batch( $store, (int) $cursor['last_id'], self::SCAN_BATCH, $known, $acc );
		$cursor['scan'][ $store ]['acc'] = $result['acc'];
		$cursor['last_id'] = $result['last_id'];
		$cursor['offset']  = (int) $cursor['offset'] + $result['rows'];
		return $result['done'];
	}

	/**
	 * Add missing references, a store at a time.
	 *
	 * @param array<string,mixed> $run    Run.
	 * @param array<string,mixed> $cursor Cursor (by reference).
	 */
	private static function repair_chunk( array $run, array &$cursor, bool $dry ): bool {
		$stores = RefRepair::STORES;
		$sub    = (int) ( $cursor['sub'] ?? 0 );
		if ( $sub >= count( $stores ) ) {
			return true;
		}
		$by_name = self::scope_fields( $run['options'] );
		$store   = $stores[ $sub ];
		$result  = RefRepair::batch( $store, $by_name, (int) $cursor['last_id'], self::REPAIR_BATCH, (int) $run['id'], $dry );
		$cursor['repair'][ $store ] = ( $cursor['repair'][ $store ] ?? 0 ) + $result['repaired'];
		$cursor['last_id'] = $result['last_id'];
		if ( $result['done'] ) {
			$cursor['sub']     = $sub + 1;
			$cursor['last_id'] = 0;
		}
		return false;
	}

	/* ------------------------------------------------------------------------------------------ views */

	/**
	 * A run as the API returns it (no plan internals, no heavy columns).
	 *
	 * @param array<string,mixed> $run Run.
	 * @return array<string,mixed>
	 */
	public static function view( array $run ): array {
		if ( ! $run ) {
			return array();
		}
		$opts   = $run['options'];
		$cursor = $run['cursor_state'];
		$phases = $opts['phases'] ?? array();
		$index  = (int) ( $cursor['phase'] ?? 0 );
		$phase  = $phases[ $index ] ?? null;
		$total  = max( 1, count( $phases ) );
		$within = 0.0;
		if ( null !== $phase && isset( $cursor['total'] ) && $cursor['total'] > 0 ) {
			$within = min( 1.0, (int) ( $cursor['offset'] ?? 0 ) / (int) $cursor['total'] );
		} elseif ( null !== $phase && in_array( $phase, array( 'post_types', 'taxonomies', 'options_pages' ), true ) ) {
			$n      = count( $opts['plan'][ $phase ] ?? array() );
			$within = $n > 0 ? min( 1.0, (int) ( $cursor['offset'] ?? 0 ) / $n ) : 0.0;
		} elseif ( 'groups' === $phase ) {
			$n      = count( self::group_items( $opts ) );
			$within = $n > 0 ? min( 1.0, (int) ( $cursor['offset'] ?? 0 ) / $n ) : 0.0;
		}
		$finished = in_array( $run['status'], array( RunStore::COMPLETE, RunStore::ROLLED_BACK ), true );
		return array(
			'id'         => (int) $run['id'],
			'mode'       => $run['mode'],
			'status'     => $run['status'],
			'source'     => $run['source'],
			'operations' => $opts['operations'] ?? array(),
			'conflict'   => $opts['conflict'] ?? 'skip',
			'phases'     => $phases,
			'phase'      => $phase,
			'progress'   => array(
				'percent' => $finished || null === $phase ? 100 : (int) floor( ( ( $index + $within ) / $total ) * 100 ),
				'phase'   => $phase,
				'index'   => $index,
				'of'      => count( $phases ),
			),
			'error'      => $cursor['error'] ?? null,
			'counts'     => $run['counts'],
			'report'     => $run['report'],
			'created_at' => $run['created_at'],
			'updated_at' => $run['updated_at'],
			'resumable'  => in_array( $run['status'], RunStore::RESUMABLE, true ),
		);
	}

	/**
	 * A plan without the raw configuration (for the preview and the run screen).
	 *
	 * @param array<string,array<int,array<string,mixed>>> $plan Plan.
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	public static function plan_summary( array $plan ): array {
		$out = array();
		foreach ( $plan as $list => $items ) {
			$out[ $list ] = array_map(
				static fn( $item ) => array_diff_key( $item, array_flip( array( 'raw', 'snapshot' ) ) ),
				$items
			);
		}
		return $out;
	}
}
