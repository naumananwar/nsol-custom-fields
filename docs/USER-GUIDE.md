# User guide

A tour of every screen. Developer reference: `docs/API.md`. Field types: `docs/FIELD-TYPES.md`.

## Field Groups
A field group is a set of fields plus the places it appears.

- **Fields.** *+ Add Field*, then choose the type, label and name. The name is made from the label (editable until you save;
  **changing a name later does not move saved values**, they stay under the old name). Each field has instructions, *required*,
  wrapper width / class / id and **conditional logic** (show this field only when another field has a value). Repeaters, groups and
  flexible content hold their own fields, nested up to 8 levels; flexible content holds **layouts**.
- **Location.** Rules like *Post Type is equal to Page*; rules in one row are AND, rows are OR. Beyond posts you can target
  taxonomies, users, comments, options pages, blocks, menu items and WooCommerce products.
- **Settings.** Position (below the editor or in the side), style (standard / seamless), label and instruction placement,
  active on / off, order.
- The list lets you switch groups on and off, duplicate (new keys, inactive), reorder and delete. **Deleting a group removes its field
  definitions, not saved values.**

## Post Types, Taxonomies, Options Pages, Blocks
Each has a list (admin definitions, and ones registered in code, which are read only here) and an editor. Keys are validated
(reserved names and length limits are refused with a reason). Changing a post type key does not move its posts.

- **Options Pages** add an admin page (or a sub page) with fields shown by field groups whose location is that page. Values are
  read with `nsol_get_option( 'name' )`.
- **Blocks** appear in the block editor. See `docs/BLOCKS.md`.

## Edit screens
Fields appear on post, term, user, comment and menu item screens and on options pages. Required fields and validation errors
are reported before saving. Fields hidden by conditional logic are not saved and count as empty.

## Import / Migration and Export / Import
- **Import / Migration** brings in Advanced Custom Fields data (see `docs/MIGRATION.md`).
- **Export / Import** moves this plugin's own configuration as JSON (see `docs/EXPORT-IMPORT.md`).

## Settings
- **Google Maps API key** for the map field.
- **Log level**; the log is listed under the settings.
- **Delete configuration on uninstall** (values are never deleted).

## Roles
Managing the plugin needs `manage_options` (administrators). Developers can change it with the `nsol/capability` filter
(`docs/HOOKS.md`). Editing values needs the same permission as editing the object itself.
