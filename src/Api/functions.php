<?php
/**
 * Public developer API: global functions, all prefixed `nsol_`.
 *
 * Every `$post_id` / `$ref` argument accepts: false or null (the current post, or the current block inside a block
 * template), a post ID, "user_5", "term_3", "comment_9", "option" (or "options"), or a WP_Post / WP_User / WP_Term /
 * WP_Comment object. Full reference: docs/API.md.
 *
 * @package Nsol\CustomFields
 */

use Nsol\CustomFields\Api\Display;
use Nsol\CustomFields\Api\Output;
use Nsol\CustomFields\Api\Related;
use Nsol\CustomFields\Api\RowLoop;
use Nsol\CustomFields\Api\Values;
use Nsol\CustomFields\ImportExport\Bundle;
use Nsol\CustomFields\ImportExport\Importer;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Storage\ObjectRef;
use Nsol\CustomFields\Storage\Registry;

defined( 'ABSPATH' ) || exit;

/* ---------------------------------------------------------------------------------------------------- values */

if ( ! function_exists( 'nsol_get_field' ) ) {
	/**
	 * Get a field value.
	 *
	 * @param string $selector Field name.
	 * @param mixed  $post_id  Object reference (default: current post).
	 * @param bool   $format   Apply the field's return format (image arrays, post objects, ...). False returns the stored value.
	 * @return mixed Null when the object cannot be resolved or nothing is stored.
	 */
	function nsol_get_field( $selector, $post_id = false, $format = true ) {
		return Values::get( (string) $selector, $post_id, (bool) $format );
	}
}

if ( ! function_exists( 'nsol_the_field' ) ) {
	/**
	 * Echo a field value, escaped for its type. Text is escaped; HTML fields (editor, textarea, oEmbed, message) are
	 * filtered with wp_kses_post(); images and files print their URL; lists print comma separated.
	 * To print markup of your own, use nsol_get_field() and escape it yourself.
	 *
	 * @param string $selector Field name.
	 * @param mixed  $post_id  Object reference.
	 */
	function nsol_the_field( $selector, $post_id = false ): void {
		$ref   = Values::resolve_ref( $post_id );
		$field = null === $ref ? null : Values::find_field( $ref, (string) $selector );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Output::to_html().
		echo Output::to_html( Values::get( (string) $selector, $post_id ), $field['type'] ?? '' );
	}
}

if ( ! function_exists( 'nsol_get_fields' ) ) {
	/**
	 * Every top level field stored on an object, keyed by name.
	 *
	 * @param mixed $post_id Object reference.
	 * @param bool  $format  Apply return formats.
	 * @return array<string,mixed>
	 */
	function nsol_get_fields( $post_id = false, $format = true ): array {
		return Values::get_all( $post_id, (bool) $format );
	}
}

if ( ! function_exists( 'nsol_update_field' ) ) {
	/**
	 * Save a value. The field type normalises it (an image can be an ID or an array, a repeater a list of rows keyed by
	 * sub field name). This does not run required / length validation (that is for user input) and does not check
	 * capabilities: the caller decides who may write.
	 *
	 * @param string $selector Field name.
	 * @param mixed  $value    Value.
	 * @param mixed  $post_id  Object reference.
	 */
	function nsol_update_field( $selector, $value, $post_id = false ): bool {
		return Values::update( (string) $selector, $value, $post_id );
	}
}

if ( ! function_exists( 'nsol_delete_field' ) ) {
	/**
	 * Delete a value (and, for repeaters, every row).
	 *
	 * @param string $selector Field name.
	 * @param mixed  $post_id  Object reference.
	 */
	function nsol_delete_field( $selector, $post_id = false ): bool {
		return Values::delete( (string) $selector, $post_id );
	}
}

if ( ! function_exists( 'nsol_get_option' ) ) {
	/**
	 * Get a value saved on an options page.
	 *
	 * @param string $selector Field name.
	 * @param bool   $format   Apply the return format.
	 * @return mixed
	 */
	function nsol_get_option( $selector, $format = true ) {
		return Values::get( (string) $selector, 'option', (bool) $format );
	}
}

if ( ! function_exists( 'nsol_the_option' ) ) {
	/**
	 * Echo an options page value, escaped for its type (see nsol_the_field()).
	 *
	 * @param string $selector Field name.
	 */
	function nsol_the_option( $selector ): void {
		nsol_the_field( $selector, 'option' );
	}
}

