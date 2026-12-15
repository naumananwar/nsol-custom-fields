<?php
/**
 * REST API for field values: read and update the values of a post, user, term, comment or options page.
 *
 *   GET        /nsol/v1/values/{post|user|term|comment}/{id}[?fields=a,b&format=0]
 *   POST|PUT   /nsol/v1/values/{post|user|term|comment}/{id}     body: { "fields": { "name": value, ... } }
 *   GET        /nsol/v1/values/option?page={options page slug}
 *   POST|PUT   /nsol/v1/values/option?page={slug}                body: { "fields": { ... } }
 *
 * Only fields of field groups that apply to the object are exposed, password fields never are, and an update runs
 * through the same sanitise + validate pipeline as the edit screens (all or nothing: one invalid value saves none).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Rest;

use Nsol\CustomFields\Content\OptionsPages;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Storage\ObjectRef;

defined( 'ABSPATH' ) || exit;

final class ValuesController {

	public function register_routes(): void {
		$common = array(
			'fields' => array( 'type' => 'string' ),
			'format' => array( 'type' => 'boolean', 'default' => true ),
		);
		$write = array( 'fields' => array( 'type' => array( 'object', 'array' ), 'required' => true ) );

		register_rest_route(
			BuilderController::NAMESPACE,
			'/values/(?P<type>post|user|term|comment)/(?P<id>[1-9][0-9]*)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'read' ),
					'permission_callback' => fn( $r ) => $this->allowed( $r, 'read' ),
					'args'                => $common + array( 'id' => array( 'type' => 'integer' ) ),
				),
				array(
					'methods'             => 'POST,PUT,PATCH',
					'callback'            => array( $this, 'write' ),
					'permission_callback' => fn( $r ) => $this->allowed( $r, 'write' ),
					'args'                => $write + array( 'id' => array( 'type' => 'integer' ) ),
				),
			)
		);
		register_rest_route(
			BuilderController::NAMESPACE,
			'/values/option',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'read' ),
					'permission_callback' => fn( $r ) => $this->allowed( $r, 'read', 'option' ),
					'args'                => $common + array( 'page' => array( 'type' => 'string', 'required' => true, 'pattern' => '^[a-z0-9_-]{1,64}$' ) ),
				),
				array(
					'methods'             => 'POST,PUT,PATCH',
					'callback'            => array( $this, 'write' ),
					'permission_callback' => fn( $r ) => $this->allowed( $r, 'write', 'option' ),
					'args'                => $write + array( 'page' => array( 'type' => 'string', 'required' => true, 'pattern' => '^[a-z0-9_-]{1,64}$' ) ),
				),
			)
		);
	}

	/* ---------------------------------------------------------------------------------------- access */

	/**
	 * @param string|null $force_type "option" for the options route.
	 * @return true|\WP_Error|false
	 */
	private function allowed( \WP_REST_Request $request, string $operation, ?string $force_type = null ) {
		$subject = $this->subject( $request, $force_type );
		if ( is_wp_error( $subject ) ) {
			return $subject;
		}
		$ok = 'read' === $operation ? $this->can_read( $subject ) : $this->can_write( $subject );
		/**
		 * Filter whether the current user may read or write the values of an object over REST.
		 *
		 * @param bool                $ok        Decision so far.
		 * @param string              $operation "read" or "write".
		 * @param array<string,mixed> $subject   type, id, slug (options page), object.
		 */
		$ok = (bool) apply_filters( 'nsol/rest_can', $ok, $operation, array( 'type' => $subject['type'], 'id' => $subject['id'], 'slug' => $subject['slug'] ) );
		if ( $ok ) {
			return true;
		}
		return new \WP_Error(
			'rest_forbidden',
			'read' === $operation ? __( 'Sorry, you are not allowed to read these values.', 'nsol-custom-fields' ) : __( 'Sorry, you are not allowed to change these values.', 'nsol-custom-fields' ),
			array( 'status' => is_user_logged_in() ? 403 : 401 )
		);
	}

	/**
	 * @return array{type:string,id:int,slug:string,ref:ObjectRef,context:array,object:mixed,def:?array}|\WP_Error
	 */
	private function subject( \WP_REST_Request $request, ?string $force_type = null ) {
		$type = $force_type ?? (string) $request['type'];
		$id   = (int) $request['id'];
		$none = new \WP_Error( 'nsol_not_found', __( 'The object does not exist.', 'nsol-custom-fields' ), array( 'status' => 404 ) );

		switch ( $type ) {
			case 'post':
				$post = get_post( $id );
				return $post ? array( 'type' => $type, 'id' => $id, 'slug' => '', 'ref' => new ObjectRef( ObjectRef::POST, $id ), 'context' => ContextBuilder::for_post( $post ), 'object' => $post, 'def' => null ) : $none;
			case 'user':
				$user = get_userdata( $id );
				return $user ? array( 'type' => $type, 'id' => $id, 'slug' => '', 'ref' => new ObjectRef( ObjectRef::USER, $id ), 'context' => ContextBuilder::for_user( $user, 'edit' ), 'object' => $user, 'def' => null ) : $none;
			case 'term':
				$term = get_term( $id );
				return ( $term instanceof \WP_Term ) ? array( 'type' => $type, 'id' => $id, 'slug' => '', 'ref' => new ObjectRef( ObjectRef::TERM, $id ), 'context' => ContextBuilder::for_term( $term->taxonomy, $id ), 'object' => $term, 'def' => null ) : $none;
			case 'comment':
				$comment = get_comment( $id );
				return $comment ? array( 'type' => $type, 'id' => $id, 'slug' => '', 'ref' => new ObjectRef( ObjectRef::COMMENT, $id ), 'context' => ContextBuilder::for_comment( $comment ), 'object' => $comment, 'def' => null ) : $none;
			case 'option':
				$slug = (string) $request['page'];
				$def  = OptionsPages::definitions()[ $slug ] ?? null;
				return $def ? array( 'type' => $type, 'id' => 0, 'slug' => $slug, 'ref' => new ObjectRef( ObjectRef::OPTION ), 'context' => ContextBuilder::for_options_page( $slug ), 'object' => null, 'def' => $def ) : new \WP_Error( 'nsol_not_found', __( 'The options page does not exist.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
		}
		return $none;
	}

	/** @param array<string,mixed> $s Subject. */
	private function can_read( array $s ): bool {
		switch ( $s['type'] ) {
			case 'post':
				return self::post_readable( $s['object'] );
			case 'user':
				return current_user_can( 'edit_user', $s['id'] );
			case 'term':
				$tax = get_taxonomy( $s['object']->taxonomy );
				return ( $tax && ( $tax->public || $tax->show_in_rest ) ) || current_user_can( 'edit_term', $s['id'] );
			case 'comment':
				if ( current_user_can( 'edit_comment', $s['id'] ) ) {
					return true;
				}
				$parent = get_post( (int) $s['object']->comment_post_ID );
				return '1' === (string) $s['object']->comment_approved && $parent && self::post_readable( $parent );
			case 'option':
				return current_user_can( $s['def']['capability'] ) || (bool) apply_filters( 'nsol/rest_option_public', false, $s['slug'] );
		}
		return false;
	}

	/** @param array<string,mixed> $s Subject. */
	private function can_write( array $s ): bool {
		switch ( $s['type'] ) {
			case 'post':
				return current_user_can( 'edit_post', $s['id'] );
			case 'user':
				return current_user_can( 'edit_user', $s['id'] );
			case 'term':
				return current_user_can( 'edit_term', $s['id'] );
			case 'comment':
				return current_user_can( 'edit_comment', $s['id'] );
			case 'option':
				return current_user_can( $s['def']['capability'] );
		}
		return false;
	}

	/** A post anyone may read (published, public type, no password) or one the user may edit. */
	private static function post_readable( \WP_Post $post ): bool {
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			return true;
		}
		$status = get_post_status_object( $post->post_status );
		$type   = get_post_type_object( $post->post_type );
		return $status && $status->public && $type && ( $type->public || $type->show_in_rest ) && ! post_password_required( $post );
	}

	/* ---------------------------------------------------------------------------------------- fields */

	/**
	 * @param array<string,mixed> $s Subject.
	 * @return array<string,array<string,mixed>>
	 */
	private function exposed_fields( array $s ): array {
		return FieldAccess::exposed_fields( $s['context'], $s['ref'] );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function read( \WP_REST_Request $request ) {
		$s = $this->subject( $request, str_ends_with( $request->get_route(), '/values/option' ) ? 'option' : null );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		$fields = $this->exposed_fields( $s );
		if ( is_string( $request['fields'] ) && '' !== $request['fields'] ) {
			$wanted = array_filter( array_map( 'trim', explode( ',', $request['fields'] ) ) );
			$fields = array_intersect_key( $fields, array_flip( $wanted ) );
		}
		return new \WP_REST_Response( $this->payload( $s, array_keys( $fields ), (bool) $request['format'] ) );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function write( \WP_REST_Request $request ) {
		$s = $this->subject( $request, str_ends_with( $request->get_route(), '/values/option' ) ? 'option' : null );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		$posted = $request['fields'];
		$result = FieldAccess::write( $s['ref'], $s['context'], $posted );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$body          = $this->payload( $s, $result['saved'], true );
		$body['saved'] = $result['saved'];
		if ( $result['skipped'] ) {
			$body['skipped'] = $result['skipped']; // Hidden by conditional logic: not validated, not saved.
		}
		return new \WP_REST_Response( $body );
	}

	/**
	 * @param array<string,mixed> $s      Subject.
	 * @param string[]            $names  Field names to include.
	 * @param bool                $format Apply return formats.
	 * @return array<string,mixed>
	 */
	private function payload( array $s, array $names, bool $format ): array {
		return array(
			'object' => array( 'type' => $s['type'], 'id' => $s['id'], 'page' => $s['slug'] ?: null ),
			'fields' => (object) FieldAccess::values( $s['ref'], $names, $format ),
		);
	}

	/**
	 * @param mixed $value Formatted value.
	 * @return mixed
	 */
	public static function plain( $value ) {
		return FieldAccess::plain( $value );
	}
}
