# Changelog

## 1.0.0
First release.

### Added
- **Interface**: a plugin header with navigation on every plugin screen; a builder with a sticky save bar (Ctrl/Cmd+S), a summary sidebar, tab counts, a searchable field type grid with keyboard control, sectioned field settings with folding advanced options, copy-to-clipboard for field names, theme code and keys; group list search and status filters; a dashboard with a getting-started checklist; restyled edit-screen fields (repeaters, button groups, switches, errors) that follow the admin colour scheme.
- **Field groups**: builder with 35 field types, conditional logic, nested fields (repeater, group, flexible content, clone), location rules for posts, taxonomies, users, comments, menu items, options pages, blocks and WooCommerce products.
- **Content**: custom post types, taxonomies, options pages and blocks, in the admin or in code.
- **Developer API**: `nsol_get_field()` and friends, row loops, relationship queries, group HTML, `nsol_register_*`, `nsol_export()` / `nsol_import()`, REST API `/nsol/v1`, and a documented hook for every extension point (`docs/HOOKS.md`).
- **ACF migration** with preview, dry run, resume, rollback and a verification report (`docs/MIGRATION.md`).
- **Export / Import** of configuration as versioned JSON (`docs/EXPORT-IMPORT.md`).
- **WooCommerce** and **Elementor** integrations (`docs/INTEGRATIONS.md`).
- Bulk writing of repeater rows (a 300 row nested repeater: 9,007 queries to 17), a persistent configuration cache without an object cache, lazy loading of field types.
- Security: permission callbacks on every route, nonces and capability checks on every action, escaped output, prepared SQL, validated input, static and dynamic audits (`docs/SECURITY.md`).
- Tests: PHPUnit, Jest, WP-CLI smoke tests, compatibility scans, accessibility checks, and a one-command test runner (`bin/run-tests.sh`, source repository only).

### Known limitations
- Not run in a real browser, on a live multisite network, with Elementor itself or with ACF Pro itself; the development log in the source repository lists every gap.
- Importing with "update" has no automatic undo (export first).
- Values are not part of an export file.
