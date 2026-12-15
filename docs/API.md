# Nsol Custom Fields: PHP and REST API reference

Every function is prefixed `nsol_` and is safe to call from themes, plugins and templates. The registration
example in `docs/examples/` was loaded against a live site; the snippets on this page are illustrations that mirror
what `tests/smoke/phase6.php` runs.

## Which object? (`$post_id` / `$ref`)

Every function that reads or writes a value takes an optional object argument:

| Pass | Meaning |
|---|---|
| `false` / omitted | the current post (`the loop`), or the current block inside a block template |
| `42` or `"42"` | post 42 |
| `"user_5"`, `"term_3"`, `"comment_9"` | a user, term or comment |
| `"option"` or `"options"` | options pages (values live in `wp_options` under `nsol_opt_`) |
| `WP_Post`, `WP_User`, `WP_Term`, `WP_Comment` | that object |

A bare number is always a post; users, terms and comments need their prefix.

## Values

| Function | Does |
|---|---|
| `nsol_get_field( $name, $post_id = false, $format = true )` | Value, formatted by the field type (image arrays, post objects, labels ...). `$format = false` returns what is stored. `null` when nothing is stored or the object cannot be resolved. |
| `nsol_the_field( $name, $post_id = false )` | Echo the value, **escaped for its type**: text is escaped; editor, textarea, oEmbed and message fields go through `wp_kses_post()`; an image or file prints its URL; a list prints comma separated; structured values (rows, groups) print nothing. For your own markup use `nsol_get_field()` and escape it yourself. |
| `nsol_get_fields( $post_id = false, $format = true )` | Every top level field stored on the object, keyed by name. |
| `nsol_update_field( $name, $value, $post_id = false )` | Save. The field type normalises the value. No required / length validation and no capability check: the caller decides who may write. Returns `bool`. |
| `nsol_delete_field( $name, $post_id = false )` | Delete the value, its reference and (for containers) every nested value. |
| `nsol_get_option( $name, $format = true )`, `nsol_the_option( $name )`, `nsol_update_option( $name, $value )` | The same for options pages. |

Values are stored exactly like ACF: `name` holds the value and `_name` holds the field key. Repeaters store the row
count in `name` and `name_{row}_{sub}` per value; flexible content stores the list of layout names.

```php
$subtitle = nsol_get_field( 'subtitle' );                  // current post
nsol_update_field( 'rating', 4, 'comment_' . $comment_id );
$tagline  = nsol_get_option( 'tagline' );
```

## Repeater and flexible content loops

```php
while ( nsol_have_rows( 'slides' ) ) {
	nsol_the_row();
	echo esc_html( nsol_get_sub_field( 'title' ) );
	nsol_the_sub_field( 'caption' );                       // escaped by the sub field's type

	while ( nsol_have_rows( 'buttons' ) ) {                // a repeater inside the row
		nsol_the_row();
		echo esc_html( nsol_get_sub_field( 'label' ) );
	}
}

while ( nsol_have_rows( 'sections' ) ) {                   // flexible content
	nsol_the_row();
	switch ( nsol_get_row_layout() ) {
		case 'hero': /* ... */ break;
		case 'text': /* ... */ break;
	}
}
```

| Function | Does |
|---|---|
| `nsol_have_rows( $name, $post_id = false )` | Start or continue a loop. Inside a loop, with no object given, it loops that sub field of the current row. With an object given it starts a separate loop on that object. |
| `nsol_the_row()` | Advance to the next row; returns it, or `false`. |
| `nsol_get_sub_field( $name )` / `nsol_the_sub_field( $name )` | Value of the current row (formatted) / echo it escaped. `null` outside a loop. |
| `nsol_get_row()` | The whole current row. |
| `nsol_get_row_index()` | 1-based number of the current row (0 outside a loop). |
| `nsol_get_row_layout()` | Layout name of the current flexible content row. |
| `nsol_reset_rows()` | Forget open loops. Call it after a `break`, before starting another loop. |

A finished loop cleans up after itself, so the same field can be looped again. Do not nest two loops over
sub fields with the same name.

## Return formats

Set on the field (builder, "Return value"): image / file (`array`, `url`, `id`), gallery, post object and
relationship (`object`, `id`), taxonomy and user (`object`, `id`, array), select / checkbox / radio (`value`,
`label`, `array`), date fields (a PHP date format) and more. `nsol_get_field( $name, $id, false )` always gives the
stored value.

## Relationship queries

| Function | Does |
|---|---|
| `nsol_get_related_query( $name, $post_id = false, $args = [] )` | `WP_Query` for the posts a relationship / post object field points at, **in the order they were chosen**. No related posts gives an empty result, never all posts. `$args` are normal `WP_Query` arguments. |
| `nsol_get_posts_referencing( $name, $target_id, $args = [] )` | The reverse: IDs of posts whose field contains `$target_id`. `$args`: `post_type`, `post_status` (default `publish`), `posts_per_page` (result limit). Scans at most `nsol/related_scan_limit` candidate posts (default 2000); the stored list is checked exactly, so a number inside another number never matches. |

```php
$q = nsol_get_related_query( 'related_books', get_the_ID(), array( 'posts_per_page' => 4 ) );
$authors_books = nsol_get_posts_referencing( 'author_books', $book_id );
```

## Field objects and field groups

