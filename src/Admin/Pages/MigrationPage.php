<?php
/**
 * Import / Migration screen: mounts the migration UI.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Admin\Pages;

use Nsol\CustomFields\Core\Capabilities;
use Nsol\CustomFields\Core\Logger;

defined( 'ABSPATH' ) || exit;

final class MigrationPage {

	public function render(): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'nsol-custom-fields' ), 403 );
		}
		echo '<div class="wrap nsol-cf"><div id="nsol-cf-migration"><p>' . esc_html__( 'Loading…', 'nsol-custom-fields' ) . '</p></div>';
		echo '<noscript><p>' . esc_html__( 'This screen needs JavaScript.', 'nsol-custom-fields' ) . '</p></noscript></div>';
	}

	public static function enqueue(): void {
		$asset_file = NSOL_CF_PATH . 'build/migration.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			Logger::error( 'build/migration.js is missing; run npm run build.' );
			return;
		}
		$asset = require $asset_file;
		wp_enqueue_style( 'nsol-cf-builder', NSOL_CF_URL . 'assets/css/builder.css', array( 'wp-components' ), $asset['version'] );
		wp_enqueue_script( 'nsol-cf-migration', NSOL_CF_URL . 'build/migration.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'nsol-cf-migration', 'nsol-custom-fields' );
	}
}
