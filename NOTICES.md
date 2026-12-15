# Notices

Nsol Custom Fields is © Nauman Anwar, licensed under GPL-2.0-or-later (see `LICENSE`).

**Third-party code:** none is bundled. The compiled scripts in `build/` use the copies of React and the `@wordpress/*`
packages that WordPress itself loads (`window.wp.*`); nothing from `node_modules` is included in the ZIP. The ZIP does not
include `vendor/` (Composer is a development tool only; the plugin has its own autoloader).

**Services:** none contacted by the plugin itself. Optional: Google Maps (admin, only when an API key is set), and the
oEmbed provider of a URL typed into an oEmbed field (requested from the server for the preview).
