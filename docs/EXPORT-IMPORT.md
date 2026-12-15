# Export / Import

**Custom Fields → Export / Import.** Moves configuration between sites (or into version control) as one JSON file:
field groups, individual fields, post types, taxonomies, options pages and blocks. **Saved values are not part of the
file.** To bring over an Advanced Custom Fields site use [Import / Migration](MIGRATION.md).

## Export

Choose **Everything**, or pick items (groups, post types, taxonomies, options pages, blocks, and individual fields, even
nested ones) and **Download export file**. Database ids are never written; field and group **keys and names are**, because
saved values are attached to them. Definitions registered in code are not exported (they are already in code).

From code: `nsol_export( $selection )` returns the same data as an array (see `docs/API.md`).

## Import

1. Upload the file. It must be a `.json` file of at most 5 MB written by this plugin. (An ACF export is recognised and you are
   pointed to Import / Migration.)
2. **Preview.** Every item shows what would happen: will create, will update, will add a copy, will skip, or cannot be
   imported (with the reason). Nothing has been changed yet. Choose what to do when something already exists, and for
   individual fields which group they go into.
3. Untick anything you do not want, then **Import selected items**.

Each item is checked with the same rules as saving it by hand (valid keys, known field types, no clone cycles, reserved or
taken names refused). One item failing never stops or undoes the others.

| If it already exists | What happens |
|---|---|
| **Skip** (default) | Left exactly as it is. |
| **Update** | The file's definition replaces it. Fields of a group that are **only on this site are kept**. Saved values are never touched. |
| **Duplicate** | Added as a second, **inactive** item with new keys (and a new identifier for post types and the like). |

Two things are refused so one import can never quietly damage another group: a field whose key already belongs to a
different group on this site, and a different field with a name the target group already uses.

There is no automatic undo for **Update**: export first if you want a copy of what is here now (the screen says so).

## What the server does with the file

The upload is read once, parsed, checked and kept on the server for an hour for the preview. The import runs from that
server copy; the browser only sends back which items you ticked. Only the user who uploaded a file can use it. Nothing in
a file is executed or unserialised (text that looks like a serialised object stays text), and labels and descriptions are
sanitised as on any save.

## File format (version 1)

```json
{
  "nsol_custom_fields": { "format": 1, "plugin_version": "0.1.0", "exported_at": "2025-01-01T10:00:00+00:00" },
  "field_groups":  [ { "key": "group_…", "title": "…", "location": [], "fields": [ { "key": "field_…", "name": "…", "type": "text" } ] } ],
  "fields":        [ { "group": "group_…", "field": { "key": "field_…", "name": "…", "type": "text" } } ],
  "post_types":    [ { "key": "book", "singular": "Book", "plural": "Books" } ],
  "taxonomies":    [ { "key": "genre", "singular": "Genre", "plural": "Genres" } ],
  "options_pages": [ { "slug": "site-settings", "page_title": "Site settings" } ],
  "blocks":        [ { "name": "hero", "namespace": "my-theme", "title": "Hero" } ]
}
```

Every section is optional. A file with a higher `format` than the plugin understands is refused (update the plugin first); older
formats will keep being read. Unknown top-level keys are ignored and mentioned in the preview.

## From code

```php
$file = wp_json_encode( nsol_export( array( 'field_groups' => true, 'post_types' => array( 'book' ) ) ) );

$plan   = nsol_import( $file, array( 'dry_run' => true ) );               // items + counts, nothing written
$result = nsol_import( $file, array( 'mode' => 'update' ) );              // results + counts, or a WP_Error for a bad file
```

Hooks: `nsol/export_bundle`, `nsol/import_bundle`, `nsol/imported` (see `docs/HOOKS.md`). `nsol_import()` does not check
capabilities: it is code, not a screen.

## Limits

- 1,000 items per section and 5 MB per file.
- Values (post meta, options page values) are not exported or imported.
- Individual fields are added to the top level of the group. Moving one into a repeater is done in the builder.
