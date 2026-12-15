<?php
/**
 * Settings screen (Settings API) and log viewer.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Admin\Pages;

use Nsol\CustomFields\Admin\Admin;
use Nsol\CustomFields\Core\Capabilities;
use Nsol\CustomFields\Core\Logger;
use Nsol\CustomFields\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	private const GROUP  = 'nsol_cf_settings_group';
	private const PAGE   = 'nsol-cf-settings';
	private const ACTION = 'nsol_cf_clear_log';

	public function init(): void {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_clear_log' ) );
		// Let non-administrators with the plugin capability save through options.php.
		add_filter( 'option_page_capability_' . self::GROUP, array( Capabilities::class, 'manage' ) );
	}

	public function register_settings(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
				'show_in_rest'      => false,
			)
		);

		add_settings_section( 'nsol_cf_general', __( 'General', 'nsol-custom-fields' ), '__return_null', self::PAGE );

		add_settings_field( 'google_maps_api_key', __( 'Google Maps API key', 'nsol-custom-fields' ), array( $this, 'field_maps_key' ), self::PAGE, 'nsol_cf_general', array( 'label_for' => 'nsol-cf-maps-key' ) );
		add_settings_field( 'log_level', __( 'Log level', 'nsol-custom-fields' ), array( $this, 'field_log_level' ), self::PAGE, 'nsol_cf_general', array( 'label_for' => 'nsol-cf-log-level' ) );
		add_settings_field( 'delete_data_on_uninstall', __( 'Uninstall', 'nsol-custom-fields' ), array( $this, 'field_delete' ), self::PAGE, 'nsol_cf_general' );
	}

	public function field_maps_key(): void {
		printf(
			'<input type="text" class="regular-text" id="nsol-cf-maps-key" name="%1$s[google_maps_api_key]" value="%2$s" autocomplete="off" spellcheck="false" />',
			esc_attr( Settings::OPTION ),
			esc_attr( (string) Settings::get( 'google_maps_api_key', '' ) )
		);
		echo '<p class="description">' . esc_html__( 'Required by the Google Map field type. Create a key in the Google Cloud Console with the Maps JavaScript and Places APIs enabled.', 'nsol-custom-fields' ) . '</p>';
	}

	public function field_log_level(): void {
		$current = (string) Settings::get( 'log_level', 'error' );
		$labels  = array(
			'off'     => __( 'Off', 'nsol-custom-fields' ),
			'error'   => __( 'Errors only', 'nsol-custom-fields' ),
			'warning' => __( 'Errors and warnings', 'nsol-custom-fields' ),
			'debug'   => __( 'Everything (debug)', 'nsol-custom-fields' ),
		);
		printf( '<select id="nsol-cf-log-level" name="%s[log_level]">', esc_attr( Settings::OPTION ) );
		foreach ( Settings::LOG_LEVELS as $level ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $level ), selected( $current, $level, false ), esc_html( $labels[ $level ] ) );
		}
		echo '</select>';
	}

	public function field_delete(): void {
		printf(
			'<label><input type="checkbox" name="%1$s[delete_data_on_uninstall]" value="1"%2$s /> %3$s</label>',
			esc_attr( Settings::OPTION ),
			checked( (bool) Settings::get( 'delete_data_on_uninstall', false ), true, false ),
			esc_html__( 'Delete field group, field and migration configuration when the plugin is deleted.', 'nsol-custom-fields' )
		);
		echo '<p class="description">' . esc_html__( 'Saved field values (post, user, term and options meta) are never deleted.', 'nsol-custom-fields' ) . '</p>';
	}

	public function render(): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'nsol-custom-fields' ), 403 );
		}
		$entries = array_reverse( Logger::entries() );
		?>
		<div class="wrap nsol-cf">
			<h1><?php esc_html_e( 'Settings', 'nsol-custom-fields' ); ?></h1>

			<?php if ( isset( $_GET['nsol_log_cleared'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only. ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Log cleared.', 'nsol-custom-fields' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>

			<h2><?php esc_html_e( 'Log', 'nsol-custom-fields' ); ?></h2>
			<?php if ( empty( $entries ) ) : ?>
				<p class="nsol-cf-muted"><?php esc_html_e( 'The log is empty.', 'nsol-custom-fields' ); ?></p>
			<?php else : ?>
				<table class="widefat striped nsol-cf-log">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Time', 'nsol-custom-fields' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Level', 'nsol-custom-fields' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Message', 'nsol-custom-fields' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $entries as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) $entry['time'] ) ); ?></td>
								<td><?php echo esc_html( $entry['level'] ); ?></td>
								<td>
									<?php echo esc_html( $entry['message'] ); ?>
									<?php if ( '' !== $entry['context'] ) : ?>
										<code><?php echo esc_html( $entry['context'] ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
					<?php wp_nonce_field( self::ACTION ); ?>
					<?php submit_button( __( 'Clear log', 'nsol-custom-fields' ), 'secondary', 'submit', true ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	public function handle_clear_log(): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'nsol-custom-fields' ), 403 );
		}
		check_admin_referer( self::ACTION );
		Logger::clear();
		wp_safe_redirect( add_query_arg( array( 'page' => Admin::SETTINGS_SLUG, 'nsol_log_cleared' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
