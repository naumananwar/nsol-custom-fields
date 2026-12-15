<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;

defined( 'ABSPATH' ) || exit;

/**
 * Stored as array{address:string,lat:float,lng:float,zoom:int}. With a Google Maps API key (Settings) the edit
 * screen offers address search and a draggable marker; without one the address and coordinates are typed in.
 */
final class GoogleMapField extends AbstractField {

	public function type(): string {
		return 'google_map';
	}

	public function label(): string {
		return __( 'Google Map', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-location-alt';
	}

	public function category(): string {
		return 'advanced';
	}

	public function assets(): array {
		return array( 'map' );
	}

	public function supports( string $feature ): bool {
		return ! in_array( $feature, array( 'placeholder', 'default_value' ), true );
	}

	public function settings_schema(): array {
		return array(
			array( 'name' => 'center_lat', 'label' => __( 'Center latitude', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => 51.5074 ),
			array( 'name' => 'center_lng', 'label' => __( 'Center longitude', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => -0.1278 ),
			array( 'name' => 'zoom', 'label' => __( 'Zoom', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => 14, 'min' => 1, 'max' => 21 ),
			array( 'name' => 'height', 'label' => __( 'Map height (px)', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => 400, 'min' => 100, 'max' => 1200 ),
		);
	}

	public function sanitize_settings( array $settings ): array {
		$out               = parent::sanitize_settings( $settings );
		$out['center_lat'] = '' === $out['center_lat'] ? 51.5074 : (float) max( -90, min( 90, (float) $out['center_lat'] ) );
		$out['center_lng'] = '' === $out['center_lng'] ? -0.1278 : (float) max( -180, min( 180, (float) $out['center_lng'] ) );
		$out['zoom']       = '' === $out['zoom'] ? 14 : max( 1, min( 21, (int) $out['zoom'] ) );
		$out['height']     = '' === $out['height'] ? 400 : max( 100, min( 1200, (int) $out['height'] ) );
		return $out;
	}

	public function is_empty( $value ): bool {
		if ( ! is_array( $value ) ) {
			return true;
		}
		return '' === (string) ( $value['address'] ?? '' ) && '' === (string) ( $value['lat'] ?? '' ) && '' === (string) ( $value['lng'] ?? '' );
	}

	public function sanitize( $value, array $field ) {
		$value = is_array( $value ) ? $value : array();
		$num   = static function ( $v ) {
			$v = is_scalar( $v ) ? trim( (string) $v ) : '';
			return is_numeric( $v ) ? (float) $v : ( '' === $v ? '' : $v );
		};
		return array(
			'address' => isset( $value['address'] ) && is_scalar( $value['address'] ) ? sanitize_text_field( (string) $value['address'] ) : '',
			'lat'     => $num( $value['lat'] ?? '' ),
			'lng'     => $num( $value['lng'] ?? '' ),
			'zoom'    => isset( $value['zoom'] ) && is_numeric( $value['zoom'] ) ? max( 1, min( 21, (int) $value['zoom'] ) ) : (int) ( $field['zoom'] ?? 14 ),
		);
	}

	public function validate( $value, array $field ) {
		if ( ! empty( $field['required'] ) && $this->is_empty( $value ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s is required.', 'nsol-custom-fields' ), $field['label'] );
		}
		if ( $this->is_empty( $value ) ) {
			return true;
		}
		$lat = $value['lat'];
		$lng = $value['lng'];
		if ( '' !== $lat || '' !== $lng ) {
			if ( ! is_float( $lat ) || ! is_float( $lng ) || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
				/* translators: %s: field label */
				return sprintf( __( '%s needs a latitude between -90 and 90 and a longitude between -180 and 180.', 'nsol-custom-fields' ), $field['label'] );
			}
		}
		return true;
	}

	public function prepare_save( $value, array $field ) {
		return $this->is_empty( $value ) ? '' : $value;
	}

	public function render( array $field, $value ): void {
		$v    = is_array( $value ) ? $value + array( 'address' => '', 'lat' => '', 'lng' => '', 'zoom' => $field['zoom'] ) : array( 'address' => '', 'lat' => '', 'lng' => '', 'zoom' => $field['zoom'] );
		$name = $field['_input_name'];
		$id   = $field['_input_id'];
		printf(
			'<div class="nsol-map" data-center-lat="%1$s" data-center-lng="%2$s" data-zoom="%3$s">',
			esc_attr( (string) $field['center_lat'] ),
			esc_attr( (string) $field['center_lng'] ),
			esc_attr( (string) $v['zoom'] )
		);
		printf( '<p><label for="%1$s">%2$s</label><input type="text" class="large-text nsol-map__address" id="%1$s" name="%3$s[address]" value="%4$s"%5$s /></p>', esc_attr( $id ), esc_html__( 'Address', 'nsol-custom-fields' ), esc_attr( $name ), esc_attr( (string) $v['address'] ), ! empty( $field['required'] ) ? ' aria-required="true"' : '' );
		echo '<p class="nsol-map__coords">';
		printf( '<label>%1$s <input type="number" step="any" min="-90" max="90" class="nsol-map__lat" name="%2$s[lat]" value="%3$s" /></label> ', esc_html__( 'Latitude', 'nsol-custom-fields' ), esc_attr( $name ), esc_attr( (string) $v['lat'] ) );
		printf( '<label>%1$s <input type="number" step="any" min="-180" max="180" class="nsol-map__lng" name="%2$s[lng]" value="%3$s" /></label>', esc_html__( 'Longitude', 'nsol-custom-fields' ), esc_attr( $name ), esc_attr( (string) $v['lng'] ) );
		echo '</p>';
		printf( '<input type="hidden" class="nsol-map__zoom" name="%s[zoom]" value="%s" />', esc_attr( $name ), esc_attr( (string) $v['zoom'] ) );
		printf( '<div class="nsol-map__canvas" style="height:%dpx" hidden></div>', (int) $field['height'] );
		echo '</div>';
	}

	public function format( $value, array $field ) {
		if ( $this->is_empty( $value ) ) {
			return array();
		}
		return array(
			'address' => (string) ( $value['address'] ?? '' ),
			'lat'     => (float) ( $value['lat'] ?? 0 ),
			'lng'     => (float) ( $value['lng'] ?? 0 ),
			'zoom'    => (int) ( $value['zoom'] ?? $field['zoom'] ?? 14 ),
		);
	}
}