if ( ! function_exists( 'nsol_update_option' ) ) {
	/**
	 * Save a value on an options page.
	 *
	 * @param string $selector Field name.
	 * @param mixed  $value    Value.
	 */
	function nsol_update_option( $selector, $value ): bool {
		return Values::update( (string) $selector, $value, 'option' );
	}
}

/* ------------------------------------------------------------------------------------------- row loops */

if ( ! function_exists( 'nsol_have_rows' ) ) {
	/**
	 * Loop over a repeater or flexible content field.
	 *
	 * ```php
	 * while ( nsol_have_rows( 'slides' ) ) {
	 *     nsol_the_row();
	 *     echo esc_html( nsol_get_sub_field( 'title' ) );
	 *     while ( nsol_have_rows( 'buttons' ) ) {      // a repeater inside the row
	 *         nsol_the_row();
	 *     }
	 * }
	 * ```
	 * After a `break`, call nsol_reset_rows() before starting another loop.
	 *
	 * @param string $selector Field name (or a sub field name inside a row).
	 * @param mixed  $post_id  Object reference. Leave out inside a loop to read the current row's sub field.
	 */
	function nsol_have_rows( $selector, $post_id = false ): bool {
		$implicit = ( null === $post_id || false === $post_id );
		$ref      = Values::resolve_ref( $post_id );
		$ref_id   = null === $ref ? '' : (string) $ref;
		return RowLoop::have_rows(
			(string) $selector,
			$ref_id,
			static fn() => nsol_get_field( $selector, $post_id ),
			$implicit,
			static fn() => null === $ref ? null : Values::find_field( $ref, (string) $selector )
		);
	}
}

if ( ! function_exists( 'nsol_the_row' ) ) {
	/**
	 * Move to the next row of the loop started by nsol_have_rows().
	 *
	 * @return array<string,mixed>|false The row, or false outside a loop.
	 */
	function nsol_the_row() {
		return RowLoop::the_row();
	}
}

if ( ! function_exists( 'nsol_get_sub_field' ) ) {
	/**
	 * A sub field of the current row.
	 *
	 * @param string $selector Sub field name.
	 * @return mixed Null outside a loop or when the row has no such value.
	 */
	function nsol_get_sub_field( $selector ) {
		return RowLoop::sub_field( (string) $selector );
	}
}

if ( ! function_exists( 'nsol_the_sub_field' ) ) {
	/**
	 * Echo a sub field of the current row, escaped for its type (images and files print their URL).
	 *
	 * @param string $selector Sub field name.
	 */
	function nsol_the_sub_field( $selector ): void {
		$value = RowLoop::sub_field( (string) $selector );
		$type  = RowLoop::sub_field_def( (string) $selector )['type'] ?? '';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Output::to_html().
		echo Output::to_html( $value, $type );
	}
}

if ( ! function_exists( 'nsol_get_row' ) ) {
	/**
	 * The whole current row.
	 *
	 * @return array<string,mixed>|false
	 */
	function nsol_get_row() {
		return RowLoop::row();
	}
}

if ( ! function_exists( 'nsol_get_row_index' ) ) {
	/** 1-based number of the current row (0 outside a loop). */
	function nsol_get_row_index(): int {
		return RowLoop::index();
	}
}

if ( ! function_exists( 'nsol_get_row_layout' ) ) {
	/**
	 * Layout name of the current row of a flexible content field.
	 *
	 * @return string|false
	 */
	function nsol_get_row_layout() {
		return RowLoop::layout();
	}
}

if ( ! function_exists( 'nsol_reset_rows' ) ) {
	/** Forget every open loop (use after breaking out of one). */
	function nsol_reset_rows(): void {
		RowLoop::reset();
	}
}

/* --------------------------------------------------------------------------------------- relationships */

if ( ! function_exists( 'nsol_get_related_query' ) ) {
	/**
	 * A WP_Query for the posts chosen in a relationship / post object field, in the order they were chosen.
	 *
	 * @param string              $selector Field name.
	 * @param mixed               $post_id  Object reference.
	 * @param array<string,mixed> $args     Extra WP_Query arguments.
	 */
	function nsol_get_related_query( $selector, $post_id = false, array $args = array() ): WP_Query {
		return Related::query( (string) $selector, $post_id, $args );
	}
}

