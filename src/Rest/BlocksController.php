<?php
/**
 * REST endpoints behind the block editor integration: field form, value saving and server-side preview.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Rest;

use Nsol\CustomFields\Admin\ScreenSupport;
use Nsol\CustomFields\Blocks\BlockContext;
use Nsol\CustomFields\Blocks\BlockRegistry;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Storage\MemoryBag;
use Nsol\CustomFields\Storage\ObjectSaver;
use Nsol\CustomFields\Storage\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * The server stays the source of truth: the browser posts the raw form, the server sanitises and validates it with
 * the same pipeline as every other screen and returns the clean data to store in the block's attributes.
 */
final class BlocksController {

	/** Largest form or data payload accepted (bytes). */
	private const MAX_BYTES = 1048576;

	public function register_routes(): void {
		$common = array(
			'name'    => array( 'required' => true, 'type' => 'string', 'pattern' => '^[a-z][a-z0-9-]*/[a-z][a-z0-9-]*$' ),
			'post_id' => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 ),
		);
		foreach ( array(
			'form'   => array( array( $this, 'form' ), $common + array( 'data' => array( 'type' => array( 'object', 'array', 'null' ), 'default' => array() ) ) ),
			'values' => array( array( $this, 'values' ), $common + array( 'form' => array( 'required' => true, 'type' => 'string' ), 'data' => array( 'type' => array( 'object', 'array', 'null' ), 'default' => array() ) ) ),
			'render' => array( array( $this, 'render' ), $common + array( 'attributes' => array( 'type' => array( 'object', 'array', 'null' ), 'default' => array() ) ) ),
		) as $route => $config ) {
			register_rest_route(
				BuilderController::NAMESPACE,
				'/blocks/' . $route,
				array(
					'methods'             => 'POST',
					'callback'            => $config[0],
					'permission_callback' => array( $this, 'permission' ),
					'args'                => $config[1],
				)
			);
		}
	}

	public function permission( \WP_REST_Request $request ): bool {
		$post_id = (int) $request->get_param( 'post_id' );
		if ( $post_id > 0 ) {
			return current_user_can( 'edit_post', $post_id );
		}
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Resolve the block definition, the post and the field groups for a request.
	 *
	 * @return array{def:array,post:?\WP_Post,groups:array}|\WP_Error
	 */
	private function subject( \WP_REST_Request $request ) {
		$def = BlockRegistry::by_full_name( (string) $request['name'] );
		if ( null === $def ) {
			return new \WP_Error( 'nsol_unknown_block', __( 'Unknown block.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
		}
		$post   = (int) $request['post_id'] > 0 ? get_post( (int) $request['post_id'] ) : null;
		$groups = Registry::groups_for_context( ContextBuilder::for_block( (string) $request['name'], $post instanceof \WP_Post ? $post : null ) );
		return array( 'def' => $def, 'post' => $post instanceof \WP_Post ? $post : null, 'groups' => $groups );
	}

	/**
	 * @param mixed $data Value from the request.
	 * @return array<string,mixed>
	 */
	private function clean_data( $data ): array {
		return is_array( $data ) ? $data : array();
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function form( \WP_REST_Request $request ) {
		$subject = $this->subject( $request );
		if ( is_wp_error( $subject ) ) {
			return $subject;
		}
		$data = $this->clean_data( $request['data'] );
		$ref  = MemoryBag::create( $data );
		try {
			ob_start();
			ScreenSupport::render_groups( $subject['groups'], $ref, array(), ScreenSupport::INPUT, false, true );
			$html = (string) ob_get_clean();
		} finally {
			MemoryBag::release( $ref );
		}
		return new \WP_REST_Response(
			array(
				'html'   => $html,
				'groups' => count( $subject['groups'] ),
			)
		);
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function values( \WP_REST_Request $request ) {
		$subject = $this->subject( $request );
		if ( is_wp_error( $subject ) ) {
			return $subject;
		}
		$form = (string) $request['form'];
		if ( strlen( $form ) > self::MAX_BYTES ) {
			return new \WP_Error( 'nsol_too_large', __( 'The submitted fields are too large.', 'nsol-custom-fields' ), array( 'status' => 413 ) );
		}
		parse_str( $form, $parsed );
		$input = isset( $parsed[ ScreenSupport::INPUT ] ) && is_array( $parsed[ ScreenSupport::INPUT ] ) ? $parsed[ ScreenSupport::INPUT ] : array();

		$ref = MemoryBag::create( $this->clean_data( $request['data'] ) );
		try {
			$result = ObjectSaver::save( $ref, $subject['groups'], $input );
			$data   = MemoryBag::all( $ref );
		} finally {
			MemoryBag::release( $ref );
		}
		if ( strlen( (string) wp_json_encode( $data ) ) > self::MAX_BYTES ) {
			return new \WP_Error( 'nsol_too_large', __( 'The block data is too large.', 'nsol-custom-fields' ), array( 'status' => 413 ) );
		}
		return new \WP_REST_Response(
			array(
				'data'   => (object) $data,
				'errors' => (object) $result['errors'],
			)
		);
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function render( \WP_REST_Request $request ) {
		$subject = $this->subject( $request );
		if ( is_wp_error( $subject ) ) {
			return $subject;
		}
		$attributes = $this->clean_data( $request['attributes'] );

		// The block is rendered like any other, with the post being edited as the current post.
		$previous = $GLOBALS['post'] ?? null;
		if ( $subject['post'] ) {
			$GLOBALS['post'] = $subject['post']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- restored below.
		}
		BlockContext::set_preview( true );
		try {
			$html = render_block(
				array(
					'blockName'    => (string) $request['name'],
					'attrs'        => $attributes,
					'innerBlocks'  => array(),
					'innerHTML'    => '',
					'innerContent' => array(),
				)
			);
		} finally {
			BlockContext::set_preview( false );
			$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		}
		return new \WP_REST_Response( array( 'html' => $html ) );
	}
}
