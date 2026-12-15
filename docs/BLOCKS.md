# Blocks (Gutenberg)

Custom blocks whose settings are fields. The block editor shows the fields in the sidebar (*Preview* mode), in the block itself (*Edit* mode) or lets the editor switch (*Auto*), and
renders a **preview** from your template, so what editors see is what visitors get.

## Make a block
**Custom Fields → Blocks → Add New:** name, namespace, title, category, icon, mode, template.
Or from code (`docs/examples/register-content.php`):

```php
add_action( 'nsol/init', function () {
	nsol_register_block( array(
		'name' => 'testimonial', 'namespace' => 'acme', 'title' => 'Testimonial',
		'render_template' => __DIR__ . '/nsol-blocks/testimonial/render.php',
	) );
	nsol_register_blocks_from_directory( __DIR__ . '/nsol-blocks' ); // block.json files with an "nsol" section
} );
```

Then create a **field group** whose location is *Block is equal to acme/testimonial*.

## Templates
A block admin definition uses a PHP file in your theme or child theme, by default `nsol-blocks/{block name}.php`. A code
registration may give an absolute path. A template receives:

| Variable | Contents |
|---|---|
| `$fields` | field name => value, formatted like `nsol_get_field()` |
| `$block` | name, id, data, align, className, anchor, mode |
| `$content` | inner blocks HTML (when the block allows them) |
| `$is_preview` | true while rendering in the editor |
| `$post_id`, `$context` | the post the block is on, block context |
| `$wrapper_attributes` | class / id / style attributes, already escaped |

Inside a block template `nsol_get_field( 'name' )` and the row functions read the block's own fields. **Escape everything you print.**
See `docs/examples/nsol-blocks/testimonial/`.

## Rendering without a template
Give `render_callback` a function `( $block, $content, $is_preview )` returning HTML.

## Honest limits
Block editor behaviour was tested with the block editor's data layer mocked, not in a real browser session. Test your blocks in the editor
on your own site before relying on them.
