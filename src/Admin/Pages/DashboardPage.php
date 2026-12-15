<?php
/**
 * Dashboard screen.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Admin\Pages;

use Nsol\CustomFields\Admin\Admin;
use Nsol\CustomFields\Core\Capabilities;
use Nsol\CustomFields\Content\LocalRegistry;
use Nsol\CustomFields\Storage\PostTypes;
use Nsol\CustomFields\Storage\Stats;

defined( 'ABSPATH' ) || exit;

final class DashboardPage {

	public function render(): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'nsol-custom-fields' ), 403 );
		}

		$groups    = Stats::group_count();
		$fields    = Stats::field_count();
		$recent    = Stats::recent_groups( 5 );
		$migration = Stats::latest_migration();
		?>
		<?php
		$groups_url = admin_url( 'admin.php?page=' . Admin::FIELD_GROUPS_SLUG );
		$def        = static fn( string $slug ): string => admin_url( 'admin.php?page=' . Admin::DEFINITIONS_PREFIX . $slug );
		$pt_count   = Stats::definition_count( PostTypes::POST_TYPE ) + count( LocalRegistry::all( 'post-types' ) );
		?>
		<div class="wrap nsol-cf">
			<div class="nsol-cf-hero">
				<div>
					<h1><?php esc_html_e( 'Nsol Custom Fields', 'nsol-custom-fields' ); ?></h1>
					<p><?php esc_html_e( 'Add structured content to any edit screen: build a field group, choose where it appears, and read the values in your theme.', 'nsol-custom-fields' ); ?></p>
				</div>
				<div class="nsol-cf-hero__actions">
					<a class="button button-primary button-hero" href="<?php echo esc_url( $groups_url . '&group=new' ); ?>"><?php esc_html_e( 'New field group', 'nsol-custom-fields' ); ?></a>
					<a class="button button-hero" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::MIGRATION_SLUG ) ); ?>"><?php esc_html_e( 'Migrate from ACF', 'nsol-custom-fields' ); ?></a>
				</div>
			</div>

			<div class="nsol-cf-cards" role="list">
				<?php $this->card( __( 'Field Groups', 'nsol-custom-fields' ), $groups, $groups_url, 'dashicons-forms' ); ?>
				<?php $this->card( __( 'Fields', 'nsol-custom-fields' ), $fields, $groups_url, 'dashicons-editor-ul' ); ?>
				<?php $this->card( __( 'Post Types', 'nsol-custom-fields' ), $pt_count, $def( 'post-types' ), 'dashicons-admin-post' ); ?>
				<?php $this->card( __( 'Taxonomies', 'nsol-custom-fields' ), Stats::definition_count( PostTypes::TAXONOMY ) + count( LocalRegistry::all( 'taxonomies' ) ), $def( 'taxonomies' ), 'dashicons-tag' ); ?>
				<?php $this->card( __( 'Options Pages', 'nsol-custom-fields' ), Stats::definition_count( PostTypes::OPTIONS_PAGE ) + count( LocalRegistry::all( 'options-pages' ) ), $def( 'options-pages' ), 'dashicons-admin-settings' ); ?>
				<?php $this->card( __( 'Blocks', 'nsol-custom-fields' ), Stats::definition_count( PostTypes::BLOCK ) + count( LocalRegistry::all( 'blocks' ) ), $def( 'blocks' ), 'dashicons-block-default' ); ?>
			</div>

			<div class="nsol-cf-panels">
				<section class="nsol-cf-panel" aria-labelledby="nsol-cf-start">
					<h2 id="nsol-cf-start"><?php esc_html_e( 'Getting started', 'nsol-custom-fields' ); ?></h2>
					<ol class="nsol-cf-steps">
						<li class="<?php echo $groups > 0 ? 'is-done' : ''; ?>">
							<div>
								<strong><a href="<?php echo esc_url( $groups_url . '&group=new' ); ?>"><?php esc_html_e( 'Create a field group', 'nsol-custom-fields' ); ?></a></strong>
								<p><?php esc_html_e( 'Add fields such as text, images, repeaters or relationships.', 'nsol-custom-fields' ); ?></p>
							</div>
						</li>
						<li class="<?php echo $fields > 0 ? 'is-done' : ''; ?>">
							<div>
								<strong><?php esc_html_e( 'Choose where it appears', 'nsol-custom-fields' ); ?></strong>
								<p><?php esc_html_e( 'Location rules: posts, pages, products, users, terms, options pages or blocks.', 'nsol-custom-fields' ); ?></p>
							</div>
						</li>
						<li>
							<div>
								<strong><?php esc_html_e( 'Show the values in your theme', 'nsol-custom-fields' ); ?></strong>
								<p><code>&lt;?php nsol_the_field( 'subtitle' ); ?&gt;</code></p>
							</div>
						</li>
						<li class="<?php echo $pt_count > 0 ? 'is-done' : ''; ?>">
							<div>
								<strong><a href="<?php echo esc_url( $def( 'post-types' ) . '&id=new' ); ?>"><?php esc_html_e( 'Optional: add a post type', 'nsol-custom-fields' ); ?></a></strong>
								<p><?php esc_html_e( 'Books, events, team members: no code needed.', 'nsol-custom-fields' ); ?></p>
							</div>
						</li>
					</ol>
				</section>

				<section class="nsol-cf-panel" aria-labelledby="nsol-cf-recent">
					<h2 id="nsol-cf-recent"><?php esc_html_e( 'Recently modified groups', 'nsol-custom-fields' ); ?></h2>
					<?php if ( empty( $recent ) ) : ?>
						<p class="nsol-cf-muted"><?php esc_html_e( 'No field groups have been created yet.', 'nsol-custom-fields' ); ?></p>
					<?php else : ?>
						<ul class="nsol-cf-list">
							<?php foreach ( $recent as $group ) : ?>
								<li>
									<a href="<?php echo esc_url( $groups_url . '&group=' . (int) $group['id'] ); ?>"><?php echo esc_html( $group['title'] ); ?></a>
									<span class="nsol-cf-badge <?php echo $group['active'] ? 'is-active' : 'is-inactive'; ?>">
										<?php echo $group['active'] ? esc_html__( 'Active', 'nsol-custom-fields' ) : esc_html__( 'Inactive', 'nsol-custom-fields' ); ?>
									</span>
									<span class="nsol-cf-muted">
										<?php
										/* translators: %s: human readable time difference, e.g. "2 hours" */
										printf( esc_html__( 'Modified %s ago', 'nsol-custom-fields' ), esc_html( human_time_diff( strtotime( $group['modified'] . ' UTC' ) ) ) );
										?>
									</span>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>

				<section class="nsol-cf-panel" aria-labelledby="nsol-cf-migration">
					<h2 id="nsol-cf-migration"><?php esc_html_e( 'Migration status', 'nsol-custom-fields' ); ?></h2>
					<?php if ( null === $migration ) : ?>
						<p class="nsol-cf-muted"><?php esc_html_e( 'No migration has been run.', 'nsol-custom-fields' ); ?></p>
					<?php else : ?>
						<p>
							<?php
							printf(
								/* translators: 1: source name, 2: run status, 3: run mode */
								esc_html__( 'Last run: %1$s, status %2$s (%3$s).', 'nsol-custom-fields' ),
								esc_html( $migration['source'] ),
								esc_html( $migration['status'] ),
								esc_html( $migration['mode'] )
							);
							?>
						</p>
					<?php endif; ?>
					<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::MIGRATION_SLUG ) ); ?>"><?php esc_html_e( 'Import / Migrate from ACF', 'nsol-custom-fields' ); ?></a></p>
				</section>

				<section class="nsol-cf-panel" aria-labelledby="nsol-cf-env">
					<h2 id="nsol-cf-env"><?php esc_html_e( 'Environment', 'nsol-custom-fields' ); ?></h2>
					<table class="nsol-cf-table">
						<tbody>
							<tr><th scope="row"><?php esc_html_e( 'Plugin version', 'nsol-custom-fields' ); ?></th><td><?php echo esc_html( NSOL_CF_VERSION ); ?></td></tr>
							<tr><th scope="row"><?php esc_html_e( 'WordPress', 'nsol-custom-fields' ); ?></th><td><?php echo esc_html( get_bloginfo( 'version' ) ); ?></td></tr>
							<tr><th scope="row"><?php esc_html_e( 'PHP', 'nsol-custom-fields' ); ?></th><td><?php echo esc_html( PHP_VERSION ); ?></td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Multisite', 'nsol-custom-fields' ); ?></th><td><?php echo is_multisite() ? esc_html__( 'Yes', 'nsol-custom-fields' ) : esc_html__( 'No', 'nsol-custom-fields' ); ?></td></tr>
						</tbody>
					</table>
				</section>
			</div>
		</div>
		<?php
	}

	private function card( string $label, int $value, string $url, string $icon ): void {
		?>
		<a class="nsol-cf-card" role="listitem" href="<?php echo esc_url( $url ); ?>">
			<span class="nsol-cf-card__icon" aria-hidden="true"><span class="dashicons <?php echo esc_attr( $icon ); ?>"></span></span>
			<span class="nsol-cf-card-value"><?php echo esc_html( number_format_i18n( $value ) ); ?></span>
			<span class="nsol-cf-card-label"><?php echo esc_html( $label ); ?></span>
		</a>
		<?php
	}
}
