# Elementor and WooCommerce

Neither plugin is required. Everything below hooks Elementor's and WooCommerce's own actions and filters, so when a
plugin is not active nothing runs.

## WooCommerce

Tested against WooCommerce 11.1.2 (classic product screen).

### Assigning field groups

New location rules (group "WooCommerce" in the builder):

| Rule | Matches |
|---|---|
| **Product Type** (`wc_product_type`) | the product being edited: simple, variable, grouped, external ... or "All product types". |
| **Product Category** (`wc_product_cat`) | products in a category **or any of its sub categories**. |
| **Product Variation** (`wc_variation`) | the fields of each variation: "All variations" or "Variations of variable products". |
| **Variation of Product Category** (`wc_variation_cat`) | variations whose parent product is in a category (sub categories included). |

The rest of the spec's targets use existing rules: **all products** = Post Type is `product`; an **individual
product** = Post is equal to ...; **product categories** (the category's own screen) = Taxonomy is `product_cat`.

Rules combine with AND / OR like any other. "Is not equal to" a product rule never matches a post or page. A
variation group is shown only on the variation screen, and a product group never on a variation (so a group
assigned to "Post type is product" does not appear in every variation).

### Where fields appear on the product screen

Group settings, **WooCommerce: product screen**:

- Box below the editor (default, like any post).
- Product data: General tab, under the prices, Inventory, Shipping or Advanced tab.
- Product data: **a tab of its own**, named after the group.

The fields are saved with the product (the same save, nonce and capability check as every other post). Variation
fields are printed inside each variation and saved by WooCommerce's own variation save; a field that fails
validation is reported in the red notice WooCommerce shows above the variations, and keeps its old value.

Product category fields use the normal term screen (Taxonomy is `product_cat`).

### Showing fields on the product page

Group settings, **WooCommerce: show on the product page**:

- **Additional information table**: one row per field with a value (WooCommerce's own table; the tab is added when
  the product has no attributes of its own).
- **Its own product tab**, named after the group.
- **After the product summary** or **after the add to cart button**.
- **Do not show**: use `nsol_get_group_html( $group_key, $post_id )` / `nsol_the_group()` in your template, or the
  field API (`nsol_get_field()`, `nsol_have_rows()`).

Values are rendered by field type: images as images, links as links (with `rel="noopener noreferrer"` for new
windows), emails as `mailto:`, repeaters as tables (a **specifications table** is a repeater with two text
sub fields), editor content filtered, text escaped. Password fields are never shown.

Hooks: `nsol/field_html` (`$html, $field, $value`) changes one value's HTML; `nsol/group_html` (`$html, $group,
$ref`) the whole group; `nsol/woocommerce/output_groups` (`$groups, $place, $post`) decides which groups appear at a
place (`additional_information`, `tab`, `after_summary`, `after_cart`).

### WooCommerce REST API

Products (`/wc/v3/products/{id}`), variations (`/wc/v3/products/{id}/variations/{id}`) and product categories
(`/wc/v3/products/categories/{id}`) carry an **`nsol_fields`** object, and accept one on create and update:

```bash
curl -X PUT https://example.com/wp-json/wc/v3/products/42 -u ck_xxx:cs_xxx \
  -H 'Content-Type: application/json' \
  -d '{"nsol_fields":{"material":"Walnut","specs":[{"spec_name":"Height","spec_value":"1 m"}]}}'
```

WooCommerce decides who may read or write the product (consumer keys, capabilities). The fields follow the same rules
as `/nsol/v1/values` (see `API.md`): only fields of groups that apply to that product (type and categories counted;
for a product being created, the type and categories in the request), password fields never exposed or writable,
values keyed by name, **all or nothing**: an invalid value, or an unknown field name, is rejected before WooCommerce
saves anything (`422` with per-field errors, or `400`).

## Elementor

Needs Elementor 3.5 or later (the `elementor/dynamic_tags/register` hook). Elementor Free is enough. In any control
that accepts dynamic content, open the dynamic menu and pick a tag from the **Nsol Custom Fields** group.

| Tag | For | Fields offered |
|---|---|---|
| Nsol Field | text, post meta | text, textarea, editor, number, select / checkbox / radio / button group (shows labels), true/false (Yes/No), date and time, colour, map (address), link (title), email, URL, page link, post object, relationship, taxonomy, user |
| Nsol Number Field | numbers | number, range |
| Nsol Color Field | colours | colour picker |
| Nsol URL Field | links | URL, link, email (`mailto:`), file, image, page link, post object (permalink), oEmbed |
| Nsol Image Field | images | image, file that is an image, gallery (first image) |
| Nsol Gallery Field | galleries | gallery |
| Nsol Relationship Field | text | relationship, post object, page link: titles, optional links, separator |
| Nsol User Field | text | user: display name, first / last name, nickname, biography or website (never an email address) |
| Nsol Taxonomy Field | text | taxonomy: term names, optional archive links, separator |
| Nsol Repeater / Group Field | text | repeater, flexible content, group: **one sub field of one row** (row number, sub field name), or the number of rows |

**Where it reads from.** The field menu lists fields grouped by field group; fields of options pages are marked
"(options page)" and always read the options. For the others the **Read from** control chooses the current object (the
post in the loop, the archive's term, or the author on an author archive) or **the author of the current post** (read
that user's fields).

Everything printed is escaped for its place, a colour must be a valid hex colour, URLs only keep http, https, mailto
and tel, and a user tag can only show the public properties above.

## Honest limits

- **Elementor was not available to test.** The site has Elementor Pro (inactive, it needs Elementor) but not
  Elementor itself. The tags were written against Elementor's documented dynamic tag API, using Elementor Pro's own
  ACF tags as the reference, and tested against stand-ins for Elementor's base classes
  (`tests/stubs-elementor.php`). That proves our tags and converters, not that Elementor lists and renders them. Try
  them in a real Elementor before relying on them; the v4 "atomic" editor is not specifically supported.
- **No browser check of the product screen.** The Product data panels, the tab, the variation fields (loaded by AJAX,
  initialised on WooCommerce's `variations_loaded` event) and their scripts are verified through the server output,
  the hooks, the save paths and a Jest test of the event wiring, not in a real browser.
- Product type and categories are read as saved: changing the type or category in the form before saving applies the
  old rules until the product is saved.
- Only the classic product screen is supported (not WooCommerce's block-based product editor).
- `nsol_fields` is not added to WooCommerce's published REST schema; it works on read, create and update but does not
  appear in WooCommerce's generated documentation.
- The shop page output is verified through WooCommerce's hooks, not rendered in a theme.
