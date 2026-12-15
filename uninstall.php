<?php
/**
 * Uninstall handler. Runs only when the plugin is deleted from the Plugins screen.
 *
 * @package Nsol\CustomFields
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/autoload.php';

\Nsol\CustomFields\Uninstaller::run();
