# Migrating from Advanced Custom Fields

**Custom Fields → Import / Migration.** Works with ACF Free and ACF Pro. You can import and then deactivate ACF: nothing
outside the migration code calls ACF, so your fields, values and options keep working without it.

## The short version

1. **Back up your database.** (The page asks you to confirm before a real import.)
2. Open **Import / Migration**. The overview shows what was found.
3. Choose where to import from, what to import, and what to do when something already exists.
4. **Preview**: exactly what would happen, checked with the same rules a real import uses. Nothing is written.
5. Optionally run a **dry run** (the whole import without writing anything; it produces a full report).
6. **Import now**. Watch the progress bar. If the page closes or the server stops, the run is saved: **History →
   Resume** continues from the next unfinished item.
7. Read the **report** (original counts next to imported counts). Not happy? **Roll back this import**.

## How your data stays safe

- **ACF's data is never written.** The migration only reads ACF's field groups, fields, values and options. The test
  suite proves this on a real site: a checksum of every ACF related row (field group and field posts, post / user / term
  / comment meta, `options_*` rows) is identical before and after a dry run, a real import and a rollback.
- **Existing values are not converted or moved.** ACF stores a value as `name` and the field it belongs to as `_name`
  (the field key). This plugin stores values the same way, so once a field is defined here with its **original key and
  name**, every value already in your database works as it is: posts, users, terms, comments, repeaters, flexible
  content layouts, groups, clones, galleries and relationships.
- **Options page values are copied**, not moved: `options_name` becomes `nsol_opt_name` (rows of repeaters and groups are
  followed through their reference rows, so a field never takes the values of another field whose name starts with it).
  ACF's own rows stay.
- **Everything the migration changes here is recorded** (a ledger) so a rollback can undo it: created groups and
  definitions are removed, changed ones are restored from the saved previous version, copied options are removed (or
  restored), added references are removed.
- **Nothing is half-imported silently.** Items that cannot be imported say why. A group that fails does not stop the
  rest.

## What can be imported

| Source | Notes |
|---|---|
| ACF field groups stored in the database | Read straight from the rows, so it works whether ACF is active, deactivated or removed. |
| Field groups registered in PHP (`acf_add_local_field_group`) | Only while ACF is active (the registrations exist only while the code runs). |
| ACF local JSON folders (`acf-json`) | Offered by id from folders the site knows about (the theme's `acf-json`, ACF's own paths, and the `nsol/migration/json_dirs` filter). A folder can never be named by the browser. |
| A pasted or uploaded ACF export | Field group exports, and ACF 6 exports that also contain post types, taxonomies and options pages. Up to 5 MB. |
| Post types, taxonomies | From ACF 6 (database or JSON). |
| Options pages | From ACF Pro's options pages (database, JSON or PHP) and their values. |

Operations (choose any): field groups (all or picked), individual fields (added to a group you choose, or a new one),
post types, taxonomies, options pages, options page values, **check existing data**, **add missing field references**.
"Everything" is a preset.

## Field mapping

ACF field types map to the field type of the same name: text, textarea, number, range, email, URL, password, image, file,
WYSIWYG, oEmbed, select, checkbox, radio, button group, true/false, link, post object, page link, relationship, taxonomy,
user, Google map, date / date time / time picker, colour picker, message, accordion, tab, group, repeater, flexible
content, gallery, clone.

Kept exactly: field keys and names, labels, instructions, required, wrapper (width, class, id), conditional logic,
nesting at any depth, flexible content layouts (with their keys, names, labels, display, min and max), and every
setting this plugin has an equivalent for (limits, choices, return formats, defaults, placeholders, prepend / append,
repeater layout / button label / collapsed field, clone display and prefixes, file size limits (converted to MB) ...).

**Not carried over, and always reported** (never silently dropped):

- Field types this plugin does not have (for example `icon_picker`, or a field from an add-on). The field is left out;
  its saved values are untouched.
- Settings with no equivalent (for example WYSIWYG `delay`, date `display_format`, relationship `filters`). Only
  settings that actually carry a value are listed.
