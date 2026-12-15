<?php
/**
 * Field Groups screen: mounts the React builder.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Admin\Pages;

use Nsol\CustomFields\Admin\Admin;
use Nsol\CustomFields\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

final class FieldGroupsPage {

	public function render(): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'nsol-custom-fields' ), 403 );
		}
		echo '<div class="wrap nsol-cf"><div id="nsol-cf-builder"><p>' . esc_html__( 'Loading…', 'nsol-custom-fields' ) . '</p></div>';
		echo '<noscript><p>' . esc_html__( 'The field group builder needs JavaScript.', 'nsol-custom-fields' ) . '</p></noscript></div>';
	}

	/**
	 * Enqueue the builder bundle. Only called on this screen.
	 */
	public static function enqueue(): void {
		$asset_file = NSOL_CF_PATH . 'build/builder.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			wp_add_inline_script( 'wp-api-fetch', 'console.error("Nsol Custom Fields: build/builder.js is missing. Run npm run build.");' );
			return;
		}
		$asset = require $asset_file;
		wp_enqueue_style( 'nsol-cf-builder', NSOL_CF_URL . 'assets/css/builder.css', array( 'wp-components' ), $asset['version'] );
		wp_enqueue_script( 'nsol-cf-builder', NSOL_CF_URL . 'build/builder.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'nsol-cf-builder', 'nsol-custom-fields' );
		wp_add_inline_script(
			'nsol-cf-builder',
			'window.nsolCfBuilder = ' . wp_json_encode(
				array(
					'pageUrl' => admin_url( 'admin.php?page=' . Admin::FIELD_GROUPS_SLUG ),
					'restNs'  => 'nsol/v1',
				)
			) . ';',
			'before'
		);
	}
}
