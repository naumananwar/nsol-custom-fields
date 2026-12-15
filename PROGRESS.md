# Development Progress

| Phase | Status |
|---|---|
| 1 Foundation | complete |
| 2 Field Group Builder | complete |
| 3 Basic Field Types | complete |
| 4 Advanced Field Types | complete (see "Not verified" below) |
| 5 Custom Content Management (CPT, taxonomies, options pages, blocks, other edit screens) | complete (see "Not verified" below) |
| 6 Developer API | complete (see "Not verified" below) |
| 7 Elementor and WooCommerce | WooCommerce complete; Elementor written but only tested against stand-ins (see "Not verified") |
| 8 ACF Migration Engine | complete (see "Not verified" below) |
| 9 Testing and Optimization | complete (see "Not verified" in the Phase 9 notes) |
| 10 Final Release | complete (see "Not verified" in the Phase 10 notes) |

## Phase 10: Final Release (complete)

### Built
- **Version 1.0.0**, identical in the plugin header, `NSOL_CF_VERSION`, `readme.txt` (Stable tag and changelog), `CHANGELOG.md` and `package.json` (`ReleaseTest`, shown to fail when one drifts).
- **Licensing**: `LICENSE` (GPL-2.0, full text), GPL headers, `NOTICES.md` (no third-party code is bundled; no services contacted by the plugin itself).
- **`readme.txt`** in WordPress.org format (checked: required fields, at most 5 tags, short description under 150 characters), `CHANGELOG.md`.
- **Translations**: `languages/nsol-custom-fields.pot` with 1,000+ strings from PHP and JavaScript.
- **Documentation** (spec section 22): `docs/INSTALLATION.md`, `USER-GUIDE.md`, `FIELD-TYPES.md` (generated from the registry by `bin/generate-field-docs.php`, test fails if a type is missing), `MIGRATION.md`, `API.md`, `HOOKS.md`, `EXPORT-IMPORT.md`, `BLOCKS.md`, `INTEGRATIONS.md` (Elementor, WooCommerce), `SECURITY.md`, `TROUBLESHOOTING.md`, `docs/examples/`.
- **Packaging**: `bin/build-zip.sh` builds `dist/nsol-custom-fields-1.0.0.zip` (about 400 KB, 226 files) from `.distignore`: no `node_modules`, `vendor`, tests, sources of the scripts, or development logs. The plugin has its own autoloader, so the ZIP needs no Composer.

### Verification of the ZIP
The ZIP was extracted over the development folder on the test site (which was moved aside and restored afterwards), activated, and smoke tests 2 to 9 and export / import were run against the extracted package: all pass, with no `vendor` folder present. Smoke 7 reports one failure there only because the Elementor stand-in file lives in `tests/`, which was not copied into the package (it passes in the development folder).

### Not verified (honest gaps)
- Everything in the Phase 9 gaps still stands: no real-browser run, no live multisite network, no Elementor or ACF Pro installed, no independent security audit.
- **Not installed through the WordPress "Upload Plugin" screen** (needs a browser session); installed by extracting the same ZIP. **Not submitted to WordPress.org**, so its automated plugin check has not run. The `Contributors` line in `readme.txt` (`naumananwar`) must be changed to the real WordPress.org username.
- No screenshots, banner or icon were made (no browser to capture the screens); WordPress.org listings need them.
- The translation file is a template; no translations exist yet.

## Phase 9: Testing and Optimization (complete)

Docs: `docs/SECURITY.md`, `docs/HOOKS.md`, `docs/EXPORT-IMPORT.md`, `docs/TESTING.md`.

