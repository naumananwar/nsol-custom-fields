<?php
/**
 * Elementor dynamic tag: RepeaterTag.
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

final class RepeaterTag extends Tag {
	use Controls;

	public function get_name() {
		return 'nsol-repeater';
	}

	public function get_title() {
		return esc_html__( 'Nsol Repeater / Group Field', 'nsol-custom-fields' );
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY, Module::POST_META_CATEGORY );
	}

	protected function field_types(): array {
		return Source::REPEATER_TYPES;
	}

	protected function register_controls() {
		$this->add_field_controls();
		$this->add_control(
			'output',
			array(
				'label'   => esc_html__( 'Show', 'nsol-custom-fields' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'value',
				'options' => array(
					'value' => esc_html__( 'A sub field of one row', 'nsol-custom-fields' ),
					'count' => esc_html__( 'Number of rows', 'nsol-custom-fields' ),
				),
			)
		);
		$this->add_control( 'sub_field', array( 'label' => esc_html__( 'Sub field name', 'nsol-custom-fields' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'condition' => array( 'output' => 'value' ) ) );
		$this->add_control( 'row', array( 'label' => esc_html__( 'Row number', 'nsol-custom-fields' ), 'type' => Controls_Manager::NUMBER, 'default' => 1, 'min' => 1, 'condition' => array( 'output' => 'value' ) ) );
	}

	public function render() {
		$read = $this->read();
		if ( null !== $read ) {
			$settings = $this->get_settings();
			echo Source::repeater( $read['field'], $read['value'], (string) ( $settings['sub_field'] ?? '' ), (int) ( $settings['row'] ?? 1 ), (string) ( $settings['output'] ?? 'value' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by Source.
		}
	}
}
