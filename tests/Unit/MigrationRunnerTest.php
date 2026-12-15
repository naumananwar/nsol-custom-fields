<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Migration\ConfigImporter;
use Nsol\CustomFields\Migration\KnownKeys;
use Nsol\CustomFields\Migration\Report;
use Nsol\CustomFields\Migration\Runner;
use Nsol\CustomFields\Migration\RunStore;
use PHPUnit\Framework\TestCase;

final class MigrationRunnerTest extends TestCase {

	public function test_phases_follow_the_operations_in_a_fixed_safe_order(): void {
		$this->assertSame( array( 'groups', 'verify' ), Runner::phases( array( 'groups' ) ) );
		$this->assertSame( array( 'groups', 'verify' ), Runner::phases( array( 'fields' ) ), 'individual fields go through the groups phase' );
		$this->assertSame( array( 'scan_posts', 'scan_users', 'scan_terms', 'scan_comments', 'scan_options', 'verify' ), Runner::phases( array( 'data' ) ) );
		$this->assertSame(
			array( 'post_types', 'taxonomies', 'options_pages', 'groups', 'options_data', 'scan_posts', 'scan_users', 'scan_terms', 'scan_comments', 'scan_options', 'repair', 'verify' ),
			Runner::phases( array( 'repair', 'data', 'options_data', 'groups', 'options_pages', 'taxonomies', 'post_types' ) ),
			'post types before taxonomies (so they can attach), definitions before data, verification last, whatever order was asked for'
		);
		$this->assertSame( array( 'verify' ), Runner::phases( array() ), 'verification always runs' );
		$this->assertSame( array( 'options_pages', 'verify' ), Runner::phases( array( 'options_pages', 'bogus' ) ) );
	}

	public function test_every_operation_has_a_phase_and_every_phase_an_operation(): void {
		foreach ( Runner::OPERATIONS as $op ) {
			$this->assertGreaterThan( 1, count( Runner::phases( array( $op ) ) ), $op );
		}
		$this->assertSame( 'verify', Runner::PHASES[ count( Runner::PHASES ) - 1 ] );
		$this->assertSame( 'post_types', Runner::PHASES[0] );
		$this->assertLessThan( array_search( 'taxonomies', Runner::PHASES, true ), array_search( 'post_types', Runner::PHASES, true ) );
		$this->assertLessThan( array_search( 'groups', Runner::PHASES, true ), array_search( 'options_pages', Runner::PHASES, true ) );
	}

	public function test_outcomes_are_normalised_for_planned_and_final_states(): void {
		foreach ( array( 'create' => 'created', 'created' => 'created', 'update' => 'updated', 'updated' => 'updated', 'duplicate' => 'duplicated', 'duplicated' => 'duplicated', 'skip' => 'skipped', 'skipped' => 'skipped', 'fail' => 'failed', 'failed' => 'failed', 'nonsense' => 'skipped' ) as $in => $out ) {
			$this->assertSame( $out, Report::outcome( $in ), $in );
		}
	}

	public function test_conflict_modes_and_resumable_statuses(): void {
		$this->assertSame( array( 'skip', 'update', 'duplicate' ), ConfigImporter::CONFLICT_MODES );
		$this->assertContains( RunStore::FAILED, RunStore::RESUMABLE );
		$this->assertContains( RunStore::PENDING, RunStore::RESUMABLE );
		foreach ( array( RunStore::COMPLETE, RunStore::CANCELLED, RunStore::ROLLED_BACK ) as $final ) {
			$this->assertNotContains( $final, RunStore::RESUMABLE, $final . ' is final' );
		}
	}

	public function test_fields_in_scope_by_name_leave_out_names_that_two_fields_share(): void {
		$item = static fn( string $action, array $fields ) => array( 'kind' => 'group', 'action' => $action, 'raw' => array( 'fields' => $fields ) );
		$f    = static fn( string $key, string $name ) => array( 'key' => $key, 'name' => $name, 'type' => 'text' );
		$plan = array(
			'groups' => array(
				$item( 'create', array( $f( 'field_a1', 'title' ), $f( 'field_a2', 'colour' ) ) ),
				$item( 'update', array( $f( 'field_b1', 'title' ), $f( 'field_b2', 'unique' ) ) ),
				$item( 'skip', array( $f( 'field_c1', 'skipped_name' ) ) ),
				$item( 'fail', array( $f( 'field_d1', 'failed_name' ) ) ),
			),
		);
		$by_name = KnownKeys::top_level_by_name( $plan );
		$this->assertSame( array( 'colour', 'unique' ), array_keys( $by_name ), 'a name two different fields share cannot be told apart, so it is left out; skipped and failed groups do not count' );
		$this->assertSame( 'field_b2', $by_name['unique']['key'] );
		$this->assertSame( array(), KnownKeys::top_level_by_name( array() ) );
	}
}
