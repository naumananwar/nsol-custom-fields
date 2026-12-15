# Testing

```bash
bin/run-tests.sh          # everything (needs the site's database to be running)
bin/run-tests.sh --fast   # lint, PHPUnit and Jest only
```

| Layer | What it covers | Where | Needs |
|---|---|---|---|
| PHP unit | Field types, normalisers, conditional logic, location matching, mapping, runner, API, security and compatibility rules, hook documentation | `tests/Unit` (stubs in `tests/stubs*.php`) | PHP |
| Jest | Builder, definitions editors, migration wizard, field scripts, accessibility checks, JavaScript security allow-list | `assets/src/js/**/__tests__` | Node |
| Smoke tests | Everything that needs real WordPress and a database: storage, REST routes and permissions, screens, migration against real ACF, bulk meta writes, cache, fuzzing, export / import. Each creates prefixed records and removes them, even on failure | `tests/smoke/phase*.php` via `wp eval-file` | WP-CLI, MySQL |
| Compatibility | WordPress functions used exist in 6.5; no syntax or functions newer than PHP 8.1 | `tests/compat/wp-since.php`, `tests/Unit/CompatibilityTest.php` | WP-CLI / PHP |
| Performance profile | Queries, time and memory for the things a request pays, with a 1,000 field fixture | `tests/perf/profile.php` (`wp eval-file`) | WP-CLI |

## Feature to test map

| Area | Tests |
|---|---|
| Foundation, settings, storage keys | PHPUnit, smoke 2 |
| Field group builder | Jest builder, smoke 2 |
| Basic and advanced field types | PHPUnit, Jest fields, smoke 3 and 4 |
| Post types, taxonomies, options pages, blocks, other edit screens | PHPUnit, Jest definitions, smoke 5 |
| Developer API and REST values | PHPUnit, smoke 6 |
| WooCommerce, Elementor | PHPUnit (stand-ins), smoke 7 (WooCommerce real, Elementor not installed) |
| ACF migration | PHPUnit, Jest migration, smoke 8 (real ACF Free) |
| Security | SecurityAuditTest, security.test.js, smoke 9 |
| Performance and caching | smoke 9, `tests/perf/profile.php` |
| Export / import | smoke `phase9-importexport.php` |
| Accessibility | Jest `a11y.test.js` and the screens' tests |

## Changing tests safely

A rule that never fails proves nothing: when adding one, break the code on purpose and watch it fail (the audit rules and the
smoke tests were checked this way).

On Local (localwp.com) the runner finds the MySQL socket by itself. Elsewhere set `NSOL_DB_SOCKET`.

## Not covered

A real browser, a real multisite network, wp-phpunit, Elementor itself, ACF Pro itself, and an independent security audit.
