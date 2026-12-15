<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Core\Settings;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase {

	public function test_non_array_input_returns_defaults(): void {
		$this->assertSame( Settings::defaults(), Settings::normalize( 'garbage' ) );
		$this->assertSame( Settings::defaults(), Settings::normalize( null ) );
	}

	public function test_unknown_keys_are_dropped(): void {
		$out = Settings::normalize( array( 'evil' => '<script>', 'log_level' => 'debug' ) );
		$this->assertArrayNotHasKey( 'evil', $out );
		$this->assertSame( 'debug', $out['log_level'] );
	}

	public function test_invalid_log_level_falls_back(): void {
		$this->assertSame( 'error', Settings::normalize( array( 'log_level' => 'verbose' ) )['log_level'] );
		$this->assertSame( 'error', Settings::normalize( array( 'log_level' => array( 'x' ) ) )['log_level'] );
	}

	public function test_api_key_is_stripped_and_truncated(): void {
		$out = Settings::normalize( array( 'google_maps_api_key' => ' AIza-Sy_1<b>"; DROP ' ) );
		$this->assertSame( 'AIza-Sy_1bDROP', $out['google_maps_api_key'] );
		$long = Settings::normalize( array( 'google_maps_api_key' => str_repeat( 'a', 500 ) ) );
		$this->assertSame( 128, strlen( $long['google_maps_api_key'] ) );
	}

	public function test_delete_flag_is_strict_boolean(): void {
		$this->assertTrue( Settings::normalize( array( 'delete_data_on_uninstall' => '1' ) )['delete_data_on_uninstall'] );
		$this->assertFalse( Settings::normalize( array( 'delete_data_on_uninstall' => '0' ) )['delete_data_on_uninstall'] );
		$this->assertFalse( Settings::normalize( array() )['delete_data_on_uninstall'] );
		$this->assertFalse( Settings::normalize( array( 'delete_data_on_uninstall' => 'nope' ) )['delete_data_on_uninstall'] );
	}

	public function test_normalize_is_idempotent(): void {
		$once = Settings::normalize( array( 'log_level' => 'warning', 'google_maps_api_key' => 'abc' ) );
		$this->assertSame( $once, Settings::normalize( $once ) );
	}
}
