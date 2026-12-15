# Security notes

What the plugin does to keep a site safe, and how that is checked. Report problems to the plugin author.

## Rules the code follows

- **Every REST route has a permission callback**, and none is `__return_true`. Management routes need the plugin
  capability (`manage_options` unless filtered with `nsol/capability`). Value routes follow WordPress' own capabilities for the
  object (read a post you may read, edit a post you may edit); options pages use their own capability. Filters
  `nsol/rest_can`, `nsol/rest_field_visible` and `nsol/rest_option_public` can only be used by site code.
- **Every state-changing screen action checks a nonce and a capability**: saving values on edit screens, options pages, settings,
  export / import, migration, REST writes (cookie authentication needs the REST nonce).
- **Output is escaped where it is printed** (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post` for editor content). The few places
  that set HTML in JavaScript are listed in a test and reviewed one by one.
- **SQL with a variable is prepared** or carries a written justification (identifiers come from WordPress itself).
- **Input is validated and sanitised on the server** by the field type, whatever the browser sent. Definitions (groups,
  post types ...) go through one normaliser whether they come from the builder, REST, an import file or the ACF migration.
- **Files**: the plugin writes no files. It reads uploaded JSON (extension, size and upload checks), theme `block.json` and
  ACF JSON (real path inside an allowed folder, size capped, symlinks refused). Block templates are included only from the
  theme or a path a code registration gave.
- **No unserialisation of untrusted data** except the single reviewed spot with `allowed_classes => false`.
- **Network**: only `wp_safe_remote_get` (oEmbed preview), which refuses internal addresses.
- **Users**: the relationship and user fields only offer people the current user may see (the user search matches display names,
  never logins or emails, and without the `list_users` capability lists only authors).
- **Limits**: definitions nested too deep or with too many fields, over-large rows and oversized request bodies are refused.

## How it is checked

| Check | Where |
|---|---|
| 11 static rules over the whole source (dangerous functions, file access, superglobals, SQL, REST permissions, prefixes, unserialise, include / extract). Shown to fail on planted bad code. | `tests/Unit/SecurityAuditTest.php` |
| JavaScript HTML sinks against a reviewed allow-list | `assets/src/js/__tests__/security.test.js` |
| Live REST permission matrix over every route and method as anonymous, subscriber, contributor | `tests/smoke/phase9.php` |
| XSS fuzz: every field type rendered with hostile labels, instructions, settings, choices, values and errors, then parsed | `tests/smoke/phase9.php` |
| SQL injection fuzz of REST parameters and API names, including time-based payloads | `tests/smoke/phase9.php` |
| Hostile import files (script text, serialised objects, bad keys, other groups' fields, deep and oversized JSON) | `tests/smoke/phase9-importexport.php` |

## Honest limits

These are checks written and run by the plugin's author, not an independent audit. They did not include a real browser, a
penetration test, or an installation with a hostile theme or plugins. The source repository has a one-command runner (`bin/run-tests.sh`) for all of the checks above.
