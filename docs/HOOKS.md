# Hooks reference

Every action and filter the plugin fires, with its arguments and what returning something does. All names start with
`nsol/`. (A test fails if the code fires a hook that is not listed here, or this page lists one the code does not fire.)

The plugin also fires WordPress' own meta actions when it writes in bulk, exactly as core would. See
[Bulk meta writes](#nsolbulk_meta_writes).

## Registration and capability

### `nsol/init`
Action. No arguments. Fires once, early, so themes and plugins can register definitions from code
(`nsol_register_field_group()`, post types, taxonomies, options pages, blocks) before they are used.

### `nsol/registered`
Action. No arguments. Fires after code registrations and `block.json` files have been loaded and the registered
post types, taxonomies, options pages and blocks exist.

### `nsol/capability`
Filter. `string $capability` (default `manage_options`). The capability needed to open the plugin's screens and use its
management REST routes. Return another capability (for example `edit_theme_options`); an empty or non-string result is
ignored.

### `nsol/field_types`
Filter. `array $classes` (default `[]`). Add your own field types: return class names of classes that extend
`Nsol\CustomFields\Fields\AbstractField`. Classes that do not exist or do not extend it are ignored.

### `nsol/location_rules`
Filter. `array $rules` (default `[]`). Add location rule objects (instances of `Nsol\CustomFields\Location\Rules\AbstractRule`).
A rule whose parameter name matches a built-in one replaces it.

## Values

`ObjectRef` is `Nsol\CustomFields\Storage\ObjectRef`: the post, user, term, comment or options page a value belongs to (`->type`, `->id`).

### `nsol/load_value`
Filter. `mixed $value, ObjectRef $object, array $field`. The raw stored value, before formatting.

### `nsol/format_value`
Filter. `mixed $value, ObjectRef $object, array $field`. The value as returned by `nsol_get_field()` (image arrays, post
objects, ...). Not applied when `nsol_get_field()` is called with `$format = false`.

### `nsol/update_value`
Filter. `mixed $value, ObjectRef $object, array $field`. The value just before `nsol_update_field()` stores it.

### `nsol/sanitize_value`
Filter. `mixed $value, array $field`. A submitted value after the field type has sanitised it, before validation. Also
applied to every sub field of a repeater, group or flexible content row.

### `nsol/validate_value`
Filter. `true|string $valid, mixed $value, array $field`. Return `true` for valid, or an error message string. Only runs
when the field type itself accepted the value. Also applied to sub fields.

### `nsol/max_rows`
Filter. `int $limit` (default 5000). The most rows a repeater or flexible content value may have; more are cut off when saved.

### `nsol/related_scan_limit`
Filter. `int $limit` (default 2000). The most objects `nsol_get_posts_referencing()` scans when it has to search stored
values.

### `nsol/bulk_meta_writes`
Filter. `bool $allow, string $type` (default `true`; `$type` is post, user, term or comment). Return `false` to make
every repeater / group write go through WordPress' `add_metadata()` / `update_metadata()` one row at a time. The bulk
writer already stands aside when a plugin hooks `add_{type}_metadata` or `delete_{type}_metadata`, and for fewer than 30
rows. Both ways fire `add_{type}_meta`, `added_{type}_meta`, `delete_{type}_meta` and `deleted_{type}_meta` for every row.

## Screens and output

### `nsol/metabox_groups`
Filter. `array $groups, WP_Post $post`. The field groups shown as boxes on a post edit screen. Remove a group to show it
somewhere else (its fields are still saved with the post).

### `nsol/group_html`
Filter. `string $html, array $group, ObjectRef $ref`. The HTML of `nsol_get_group_html()` / `nsol_the_group()`.

### `nsol/field_html`
Filter. `string $html, array $field, mixed $value`. The HTML of one field inside that output.

### `nsol/block_template_dirs`
Filter. `string[] $dirs` (default: child theme, parent theme). The directories block templates are looked for in.

### `nsol/woocommerce/output_groups`
Filter. `array $groups, string $place, WP_Post $product`. The groups printed at a place on the product page
(`additional_information`, `tab`, `after_summary`, `after_cart`).

## REST

### `nsol/rest_can`
Filter. `bool $allowed, string $operation, array $subject`. Whether the current user may `read` or `write` the values of
an object over `/nsol/v1/values/...`. `$subject` has `type` (post, user, term, comment, option), `id` and `slug`
(options pages). The default follows WordPress' own capabilities for that object.

### `nsol/rest_field_visible`
Filter. `bool $visible, array $field, ObjectRef $ref`. Whether a field appears in REST responses and may be written over REST.

### `nsol/rest_option_public`
Filter. `bool $public, string $slug` (default `false`). Return `true` to let people without the options page's
capability read its values over REST.

## Export / import

### `nsol/export_bundle`
Filter. `array $bundle, array $selection`. An export, just before it is returned or downloaded. Add your own sections or
remove items.

### `nsol/import_bundle`
Filter. `array $bundle, array $options`. A parsed import file before it is planned. Migrate an older shape or drop items.

### `nsol/imported`
Action. `array $results, array $counts`. An import finished. `$results` has one entry per item (`section`, `id`,
`title`, `outcome` of created / updated / duplicated / skipped / failed, `message`); `$counts` has the totals.

## Migration from ACF

### `nsol/migration/json_dirs`
Filter. `string[] $dirs`. The folders the ACF migration may read local JSON from. Folders are offered to the browser by an
opaque id; the browser can never name one.

### `nsol/migration/before_item`
Action. `string $phase, int $offset, int $run_id`. Runs before each group, definition and options value is processed.
Throwing from it interrupts the run, which can then be resumed.