### Built
- **Benchmark** `tests/perf/profile.php` (50 groups / 1,005 fields / 300-row nested repeater).
- **Large repeaters**: bulk meta writer (`Storage/MetaBatch`, buffered in `ValueStore::batched`) that fires the same WordPress hooks and falls back to core when a plugin short-circuits the meta filters. 300 rows: write 9,007 queries / 4,067 ms -> 17 / 80 ms; delete 6,004 / 378 ms -> 16 / 45 ms.
- **Configuration cache**: persistent fallback (non-autoloaded option stamped with revision and plugin version) when there is no persistent object cache; first field read 7 queries / 14.5 ms -> 4 / 8.5 ms. Purged on uninstall.
- **Lazy field types**: no type class loads until used. Fixed a latent bug: `all()` returned types in first-use order, not registered order.
- **Security audit and fixes**: relation user search no longer matches logins or emails and only lists authors for users without `list_users`. Static rules (`SecurityAuditTest`, 11) and a JavaScript sink allow-list; dynamic tests (`tests/smoke/phase9.php`): REST permission matrix over every route and method as anonymous / subscriber / contributor, XSS fuzz of every field type, SQL-injection fuzz, hostile and oversized definitions.
- **Compatibility**: PHP 8.1 scan for later syntax and functions (`CompatibilityTest`), scan of every WordPress function the plugin calls against its `@since` (nothing newer than 6.5: `tests/compat/wp-since.php`), blog switches in multisite code are restored even when the work throws.
- **Accessibility checks** in Jest (`__utils__/a11y.js`, itself tested): every control labelled, buttons and links named, no duplicate ids or dangling label / aria references, table headers, progress bar value, image alt, no positive tabindex. Run over the group builder (list, editor, open field), all four definition editors and every step of the migration wizard.
- **`bin/run-tests.sh`**: lint, PHPUnit, Jest, build, smoke 2 to 9, export / import smoke, WordPress compatibility scan. Finds the Local MySQL socket by itself. `--fast` skips WordPress.
- **Spec items that no phase had covered**: native **Export / Import** (section 19: versioned JSON for groups, individual fields, post types, taxonomies, options pages and blocks, preview, skip / update / duplicate, `nsol_export()` / `nsol_import()`) and the **hook reference** (section 20: `docs/HOOKS.md`, with a test that fails when the code and the page disagree).

### Verification
| Suite | Result |
|---|---|
| PHP unit | 322 tests, 2,841 assertions |
| Jest | 273 tests |
| Smoke 2 / 3 / 4 / 5 / 6 / 7 / 8 | 100 / 187 / 137 / 115 / 140 / 167 / 149, all pass |
| Smoke 9 (`tests/smoke/phase9.php`) | 91 assertions, run twice |
| Export / import smoke | 107 assertions, run twice |
| Mutation checks | bulk writer not firing "added", not deleting, cache ignoring the plugin version: each fails a smoke assertion |

### Bugs found and fixed during Phase 9 (by the tests)
- `FieldTypeRegistry::all()` order; relation user search leaks (above).
- `Cache::purge_persisted()` deleted rows behind WordPress' back, so the option cache still answered afterwards (now `delete_option()`).
- A test fixture for user search assumed a login could be searched (it cannot any more); the Phase 3 fixture now grants `list_users`.
- Multisite loops now restore the blog in a `finally`.

### Not verified (honest gaps)
- **No real-browser run.** Screens are covered by jsdom tests, rendering tests and REST tests. The accessibility checks are a simplified accessible-name and structure check, not a screen reader and not axe; colour contrast and keyboard order were not tested. The Export / Import screen is server-rendered and covered by markup checks, not by a browser.
- **No real multisite and no wp-phpunit run**: both need installations that were not downloaded. Multisite code paths are checked statically only.
- **Elementor** is still tested against stand-ins; **ACF Pro** was never run (its storage was written as Pro stores it).
- **Performance numbers are from one machine** (no persistent object cache); compare runs of `tests/perf/profile.php`, not machines.
- **Security checks are the author's own**, not an independent audit or penetration test.
- **Export / import**: no automatic undo for "update" (the screen says to export first); values are not exported; individual fields are added at the top level of a group.
- Uploading through a real browser form (`$_FILES`) was tested up to the parts PHP's CLI allows (`is_uploaded_file()` cannot be true there): errors, type and size checks; the happy path was tested through the same code with the file contents.

## Phase 8: ACF Migration Engine

User guide and technical notes: `docs/MIGRATION.md`.

