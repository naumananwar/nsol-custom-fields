<?php
/**
 * Field groups on the user profile, edit user and add user screens.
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

final class UserScreen {

	public const NONCE_ACTION = 'nsol_cf_save_user';
	public const NONCE_FIELD  = 'nsol_cf_user_nonce';

	public function init(): void {
		add_action( 'show_user_profile', array( $this, 'render_edit' ) );
		add_action( 'edit_user_profile', array( $this, 'render_edit' ) );
		add_action( 'user_new_form', array( $this, 'render_add' ) );
		add_action( 'personal_options_update', array( $this, 'save_edit' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save_edit' ) );
		add_action( 'user_register', array( $this, 'save_new' ) );
		add_action( 'admin_notices', static fn() => ErrorBag::notice( 'user' ) );
	}

	public function render_edit( \WP_User $user ): void {
		$this->render( Registry::groups_for_context( ContextBuilder::for_user( $user, 'edit' ) ), new ObjectRef( ObjectRef::USER, (int) $user->ID ) );
	}

	/**
	 * @param string $form_type "add-new-user" on the add user screen.
	 */
	public function render_add( $form_type = '' ): void {
		if ( 'add-new-user' !== $form_type ) {
			return; // Multisite also offers "add-existing-user".
		}
		$this->render( Registry::groups_for_context( ContextBuilder::for_user( null, 'add' ) ), new ObjectRef( ObjectRef::USER, 0 ) );
	}

	/**
	 * @param array<int,array<string,mixed>> $groups Groups for the screen.
	 */
	private function render( array $groups, ObjectRef $ref ): void {
		if ( ! $groups ) {
			return;
		}
		FieldAssets::enqueue_for_groups( $groups );
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, false );
		echo '<div class="nsol-cf-screen nsol-cf-screen--user">';
		ScreenSupport::render_groups( $groups, $ref, ErrorBag::take( 'user' ) );
		echo '</div>';
	}

	public function save_edit( int $user_id ): void {
		if ( ! ScreenSupport::nonce_ok( self::NONCE_FIELD, self::NONCE_ACTION ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		$this->save( $user_id, 'edit' );
	}

	public function save_new( int $user_id ): void {
		if ( ! ScreenSupport::nonce_ok( self::NONCE_FIELD, self::NONCE_ACTION ) || ! current_user_can( 'create_users' ) ) {
			return;
		}
		$this->save( $user_id, 'add' );
	}

	private function save( int $user_id, string $form ): void {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		$result = ObjectSaver::save( new ObjectRef( ObjectRef::USER, $user_id ), Registry::groups_for_context( ContextBuilder::for_user( $user, $form ) ), ScreenSupport::posted_input() );
		ErrorBag::remember( 'user', $result['errors'] );
	}
}
