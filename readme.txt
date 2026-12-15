=== Nsol Custom Fields ===
Contributors: naumananwar
Tags: custom fields, repeater, custom post types, options page, acf alternative
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Custom fields, repeaters, flexible content, post types, taxonomies, options pages and blocks, with a one-click import from Advanced Custom Fields.

== Description ==

Nsol Custom Fields lets you add structured content to WordPress without writing a plugin for each site.

* **35 field types**: text, number, range, email, URL, password, select, checkbox, radio, button group, true / false, image, file, gallery, WYSIWYG, oEmbed, link, post object, page link, relationship, taxonomy, user, Google map, date, date time, time, colour picker, message, accordion, tab, group, repeater, flexible content and clone.
* **Field group builder** with conditional logic, nesting up to 8 levels and location rules for posts, taxonomies, users, comments, menu items, options pages, blocks and WooCommerce products.
* **Custom post types, taxonomies, options pages and Gutenberg blocks** defined in the admin or in code.
* **Developer API**: `nsol_get_field()`, `nsol_update_field()`, `nsol_have_rows()`, `nsol_get_option()`, relationship queries, HTML helpers for field groups, a REST API and a documented hook for every extension point.
* **Same storage as ACF**: a value is saved under its field name and the field key under `_name`, so existing data keeps working.
* **ACF migration**: import field groups, post types, taxonomies and options pages from ACF Free or Pro. Previews, dry runs, resumable runs, a report, and rollback. ACF's own data is never written.
* **Export / import** your configuration as JSON.
* **Fast with large repeaters**: rows are written in a few queries instead of thousands.
* **WooCommerce** (product fields, REST) and **Elementor** (dynamic tags) integrations that switch on when those plugins are active.

= Who is it for? =
Developers and agencies who want one field toolkit, and sites that want to leave Advanced Custom Fields without losing data.

= Privacy =
The plugin stores nothing about visitors and makes no external requests of its own. The Google Map field loads Google's scripts in the admin only when you enter an API key; the oEmbed field asks the embed provider for a preview from your server.

= Documentation =
Guides for installation, every screen, every field type, blocks, WooCommerce and Elementor, the developer API, hooks, export / import, migration, security and troubleshooting are in the plugin's `docs` folder.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/nsol-custom-fields/` or install the ZIP from Plugins, Add New, Upload Plugin.
2. Activate it. A **Custom Fields** menu appears.
3. Add a field group, choose where it appears, and read the values in your theme with `nsol_get_field( 'name' )`.
4. Coming from ACF? Back up your database, then use **Custom Fields, Import / Migration**.

Requires WordPress 6.5 and PHP 8.1.

== Frequently Asked Questions ==

= Will my ACF data keep working? =
Yes. Values are stored the way ACF stores them. Import the field groups with their original keys and names and existing values read as before. Back up first and use the preview and dry run.

= Can I remove ACF afterwards? =
Yes. Nothing in this plugin calls ACF.

= Does uninstalling delete my values? =
Never. Deleting the plugin removes its configuration only when you tick that option in Settings.

= Are there template functions with the ACF names? =
No. The functions are prefixed (`nsol_get_field()` and so on) so they cannot clash with ACF if both are active.

= Does it work with the block editor? =
You can register blocks with fields. The block editor integration was tested with mocked editor data, not in a real browser session; test your blocks on your own site.

= Does it work on multisite? =
It handles network activation and new sites, and uninstall visits every site. Multisite was reviewed in code, not on a live network.

== Changelog ==

= 1.0.0 =
* First release. See CHANGELOG.md for the full list.

== Upgrade Notice ==

= 1.0.0 =
First release.
