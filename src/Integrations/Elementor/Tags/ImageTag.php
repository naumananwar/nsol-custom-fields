<?php
/**
 * Elementor dynamic tag: ImageTag.
 *
 * Loaded only when Elementor is active (it extends Elementor's own classes).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Integrations\Elementor\Tags;

use Elementor\Core\DynamicTags\Data_Tag;
use Elementor\Modules\DynamicTags\Module;
use Nsol\CustomFields\Integrations\Elementor\Source;

defined( 'ABSPATH' ) || exit;

final class ImageTag extends Data_Tag {
	use Controls;

	public function get_name() {
		return 'nsol-image';
	}

	public function get_title() {
		return esc_html__( 'Nsol Image Field', 'nsol-custom-fields' );
	}

	public function get_categories() {
		return array( Module::IMAGE_CATEGORY, Module::MEDIA_CATEGORY );
	}

	protected function field_types(): array {
		return Source::IMAGE_TYPES;
	}

	protected function register_controls() {
		$this->add_field_controls();
	}

	public function get_value( array $options = array() ) {
		$read = $this->read();
		return null === $read ? array( 'id' => 0, 'url' => '' ) : Source::image( $read['field'], $read['value'] );
	}
}
