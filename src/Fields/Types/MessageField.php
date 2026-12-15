<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;

defined( 'ABSPATH' ) || exit;

/**
 * Presentational: shows a message on the edit screen, stores nothing.
 */
final class MessageField extends AbstractField {

	public function type(): string {
		return 'message';
	}

	public function label(): string {
		return __( 'Message', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-info';
	}

	public function category(): string {
		return 'layout';
	}

	public function stores_value(): bool {
		return false;
	}

	public function supports( string $feature ): bool {
		return in_array( $feature, array( 'instructions' ), true );
	}

	public function settings_schema(): array {
		return array(
			array( 'name' => 'message', 'label' => __( 'Message', 'nsol-custom-fields' ), 'kind' => 'html', 'default' => '', 'instructions' => __( 'Basic HTML such as links and bold text is allowed.', 'nsol-custom-fields' ) ),
			array(
				'name'    => 'new_lines',
				'label'   => __( 'New lines', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => 'wpautop',
				'choices' => array(
					'wpautop' => __( 'Automatically add paragraphs', 'nsol-custom-fields' ),
					'br'      => __( 'Automatically add <br>', 'nsol-custom-fields' ),
					''        => __( 'No formatting', 'nsol-custom-fields' ),
				),
			),
			array( 'name' => 'esc_html', 'label' => __( 'Escape HTML (show tags as text)', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
		);
	}

	public function sanitize( $value, array $field ) {
		return '';
	}

	public function render( array $field, $value ): void {
		$text = (string) ( $field['message'] ?? '' );
		$text = ! empty( $field['esc_html'] ) ? esc_html( $text ) : wp_kses_post( $text );
		if ( 'wpautop' === ( $field['new_lines'] ?? '' ) ) {
			$text = wpautop( $text );
		} elseif ( 'br' === ( $field['new_lines'] ?? '' ) ) {
			$text = nl2br( $text );
		}
		echo '<div class="nsol-cf-message">' . $text . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped or kses'd above.
	}
}