| Function | Does |
|---|---|
| `nsol_get_field_object( $name_or_key, $post_id = false, $format = true )` | The field definition (key, name, label, type, settings, `sub_fields`, `layouts`) with the current `value`. `false` when unknown. |
| `nsol_get_field_objects( $post_id = false, $format = true )` | The same for every top level field stored on the object, keyed by name. |
| `nsol_get_field_groups( $filter = [] )` | Active groups (stored and code-registered). Filter by where they apply: `post_type`, `post_id`, `taxonomy`, `user_role`, `user_form`, `user_id`, `comment_type`, `options_page`, `block`. |
| `nsol_register_field_group( $config )` | Register a group from code (read-only in the admin, never stored, wins over a stored group with the same key). Returns the group or a `WP_Error`. |

```php
add_action( 'nsol/init', function () {
	nsol_register_field_group( array(
		'key'      => 'group_book_details',
		'title'    => 'Book details',
		'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'book' ) ) ),
		'fields'   => array(
			array( 'key' => 'field_book_isbn', 'label' => 'ISBN', 'name' => 'isbn', 'type' => 'text' ),
		),
	) );
} );
```

## Group HTML

| Function | Does |
|---|---|
| `nsol_get_group_html( $group_key, $post_id = false )` | A definition list of every field of the group that has a value: images as images, links as links, repeaters as tables, editor content filtered, text escaped. Filter with `nsol/group_html` and `nsol/field_html`. |
| `nsol_the_group( $group_key, $post_id = false )` | Echo it. |

Elementor dynamic tags and the WooCommerce integration are described in `docs/INTEGRATIONS.md`.

## Export and import

| Function | Does |
|---|---|
| `nsol_export( $selection = [] )` | Configuration as an array (field groups, individual fields, post types, taxonomies, options pages, blocks): `[ 'field_groups' => true, 'post_types' => [ 'book' ], 'fields' => [ 'field_abc' ] ]`. Empty means everything except individual fields. Values are not included. |
| `nsol_import( $bundle, $args = [] )` | Import an export (array or JSON). `$args`: `mode` (`skip` default, `update`, `duplicate`), `select`, `target_group`, `dry_run`. Returns `items` and `counts` (dry run), or `results` and `counts`; a `WP_Error` for a bad file. No capability check. |

See `docs/EXPORT-IMPORT.md`. Every hook is listed in `docs/HOOKS.md`.

## Registering content from code

`nsol_register_post_type()`, `nsol_register_taxonomy()`, `nsol_register_options_page()`, `nsol_register_block()`
and `nsol_register_blocks_from_directory()`: see `docs/examples/register-content.php`.

## REST API

Namespace `/wp-json/nsol/v1`. Authenticate like any WordPress REST request (cookie + `X-WP-Nonce`, or application
passwords).

| Method and route | Does |
|---|---|
| `GET /values/{post\|user\|term\|comment}/{id}` | Field values. `?fields=a,b` limits them, `?format=0` returns stored values. |
| `POST\|PUT\|PATCH /values/{post\|user\|term\|comment}/{id}` | Update. Body: `{ "fields": { "name": value } }`. |
| `GET /values/option?page={slug}` | Values of an options page. |
| `POST\|PUT\|PATCH /values/option?page={slug}` | Update an options page. |

Only the fields of groups that apply to that object are available; **password fields are never exposed or
writable**; WordPress objects are returned as a few public properties (never emails or hashes).

Value shapes for writing (keyed by name, like the PHP API): repeater = list of rows; flexible content = list of rows
each with `acf_fc_layout`; group = object; image / file / post object = ID; relationship / gallery = list of IDs.

**Permissions**

| Object | Read | Write |
|---|---|---|
| Post | anyone if published, public type and no password; otherwise `edit_post` | `edit_post` |
| User | `edit_user` (so a user can read their own) | `edit_user` |
| Term | anyone if the taxonomy is public or in REST; otherwise `edit_term` | `edit_term` |
| Comment | anyone if approved on a readable post; otherwise `edit_comment` | `edit_comment` |
| Options page | the page's capability (default `manage_options`) | the page's capability |

Anonymous requests get `401`, logged in requests without permission get `403`, missing objects `404`.

**Writes** run the same sanitising and validation as the edit screens, and are all or nothing: if any value is
invalid the response is `422` with `data.errors` (field name => message) and nothing is saved. Fields hidden by
conditional logic are not saved and are listed in `skipped`. Unknown or unavailable field names give `400` with
their names; a body over 1 MB gives `413`.

```bash
curl -X POST https://example.com/wp-json/nsol/v1/values/post/42 \
  -u user:application-password -H 'Content-Type: application/json' \
  -d '{"fields":{"subtitle":"Hello","slides":[{"title":"One","buttons":[{"label":"Go"}]}]}}'
```

### Filters

| Filter | Purpose |
|---|---|
| `nsol/rest_can` `( $ok, $operation, $subject )` | Allow or deny a read / write after the built-in check. `$subject` has `type`, `id`, `slug`. |
| `nsol/rest_option_public` `( $public, $page_slug )` | Return true to let anyone **read** an options page (headless sites). Writing always needs the capability. |
| `nsol/rest_field_visible` `( $visible, $field, $ref )` | Hide a field from REST reads and writes. |
| `nsol/load_value`, `nsol/format_value`, `nsol/update_value` | Change values as they are read, formatted or saved. |
| `nsol/related_scan_limit` | Candidate posts scanned by `nsol_get_posts_referencing()`. |