### Built
- **Sources** (read only): ACF field groups, post types, taxonomies and options pages straight from ACF's database rows (works with ACF deactivated), PHP-registered groups (while ACF runs), local JSON folders (offered by id, never by path), pasted / uploaded exports. Serialized data is decoded without objects.
- **Mapping engine**: ACF fields to this plugin's fields with keys, names, labels, instructions, required, wrapper, conditional logic, nesting, flexible layouts (keys, names, display, limits) and every setting with an equivalent; unsupported field types, unsupported settings and unsupported location rules are reported, never hidden. A location rule that cannot be carried over drops its whole AND group (so a group never shows in more places); a group left with no location is imported inactive.
- **Import** with conflict modes skip / update (merge, keeps fields that exist only here) / duplicate (inactive copy, new keys); post types, taxonomies, options pages; individual fields into a chosen group.
- **Data**: no value conversion is needed (same storage layout), so the migration checks it instead: batched read-only scan of post / user / term / comment / option references, recognised versus unrecognised keys, integrity problems (deleted attachments, missing related posts / users / terms, undefined flexible layouts), options page values copied to this plugin's options (reference-aware, ACF's rows untouched), optional addition of missing `_field` references (add only).
- **Safety**: backup confirmation required for real runs (enforced by the server), dry run, preview validated with the real save rules, batches with progress, state saved after every item, resume after interruption, cancel, ledger and rollback, history, JSON report with the verification comparisons.
- **UI**: Import / Migration screen (overview, choose, preview, run with progress bar, report, history) and REST API under `/nsol/v1/migration`.
- Compatibility fix found on the way: composite keys of cloned fields now use ACF's format (`{clone key}_{original key}`), so references ACF wrote for clones resolve here.

### Verification
| Suite | Result |
|---|---|
| PHP unit | 300 tests, 1932 assertions (26 new: mapping, locations, sources, serialisation, runner phases) |
| Jest | 264 tests (50 new for the migration screen) |
| Smoke 2 to 7 | all pass (no regressions) |
| Smoke 8 (`tests/smoke/phase8.php`) | 149 assertions against the real ACF plugin and the site's real ACF data; run twice |
| Mutation checks | migration deleting ACF's rows, widening a location rule, skip overwriting, missing backup gate, rollback not deleting, integrity check, clone key format, run loop retrying a failed run: each breaks a test |

Highlights of what smoke 8 proves against real ACF: ACF Free creates the fixtures and is the reference for what each value reads as, 21 field types read identically through this plugin and through ACF's own `get_field()`; the site's own ACF data (about 25,000 reference rows) is byte-identical after a dry run over all of it, after a real import and after a rollback; interruption and resume do not import anything twice; rollback removes everything it created and restores what it changed.

### Bugs found and fixed during Phase 8 (by the tests)
- Cloned field composite keys did not match the keys ACF writes, so references ACF saved for clones would never have resolved. Fixed (Phase 4 tests updated).
- The run screen retried a run the server had marked interrupted by itself, which would have hammered a persistent error forever; and a cancel could be overwritten by a step still in flight. Both fixed.
- ACF registers its own post types while active, so "already registered by another plugin" would have rejected the very post types being migrated. Definitions that come from ACF's own database are now allowed through; real collisions with other plugins are still refused.
- The ledger needed to hold the previous version of changed things; schema version 2 adds a `payload` column.
- Test-side: my own cleanup orphaned field posts; several assertions were corrected.

