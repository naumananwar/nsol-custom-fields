<?php
/**
 * Elementor dynamic tag: UserTag.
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

final class UserTag extends Tag {
	use Controls;

	public function get_name() {
		return 'nsol-user';
	}

	public function get_title() {
		return esc_html__( 'Nsol User Field', 'nsol-custom-fields' );
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY );
	}

	protected function field_types(): array {
		return Source::USER_TYPES;
	}

	protected function register_controls() {
		$this->add_field_controls();
		$this->add_control(
			'property',
			array(
				'label'   => esc_html__( 'Show', 'nsol-custom-fields' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'display_name',
				'options' => array(
					'display_name' => esc_html__( 'Display name', 'nsol-custom-fields' ),
					'first_name'   => esc_html__( 'First name', 'nsol-custom-fields' ),
					'last_name'    => esc_html__( 'Last name', 'nsol-custom-fields' ),
					'nickname'     => esc_html__( 'Nickname', 'nsol-custom-fields' ),
					'description'  => esc_html__( 'Biography', 'nsol-custom-fields' ),
					'user_url'     => esc_html__( 'Website', 'nsol-custom-fields' ),
				),
			)
		);
	}

	public function render() {
		$read = $this->read();
		if ( null !== $read ) {
			echo Source::user( $read['value'], (string) ( $this->get_settings( 'property' ) ?: 'display_name' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by Source.
		}
	}
}
