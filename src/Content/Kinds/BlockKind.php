<?php
namespace Nsol\CustomFields\Content\Kinds;

use Nsol\CustomFields\Blocks\TemplateResolver;
use Nsol\CustomFields\Storage\PostTypes;

defined( 'ABSPATH' ) || exit;

final class BlockKind extends AbstractKind {

	public const CATEGORIES = array( 'text', 'media', 'design', 'widgets', 'theme', 'embed' );

	public function slug(): string {
		return 'blocks';
	}

	public function post_type(): string {
		return PostTypes::BLOCK;
	}

	public function label(): string {
		return __( 'Block', 'nsol-custom-fields' );
	}

	public function plural_label(): string {
		return __( 'Blocks', 'nsol-custom-fields' );
	}

	public function identifier(): string {
		return 'name';
	}

	public function title_of( array $def ): string {
		return (string) ( $def['title'] ?? '' );
	}

	/** Full block name, for example "nsol/hero". */
	public static function full_name( array $def ): string {
		return ( '' !== ( $def['namespace'] ?? '' ) ? $def['namespace'] : 'nsol' ) . '/' . $def['name'];
	}

	public function sections(): array {
		$post_types = array();
		if ( function_exists( 'get_post_types' ) ) {
			foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
				if ( ! in_array( $type->name, PostTypes::internal(), true ) && 'attachment' !== $type->name ) {
					$post_types[ $type->name ] = $type->labels->singular_name . ' (' . $type->name . ')';
				}
			}
		}
		$categories = array(
			'text'    => __( 'Text', 'nsol-custom-fields' ),
			'media'   => __( 'Media', 'nsol-custom-fields' ),
			'design'  => __( 'Design', 'nsol-custom-fields' ),
			'widgets' => __( 'Widgets', 'nsol-custom-fields' ),
			'theme'   => __( 'Theme', 'nsol-custom-fields' ),
			'embed'   => __( 'Embeds', 'nsol-custom-fields' ),
		);
		return array(
			array(
				'id'     => 'general',
				'label'  => __( 'General', 'nsol-custom-fields' ),
				'fields' => array(
					array( 'name' => 'title', 'label' => __( 'Title', 'nsol-custom-fields' ), 'kind' => 'text', 'required' => true, 'default' => '' ),
					array( 'name' => 'name', 'label' => __( 'Block name', 'nsol-custom-fields' ), 'kind' => 'slug', 'max' => 60, 'default' => '', 'instructions' => __( 'Lowercase letters, numbers and dashes, for example "hero". The full name is namespace/name.', 'nsol-custom-fields' ) ),
					array( 'name' => 'namespace', 'label' => __( 'Namespace', 'nsol-custom-fields' ), 'kind' => 'slug', 'max' => 40, 'default' => 'nsol' ),
					array( 'name' => 'description', 'label' => __( 'Description', 'nsol-custom-fields' ), 'kind' => 'textarea', 'default' => '' ),
					array( 'name' => 'category', 'label' => __( 'Category', 'nsol-custom-fields' ), 'kind' => 'select', 'choices' => $categories, 'default' => 'design' ),
					array( 'name' => 'icon', 'label' => __( 'Icon', 'nsol-custom-fields' ), 'kind' => 'icon', 'max' => 60, 'default' => 'block-default', 'instructions' => __( 'A Dashicons name without the "dashicons-" prefix, for example "star-filled".', 'nsol-custom-fields' ) ),
					array( 'name' => 'keywords', 'label' => __( 'Keywords', 'nsol-custom-fields' ), 'kind' => 'csv', 'default' => '', 'instructions' => __( 'Comma separated search terms in the inserter.', 'nsol-custom-fields' ) ),
				),
			),
			array(
				'id'     => 'rendering',
				'label'  => __( 'Rendering', 'nsol-custom-fields' ),
				'fields' => array(
					array( 'name' => 'render_template', 'label' => __( 'Template', 'nsol-custom-fields' ), 'kind' => 'text', 'max' => 190, 'default' => '', 'placeholder' => 'nsol-blocks/hero.php', 'instructions' => __( 'A PHP file in your theme (or child theme), for example nsol-blocks/hero.php. Leave blank to use nsol-blocks/{block name}.php.', 'nsol-custom-fields' ) ),
					array( 'name' => 'mode', 'label' => __( 'Editor mode', 'nsol-custom-fields' ), 'kind' => 'select', 'default' => 'preview', 'choices' => array( 'preview' => __( 'Preview (fields in the sidebar)', 'nsol-custom-fields' ), 'edit' => __( 'Edit (fields in the block)', 'nsol-custom-fields' ), 'auto' => __( 'Auto (edit while selected)', 'nsol-custom-fields' ) ) ),
					array( 'name' => 'jsx', 'label' => __( 'Allow inner blocks', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false, 'instructions' => __( 'The template receives the inner blocks as $content.', 'nsol-custom-fields' ) ),
					array( 'name' => 'allowed_blocks', 'label' => __( 'Allowed inner blocks', 'nsol-custom-fields' ), 'kind' => 'csv', 'default' => '', 'show_if' => array( 'field' => 'jsx', 'in' => array( true ) ), 'instructions' => __( 'Comma separated block names such as core/paragraph. Blank allows all.', 'nsol-custom-fields' ) ),
					array( 'name' => 'uses_context', 'label' => __( 'Context to receive', 'nsol-custom-fields' ), 'kind' => 'csv', 'default' => 'postId, postType', 'instructions' => __( 'Block context values passed to the template as $context, for example postId, postType.', 'nsol-custom-fields' ) ),
					array( 'name' => 'example', 'label' => __( 'Show a preview in the inserter', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
				),
			),
			array(
				'id'     => 'supports',
				'label'  => __( 'Supports', 'nsol-custom-fields' ),
				'fields' => array(
					array( 'name' => 'align', 'label' => __( 'Alignment', 'nsol-custom-fields' ), 'kind' => 'multiselect', 'choices' => array( 'left' => __( 'Left', 'nsol-custom-fields' ), 'center' => __( 'Center', 'nsol-custom-fields' ), 'right' => __( 'Right', 'nsol-custom-fields' ), 'wide' => __( 'Wide', 'nsol-custom-fields' ), 'full' => __( 'Full', 'nsol-custom-fields' ) ), 'default' => array() ),
					array( 'name' => 'multiple', 'label' => __( 'Allow more than one per post', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'anchor', 'label' => __( 'HTML anchor', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
					array( 'name' => 'custom_class', 'label' => __( 'Additional CSS class', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'post_types', 'label' => __( 'Only available in', 'nsol-custom-fields' ), 'kind' => 'multiselect', 'choices' => $post_types, 'default' => array(), 'instructions' => __( 'Leave empty to allow in every post type.', 'nsol-custom-fields' ) ),
					array( 'name' => 'parent', 'label' => __( 'Only inside these blocks', 'nsol-custom-fields' ), 'kind' => 'csv', 'default' => '' ),
				),
			),
		);
	}

	protected function validate( array $def, array $context ): ?\WP_Error {
		if ( 1 !== preg_match( '/^[a-z][a-z0-9-]{0,59}$/', $def['name'] ) ) {
			return new \WP_Error( 'nsol_def_name', __( 'The block name must start with a letter and contain only lowercase letters, numbers and dashes.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		if ( 1 !== preg_match( '/^[a-z][a-z0-9-]{0,39}$/', $def['namespace'] ) ) {
			return new \WP_Error( 'nsol_def_namespace', __( 'The namespace must start with a letter and contain only lowercase letters, numbers and dashes.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		if ( 'core' === $def['namespace'] ) {
			return new \WP_Error( 'nsol_def_namespace', __( 'The "core" namespace belongs to WordPress.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		$allow_absolute = ! empty( $context['local'] );
		if ( '' !== $def['render_template'] && ! TemplateResolver::is_safe_relative( $def['render_template'] ) && ! ( $allow_absolute && '/' === $def['render_template'][0] ) ) {
			return new \WP_Error( 'nsol_def_template', __( 'The template must be a relative path to a .php file (letters, numbers, dashes, dots and slashes), for example nsol-blocks/hero.php.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		if ( 1 !== preg_match( '/^[a-z0-9-]*$/', $def['icon'] ) ) {
			return new \WP_Error( 'nsol_def_icon', __( 'The icon must be a Dashicons name such as "star-filled".', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		foreach ( array( 'allowed_blocks', 'parent' ) as $list ) {
			foreach ( '' === $def[ $list ] ? array() : explode( ', ', $def[ $list ] ) as $name ) {
				if ( 1 !== preg_match( '#^[a-z][a-z0-9-]*/[a-z][a-z0-9-]*$#', $name ) ) {
					/* translators: %s: block name */
					return new \WP_Error( 'nsol_def_blocks', sprintf( __( '"%s" is not a valid block name (use namespace/name).', 'nsol-custom-fields' ), $name ), array( 'status' => 400 ) );
				}
			}
		}
		foreach ( '' === $def['uses_context'] ? array() : explode( ', ', $def['uses_context'] ) as $ctx ) {
			if ( 1 !== preg_match( '/^[A-Za-z][A-Za-z0-9_\/-]*$/', $ctx ) ) {
				/* translators: %s: context key */
				return new \WP_Error( 'nsol_def_context', sprintf( __( '"%s" is not a valid context key.', 'nsol-custom-fields' ), $ctx ), array( 'status' => 400 ) );
			}
		}
		return null;
	}
}
