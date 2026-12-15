<?php
/**
 * Renders field groups on post edit screens and saves their values.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Admin;

use Nsol\CustomFields\Core\Logger;
use Nsol\CustomFields\Fields\ConditionalLogic;
use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Fields\FieldValidator;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Storage\FieldTree;
use Nsol\CustomFields\Storage\FieldValueIO;
use Nsol\CustomFields\Storage\ObjectSaver;
use Nsol\CustomFields\Storage\MetaKeyResolver;
use Nsol\CustomFields\Storage\ObjectRef;
use Nsol\CustomFields\Storage\PostTypes;
use Nsol\CustomFields\Storage\Registry;
use Nsol\CustomFields\Storage\ValueStore;

defined( 'ABSPATH' ) || exit;

final class PostMetabox {

	public const NONCE_ACTION = 'nsol_cf_save_post';
	public const NONCE_FIELD  = 'nsol_cf_nonce';
	public const INPUT        = 'nsol_cf';

	/** @var array<string,string>|null Field errors from the previous save, read once per request. */
	private ?array $errors = null;

	private bool $nonce_printed = false;

	public function init(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ), 10, 2 );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'notices' ) );
	}

	/**
	 * @param string   $post_type Current post type.
	 * @param \WP_Post $post      Current post.
	 */
	public function add_meta_boxes( string $post_type, $post ): void {
		if ( ! $post instanceof \WP_Post || in_array( $post_type, PostTypes::internal(), true ) ) {
			return;
		}
		$groups = Registry::groups_for_context( ContextBuilder::for_post( $post ) );
		if ( ! $groups ) {
			return;
		}

		wp_enqueue_style( 'nsol-cf-admin', NSOL_CF_URL . 'assets/css/admin.css', array(), NSOL_CF_VERSION );
		$needs = array();
		$types = FieldTypeRegistry::instance();
		foreach ( $groups as $group ) {
			foreach ( FieldTree::flatten( $group['fields'] ) as $field ) {
				$type = $types->get( $field['type'] );
				if ( null !== $type ) {
					$needs = array_merge( $needs, $type->assets() );
				}
			}
		}
		FieldAssets::enqueue( array_values( array_unique( $needs ) ) );

		/**
		 * Groups shown as boxes below the editor. Integrations can take a group out of the list when they show it
		 * somewhere else on the screen (the fields are still saved with the post).
		 *
		 * @param array<int,array<string,mixed>> $groups Groups that apply.
		 * @param \WP_Post                       $post   Post being edited.
		 */
		foreach ( (array) apply_filters( 'nsol/metabox_groups', $groups, $post ) as $group ) {
			$id = 'nsol-cf-group-' . $group['key'];
			add_meta_box( $id, $group['title'], array( $this, 'render_group' ), $post_type, 'side' === $group['position'] ? 'side' : 'normal', 'default', array( 'group' => $group ) );
			if ( 'seamless' === $group['style'] ) {
				add_filter( "postbox_classes_{$post_type}_{$id}", static fn( array $classes ) => array_merge( $classes, array( 'nsol-cf-seamless' ) ) );
			}
		}
	}

	/**
	 * Metabox callback.
	 *
	 * @param \WP_Post                       $post Post.
	 * @param array{args:array{group:array}} $box  Metabox args.
	 */
	public function render_group( $post, array $box ): void {
		$group  = $box['args']['group'];
		$errors = $this->errors();
		$types  = FieldTypeRegistry::instance();
		$ref    = new ObjectRef( ObjectRef::POST, (int) $post->ID );

		if ( ! $this->nonce_printed ) {
			$this->nonce_printed = true;
			wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, false );
		}
		if ( '' !== $group['description'] ) {
			echo '<p class="description">' . esc_html( $group['description'] ) . '</p>';
		}
		printf( '<div class="nsol-cf-fields nsol-cf-labels-%s">', esc_attr( $group['label_placement'] ) );

		// Current values of every storing field (containers are read as a whole tree).
		$values = array();
		foreach ( $group['fields'] as $field ) {
			$type = $types->get( $field['type'] );
			if ( null !== $type && $type->stores_value() ) {
				$stored                  = FieldValueIO::read( $ref, $field );
				$values[ $field['key'] ] = null === $stored ? $type->default_value( $field ) : $stored;
			}
		}

		FieldRenderer::render_fields(
			$group['fields'],
			$values,
			array(
				'name'                  => self::INPUT,
				'label_placement'       => $group['label_placement'],
				'instruction_placement' => $group['instruction_placement'],
				'errors'                => $errors,
			)
		);
		echo '</div>';
	}

	/**
	 * save_post handler.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 */
	public function save( int $post_id, $post ): void {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof \WP_Post || in_array( $post->post_type, PostTypes::internal(), true ) ) {
			return;
		}
		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- every value is sanitised by its field type below.
		$input = isset( $_POST[ self::INPUT ] ) && is_array( $_POST[ self::INPUT ] ) ? wp_unslash( $_POST[ self::INPUT ] ) : array();

		$self = $this;
		self::store( $post, $input, static function ( array $errors ) use ( $self, $post_id ): void {
			$self->remember_errors( $post_id, $errors );
		} );
	}

	/**
	 * Validate and store input for the groups that apply to a post. Reusable by other entry points (REST, tests).
	 *
	 * @param \WP_Post            $post     Post.
	 * @param array<string,mixed> $input    Input keyed by field key.
	 * @param callable|null       $on_error Receives field-key => message when some fields were rejected.
	 * @return array{saved:string[],errors:array<string,string>}
	 */
	public static function store( \WP_Post $post, array $input, ?callable $on_error = null ): array {
		$ref    = new ObjectRef( ObjectRef::POST, (int) $post->ID );
		$result = ObjectSaver::save( $ref, Registry::groups_for_context( ContextBuilder::for_post( $post ) ), $input );
		if ( $result['errors'] && null !== $on_error ) {
			$on_error( $result['errors'] );
		}
		return $result;
	}

	/**
	 * @param array<string,string> $errors Field key => message.
	 */
	public function remember_errors( int $post_id, array $errors ): void {
		set_transient( $this->error_key( $post_id ), $errors, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Notice listing fields that were not saved.
	 */
	public function notices(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base ) {
			return;
		}
		$errors = $this->errors();
		if ( ! $errors ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Some custom fields were not saved:', 'nsol-custom-fields' ) . '</p><ul>';
		foreach ( $errors as $message ) {
			foreach ( explode( "\n", $message ) as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
		}
		echo '</ul></div>';
	}

	/**
	 * @return array<string,string>
	 */
	private function errors(): array {
		if ( null === $this->errors ) {
			$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display.
			$stored  = $post_id ? get_transient( $this->error_key( $post_id ) ) : false;
			if ( $post_id && false !== $stored ) {
				delete_transient( $this->error_key( $post_id ) );
			}
			$this->errors = is_array( $stored ) ? $stored : array();
		}
		return $this->errors;
	}

	private function error_key( int $post_id ): string {
		return 'nsol_cf_errors_' . get_current_user_id() . '_' . $post_id;
	}
}
