<?php
/**
 * Builds screen context arrays for the matcher.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location;

defined( 'ABSPATH' ) || exit;

final class ContextBuilder {

	/**
	 * Context for the edit screen of a post.
	 *
	 * @param \WP_Post $post Post being edited.
	 * @return array<string,mixed>
	 */
	public static function for_post( \WP_Post $post ): array {
		$terms = array();
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$assigned = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'all' ) );
			if ( is_wp_error( $assigned ) ) {
				continue;
			}
			foreach ( $assigned as $term ) {
				$terms[] = $taxonomy . ':' . $term->slug;
			}
		}

		$categories = array();
		if ( is_object_in_taxonomy( $post->post_type, 'category' ) ) {
			$categories = array_map( 'strval', wp_get_post_categories( $post->ID ) );
		}

		$template = get_page_template_slug( $post );

		return self::woocommerce_product( $post ) + array(
			'screen'          => 'post',
			'post_id'         => $post->ID,
			'post_type'       => $post->post_type,
			'post_status'     => $post->post_status,
			'post_format'     => get_post_format( $post ) ?: 'standard',
			'post_categories' => $categories,
			'post_terms'      => $terms,
			'page_template'   => $template ? $template : 'default',
			'page_parent'     => (int) $post->post_parent,
			'page_type'       => self::page_types( $post ),
			'attachment'      => 'attachment' === $post->post_type ? (string) $post->post_mime_type : '',
		);
	}

	/**
	 * WooCommerce facts about a product: its type and its categories with their ancestors (a group assigned to a
	 * parent category also applies to products in its sub categories). Empty for anything else.
	 *
	 * @return array<string,mixed>
	 */
	private static function woocommerce_product( \WP_Post $post ): array {
		if ( 'product' !== $post->post_type || ! function_exists( 'wc_get_product' ) ) {
			return array();
		}
		$product = wc_get_product( $post->ID );
		return array(
			'wc_product_type' => $product ? (string) $product->get_type() : 'simple',
			'wc_product_cats' => self::product_cat_ids( (int) $post->ID ),
		);
	}

	/**
	 * Category IDs of a product, ancestors included.
	 *
	 * @return string[]
	 */
	private static function product_cat_ids( int $product_id ): array {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return array();
		}
		$ids = array();
		foreach ( wp_get_object_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) ) as $term_id ) {
			$ids[] = (int) $term_id;
			foreach ( get_ancestors( (int) $term_id, 'product_cat', 'taxonomy' ) as $ancestor ) {
				$ids[] = (int) $ancestor;
			}
		}
		return array_map( 'strval', array_values( array_unique( $ids ) ) );
	}

	/**
	 * Context for a product that does not exist yet (creating one over the REST API).
	 *
	 * @param int[] $category_ids Category IDs from the request.
	 * @return array<string,mixed>
	 */
	public static function for_new_product( string $type, array $category_ids ): array {
		$ids = array();
		foreach ( $category_ids as $term_id ) {
			if ( (int) $term_id > 0 ) {
				$ids[] = (int) $term_id;
				foreach ( get_ancestors( (int) $term_id, 'product_cat', 'taxonomy' ) as $ancestor ) {
					$ids[] = (int) $ancestor;
				}
			}
		}
		return array(
			'screen'          => 'post',
			'post_id'         => 0,
			'post_type'       => 'product',
			'post_status'     => 'auto-draft',
			'wc_product_type' => $type,
			'wc_product_cats' => array_map( 'strval', array_values( array_unique( $ids ) ) ),
		);
	}

	/**
	 * Context for the fields of one WooCommerce product variation (shown inside the Variations panel).
	 *
	 * @return array<string,mixed>
	 */
	public static function for_variation( int $variation_id, ?int $parent_id = null ): array {
		$parent_id = $parent_id ?? (int) wp_get_post_parent_id( $variation_id );
		$parent    = ( $parent_id && function_exists( 'wc_get_product' ) ) ? wc_get_product( $parent_id ) : null;
		return array(
			'screen'          => 'wc_variation',
			'wc_variation'    => array_values( array_filter( array( 'all', $parent ? (string) $parent->get_type() : '' ) ) ),
			'wc_variation_cats' => $parent_id ? self::product_cat_ids( $parent_id ) : array(),
			'post_id'         => $variation_id,
		);
	}

	/**
	 * Page type labels that apply to a page (a page can be several at once).
	 *
	 * @return string[]
	 */
	private static function page_types( \WP_Post $post ): array {
		if ( 'page' !== $post->post_type ) {
			return array();
		}
		$types = array();
		if ( (int) get_option( 'page_on_front' ) === $post->ID ) {
			$types[] = 'front_page';
		}
		if ( (int) get_option( 'page_for_posts' ) === $post->ID ) {
			$types[] = 'posts_page';
		}
		if ( 0 === (int) $post->post_parent ) {
			$types[] = 'top_level';
		} else {
			$types[] = 'child';
		}
		$children = get_posts(
			array(
				'post_type'      => 'page',
				'post_parent'    => $post->ID,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		if ( $children ) {
			$types[] = 'parent';
		}
		return $types;
	}

	/**
	 * Context for the user profile / add user screens.
	 *
	 * @param \WP_User|null $user User being edited, or null on the add form.
	 * @param string        $form "edit" or "add".
	 * @return array<string,mixed>
	 */
	public static function for_user( ?\WP_User $user, string $form = 'edit' ): array {
		$roles = $user ? array_values( (array) $user->roles ) : array( (string) get_option( 'default_role', 'subscriber' ) );
		return array(
			'screen'     => 'user',
			'user_id'    => $user ? (int) $user->ID : 0,
			'user_roles' => $roles,
			'user_form'  => 'add' === $form ? 'add' : 'edit',
		);
	}

	/**
	 * Context for a taxonomy term screen.
	 *
	 * @return array<string,mixed>
	 */
	public static function for_term( string $taxonomy, int $term_id = 0 ): array {
		return array(
			'screen'   => 'term',
			'taxonomy' => $taxonomy,
			'term_id'  => $term_id,
		);
	}

	/**
	 * Context for the edit comment screen.
	 *
	 * @return array<string,mixed>
	 */
	public static function for_comment( \WP_Comment $comment ): array {
		return array(
			'screen'       => 'comment',
			'comment_id'   => (int) $comment->comment_ID,
			'comment_type' => '' === $comment->comment_type ? 'comment' : (string) $comment->comment_type,
			'post_type'    => (string) get_post_type( (int) $comment->comment_post_ID ),
		);
	}

	/**
	 * Context for one item of the navigation menu editor.
	 *
	 * @return array<string,mixed>
	 */
	public static function for_menu_item( int $item_id, int $depth, int $menu_id ): array {
		return array(
			'screen'        => 'nav_menu_item',
			'nav_menu_item' => (string) max( 0, $depth ),
			'nav_menu'      => $menu_id > 0 ? (string) $menu_id : '',
			'item_id'       => $item_id,
		);
	}

	/**
	 * Context for an options page.
	 *
	 * @return array<string,mixed>
	 */
	public static function for_options_page( string $slug ): array {
		return array(
			'screen'       => 'options_page',
			'options_page' => $slug,
		);
	}

	/**
	 * Context for a block. The post being edited (when known) adds its type so groups can combine both.
	 *
	 * @return array<string,mixed>
	 */
	public static function for_block( string $block_name, ?\WP_Post $post = null ): array {
		$ctx = array(
			'screen' => 'block',
			'block'  => $block_name,
		);
		if ( $post ) {
			$ctx['post_id']   = (int) $post->ID;
			$ctx['post_type'] = $post->post_type;
		}
		return $ctx;
	}
}
