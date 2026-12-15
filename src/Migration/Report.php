<?php
/**
 * The migration report and the verification the spec asks for: original counts next to imported counts, existing
 * data next to recognised data, unsupported field types and failed records.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration;

defined( 'ABSPATH' ) || exit;

final class Report {

	/** Turn a plan action or a result status into one of: created, updated, duplicated, skipped, failed. */
	public static function outcome( string $status ): string {
		$map = array(
			'create' => 'created', 'created' => 'created',
			'update' => 'updated', 'updated' => 'updated',
			'duplicate' => 'duplicated', 'duplicated' => 'duplicated',
			'skip' => 'skipped', 'skipped' => 'skipped',
			'fail' => 'failed', 'failed' => 'failed',
		);
		return $map[ $status ] ?? 'skipped';
	}

	/**
	 * Small counters kept on the run row while it works (shown in the history list).
	 *
	 * @param array<string,mixed> $run    Run.
	 * @param array<string,mixed> $cursor Cursor.
	 * @return array<string,int>
	 */
	public static function live_counts( array $run, array $cursor ): array {
		$groups = array_count_values( array_map( static fn( $r ) => self::outcome( (string) ( $r['status'] ?? '' ) ), $cursor['results']['groups'] ?? array() ) );
		$refs   = 0;
		foreach ( $cursor['scan'] ?? array() as $scan ) {
			$refs += (int) ( $scan['acc']['refs'] ?? 0 );
		}
		return array(
			'groups'   => ( $groups['created'] ?? 0 ) + ( $groups['updated'] ?? 0 ) + ( $groups['duplicated'] ?? 0 ),
			'skipped'  => $groups['skipped'] ?? 0,
			'failed'   => $groups['failed'] ?? 0,
			'refs'     => $refs,
		);
	}

	/**
	 * Build the final report.
	 *
	 * @param array<string,mixed> $run    Run.
	 * @param array<string,mixed> $cursor Cursor.
	 * @return array<string,mixed>
	 */
	public static function build( array $run, array $cursor ): array {
		$opts    = $run['options'];
		$results = $cursor['results'] ?? array();
		$dry     = 'dry' === $run['mode'];
		$items   = Runner::group_items( $opts );

		/* ---- field groups and fields ---- */
		$group_rows = array();
		$totals     = array( 'created' => 0, 'updated' => 0, 'duplicated' => 0, 'skipped' => 0, 'failed' => 0 );
		$src_fields = 0;
		$map_fields = 0;
		$imp_fields = 0;
		$unsupported = array();
		$notes       = array();
		$failed      = array();
		foreach ( $items as $i => $item ) {
			$result  = $results['groups'][ $i ] ?? array( 'status' => $item['action'], 'message' => (string) ( $item['reason'] ?? '' ) );
			$outcome = self::outcome( (string) $result['status'] );
			++$totals[ $outcome ];
			$src_fields += (int) $item['fields_source'];
			$wrote       = in_array( $outcome, array( 'created', 'updated', 'duplicated' ), true );
			if ( $wrote ) {
				$map_fields += (int) $item['fields_mapped'];
				$imp_fields += (int) ( $result['imported_fields'] ?? 0 );
			}
			foreach ( $item['unsupported'] as $u ) {
				$unsupported[] = $u + array( 'group' => $item['title'] );
			}
			foreach ( $item['notes'] as $note ) {
				$notes[] = array( 'group' => $item['title'], 'note' => $note );
			}
			$row = array(
				'key'             => $item['key'],
				'title'           => $item['title'],
				'planned'         => $item['action'],
				'outcome'         => $outcome,
				'message'         => (string) ( $result['message'] ?? '' ),
				'fields_source'   => (int) $item['fields_source'],
				'fields_mapped'   => (int) $item['fields_mapped'],
				'fields_imported' => (int) ( $result['imported_fields'] ?? 0 ),
				'unsupported'     => count( $item['unsupported'] ),
				'notes'           => count( $item['notes'] ),
				'new_key'         => $result['group_key'] ?? null,
			);
			if ( 'failed' === $outcome ) {
				$failed[] = array( 'kind' => 'field group', 'id' => $item['key'], 'title' => $item['title'], 'reason' => $row['message'] );
			}
			$group_rows[] = $row;
		}

		/* ---- definitions ---- */
		$definitions = array();
		foreach ( array( 'post_types', 'taxonomies', 'options_pages' ) as $list ) {
			$rows = array();
			foreach ( $opts['plan'][ $list ] ?? array() as $i => $item ) {
				$result  = $results[ $list ][ $i ] ?? array( 'status' => $item['action'], 'message' => (string) ( $item['reason'] ?? '' ) );
				$outcome = self::outcome( (string) $result['status'] );
				$rows[]  = array( 'identifier' => $item['identifier'], 'title' => $item['title'], 'planned' => $item['action'], 'outcome' => $outcome, 'message' => (string) ( $result['message'] ?? '' ), 'notes' => count( $item['notes'] ) );
				foreach ( $item['notes'] as $note ) {
					$notes[] = array( 'group' => $item['title'], 'note' => $note );
				}
				foreach ( (array) ( $result['notes'] ?? array() ) as $note ) {
					$notes[] = array( 'group' => $item['title'], 'note' => $note );
				}
				if ( 'failed' === $outcome ) {
					$failed[] = array( 'kind' => rtrim( $list, 's' ), 'id' => $item['identifier'], 'title' => $item['title'], 'reason' => (string) $result['message'] );
				}
			}
			if ( $rows ) {
				$definitions[ $list ] = $rows;
			}
		}

		/* ---- existing data ---- */
		$data     = array();
		$warnings = array();
		$unknown  = array();
		$warning_count = 0;
		foreach ( $cursor['scan'] ?? array() as $store => $scan ) {
			$acc            = $scan['acc'] ?? array();
			$data[ $store ] = array(
				'objects'      => (int) ( $scan['objects'] ?? 0 ),
				'refs'         => (int) ( $acc['refs'] ?? 0 ),
				'recognized'   => (int) ( $acc['recognized'] ?? 0 ),
				'unrecognized' => (int) ( $acc['unrecognized'] ?? 0 ),
				'warnings'     => (int) ( $acc['warning_count'] ?? 0 ),
			);
			$warning_count += (int) ( $acc['warning_count'] ?? 0 );
			$warnings       = array_merge( $warnings, $acc['warnings'] ?? array() );
			foreach ( $acc['unknown_keys'] ?? array() as $key => $n ) {
				$unknown[ $key ] = ( $unknown[ $key ] ?? 0 ) + $n;
			}
		}
		$options_rows   = array();
		$options_found  = 0;
		$options_copied = 0;
		foreach ( $results['options_data'] ?? array() as $name => $r ) {
			$options_rows[ $name ] = $r;
			$options_found        += (int) $r['rows'];
			$options_copied       += (int) $r['copied'];
		}
		$repaired = array_sum( array_map( 'intval', $cursor['repair'] ?? array() ) );
		$refs_found      = array_sum( array_column( $data, 'refs' ) );
		$refs_recognized = array_sum( array_column( $data, 'recognized' ) );

		/* ---- the comparisons the spec asks for ---- */
		$wrote_groups = $totals['created'] + $totals['updated'] + $totals['duplicated'];
		$comparisons  = array();
		if ( $items ) {
			$comparisons[] = array(
				'label'    => 'Field groups',
				'original' => count( $items ),
				'imported' => $wrote_groups,
				'ok'       => 0 === $totals['failed'] && $wrote_groups + $totals['skipped'] === count( $items ),
				'note'     => sprintf( '%d skipped, %d failed.', $totals['skipped'], $totals['failed'] ),
			);
			$comparisons[] = array(
				'label'    => 'Fields (all levels)',
				'original' => $src_fields,
				'imported' => $imp_fields,
				// Every field the mapper produced for an imported group must be stored, and none may have been left out.
				'ok'       => $imp_fields === $map_fields && 0 === count( $unsupported ),
				'note'     => sprintf( '%d field(s) of unsupported types left out; %d field(s) belong to groups that were skipped or failed.', count( $unsupported ), max( 0, $src_fields - $map_fields - count( $unsupported ) ) ),
			);
		}
		if ( $data ) {
			$comparisons[] = array(
				'label'    => 'Existing ACF data (stored values with a field reference)',
				'original' => $refs_found,
				'imported' => $refs_recognized,
				'ok'       => $refs_found === $refs_recognized,
				'note'     => sprintf( '%d value(s) refer to a field that has no definition here.', $refs_found - $refs_recognized ),
			);
		}
		if ( $options_rows ) {
			$comparisons[] = array(
				'label'    => 'Options page values',
				'original' => $options_found,
				'imported' => $options_copied,
				'ok'       => $options_found === $options_copied,
				'note'     => $dry ? 'Dry run: nothing was copied.' : sprintf( '%d row(s) were left as they were because values already exist here.', $options_found - $options_copied ),
			);
		}
		$comparisons[] = array( 'label' => 'Unsupported field types', 'original' => count( $unsupported ), 'imported' => 0, 'ok' => 0 === count( $unsupported ), 'note' => 'Their saved values are untouched.' );
		$comparisons[] = array( 'label' => 'Failed records', 'original' => count( $failed ), 'imported' => 0, 'ok' => 0 === count( $failed ), 'note' => '' );

		$verified = true;
		foreach ( $comparisons as $c ) {
			if ( in_array( $c['label'], array( 'Field groups', 'Failed records' ), true ) ) {
				$verified = $verified && $c['ok'];
			}
		}

		$started = isset( $cursor['started_at'] ) ? strtotime( (string) $cursor['started_at'] ) : false;
		return array(
			'run'         => array(
				'id'               => (int) $run['id'],
				'mode'             => $run['mode'],
				'conflict'         => $opts['conflict'],
				'operations'       => $opts['operations'],
				'sources'          => $opts['sources'] ?? array(),
				'backup_confirmed' => (bool) ( $opts['backup_confirmed'] ?? false ),
				'finished_at'      => gmdate( 'c' ),
				'seconds'          => false === $started ? null : max( 0, time() - $started ),
			),
			'verified'    => $verified,
			'comparisons' => $comparisons,
			'groups'      => $group_rows,
			'definitions' => $definitions,
			'unsupported' => $unsupported,
			'failed'      => $failed,
			'notes'       => $notes,
			'data'        => array( 'stores' => $data, 'options' => $options_rows, 'repaired_references' => $repaired, 'warnings' => $warnings, 'warning_count' => $warning_count, 'unknown_keys' => $unknown ),
			'ledger'      => $dry ? array() : Ledger::summary( (int) $run['id'] ),
			'source_notes' => $opts['notes'] ?? array(),
			'counts'      => array(
				'groups'  => $wrote_groups,
				'skipped' => $totals['skipped'],
				'failed'  => $totals['failed'] + count( array_filter( $failed, static fn( $f ) => 'field group' !== $f['kind'] ) ),
				'refs'    => $refs_found,
			),
		);
	}
}
