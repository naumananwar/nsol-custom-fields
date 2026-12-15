<?php
/**
 * Elementor dynamic tag: UrlTag.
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

final class UrlTag extends Data_Tag {
	use Controls;

	public function get_name() {
		return 'nsol-url';
	}

	public function get_title() {
		return esc_html__( 'Nsol URL Field', 'nsol-custom-fields' );
	}

	public function get_categories() {
		return array( Module::URL_CATEGORY );
	}

	protected function field_types(): array {
		return Source::URL_TYPES;
	}

	protected function register_controls() {
		$this->add_field_controls();
	}

	public function get_value( array $options = array() ) {
		$read = $this->read();
		return null === $read ? '' : Source::url( $read['field'], $read['value'] );
	}
}