if ( ! function_exists( 'nsol_get_posts_referencing' ) ) {
	/**
	 * IDs of posts whose relationship field contains the given post (the reverse of a relationship).
	 *
	 * @param string              $selector Field name.
	 * @param int                 $target   Post ID to look for.
	 * @param array<string,mixed> $args     post_type, post_status, posts_per_page.
	 * @return int[]
	 */
	function nsol_get_posts_referencing( $selector, $target, array $args = array() ): array {
		return Related::posts_referencing( (string) $selector, (int) $target, $args );
	}
}

/* ------------------------------------------------------------------------------- field objects and groups */

if ( ! function_exists( 'nsol_get_field_object' ) ) {
	/**
	 * A field's definition (key, name, label, type, settings, sub fields ...) with the current value added as `value`.
	 *
	 * @param string $selector Field name or field key.
	 * @param mixed  $post_id  Object reference (to read the value, and to find the right field).
	 * @param bool   $format   Format the value.
	 * @return array<string,mixed>|false False when no such field exists.
	 */
	function nsol_get_field_object( $selector, $post_id = false, $format = true ) {
		$selector = (string) $selector;
		$ref      = Values::resolve_ref( $post_id );
		$field    = Registry::field_by_key( $selector );
		if ( null === $field && null !== $ref ) {
			$field = Values::find_field( $ref, $selector );
		}
		if ( null === $field ) {
			$field = Registry::field_by_name( $selector );
		}
		if ( null === $field ) {
			return false;
		}
		$field['value'] = null === $ref ? null : Values::get( $field['name'], $ref, (bool) $format );
		return $field;
	}
}