- Location rules this plugin cannot evaluate (post status, post template, current user, current user role, widget).
  A rule that cannot be carried over leaves out its whole AND group (so a group never shows in more places than it did
  in ACF). A group left with no location is imported **inactive**.
- Group settings: "hide on screen", the position "after the title" (shown below the editor).
- Options pages that save under a custom post ID (only the default `options` values are migrated).

## If something already exists here

| Mode | What happens |
|---|---|
| **Skip** (default) | Anything that already exists here is left exactly as it is. |
| **Update** | Refreshed from ACF. Fields that exist only here are kept. The previous version is saved for rollback. |
| **Duplicate** | Imported as a second, **inactive** copy with new keys, so nothing existing is touched and two live groups never define the same field name. |

A group whose fields already belong to a *different* group here is skipped (or refused under "update"): importing it
would take fields away from the other group.

## Existing data: checking and repairing

**Check existing data** reads the reference rows of posts, users, terms, comments and options in batches (read only),
and reports: objects and stored fields found, how many have a definition now, which field keys have none (belonging to
groups you did not import, or fields deleted in ACF), and **values that point at something that no longer exists**
(a deleted attachment, a relationship to a page that is gone, a user or term that no longer exists, a flexible
content layout that is not defined).

**Add missing field references** is optional and limited to the fields of the run: for a value that exists but has no
`_name` row it adds that row. It only ever adds; it never changes a value or an existing reference.

ACF's composite keys for cloned fields (`{clone key}_{original key}`) are recognised, so references ACF wrote for clones
resolve here.

## Resuming, history and rollback

- Progress is saved after **every item**; a run can be resumed after a closed tab, a timeout or an error.
- **History** lists every run (dry and real) with its result. From there: open the report, resume, roll back, or forget
  a run. Forgetting a run that could still be rolled back is refused (it would delete the record rollback needs).
- Rollback is not offered for dry runs (they change nothing) and works once per run.

## Verification report

Compared in the report: field groups (ACF versus imported, with skipped and failed counts), fields at all levels
(ACF versus imported, with the unsupported ones counted), existing ACF data versus what has a definition, options page
rows found versus copied, unsupported field types, failed records. Also: per group results, definitions imported, every
setting that could not be carried over, integrity problems found in the data, and the ledger summary. Download it as
JSON from the report screen.

## REST API

Everything the screen does is available at `/wp-json/nsol/v1/migration/...` (management capability required):

| Route | Does |
|---|---|
| `GET status`, `GET data-counts` | What ACF looks like; the slower data counts (cached 5 minutes). |
| `POST inspect` | What a source contains (for choosing groups and fields). |
| `POST preview` | The validated plan, nothing written. |
| `POST runs` | Create a run (`mode: dry` or `live`; a live run needs `backup_confirmed: true`). |
| `POST runs/{id}/step` | Do the next slice of work; repeat until `resumable` is false. |
| `GET runs`, `GET runs/{id}` | History; one run with its plan, results and report. |
| `POST runs/{id}/cancel`, `POST runs/{id}/rollback`, `DELETE runs/{id}` | Stop, undo, forget. |

Hooks: `nsol/migration/json_dirs` (folders the migration may read ACF JSON from) and `nsol/migration/before_item`
(`$phase, $offset, $run_id`; runs before each item, and throwing from it interrupts the run so it can be resumed).

## Honest limits

- **Tested against ACF Free 6.8.10 on a real site, with ACF Pro structures written the way ACF Pro stores them.** ACF
  Pro itself could not be run next to Free, so Pro's repeater, flexible content, gallery, clone and options pages were
  verified from their storage format (and Pro's own source), not from a live Pro. Try the dry run on a copy of a Pro
  site first.
- No browser run: the screen is covered by Jest tests with the server calls mocked and by REST tests against the real
  server, not by a real browser session.
- Values saved by ACF under a custom options page post ID are not copied.
- "Duplicate" copies definitions, not values (the values stay under the original names, which belong to the original
  group).
- Groups registered in PHP can only be read while ACF is active.
