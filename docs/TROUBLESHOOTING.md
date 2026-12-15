# Troubleshooting

**The plugin did not activate / shows a notice about PHP or WordPress.** It needs PHP 8.1+ and WordPress 6.5+.

**My fields do not appear on the edit screen.** Check the group is *active*, its **Location** matches (post type, template, role...),
and that the field type is not hidden by conditional logic. A group whose location was lost during an ACF import is imported
**inactive** on purpose.

**`get_field()` returns nothing.** Names must match exactly (and are case sensitive). Inside a loop use `nsol_get_field( 'name', $post_id )`.
For options pages use `nsol_get_option()`. For a user: `'user_5'`, a term: `'term_3'`. With the raw value only, pass `false` as the third argument.

**I renamed a field and the old values vanished.** Values live under the *name* they were saved with. Put the old name back, or rewrite the values.
Keys, not names, identify a field; do not change a key.

**A repeater saves slowly.** Large repeaters are written in bulk (a few queries). If a plugin hooks `add_post_metadata` the writes fall back to
one row at a time on purpose; filter `nsol/bulk_meta_writes` to force it either way (`docs/HOOKS.md`).

**Saving a field group says a key already exists.** Field keys must be unique across all groups. Importing the same file twice uses *skip* by default.

**ACF import: something was left out.** The report lists every unsupported field type, setting and location rule with the reason.
See `docs/MIGRATION.md`.

**The Google Map field shows an error.** Add a Maps API key in *Settings* and enable the Maps JavaScript and Places APIs for it.

**Export / import file refused.** It must be a `.json` file of up to 5 MB written by this plugin (an ACF export goes through Import / Migration). A file from a newer plugin version asks you to update first.

**An import preview says "Cannot import".** The reason is next to the item: a field key that belongs to another group, a reserved post type key, an unknown field type, an invalid key.

**REST API 401 / 403.** Use cookie authentication with the `X-WP-Nonce` header, or application passwords. Values follow the permissions of the object; options pages need their capability (or the `nsol/rest_option_public` filter for reads).

**Logs.** *Custom Fields → Settings* lists the plugin's log; raise the level to *Everything* while investigating.

**Still stuck.** Run `bin/run-tests.sh` on a copy of the site if you are developing, and include the log and the versions of WordPress, PHP and the plugin in your report.
