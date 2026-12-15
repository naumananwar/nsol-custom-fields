<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Core\Logger;
use PHPUnit\Framework\TestCase;

final class LoggerTest extends TestCase {

	/**
	 * @dataProvider provide_levels
	 */
	public function test_should_log( string $level, string $threshold, bool $expected ): void {
		$this->assertSame( $expected, Logger::should_log( $level, $threshold ) );
	}

	public static function provide_levels(): array {
		return array(
			'error under error'     => array( 'error', 'error', true ),
			'warning under error'   => array( 'warning', 'error', false ),
			'debug under debug'     => array( 'debug', 'debug', true ),
			'error under debug'     => array( 'error', 'debug', true ),
			'anything when off'     => array( 'error', 'off', false ),
			'unknown level'         => array( 'fatal', 'debug', false ),
			'warning under warning' => array( 'warning', 'warning', true ),
		);
	}
}
