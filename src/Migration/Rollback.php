<?php
/**
 * Undo a migration run from its ledger: remove what it created, restore what it changed.
 *
 * Only things this plugin wrote are touched. ACF's own data was never written, so there is nothing of ACF's to undo.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration;

use Nsol\CustomFields\Content\DefinitionRepository;
use Nsol\CustomFields\Content\KindRegistry;
use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Core\Logger;
use Nsol\CustomFields\Storage\FieldGroupRepository;

defined( 'ABSPATH' ) || exit;

final class Rollback {

	/**
	 * @return array{undone:int,failed:int,details:array<int,string>}|\WP_Error
	 */
	public static function run( int $run_id ) {
		$run = RunStore::find( $run_id );
		if ( null === $run ) {
			return new \WP_Error( 'nsol_run_not_found', __( 'Migration run not found.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
		}
		if ( 'dry' === $run['mode'] ) {
			return new \WP_Error( 'nsol_run_dry', __( 'A dry run changed nothing, so there is nothing to roll back.', 'nsol-custom-fields' ), array( 'status' => 409 ) );
		}
		if ( RunStore::ROLLED_BACK === $run['status'] ) {
			return new \WP_Error( 'nsol_run_rolled_back', __( 'This run was already rolled back.', 'nsol-custom-fields' ), array( 'status' => 409 ) );
		}
		if ( RunStore::RUNNING === $run['status'] ) {
			return new \WP_Error( 'nsol_run_running', __( 'Finish or cancel the run before rolling it back.', 'nsol-custom-fields' ), array( 'status' => 409 ) );
		}

		$groups  = new FieldGroupRepository();
		$undone  = 0;
		$failed  = 0;
		$details = array();
		foreach ( Ledger::entries( $run_id ) as $entry ) { // Newest first: later changes are undone before the ones they depend on.
			$ok = false;
			try {
				$ok = self::undo( $entry, $groups );
			} catch ( \Throwable $e ) {
				Logger::error( 'ACF migration rollback step failed', array( 'run' => $run_id, 'entry' => $entry['id'], 'error' => $e->getMessage() ) );
			}
			if ( $ok ) {
				++$undone;
			} else {
				++$failed;
				$details[] = sprintf( '%s %s could not be undone.', $entry['action'], $entry['meta_key'] );
			}
		}
		Cache::flush();
		$report                = $run['report'];
		$report['rollback']    = array( 'undone' => $undone, 'failed' => $failed, 'details' => $details, 'at' => gmdate( 'c' ) );
		RunStore::update( $run_id, array( 'status' => RunStore::ROLLED_BACK, 'report' => $report ) );
		return array( 'undone' => $undone, 'failed' => $failed, 'details' => $details );
	}

	/**
	 * @param array<string,mixed> $entry Ledger entry.
	 */
	private static function undo( array $entry, FieldGroupRepository $groups ): bool {
		switch ( $entry['action'] ) {
			case Ledger::GROUP_CREATED:
				return null === $groups->find( $entry['object_id'] ) || $groups->delete( $entry['object_id'] );

			case Ledger::GROUP_UPDATED:
				return is_array( $entry['payload'] ) && ! is_wp_error( $groups->save( self::restorable( $entry['payload'] ), $entry['object_id'] ) );

			case Ledger::DEF_CREATED:
				$repo = new DefinitionRepository( KindRegistry::get( $entry['object_type'] ) );
				return null === $repo->find( $entry['object_id'] ) || $repo->delete( $entry['object_id'] );

			case Ledger::DEF_UPDATED:
				$repo = new DefinitionRepository( KindRegistry::get( $entry['object_type'] ) );
				return is_array( $entry['payload'] ) && ! is_wp_error( $repo->save( self::restorable( $entry['payload'] ), $entry['object_id'] ) );

			case Ledger::OPTION_CREATED:
				delete_option( $entry['meta_key'] );
				return true;

			case Ledger::OPTION_UPDATED:
				return is_array( $entry['payload'] ) && array_key_exists( 'old', $entry['payload'] ) && ( update_option( $entry['meta_key'], $entry['payload']['old'], false ) || get_option( $entry['meta_key'] ) === $entry['payload']['old'] );

			case Ledger::REF_CREATED:
				// Remove the reference only if it still says what this run wrote.
				$key = is_array( $entry['payload'] ) ? (string) ( $entry['payload']['key'] ?? '' ) : '';
				return '' !== $key && ( delete_metadata( $entry['object_type'], $entry['object_id'], $entry['meta_key'], $key ) || ! metadata_exists( $entry['object_type'], $entry['object_id'], $entry['meta_key'] ) );
		}
		return false;
	}

	/**
	 * A stored snapshot, ready to be saved again.
	 *
	 * @param array<string,mixed> $snapshot Previous version.
	 * @return array<string,mixed>
	 */
	private static function restorable( array $snapshot ): array {
		unset( $snapshot['modified'] );
		return $snapshot;
	}
}
