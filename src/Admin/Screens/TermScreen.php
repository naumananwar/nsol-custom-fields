<?php
/**
 * Field groups on taxonomy term add and edit screens.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Admin\Screens;

use Nsol\CustomFields\Admin\ErrorBag;
use Nsol\CustomFields\Admin\FieldAssets;
use Nsol\CustomFields\Admin\ScreenSupport;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Storage\ObjectRef;
use Nsol\CustomFields\Storage\ObjectSaver;
use Nsol\CustomFields\Storage\Registry;

defined( 'ABSPATH' ) || exit;

final class TermScreen {

	public const NONCE_ACTION = 'nsol_cf_save_term';
	public const NONCE_FIELD  = 'nsol_cf_term_nonce';

	public function init(): void {
		add_action( 'admin_init', array( $this, 'hook_taxonomies' ) );
		add_action( 'admin_notices', static fn() => ErrorBag::notice( 'term' ) );
	}

	/** Taxonomies are all registered by admin_init, so hook the dynamic term actions for each one. */
	public function hook_taxonomies(): void {
		foreach ( array_keys( get_taxonomies( array( 'show_ui' => true ) ) ) as $taxonomy ) {
			add_action( "{$taxonomy}_add_form_fields", fn( $tax ) => $this->render_add( (string) $tax ) );
			add_action( "{$taxonomy}_edit_form_fields", fn( $term, $tax ) => $this->render_edit( $term, (string) $tax ), 10, 2 );
			add_action( "created_{$taxonomy}", fn( $term_id ) => $this->save( (int) $term_id, $taxonomy ) );
			add_action( "edited_{$taxonomy}", fn( $term_id ) => $this->save( (int) $term_id, $taxonomy ) );
		}
	}

	private function render_add( string $taxonomy ): void {
		$groups = Registry::groups_for_context( ContextBuilder::for_term( $taxonomy ) );
		if ( ! $groups ) {
			return;
		}
		FieldAssets::enqueue_for_groups( $groups );
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, false );
		echo '<div class="form-field nsol-cf-screen nsol-cf-screen--term">';
		ScreenSupport::render_groups( $groups, new ObjectRef( ObjectRef::TERM, 0 ), ErrorBag::take( 'term' ) );
		echo '</div>';
	}

	/**
	 * @param \WP_Term $term     Term being edited.
	 * @param string   $taxonomy Taxonomy slug.
	 */
	private function render_edit( $term, string $taxonomy ): void {
		if ( ! $term instanceof \WP_Term ) {
			return;
		}
		$groups = Registry::groups_for_context( ContextBuilder::for_term( $taxonomy, (int) $term->term_id ) );
		if ( ! $groups ) {
			return;
		}
		FieldAssets::enqueue_for_groups( $groups );
		echo '<tr class="form-field nsol-cf-term-row"><td colspan="2">';
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, false );
		echo '<div class="nsol-cf-screen nsol-cf-screen--term">';
		ScreenSupport::render_groups( $groups, new ObjectRef( ObjectRef::TERM, (int) $term->term_id ), ErrorBag::take( 'term' ) );
		echo '</div></td></tr>';
	}

	private function save( int $term_id, string $taxonomy ): void {
		if ( ! ScreenSupport::nonce_ok( self::NONCE_FIELD, self::NONCE_ACTION ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$result = ObjectSaver::save( new ObjectRef( ObjectRef::TERM, $term_id ), Registry::groups_for_context( ContextBuilder::for_term( $taxonomy, $term_id ) ), ScreenSupport::posted_input() );
		ErrorBag::remember( 'term', $result['errors'] );
	}
}
