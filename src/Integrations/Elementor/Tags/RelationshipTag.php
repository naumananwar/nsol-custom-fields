<?php
/**
 * Elementor dynamic tag: RelationshipTag.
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
use Elementor\Controls_Manager;

final class RelationshipTag extends Tag {
	use Controls;

	public function get_name() {
		return 'nsol-relationship';
	}

	public function get_title() {
		return esc_html__( 'Nsol Relationship Field', 'nsol-custom-fields' );
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY );
	}

	protected function field_types(): array {
		return Source::RELATION_TYPES;
	}

	protected function register_controls() {
		$this->add_field_controls();
		$this->add_control( 'links', array( 'label' => esc_html__( 'Link to the posts', 'nsol-custom-fields' ), 'type' => Controls_Manager::SWITCHER, 'default' => '' ) );
		$this->add_control( 'separator', array( 'label' => esc_html__( 'Separator', 'nsol-custom-fields' ), 'type' => Controls_Manager::TEXT, 'default' => ', ' ) );
	}

	public function render() {
		$read = $this->read();
		if ( null !== $read ) {
			$settings = $this->get_settings();
			echo Source::related( $read['value'], 'yes' === ( $settings['links'] ?? '' ), (string) ( $settings['separator'] ?? ', ' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by Source.
		}
	}
}
