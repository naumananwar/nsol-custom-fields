<?php
/**
 * Controls shared by every Nsol dynamic tag: which field, and where to read it from.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Integrations\Elementor\Tags;

use Elementor\Controls_Manager;
use Nsol\CustomFields\Integrations\Elementor\Source;

defined( 'ABSPATH' ) || exit;

trait Controls {

	/** Field types the tag can show. @return string[] */
	abstract protected function field_types(): array;

	public function get_group() {
		return 'nsol';
	}

	public function get_panel_template_setting_key() {
		return 'key';
	}

	/**
	 * @param bool $with_source Offer "current post / post author" (not for tags that read a user field).
	 */
	protected function add_field_controls( bool $with_source = true ): void {
		$this->add_control(
			'key',
			array(
				'label'  => esc_html__( 'Field', 'nsol-custom-fields' ),
				'type'   => Controls_Manager::SELECT,
				'groups' => Source::field_options( $this->field_types() ),
			)
		);
		if ( $with_source ) {
			$this->add_control(
				'source',
				array(
					'label'   => esc_html__( 'Read from', 'nsol-custom-fields' ),
					'type'    => Controls_Manager::SELECT,
					'default' => Source::SOURCE_AUTO,
					'options' => array(
						Source::SOURCE_AUTO   => esc_html__( 'Current post, archive term or author', 'nsol-custom-fields' ),
						Source::SOURCE_AUTHOR => esc_html__( 'Author of the current post', 'nsol-custom-fields' ),
					),
				)
			);
		}
	}

	/**
	 * The field the tag points at and its value, or null.
	 *
	 * @return array{field:array,value:mixed,ref:\Nsol\CustomFields\Storage\ObjectRef}|null
	 */
	protected function read(): ?array {
		return Source::read( (array) $this->get_settings() );
	}
}
