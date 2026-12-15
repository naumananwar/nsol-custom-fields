<?php
/**
 * Export / Import: move configuration between sites as a JSON file (see ImportExport\Bundle for the format).
 *
 * Export: choose what to include and download a file. Import: upload a file, see exactly what would happen to every item
 * (nothing is written yet), choose what to bring in, then import. The uploaded file is read once, kept on the server for an
 * hour for the preview, and the import runs from that server copy, never from anything the browser sends back.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Admin\Pages;

use Nsol\CustomFields\Admin\Admin;
use Nsol\CustomFields\Content\DefinitionRepository;
use Nsol\CustomFields\Content\KindRegistry;
use Nsol\CustomFields\Core\Capabilities;
use Nsol\CustomFields\ImportExport\Bundle;
use Nsol\CustomFields\ImportExport\Importer;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\FieldTree;

defined( 'ABSPATH' ) || exit;

final class ImportExportPage {

	public const ACTION_EXPORT  = 'nsol_cf_export';
	public const ACTION_PREVIEW = 'nsol_cf_import_preview';
	public const ACTION_APPLY   = 'nsol_cf_import_apply';

	/** How long a staged upload is kept. */
	public const STAGE_TTL = HOUR_IN_SECONDS;

	/** Individual fields listed on the export form. */
	private const FIELD_LIST_LIMIT = 400;

	public function init(): void {
		add_action( 'admin_post_' . self::ACTION_EXPORT, array( $this, 'handle_export' ) );
		add_action( 'admin_post_' . self::ACTION_PREVIEW, array( $this, 'handle_preview' ) );
		add_action( 'admin_post_' . self::ACTION_APPLY, array( $this, 'handle_apply' ) );
	}

	/* ---------------------------------------------------------------- logic (also used by tests) */

	/**
	 * Build a selection from the export form.
	 *
	 * @param array<string,mixed> $post Request data.
	 * @return array<string,mixed> Empty when nothing was chosen.
	 */
	public static function selection_from_request( array $post ): array {
		if ( 'choose' !== ( $post['scope'] ?? 'all' ) ) {
			return array_fill_keys( array_diff( Bundle::sections(), array( 'fields' ) ), true );
		}
		$chosen = is_array( $post['sel'] ?? null ) ? $post['sel'] : array();
		$out    = array();
		foreach ( Bundle::sections() as $section ) {
			$list = isset( $chosen[ $section ] ) && is_array( $chosen[ $section ] ) ? array_values( array_filter( array_map( static fn( $v ) => is_scalar( $v ) ? sanitize_text_field( wp_unslash( (string) $v ) ) : '', $chosen[ $section ] ) ) ) : array();
			if ( $list ) {
				$out[ $section ] = $list;
			}
		}
		return $out;
	}

	/**
	 * Read an uploaded file and keep it for the preview.
	 *
	 * @param array<string,mixed> $file An entry of $_FILES.
	 * @return string|\WP_Error Token of the staged upload.
	 */
	public static function stage_upload( array $file ) {
		$error = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_NO_FILE === $error ) {
			return new \WP_Error( 'nsol_import_no_file', __( 'Choose a file to import.', 'nsol-custom-fields' ) );
		}
		if ( UPLOAD_ERR_OK !== $error ) {
			return new \WP_Error( 'nsol_import_upload', __( 'The file could not be uploaded (it may be larger than the server allows).', 'nsol-custom-fields' ) );
		}
		$tmp = (string) ( $file['tmp_name'] ?? '' );
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return new \WP_Error( 'nsol_import_upload', __( 'The file could not be uploaded.', 'nsol-custom-fields' ) );
		}
		$name = sanitize_file_name( (string) ( $file['name'] ?? '' ) );
		if ( 'json' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
			return new \WP_Error( 'nsol_import_type', __( 'Choose a .json file exported by this plugin.', 'nsol-custom-fields' ) );
		}
		if ( filesize( $tmp ) > Bundle::MAX_BYTES ) {
			return new \WP_Error( 'nsol_import_too_big', __( 'The file is larger than 5 MB.', 'nsol-custom-fields' ) );
		}
		$contents = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- an uploaded temporary file.
		return self::stage_json( false === $contents ? '' : $contents, $name );
	}

	/**
	 * Keep a file's contents for the preview.
	 *
	 * @return string|\WP_Error Token.
	 */
	public static function stage_json( string $json, string $name = '' ) {
		$parsed = Bundle::parse( $json );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}
		$token = wp_generate_password( 20, false );
		set_transient( self::stage_key( $token ), array( 'user' => get_current_user_id(), 'bundle' => $parsed['bundle'], 'notes' => $parsed['notes'], 'name' => $name ), self::STAGE_TTL );
		return $token;
	}

	/**
	 * A staged upload of the current user.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function staged( string $token ): ?array {
		if ( ! preg_match( '/^[A-Za-z0-9]{20}$/', $token ) ) {
			return null;
		}
		$data = get_transient( self::stage_key( $token ) );
		return is_array( $data ) && (int) ( $data['user'] ?? 0 ) === get_current_user_id() && is_array( $data['bundle'] ?? null ) ? $data : null;
	}

	/**
	 * Run the import of a staged upload.
	 *
	 * @param array<string,mixed> $post Request data: mode, target_group, items[] ("section|id").
	 * @return array<string,mixed>|\WP_Error results and counts.
	 */
	public static function run_import( string $token, array $post ) {
		$staged = self::staged( $token );
		if ( null === $staged ) {
			return new \WP_Error( 'nsol_import_expired', __( 'The uploaded file is no longer available. Upload it again.', 'nsol-custom-fields' ) );
		}
		$opts   = self::options_from_request( $staged['bundle'], $post, true );
		$result = ( new Importer() )->apply( $staged['bundle'], $opts );
		delete_transient( self::stage_key( $token ) );
		return $result;
	}

	/**
	 * Importer options from request data.
	 *
	 * @param array<string,mixed> $bundle        Staged bundle.
	 * @param array<string,mixed> $post          Request data.
	 * @param bool                $with_selection Include the chosen items (the preview shows everything).
	 * @return array<string,mixed>
	 */
	public static function options_from_request( array $bundle, array $post, bool $with_selection ): array {
		$opts = array(
			'mode'         => in_array( $post['mode'] ?? '', Importer::MODES, true ) ? (string) $post['mode'] : 'skip',
			'target_group' => isset( $post['target_group'] ) && is_string( $post['target_group'] ) ? sanitize_text_field( wp_unslash( $post['target_group'] ) ) : '',
		);
		if ( $with_selection ) {
			$select = array();
			foreach ( Bundle::sections() as $section ) {
				if ( isset( $bundle[ $section ] ) ) {
					$select[ $section ] = array();
				}
			}
			foreach ( is_array( $post['items'] ?? null ) ? $post['items'] : array() as $entry ) {
				$parts = is_string( $entry ) ? explode( '|', wp_unslash( $entry ), 2 ) : array();
				if ( 2 === count( $parts ) && isset( $select[ $parts[0] ] ) ) {
					$select[ $parts[0] ][] = $parts[1];
				}
			}
			$opts['select'] = $select;
		}
		return $opts;
	}

	private static function stage_key( string $token ): string {
		return 'nsol_cf_imp_' . $token;
	}

	private static function flash_key(): string {
		return 'nsol_cf_imp_flash_' . get_current_user_id();
	}

	/* ---------------------------------------------------------------- request handlers */

	private function guard( string $action ): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'nsol-custom-fields' ), 403 );
		}
		check_admin_referer( $action );
	}

	private function back( array $args = array() ): void {
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . Admin::EXPORT_SLUG ) ) );
		exit;
	}

	private function flash( string $type, string $message ): void {
		set_transient( self::flash_key(), array( 'type' => $type, 'message' => $message ), 5 * MINUTE_IN_SECONDS );
	}

	public function handle_export(): void {
		$this->guard( self::ACTION_EXPORT );
		$selection = self::selection_from_request( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification -- checked in guard(); values are sanitised in selection_from_request().
		if ( ! $selection ) {
			$this->flash( 'error', __( 'Choose at least one item to export.', 'nsol-custom-fields' ) );
			$this->back();
		}
		$bundle = Bundle::export( $selection );
		if ( count( $bundle ) < 2 ) {
			$this->flash( 'error', __( 'There is nothing to export for that choice.', 'nsol-custom-fields' ) );
			$this->back();
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="nsol-custom-fields-' . gmdate( 'Y-m-d-His' ) . '.json"' );
		echo Bundle::to_json( $bundle ); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON download, not HTML.
		exit;
	}

	public function handle_preview(): void {
		$this->guard( self::ACTION_PREVIEW );
		$token = self::stage_upload( isset( $_FILES['nsol_import_file'] ) && is_array( $_FILES['nsol_import_file'] ) ? $_FILES['nsol_import_file'] : array() ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- nonce checked in guard(); validated in stage_upload().
		if ( is_wp_error( $token ) ) {
			$this->flash( 'error', $token->get_error_message() );
			$this->back();
		}
		$mode = isset( $_POST['mode'] ) && in_array( $_POST['mode'], Importer::MODES, true ) ? (string) $_POST['mode'] : 'skip'; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- allow-listed.
		$this->back( array( 'stage' => $token, 'mode' => $mode ) );
	}

	public function handle_apply(): void {
		$this->guard( self::ACTION_APPLY );
		$token  = isset( $_POST['stage'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['stage'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked in guard().
		$result = self::run_import( $token, wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- checked in guard(); read through allow-lists in options_from_request().
		if ( is_wp_error( $result ) ) {
			$this->flash( 'error', $result->get_error_message() );
			$this->back();
		}
		$done = wp_generate_password( 20, false );
		set_transient( 'nsol_cf_imp_done_' . $done, array( 'user' => get_current_user_id() ) + $result, self::STAGE_TTL );
		$this->back( array( 'done' => $done ) );
	}

	/* ---------------------------------------------------------------- screen */

	public function render(): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'nsol-custom-fields' ), 403 );
		}
		$flash = get_transient( self::flash_key() );
		if ( $flash ) {
			delete_transient( self::flash_key() );
		}
		// Display only: which step to show. Nothing is changed by these parameters; the staged data belongs to the user.
		$stage = isset( $_GET['stage'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['stage'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$done  = isset( $_GET['done'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$mode  = isset( $_GET['mode'] ) && in_array( $_GET['mode'], Importer::MODES, true ) ? (string) $_GET['mode'] : 'skip'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$target = isset( $_GET['target_group'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['target_group'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap nsol-cf">
			<h1><?php esc_html_e( 'Export / Import', 'nsol-custom-fields' ); ?></h1>
			<p><?php esc_html_e( 'Move field groups, individual fields, post types, taxonomies, options pages and blocks between sites as a JSON file. Saved values are not part of the file. To bring over an Advanced Custom Fields site, use Import / Migration.', 'nsol-custom-fields' ); ?></p>

			<?php if ( is_array( $flash ) ) : ?>
				<div class="notice notice-<?php echo 'error' === $flash['type'] ? 'error' : 'success'; ?>" role="alert"><p><?php echo esc_html( (string) $flash['message'] ); ?></p></div>
			<?php endif; ?>

			<?php
			if ( '' !== $done ) {
				$this->render_results( $done );
			} elseif ( '' !== $stage ) {
				$this->render_preview( $stage, $mode, $target );
			} else {
				$this->render_export();
				$this->render_import_form();
			}
			?>
		</div>
		<?php
	}

	private function render_export(): void {
		$groups = ( new FieldGroupRepository() )->all();
		?>
		<h2><?php esc_html_e( 'Export', 'nsol-custom-fields' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nsol-cf-export">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_EXPORT ); ?>" />
			<?php wp_nonce_field( self::ACTION_EXPORT ); ?>
			<fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'What to export', 'nsol-custom-fields' ); ?></legend>
				<p><label><input type="radio" name="scope" value="all" checked="checked" /> <?php esc_html_e( 'Everything: all field groups, post types, taxonomies, options pages and blocks', 'nsol-custom-fields' ); ?></label></p>
				<p><label><input type="radio" name="scope" value="choose" /> <?php esc_html_e( 'Only what I choose below', 'nsol-custom-fields' ); ?></label></p>
			</fieldset>

			<details>
				<summary><?php esc_html_e( 'Choose what to export', 'nsol-custom-fields' ); ?></summary>
				<?php
				$this->checklist( 'field_groups', __( 'Field groups', 'nsol-custom-fields' ), array_column( array_map( static fn( $g ) => array( 'k' => $g['key'], 'l' => $g['title'] . ( $g['active'] ? '' : ' ' . __( '(inactive)', 'nsol-custom-fields' ) ) ), $groups ), 'l', 'k' ) );
				foreach ( Bundle::DEFINITION_SECTIONS as $section => $slug ) {
					$kind = KindRegistry::get( $slug );
					if ( null === $kind ) {
						continue;
					}
					$options = array();
					foreach ( ( new DefinitionRepository( $kind ) )->all() as $def ) {
						$options[ (string) $def[ $kind->identifier() ] ] = $kind->title_of( $def ) . ' (' . $def[ $kind->identifier() ] . ')';
					}
					$this->checklist( $section, $kind->plural_label(), $options );
				}
				$fields = array();
				foreach ( $groups as $group ) {
					foreach ( FieldTree::flatten( $group['fields'] ) as $field ) {
						if ( count( $fields ) >= self::FIELD_LIST_LIMIT ) {
							break 2;
						}
						$fields[ $field['key'] ] = $group['title'] . ' › ' . ( $field['label'] ?: $field['name'] ) . ' (' . $field['name'] . ')';
					}
				}
				$this->checklist( 'fields', __( 'Individual fields', 'nsol-custom-fields' ), $fields );
				?>
			</details>
			<?php submit_button( __( 'Download export file', 'nsol-custom-fields' ) ); ?>
		</form>
		<?php
	}

	/**
	 * @param array<string,string> $options value => label.
	 */
	private function checklist( string $section, string $heading, array $options ): void {
		?>
		<fieldset class="nsol-cf-checklist">
			<legend><strong><?php echo esc_html( $heading ); ?></strong></legend>
			<?php if ( ! $options ) : ?>
				<p class="nsol-cf-muted"><?php esc_html_e( 'None yet.', 'nsol-custom-fields' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $options as $value => $label ) : ?>
				<label style="display:block"><input type="checkbox" name="sel[<?php echo esc_attr( $section ); ?>][]" value="<?php echo esc_attr( (string) $value ); ?>" /> <?php echo esc_html( $label ); ?></label>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	private function render_import_form(): void {
		?>
		<h2><?php esc_html_e( 'Import', 'nsol-custom-fields' ); ?></h2>
		<p><?php esc_html_e( 'You will see what would happen to every item before anything is changed. Export first if you want a copy of what is here now.', 'nsol-custom-fields' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="nsol-cf-import">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_PREVIEW ); ?>" />
			<?php wp_nonce_field( self::ACTION_PREVIEW ); ?>
			<p>
				<label for="nsol-import-file"><?php esc_html_e( 'Export file (.json, up to 5 MB)', 'nsol-custom-fields' ); ?></label><br />
				<input type="file" id="nsol-import-file" name="nsol_import_file" accept=".json,application/json" required="required" />
			</p>
			<?php $this->mode_radios( 'skip' ); ?>
			<?php submit_button( __( 'Upload and preview', 'nsol-custom-fields' ), 'primary', 'submit', false ); ?>
		</form>
		<?php
	}

	private function mode_radios( string $current ): void {
		$labels = array(
			'skip'      => array( __( 'Skip anything that already exists', 'nsol-custom-fields' ), __( 'Existing items stay exactly as they are.', 'nsol-custom-fields' ) ),
			'update'    => array( __( 'Update what already exists', 'nsol-custom-fields' ), __( 'The file replaces the definition. Fields that only exist here are kept.', 'nsol-custom-fields' ) ),
			'duplicate' => array( __( 'Import a copy of what already exists', 'nsol-custom-fields' ), __( 'Added as a new inactive item with new keys.', 'nsol-custom-fields' ) ),
		);
		echo '<fieldset><legend><strong>' . esc_html__( 'If an item already exists here', 'nsol-custom-fields' ) . '</strong></legend>';
		foreach ( $labels as $mode => $text ) {
			printf(
				'<p><label><input type="radio" name="mode" value="%1$s"%2$s /> %3$s</label><br /><span class="description">%4$s</span></p>',
				esc_attr( $mode ),
				checked( $current, $mode, false ),
				esc_html( $text[0] ),
				esc_html( $text[1] )
			);
		}
		echo '</fieldset>';
	}

	private function render_preview( string $token, string $mode, string $target ): void {
		$staged = self::staged( $token );
		if ( null === $staged ) {
			echo '<div class="notice notice-error" role="alert"><p>' . esc_html__( 'The uploaded file is no longer available. Upload it again.', 'nsol-custom-fields' ) . '</p></div>';
			$this->render_import_form();
			return;
		}
		$bundle = $staged['bundle'];
		$plan   = ( new Importer() )->plan( $bundle, array( 'mode' => $mode, 'target_group' => $target ) );
		$labels = array(
			'field_groups'  => __( 'Field group', 'nsol-custom-fields' ),
			'fields'        => __( 'Field', 'nsol-custom-fields' ),
			'post_types'    => __( 'Post type', 'nsol-custom-fields' ),
			'taxonomies'    => __( 'Taxonomy', 'nsol-custom-fields' ),
			'options_pages' => __( 'Options page', 'nsol-custom-fields' ),
			'blocks'        => __( 'Block', 'nsol-custom-fields' ),
		);
		$actions = array(
			'create'    => __( 'Will create', 'nsol-custom-fields' ),
			'update'    => __( 'Will update', 'nsol-custom-fields' ),
			'duplicate' => __( 'Will add a copy', 'nsol-custom-fields' ),
			'skip'      => __( 'Will skip', 'nsol-custom-fields' ),
			'fail'      => __( 'Cannot import', 'nsol-custom-fields' ),
		);
		$groups = ( new FieldGroupRepository() )->all();
		?>
		<h2><?php esc_html_e( 'Preview', 'nsol-custom-fields' ); ?></h2>
		<p><?php echo esc_html( sprintf( /* translators: %s: file name */ __( 'File: %s. Nothing has been changed yet.', 'nsol-custom-fields' ), '' !== $staged['name'] ? $staged['name'] : __( '(pasted)', 'nsol-custom-fields' ) ) ); ?></p>
		<?php foreach ( $staged['notes'] as $note ) : ?>
			<p class="description"><?php echo esc_html( (string) $note ); ?></p>
		<?php endforeach; ?>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( Admin::EXPORT_SLUG ); ?>" />
			<input type="hidden" name="stage" value="<?php echo esc_attr( $token ); ?>" />
			<?php $this->mode_radios( $mode ); ?>
			<?php if ( isset( $bundle['fields'] ) ) : ?>
				<p>
					<label for="nsol-import-target"><?php esc_html_e( 'Add the individual fields to this group', 'nsol-custom-fields' ); ?></label><br />
					<select id="nsol-import-target" name="target_group">
						<option value=""><?php esc_html_e( 'The group named in the file', 'nsol-custom-fields' ); ?></option>
						<?php foreach ( $groups as $group ) : ?>
							<option value="<?php echo esc_attr( $group['key'] ); ?>"<?php selected( $target, $group['key'] ); ?>><?php echo esc_html( $group['title'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			<?php endif; ?>
			<?php submit_button( __( 'Update preview', 'nsol-custom-fields' ), 'secondary', '', false ); ?>
		</form>

		<p><strong><?php echo esc_html( sprintf( /* translators: 1..5: counts */ __( '%1$d to create, %2$d to update, %3$d to copy, %4$d to skip, %5$d that cannot be imported.', 'nsol-custom-fields' ), $plan['counts']['create'], $plan['counts']['update'], $plan['counts']['duplicate'], $plan['counts']['skip'], $plan['counts']['fail'] ) ); ?></strong></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_APPLY ); ?>" />
			<input type="hidden" name="stage" value="<?php echo esc_attr( $token ); ?>" />
			<input type="hidden" name="mode" value="<?php echo esc_attr( $mode ); ?>" />
			<input type="hidden" name="target_group" value="<?php echo esc_attr( $target ); ?>" />
			<?php wp_nonce_field( self::ACTION_APPLY ); ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Import this item', 'nsol-custom-fields' ); ?></span></th>
						<th scope="col"><?php esc_html_e( 'Item', 'nsol-custom-fields' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Kind', 'nsol-custom-fields' ); ?></th>
						<th scope="col"><?php esc_html_e( 'What happens', 'nsol-custom-fields' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $plan['items'] as $i => $item ) : ?>
						<?php $actionable = ! in_array( $item['action'], array( 'skip', 'fail' ), true ); ?>
						<tr>
							<td>
								<input type="checkbox" id="nsol-import-item-<?php echo (int) $i; ?>" name="items[]" value="<?php echo esc_attr( $item['section'] . '|' . $item['id'] ); ?>"<?php echo $actionable ? ' checked="checked"' : ' disabled="disabled"'; ?> />
								<label for="nsol-import-item-<?php echo (int) $i; ?>" class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %s: item title */ __( 'Import %s', 'nsol-custom-fields' ), $item['title'] ) ); ?></label>
							</td>
							<td><?php echo esc_html( $item['title'] ); ?> <code><?php echo esc_html( $item['id'] ); ?></code></td>
							<td><?php echo esc_html( $labels[ $item['section'] ] ?? $item['section'] ); ?></td>
							<td>
								<strong><?php echo esc_html( $actions[ $item['action'] ] ); ?></strong>
								<?php if ( '' !== $item['reason'] ) : ?>
									<br /><span class="description"><?php echo esc_html( $item['reason'] ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					<?php if ( ! $plan['items'] ) : ?>
						<tr><td colspan="4"><?php esc_html_e( 'The file has nothing to import.', 'nsol-custom-fields' ); ?></td></tr>
					<?php endif; ?>
				</tbody>
			</table>
			<?php if ( 'update' === $mode ) : ?>
				<p class="description"><?php esc_html_e( 'Updating replaces definitions and cannot be undone from here. Export first if you want a copy of what is here now.', 'nsol-custom-fields' ); ?></p>
			<?php endif; ?>
			<p>
				<?php submit_button( __( 'Import selected items', 'nsol-custom-fields' ), 'primary', 'submit', false, $plan['items'] ? array() : array( 'disabled' => 'disabled' ) ); ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::EXPORT_SLUG ) ); ?>"><?php esc_html_e( 'Cancel', 'nsol-custom-fields' ); ?></a>
			</p>
		</form>
		<?php
	}

	private function render_results( string $token ): void {
		$data = preg_match( '/^[A-Za-z0-9]{20}$/', $token ) ? get_transient( 'nsol_cf_imp_done_' . $token ) : false;
		if ( ! is_array( $data ) || (int) ( $data['user'] ?? 0 ) !== get_current_user_id() ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'These results are no longer available.', 'nsol-custom-fields' ) . '</p></div>';
			return;
		}
		$labels = array(
			'created'    => __( 'Created', 'nsol-custom-fields' ),
			'updated'    => __( 'Updated', 'nsol-custom-fields' ),
			'duplicated' => __( 'Copy added', 'nsol-custom-fields' ),
			'skipped'    => __( 'Skipped', 'nsol-custom-fields' ),
			'failed'     => __( 'Failed', 'nsol-custom-fields' ),
		);
		$c = $data['counts'];
		?>
		<h2><?php esc_html_e( 'Import finished', 'nsol-custom-fields' ); ?></h2>
		<p role="status"><strong><?php echo esc_html( sprintf( /* translators: 1..5: counts */ __( '%1$d created, %2$d updated, %3$d copied, %4$d skipped, %5$d failed.', 'nsol-custom-fields' ), $c['created'], $c['updated'], $c['duplicated'], $c['skipped'], $c['failed'] ) ); ?></strong></p>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Item', 'nsol-custom-fields' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Result', 'nsol-custom-fields' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $data['results'] as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row['title'] ); ?> <code><?php echo esc_html( $row['id'] ); ?></code></td>
						<td>
							<strong><?php echo esc_html( $labels[ $row['outcome'] ] ?? $row['outcome'] ); ?></strong>
							<?php if ( '' !== $row['message'] ) : ?>
								<br /><span class="description"><?php echo esc_html( $row['message'] ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::FIELD_GROUPS_SLUG ) ); ?>"><?php esc_html_e( 'View field groups', 'nsol-custom-fields' ); ?></a>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::EXPORT_SLUG ) ); ?>"><?php esc_html_e( 'Back to Export / Import', 'nsol-custom-fields' ); ?></a>
		</p>
		<?php
	}
}