if ( ! function_exists( 'nsol_get_field_objects' ) ) {
	/**
	 * Definitions (with values) of every top level field stored on an object, keyed by name.
	 *
	 * @param mixed $post_id Object reference.
	 * @param bool  $format  Format the values.
	 * @return array<string,array<string,mixed>>
	 */
	function nsol_get_field_objects( $post_id = false, $format = true ): array {
		$out = array();
		foreach ( array_keys( Values::get_all( $post_id, false ) ) as $name ) {
			$object = nsol_get_field_object( $name, $post_id, $format );
			if ( false !== $object ) {
				$out[ $name ] = $object;
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'nsol_get_field_groups' ) ) {
	/**
	 * Active field groups (stored and registered in code), optionally only those that apply somewhere.
	 *
	 * ```php
	 * nsol_get_field_groups();                                         // all
	 * nsol_get_field_groups( array( 'post_type' => 'book' ) );         // groups shown when editing a book
	 * nsol_get_field_groups( array( 'post_id' => 42 ) );               // groups shown for this post
	 * nsol_get_field_groups( array( 'taxonomy' => 'genre' ) );         // term screen
	 * nsol_get_field_groups( array( 'user_role' => 'editor' ) );       // user screen
	 * nsol_get_field_groups( array( 'options_page' => 'site' ) );      // options page
	 * nsol_get_field_groups( array( 'block' => 'acme/hero' ) );        // block
	 * ```
	 *
	 * @param array<string,mixed> $filter Where the groups should apply.
	 * @return array<int,array<string,mixed>>
	 */
	function nsol_get_field_groups( array $filter = array() ): array {
		if ( ! $filter ) {
			return Registry::groups();
		}
		if ( isset( $filter['post_id'] ) && get_post( (int) $filter['post_id'] ) instanceof WP_Post ) {
			return Registry::groups_for_context( ContextBuilder::for_post( get_post( (int) $filter['post_id'] ) ) );
		}
		$context = $filter;
		if ( ! isset( $context['screen'] ) ) {
			if ( isset( $filter['options_page'] ) ) {
				$context['screen'] = 'options_page';
			} elseif ( isset( $filter['block'] ) ) {
				$context['screen'] = 'block';
			} elseif ( isset( $filter['user_role'] ) || isset( $filter['user_id'] ) || isset( $filter['user_form'] ) ) {
				$context['screen'] = 'user';
				if ( isset( $filter['user_role'] ) ) {
					$context['user_roles'] = (array) $filter['user_role'];
				}
			} elseif ( isset( $filter['taxonomy'] ) && ! isset( $filter['post_type'] ) ) {
				$context['screen'] = 'term';
			} elseif ( isset( $filter['comment_type'] ) ) {
				$context['screen'] = 'comment';
			} else {
				$context['screen'] = 'post';
			}
		}
		return Registry::groups_for_context( $context );
	}
}

if ( ! function_exists( 'nsol_register_field_group' ) ) {
	/**
	 * Register a field group from code. It is never written to the database, shows up read-only in the admin, and
	 * wins over a stored group with the same key. Call it on `nsol/init` (or while your theme loads).
	 *
	 * ```php
	 * nsol_register_field_group( array(
	 *     'key'      => 'group_book_details',                     // required for stable storage
	 *     'title'    => 'Book details',
	 *     'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'book' ) ) ),
	 *     'fields'   => array(
	 *         array( 'key' => 'field_book_isbn', 'label' => 'ISBN', 'name' => 'isbn', 'type' => 'text' ),
	 *     ),
	 * ) );
	 * ```
	 *
	 * @param array<string,mixed> $config Group configuration (the same shape the builder stores).
	 * @return array<string,mixed>|\WP_Error The normalised group, or an error describing what is wrong.
	 */
	function nsol_register_field_group( array $config ) {
		$group = Registry::register_local( $config );
		if ( is_wp_error( $group ) ) {
			\Nsol\CustomFields\Core\Logger::error( 'nsol_register_field_group() rejected a group', array( 'error' => $group->get_error_message() ) );
		}
		return $group;
	}
}

if ( ! function_exists( 'nsol_get_group_html' ) ) {
	/**
	 * Ready-made HTML for every field of a group that has a value: a definition list (images as images, links as
	 * links, repeaters as tables, editor content filtered). Everything is escaped. Filter the result with
	 * `nsol/group_html` and each value with `nsol/field_html`.
	 *
	 * @param string $group_key Group key ("group_abc123").
	 * @param mixed  $post_id   Object reference.
	 * @return string Empty when the group does not exist or nothing has a value.
	 */
	function nsol_get_group_html( $group_key, $post_id = false ): string {
		$group = Registry::group_by_key( (string) $group_key );
		$ref   = Values::resolve_ref( $post_id );
		return ( null === $group || null === $ref ) ? '' : Display::group_html( $group, $ref );
	}
}

if ( ! function_exists( 'nsol_the_group' ) ) {
	/**
	 * Echo nsol_get_group_html().
	 *
	 * @param string $group_key Group key.
	 * @param mixed  $post_id   Object reference.
	 */
	function nsol_the_group( $group_key, $post_id = false ): void {
		echo nsol_get_group_html( $group_key, $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by Display.
	}
}

/* ---------------------------------------------------------------------------------------------- export / import */

if ( ! function_exists( 'nsol_export' ) ) {
	/**
	 * Export configuration (field groups, individual fields, post types, taxonomies, options pages, blocks) as an array
	 * you can `wp_json_encode()` and keep in version control. Values are not exported.
	 *
	 * @param array<string,mixed> $selection Section => list of keys / identifiers, or true for all of a section. Sections:
	 *                                       field_groups, fields, post_types, taxonomies, options_pages, blocks.
	 *                                       Empty: everything except individual fields.
	 * @return array<string,mixed>
	 */
	function nsol_export( array $selection = array() ): array {
		return Bundle::export( $selection );
	}
}

if ( ! function_exists( 'nsol_import' ) ) {
	/**
	 * Import an export made by nsol_export() (an array, or its JSON). Items are validated like any save; one failing does
	 * not stop the others. Capability checks are the caller's responsibility (this is code, not a screen).
	 *
	 * @param array<string,mixed>|string $bundle Export, or its JSON.
	 * @param array<string,mixed>        $args   mode (skip|update|duplicate, default skip), select (section => item ids),
	 *                                           target_group (group key for individual fields), dry_run (bool).
	 * @return array<string,mixed>|WP_Error `items` and `counts` for a dry run; `results` and `counts` otherwise.
	 */
	function nsol_import( $bundle, array $args = array() ) {
		// Arrays go through the same reading and checks as a file.
		$parsed = Bundle::parse( is_string( $bundle ) ? $bundle : (string) wp_json_encode( $bundle ) );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}
		$bundle = $parsed['bundle'];
		$importer = new Importer();
		return ! empty( $args['dry_run'] ) ? $importer->plan( (array) $bundle, $args ) : $importer->apply( (array) $bundle, $args );
	}
}
