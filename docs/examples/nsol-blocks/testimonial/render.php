<?php
/**
 * Block template. Available variables:
 *
 * @var array  $block              name, id, data, align, className, anchor, mode
 * @var array  $fields             field name => value (formatted like the_field())
 * @var string $content            inner blocks HTML (when the block allows them)
 * @var bool   $is_preview         true while rendering inside the editor
 * @var int    $post_id            the post the block is on
 * @var array  $context            block context
 * @var string $wrapper_attributes class / id / style attributes, already escaped
 */
defined( 'ABSPATH' ) || exit;
?>
<figure <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by WordPress. ?>>
	<blockquote><?php echo esc_html( $fields['quote'] ?? '' ); ?></blockquote>
	<figcaption><?php echo esc_html( $fields['author'] ?? '' ); ?></figcaption>
</figure>
