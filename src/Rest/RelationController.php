<?php
/**
 * REST endpoints used by field widgets on edit screens: relation search and oEmbed preview.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Rest;

use Nsol\CustomFields\Fields\PostSelectBase;
use Nsol\CustomFields\Storage\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Search is always constrained by the *field's own* filters (looked up server side by key), never by
 * client-supplied filters, so a widget cannot be used to enumerate content the field was not configured for.
 */
final class RelationController {

	private const PAGE_SIZE = 20;

	public function register_routes(): void {
		register_rest_route(
			BuilderController::NAMESPACE,
			'/relation/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'search' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'field' => array( 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
					'q'     => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
					'page'  => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 1000 ),
				),
			)
		);

		register_rest_route(
			BuilderController::NAMESPACE,
			'/oembed',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'oembed' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'url'    => array( 'required' => true, 'type' => 'string', 'format' => 'uri' ),
					'width'  => array( 'type' => 'integer', 'minimum' => 50, 'maximum' => 2000 ),
					'height' => array( 'type' => 'integer', 'minimum' => 50, 'maximum' => 2000 ),
				),
			)
		);
	}

	public function permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function search( \WP_REST_Request $request ) {
		$field = Registry::field_by_key( (string) $request['field'] );
		if ( null === $field ) {
			return new \WP_Error( 'nsol_unknown_field', __( 'Unknown field.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
		}

		$query = (string) $request['q'];
		$page  = max( 1, (int) $request['page'] );

		if ( in_array( $field['type'], array( 'post_object', 'relationship', 'page_link' ), true ) ) {
			return $this->search_posts( $field, $query, $page );
		}
		if ( 'user' === $field['type'] ) {
			return $this->search_users( $field, $query, $page );
		}
		return new \WP_Error( 'nsol_not_searchable', __( 'This field type has no searchable content.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
	}

	/**
	 * @param array<string,mixed> $field Field.
	 */
	private function search_posts( array $field, string $query, int $page ): \WP_REST_Response {
		$args              = PostSelectBase::query_args( $field, $query, $page );
		$args['posts_per_page'] = self::PAGE_SIZE;
		$wp_query          = new \WP_Query( $args );

		$results = array();
		foreach ( $wp_query->posts as $post ) {
			if ( ! current_user_can( 'read_post', $post->ID ) && ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$type_obj  = get_post_type_object( $post->post_type );
			$results[] = array(
				'id'    => (int) $post->ID,
				'label' => PostSelectBase::post_label( $post ),
				'sub'   => $type_obj ? $type_obj->labels->singular_name : $post->post_type,
			);
		}
		return new \WP_REST_Response(
			array(
				'results' => $results,
				'more'    => $page < (int) $wp_query->max_num_pages,
			)
		);
	}

	/**
	 * @param array<string,mixed> $field Field.
	 */
	private function search_users( array $field, string $query, int $page ): \WP_REST_Response {
		$args = array(
			'number'         => self::PAGE_SIZE,
			'paged'          => $page,
			'orderby'        => 'display_name',
			'order'          => 'ASC',
			'fields'         => array( 'ID', 'display_name' ),
			'count_total'    => true,
			// Only the display name is searched: not the email, and not the login or nicename (the nicename is derived from
			// the login), so neither can be probed through this endpoint.
			'search_columns' => array( 'display_name' ),
		);
		// Like WordPress' own users endpoint: without the right to list users, only people who have published (authors).
		if ( ! current_user_can( 'list_users' ) ) {
			$args['has_published_posts'] = true;
		}
		if ( '' !== $query ) {
			$args['search'] = '*' . $query . '*';
		}
		$roles = is_array( $field['role'] ?? null ) ? array_values( array_filter( $field['role'] ) ) : array();
		if ( $roles ) {
			$args['role__in'] = $roles;
		}
		$users = new \WP_User_Query( $args );

		$results = array();
		foreach ( $users->get_results() as $user ) {
			$results[] = array( 'id' => (int) $user->ID, 'label' => $user->display_name, 'sub' => '' );
		}
		return new \WP_REST_Response(
			array(
				'results' => $results,
				'more'    => ( $page * self::PAGE_SIZE ) < (int) $users->get_total(),
			)
		);
	}

	/**
	 * Server-side oEmbed lookup for the preview. WordPress' own HTTP safeguards (no internal addresses) apply.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function oembed( \WP_REST_Request $request ) {
		$url = esc_url_raw( (string) $request['url'], array( 'http', 'https' ) );
		if ( '' === $url ) {
			return new \WP_Error( 'nsol_bad_url', __( 'Enter a valid http or https URL.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		$args = array_filter(
			array(
				'width'  => (int) $request['width'],
				'height' => (int) $request['height'],
			)
		);
		$html = wp_oembed_get( $url, $args );
		if ( ! is_string( $html ) || '' === $html ) {
			return new \WP_Error( 'nsol_no_embed', __( 'No embed is available for this URL.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
		}
		return new \WP_REST_Response( array( 'html' => $html ) );
	}
}
