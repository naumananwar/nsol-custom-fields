<?php
/**
 * Bootstrap for pure unit tests (no WordPress loaded).
 *
 * @package Nsol\CustomFields
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';
require_once __DIR__ . '/stubs.php';
