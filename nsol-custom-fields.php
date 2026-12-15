<?php
/**
 * Plugin Name:       Nsol Custom Fields
 * Description:       A complete custom fields toolkit: field groups, repeaters, flexible content, post types, taxonomies, options pages, blocks and ACF migration.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Nauman Anwar
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nsol-custom-fields
 * Domain Path:       /languages
 * Network:           true
 *
 * @package Nsol\CustomFields
 */

defined( 'ABSPATH' ) || exit;

define( 'NSOL_CF_VERSION', '1.0.0' );
define( 'NSOL_CF_FILE', __FILE__ );
define( 'NSOL_CF_PATH', plugin_dir_path( __FILE__ ) );
define( 'NSOL_CF_URL', plugin_dir_url( __FILE__ ) );
define( 'NSOL_CF_BASENAME', plugin_basename( __FILE__ ) );
define( 'NSOL_CF_MIN_PHP', '8.1' );
define( 'NSOL_CF_MIN_WP', '6.5' );

/**
 * Show an admin notice and stop loading when the environment is unsupported.
 */
function nsol_cf_requirements_error(): ?string {
	if ( version_compare( PHP_VERSION, NSOL_CF_MIN_PHP, '<' ) ) {
		/* translators: 1: required PHP version, 2: current PHP version */
		return sprintf( 'Nsol Custom Fields requires PHP %1$s or higher. You are running %2$s.', NSOL_CF_MIN_PHP, PHP_VERSION );
	}
	global $wp_version;
	if ( version_compare( $wp_version, NSOL_CF_MIN_WP, '<' ) ) {
		/* translators: 1: required WP version, 2: current WP version */
		return sprintf( 'Nsol Custom Fields requires WordPress %1$s or higher. You are running %2$s.', NSOL_CF_MIN_WP, $wp_version );
	}
	return null;
}

$nsol_cf_error = nsol_cf_requirements_error();
if ( null !== $nsol_cf_error ) {
	add_action(
		'admin_notices',
		static function () use ( $nsol_cf_error ): void {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $nsol_cf_error ) );
		}
	);
	return;
}

require_once NSOL_CF_PATH . 'includes/autoload.php';
require_once NSOL_CF_PATH . 'src/Api/registration.php';
require_once NSOL_CF_PATH . 'src/Api/functions.php';

register_activation_hook( __FILE__, array( \Nsol\CustomFields\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Nsol\CustomFields\Deactivator::class, 'deactivate' ) );

\Nsol\CustomFields\Plugin::instance()->boot();
