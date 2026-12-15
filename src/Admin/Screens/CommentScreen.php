<?php
/**
 * Field groups on the edit comment screen.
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

final class CommentScreen {

	public const NONCE_ACTION = 'nsol_cf_save_comment';
	public const NONCE_FIELD  = 'nsol_cf_comment_nonce';

	public function init(): void {
		add_action( 'add_meta_boxes_comment', array( $this, 'add_meta_boxes' ) );
		add_action( 'edit_comment', array( $this, 'save' ) );
		add_action( 'admin_notices', static fn() => ErrorBag::notice( 'comment' ) );
	}

	/**
	 * @param \WP_Comment $comment Comment being edited.
	 */
	public function add_meta_boxes( $comment ): void {
		if ( ! $comment instanceof \WP_Comment ) {
			return;
		}
		$groups = Registry::groups_for_context( ContextBuilder::for_comment( $comment ) );
		if ( ! $groups ) {
			return;
		}
		FieldAssets::enqueue_for_groups( $groups );
		foreach ( $groups as $group ) {
			add_meta_box( 'nsol-cf-comment-' . $group['key'], $group['title'], array( $this, 'render' ), 'comment', 'normal', 'default', array( 'group' => $group ) );
		}
	}

	/**
	 * @param \WP_Comment                    $comment Comment.
	 * @param array{args:array{group:array}} $box     Metabox args.
	 */
	public function render( $comment, array $box ): void {
		static $nonce_printed = false;
		if ( ! $nonce_printed ) {
			$nonce_printed = true;
			wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, false );
		}
		ScreenSupport::render_groups( array( $box['args']['group'] ), new ObjectRef( ObjectRef::COMMENT, (int) $comment->comment_ID ), ErrorBag::take( 'comment' ), ScreenSupport::INPUT, false );
	}

	public function save( int $comment_id ): void {
		if ( ! ScreenSupport::nonce_ok( self::NONCE_FIELD, self::NONCE_ACTION ) || ! current_user_can( 'edit_comment', $comment_id ) ) {
			return;
		}
		$comment = get_comment( $comment_id );
		if ( ! $comment ) {
			return;
		}
		$result = ObjectSaver::save( new ObjectRef( ObjectRef::COMMENT, $comment_id ), Registry::groups_for_context( ContextBuilder::for_comment( $comment ) ), ScreenSupport::posted_input() );
		ErrorBag::remember( 'comment', $result['errors'] );
	}
}