### Not verified (honest gaps)
- **ACF Pro was not run.** Free 6.8.10 is active on the site and Pro 6.2.7 cannot run beside it. Repeater, flexible content, gallery, clone and options page data were written to the database the way ACF Pro stores them (checked against Pro's source) and read back; a live Pro site has not been migrated.
- **No browser run**: the migration screen is verified by Jest (server calls mocked) and the REST API against the real server.
- Values saved under a custom options page post ID are not copied.
- "Duplicate" copies definitions, not values.
- Groups registered in PHP can only be read while ACF is active.
- No WP-CLI command (large sites use the REST/AJAX steps).

### Deliberate scope decisions
- Existing values are never rewritten: with identical storage, importing the definitions with their original keys and names is what keeps them working; the data steps verify and (optionally) add missing reference rows.
- Options page values are copied to this plugin's prefix rather than read in place, so editing them here never changes ACF's rows.
- Import / Export of this plugin's own format (spec item 19) belongs to a later phase.

## Phase 7: Elementor and WooCommerce

### Built
- **WooCommerce** (details in `docs/INTEGRATIONS.md`): location rules for product type, product category (sub categories included), variation, and variation parent category; fields in the Product data panel (General, pricing, Inventory, Shipping, Advanced, or a tab of their own) saved with the product; variation fields saved by WooCommerce's own variation save, errors shown in WooCommerce's notice; product category fields; front end output (Additional information rows, own tab, after summary, after cart) with a safe HTML renderer; `nsol_get_group_html()` / `nsol_the_group()`; `nsol_fields` on products, variations and categories in the WooCommerce REST API (all or nothing, same exposure rules as the values API).
- **Elementor**: ten dynamic tags (text, number, colour, URL, image, gallery, relationship, user, taxonomy, repeater / flexible / group sub field), reading the current object, the post author, an archive's term or author, or an options page. Registered only when Elementor asks for tags, so the plugin works without it.
- Shared REST logic extracted into `FieldAccess` (used by the values API and WooCommerce); the Phase 6 smoke test guarded the refactor.
- New group settings `wc_panel` and `wc_output` (builder shows them only when WooCommerce is active).

### Verification
| Suite | Result |
|---|---|
| PHP unit | 274 tests, 1767 assertions (8 new: Elementor source, rule gating, group settings) |
| Jest | 214 tests (5 new: variation event wiring in the real `fields.js`) |
| Smoke 2 to 6 | all pass (no regressions) |
| Smoke 7 (`tests/smoke/phase7.php`) | 167 assertions against the real database and real WooCommerce 11.1.2; run twice; verifies and sweeps its own data |
| Mutation checks | rule gating, user tag property whitelist, variation save capability, REST validation, panel groups shown twice: each breaks tests |

### Bugs found and fixed during Phase 7 (by the tests)
- A product category rule also matched the variation screen, so a group meant for the product page would have appeared on every variation. Variations now have their own parent-category rule.
- "Is not equal to" on a WooCommerce rule matched every post and page. Rules can now say they only apply to some objects (`applies()`).
- My first smoke cleanup missed records created by a failing (mutated) run; it now sweeps by title before and after.

### Not verified (honest gaps)
- **Elementor is not installed on the test site** (only Elementor Pro, inactive). The tags run against stand-ins for Elementor's base classes, written from the documented API and Elementor Pro's own ACF tags. Whether a real Elementor lists and renders them, and the v4 atomic editor, are unverified.
- **No browser run**: the Product data panels, the tab, variation fields loaded by AJAX and their scripts are verified through server output, hooks, save paths and a Jest test of the event wiring.
- Product type / category changed in the form but not yet saved applies the old rules until saved.
- Classic product screen only (not WooCommerce's block-based product editor).
- `nsol_fields` is not in WooCommerce's published REST schema.
- Shop page output verified through WooCommerce's hooks, not rendered in a theme.

### Deliberate scope decisions
- "Product options" is delivered as the Product data panels plus options pages for store-wide settings (existing), not a separate system.
- "Dynamic repeater data" in Elementor is one sub field of one row (or the row count): Elementor has no loop over arbitrary data in its tags.
- Individual products use the existing Post rule; variations of an individual product are not targetable separately.

## Phase 6: Developer API

### Built
- **Functions** (`src/Api/functions.php`, reference in `docs/API.md`): `nsol_get_field`, `nsol_the_field`, `nsol_get_fields`, `nsol_update_field`, `nsol_delete_field`, `nsol_get_option` / `_the_option` / `_update_option`, `nsol_have_rows`, `nsol_the_row`, `nsol_get_sub_field`, `nsol_the_sub_field`, `nsol_get_row`, `nsol_get_row_index`, `nsol_get_row_layout`, `nsol_reset_rows`, `nsol_get_field_object(s)`, `nsol_get_field_groups`, `nsol_register_field_group`, `nsol_get_related_query`, `nsol_get_posts_referencing`.
- **Objects**: current post, post ID, `user_N`, `term_N`, `comment_N`, `option`, WordPress objects, current block.
- **Loops**: a tested state machine (`RowLoop`): repeaters, flexible content (layout names), unlimited nesting, loop again after finishing, reset after `break`.
- **Escaping**: `nsol_the_field` / `nsol_the_sub_field` escape by field type (text escaped; HTML types through `wp_kses_post`; URLs for images and files).
- **Relationships**: ordered query for a relationship field; reverse lookup with an exact check after the SQL narrowing.
- **REST** (`/nsol/v1/values/...`): read and write values of posts, users, terms, comments and options pages, with a permission matrix, the edit-screen sanitise + validate pipeline, all-or-nothing writes (422 with per-field errors), conditional-logic skips reported, password fields never exposed, WordPress objects reduced to public properties.

### Verification
| Suite | Result |
|---|---|
| PHP unit | 266 tests, 1679 assertions (17 new: loops incl. nesting, escaping, input mapping) |
| Jest | 209 tests (unchanged) |
| Smoke 2 to 5 | all pass (no regressions) |
| Smoke 6 (`tests/smoke/phase6.php`) | 140 assertions against the real database; run twice; verifies its own cleanup |
| Mutation checks | output escaping, loop clean-up, post write permission, password exposure, all-or-nothing writes: each breaks at least one test (loop clean-up as a crash, not an assertion) |

### Not verified (honest gaps)
- The REST API was exercised in-process (`rest_do_request`) with each role, not over HTTP with real authentication headers or application passwords.
- Elementor and WooCommerce consume this API from Phase 7 (see that phase's notes for what was and was not verified).
- `nsol_get_posts_referencing()` is bounded (default 2000 candidate posts, filterable); very large sites should add a lookup table. Meta is scanned with LIKE.
- `nsol_update_field()` does not validate or check capabilities (same as ACF); use the REST route for untrusted input.
- Loops over the same sub field name inside itself cannot be told apart (documented).
- Inside a loop `nsol_get_field()` still reads the post, not the row; use `nsol_get_sub_field()`.

### Deliberate scope decisions
- REST reads of options pages need the page's capability by default; sites that want public options (headless) opt in per page with the `nsol/rest_option_public` filter. Writes always need the capability.
- REST uses names (like the PHP API), converted to field keys server side, so clients never need keys.
- Field type 36 "Block": block integration (Phase 5) is the deliverable (decided with the user).

## Phase 5: Custom Content Management

### Built
- **Definitions engine**: one schema per kind (post types, taxonomies, options pages, blocks) drives the sanitising, defaults, validation and the admin form. Stored in internal post types; registrations from code (`nsol_register_*`, block.json) are read-only and win over stored ones.
- **Post types and taxonomies**: full argument set, generated or custom labels, reserved and foreign keys rejected (never silently shortened), REST exposure, archive and rewrite settings, rewrite rules flushed on the next request.
- **Options pages**: top level, sub pages (nested section), core menus and post type menus as parents; ordering by position; redirect to the first sub page; orphans and parent cycles still shown; per-page capability; nonce-protected save; values in `wp_options` under `nsol_opt_` (not autoloaded).
- **Blocks**: server-registered blocks with a field form in the editor (sidebar or in the block), server-side preview, ACF-shaped data in the block attributes, inner blocks, templates (theme `nsol-blocks`, absolute paths from code only) or a render callback, block.json loader.
- **Other edit screens**: users (add and edit), terms, comments, menu items, attachments, each with its own location rules; rules only match their own screens.
- **Admin UI**: React definitions manager (list, search, edit, duplicate, activate, delete) and dashboard cards.

### Verification
| Suite | Result |
|---|---|
| PHP unit | 249 tests, 1619 assertions |
| Jest | 209 tests (definitions manager, block editor, fields, builder) |
| Smoke 2, 3, 4 | 100, 187, 137 assertions, all pass (no regressions) |
| Smoke 5 (`tests/smoke/phase5.php`) | 115 assertions against the real database; run twice in a row; verifies its own cleanup |
| Mutation checks | template path traversal, rule screen scoping, options save capability, block route permission: each breaks at least one test |

### Bugs found and fixed during Phase 5 (by the tests)
- A post type, taxonomy or options page key longer than its limit was silently shortened (the saved key would differ from what was typed). It is now rejected.
- `NavMenuItemRule` read an undefined index when the context had no menu item.
- Test harness issues only (teardown of an unmounted root; overlapping `act` calls); no product change.

### Not verified (honest gaps)
- **No real browser run.** The admin screens, the React definitions manager and the block editor integration were verified with Jest (jsdom, mocked WordPress packages) and with real server responses, never inside a live block editor. The first manual pass in the editor may find integration issues (for example sidebar layout or `useBlockProps` details).
- **Field type 36 "Block"**: decided with the user that the Gutenberg block integration is the deliverable for this item; no separate field type is built.
- The **Widget screen** is deliberately not supported: block-based widgets cover it through blocks. Documented as deferred.
- Fields on the **attachment screen** work on the full edit page only; the media modal is not supported.
- A block's **inner blocks are not shown in the server preview** (the preview renders the template without them); they are edited in place.
- **User role change on the same save** evaluates the role the user had before the save.
- Rewrite rules are flushed on the next request after a change, by design; the first front end request after saving a post type pays for it.
- Still pending from earlier phases: wp-phpunit and multisite tests (need a test database).

### Deliberate scope decisions
- Definitions made in the admin cannot name an absolute template path or a path leaving the theme folder; only code registrations can (code is already trusted).
- A code registration with the same identifier as a stored one wins, and the stored one cannot be edited into a clash.
- Menu levels: WordPress menus have two levels, so a third-level options page is listed under its top level page.
- Example registrations: `docs/examples/register-content.php` (verified to load).

### Running the tests
```bash
vendor/bin/phpunit
npm test
npm run build                           # builder, fields, definitions and blocks bundles
S="$HOME/Library/Application Support/Local/run/<id>/mysql/mysqld.sock"
php -d "mysqli.default_socket=$S" "$(which wp)" --path=<site> eval-file wp-content/plugins/nsol-custom-fields/tests/smoke/phase5.php   # also phase2.php, phase3.php, phase4.php
```

## Phase 4: Advanced Field Types

### Built
- **Group, Repeater, Flexible Content, Gallery, Clone** (35 of the 36 field types; the 36th, "Block", is delivered as the Gutenberg block integration in Phase 5).
- **Storage identical to ACF**, so existing data is readable without conversion and migration (Phase 8) can leave rows where they are:

  | Field | Meta layout |
  |---|---|
  | group | `{name}` = `''`, members `{name}_{sub}` |
  | repeater | `{name}` = row count, values `{name}_{i}_{sub}` |
  | flexible content | `{name}` = ordered list of layout names, values `{name}_{i}_{sub}`, rows read back as `['acf_fc_layout' => layout, ...]` |
  | gallery | list of attachment IDs |
  | everything | `_name` holds the field key, at every depth (`slides_2_buttons_0_label`) |

- **Tree-aware value layer** (`FieldValueIO`): read, write and delete for any nesting depth, on posts, users, terms, comments and options. Repeater/flexible writes are replace-style and return the meta names they wrote, so rows that no longer exist are removed precisely (values and references, nested rows included) while unrelated keys with a similar prefix are untouched. Groups merge. Row limit per field (`nsol/max_rows`, default 5000).
- **Clone**: reuses whole groups or single fields. Seamless (copies appear in place, optional name/label prefix) or group display (a group named after the clone). Resolved at runtime; stored definitions stay unexpanded, so editing a source updates every clone. Copies get composite keys, conditional logic between copies is re-pointed, nested clones expand, circular references are rejected at save with the chain in the message (`CloneGuard`) and are skipped defensively at read time (`CloneResolver`).
- **One field renderer** (`FieldRenderer`) used by the metabox and by every container, so a field looks and behaves the same at any depth; input names follow the path (`nsol_cf[rep][row-3][buttons][row-0][label]`).
- **Edit-screen script**: rows (add, remove, duplicate with nested rows and widget state, collapse, move, drag sort from the handle, min/max, row titles, flexible layout menu with per-layout limits), gallery (media modal, sort, min/max, prepend/append), WYSIWYG editors inside rows (created and re-created as rows move). New rows are cloned from inert `<template>` elements, so no AJAX round trip is needed.
- **Validation**: nested required fields, per-row conditional logic, row and layout minimum/maximum, unknown layouts dropped; errors carry the container and row number (`Slides, row 2: Title is required.`).
- **Builder UI**: unlimited nesting in the field list, layouts editor for flexible content (add, rename, reorder, duplicate, delete, min/max, display, fields per layout), "collapsed row title" picker, clone settings.

### Verification
| Check | Result |
|---|---|
| PHPUnit | **221 tests / 1276 assertions pass** (field tree, clone expansion and cycle guard, every container's sanitise/validate/prepare/format, normaliser for nesting, layouts, depth, limits) |
| Jest (jsdom) | **168 tests pass**. Row and editor behaviour is tested against **markup generated by the real PHP renderer** (`tests/fixtures/generate-markup.php`) so JS and server cannot drift. Builder tests cover nested lists, layouts, type changes, duplication. |
| Phase 4 WP-CLI smoke on the Local site | **137 assertions pass**, cleans up fully. Includes exact meta layout, reading hand-written ACF-shaped data, shrink/reorder/delete cleanup, browser-style submit pipeline, all clone modes, cycle rejection, deleting a clone source, duplicate of a complex group, options/user/term storage, a 300-row nested repeater, REST nested payload, nested asset collection. |
| Phase 2 and 3 regression smoke | 100 / 100 and 187 / 187 |
| Mutation checks | Breaking the min-row guard (JS) and stale-row cleanup (PHP) is caught by the tests (1 Jest and 14 smoke failures). |

### Bugs found and fixed during Phase 4 (by the tests)
- Duplicating a group whose fields use conditional logic failed validation: every key was regenerated but the rules still pointed at the old keys (latent since Phase 3). Keys and rules are now remapped together, also inside nested fields and layouts.
- `Values::get_all()` returned `null` for every value because `ObjectRef::from()` did not accept an `ObjectRef` (latent since Phase 2; earlier tests only checked the names).
- After duplicating a row, conditional logic did not re-evaluate (the "values changed" event fired above the logic container).
- The gallery's state copy (used when duplicating a row) built items but never inserted them.
- Flexible content layout "display" was saved but never applied.
- Input ids are now derived from the full input path (`nsol-cf-nsol_cf-{key}`), which keeps them unique at any depth; earlier tests that assumed the old format were updated.

### Not verified (honest gaps)
- **No real-browser run** (still no administrator login for the agent). Verified in jsdom with mocks: native drag and drop, the real WordPress media modal (multi-select), TinyMCE being torn down and recreated when rows move, `wpColorPicker` in cloned rows, and visual layout/CSS (table/row layouts, collapsed rows, tabs).
- wp-phpunit integration tests and multisite: still need a test database / multisite install.
- Performance was measured with a 300-row nested repeater on a local machine (see smoke test output); rows are rendered all at once, so repeaters with thousands of rows will make the edit screen slow. There is no row pagination.

### Deliberate scope decisions
- **No AJAX row loading**: rows are cloned client-side from templates, which keeps the server stateless and avoids a request per row. Revisit only if edit screens with very large repeaters prove too heavy.
- **Containers cannot be the subject of a conditional rule**, nor can message/tab/accordion; a sub field's logic can only see siblings in its own row/layout (enforced by the normaliser and hidden in the builder).
- **A hidden field counts as empty for the fields that depend on it** (identical in PHP and JS).
- **Group** merges on programmatic update; **repeater** and **flexible content** replace all rows.
- **`save_terms` / `load_terms` of the Taxonomy field apply to top-level fields only**; inside rows the field stores its term IDs like any other value.
- Row titles for collapsed rows use the chosen sub field or the first text-like one; no custom title templates.
- Clone targets can be any well-formed key, so groups registered in code or imported later can be cloned; unresolved targets are skipped.

### Running the tests
```bash
vendor/bin/phpunit                      # PHP unit tests
npm test                                # Jest
npm run build                           # build/builder.js and build/fields.js
wp eval-file wp-content/plugins/nsol-custom-fields/tests/fixtures/generate-markup.php   # after changing row/container markup, then npm test
S="$HOME/Library/Application Support/Local/run/<id>/mysql/mysqld.sock"
php -d "mysqli.default_socket=$S" "$(which wp)" --path=<site> eval-file wp-content/plugins/nsol-custom-fields/tests/smoke/phase4.php   # also phase2.php, phase3.php
```

## Phase 3: Basic Field Types (complete)
27 field types, conditional logic (shared PHP/JS engine verified against one fixture file), validation, media integration, relation search and oEmbed REST endpoints, edit-screen script, builder support. 187-assertion smoke test. Honest gaps and decisions are recorded in the Phase 3 notes of FEATURES.md: native date inputs (no display format), no image crop, password stored in plain text, taxonomy picks existing terms only.

## Phase 2: Field Group Builder (complete)
Field groups as custom post types, location rules for post screens (other screens arrive with their phases), repository with stable field IDs, value store and API, REST, metabox, React builder. 100-assertion smoke test.

## Phase 1: Foundation (complete)
Bootstrap, autoloading, settings, logger, cache, capabilities, storage key contract, internal post types, migration tables, activation/uninstall with multisite handling, dashboard, settings page. Menu entries are added only when their screen exists. Uninstall removes configuration only when enabled; saved field values are never deleted. Running WP-CLI against Local needs the site's MySQL socket (command above).
