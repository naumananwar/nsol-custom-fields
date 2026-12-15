<?php
/**
 * Elementor dynamic tag: TextTag.
 *
 * Loaded only when Elementor is active (it extends Elementor's own classes).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Integrations\Elementor\Tags;

use Elementor\Core\DynamicTags\Tag;
use Elementor\Modules\DynamicTags\Module;
use Nsol\CustomFields\Integrations\Elementor\Source;

defined( 'ABSPATH' ) || exit;

final class TextTag extends Tag {
	use Controls;

	public function get_name() {
		return 'nsol-text';
	}

	public function get_title() {
		return esc_html__( 'Nsol Field', 'nsol-custom-fields' );
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY, Module::POST_META_CATEGORY );
	}

	protected function field_types(): array {
		return Source::TEXT_TYPES;
	}

	protected function register_controls() {
		$this->add_field_controls();
	}

	public function render() {
		$read = $this->read();
		if ( null !== $read ) {
			echo Source::text( $read['field'], $read['value'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by Source.
		}
	}
}
