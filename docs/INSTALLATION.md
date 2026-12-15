# Installation

## Requirements
- WordPress 6.5 or newer, PHP 8.1 or newer. (On an older setup the plugin shows a notice and does not load.)
- The database your WordPress version needs (the plugin adds two small tables and uses ordinary meta and options).
- The Elementor and WooCommerce integrations switch on by themselves when those plugins are active; neither is required.

## Install
**From a ZIP (Plugins → Add New → Upload Plugin):** upload `nsol-custom-fields-1.0.0.zip`, then **Activate**.

**By hand:** unzip into `wp-content/plugins/` so the folder is `wp-content/plugins/nsol-custom-fields/`, then activate it on the
Plugins screen. Nothing needs to be built or installed with Composer; the ZIP contains the compiled scripts.

**WP-CLI:** `wp plugin install nsol-custom-fields-1.0.0.zip --activate`

**Multisite:** activate per site, or **Network Activate** to install on every site (new sites get it too).

After activation a **Custom Fields** menu appears. The Dashboard shows what was found on the site and links to every screen.

## Update
Upload the new ZIP over the old one (WordPress offers to replace it), or replace the folder. Saved values and configuration
are not touched. The plugin checks its own version on load and upgrades its tables when needed.

## Deactivate and uninstall
Deactivating changes nothing in the database. **Deleting** the plugin removes its configuration (field groups, definitions,
migration records, settings) **only if** *Settings → Delete field group, field and migration configuration when the plugin is
deleted* is ticked. **Saved field values (post, user, term, comment and options meta) are never deleted.**

## First steps
1. **Custom Fields → Field Groups → Add New.** Give it a title, add fields, choose where it shows (Location), Save.
2. Edit a post that matches: your fields are there.
3. In your theme: `<?php nsol_the_field( 'subtitle' ); ?>` (or `nsol_get_field()` to get the value). See `docs/API.md`.
4. Coming from ACF? **Custom Fields → Import / Migration** (see `docs/MIGRATION.md`). Back up first.

## Google Maps
The Google Map field needs an API key with the Maps JavaScript and Places APIs: *Settings → Google Maps API key*.
