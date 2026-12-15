<?php
/**
 * Writes docs/FIELD-TYPES.md from the registered field types, so the reference cannot drift from the code.
 * Run inside WordPress:  wp eval-file wp-content/plugins/nsol-custom-fields/bin/generate-field-docs.php
 */

use Nsol\CustomFields\Fields\FieldTypeRegistry;

$types = FieldTypeRegistry::instance()->all();
$by    = array();
foreach ( $types as $slug => $type ) {
	$by[ $type->category() ][ $slug ] = $type;
}
$titles = array( 'basic' => 'Basic', 'content' => 'Content', 'choice' => 'Choice', 'relational' => 'Relational', 'layout' => 'Layout', 'advanced' => 'Advanced' );

$cell = static function ( $v ): string {
	if ( is_bool( $v ) ) {
		return $v ? 'yes' : 'no';
	}
	if ( is_array( $v ) ) {
		return $v ? implode( ', ', array_map( 'strval', $v ) ) : '';
	}
	return str_replace( array( '|', "\n" ), array( '\\|', ' ' ), (string) $v );
};

$md  = "# Field types\n\n";
$md .= "Generated from the code by `bin/generate-field-docs.php`. " . count( $types ) . " field types. Use the slug in code (`'type' => 'text'`) and in exports.\n\n";
$md .= "How values are stored is the same for every type: the value under the field **name**, and the field **key** under `_name`. ";
$md .= "Repeaters store `{name}_{row}_{sub}`, flexible content stores a list of layout names plus the same row keys. Read values with `nsol_get_field()`; ";
$md .= "choose what comes back with the field's **return format** setting where it has one.\n\n";
$md .= "| Type | Slug | Group | Stores a value | Holds other fields |\n|---|---|---|---|---|\n";
foreach ( $by as $cat => $list ) {
	foreach ( $list as $slug => $type ) {
		$md .= sprintf( "| [%s](#%s) | `%s` | %s | %s | %s |\n", $type->label(), $slug, $slug, $titles[ $cat ] ?? ucfirst( $cat ), $type->stores_value() ? 'yes' : 'no', $type->has_sub_fields() ? ( $type->uses_layouts() ? 'layouts' : 'sub fields' ) : '' );
	}
}
foreach ( $by as $cat => $list ) {
	$md .= "\n## " . ( $titles[ $cat ] ?? ucfirst( $cat ) ) . "\n";
	foreach ( $list as $slug => $type ) {
		$md .= "\n### {$type->label()}\n<a id=\"{$slug}\"></a>\n\nSlug: `{$slug}`. ";
		$md .= $type->stores_value() ? 'Stores a value. ' : 'Stores nothing (it only shapes the edit screen). ';
		$schema = $type->settings_schema();
		if ( ! $schema ) {
			$md .= "No settings of its own beyond the common ones.\n";
			continue;
		}
		$md .= "Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):\n\n| Setting | Key | Kind | Default | Choices |\n|---|---|---|---|---|\n";
		foreach ( $schema as $s ) {
			$choices = isset( $s['choices'] ) && is_array( $s['choices'] ) ? ( count( $s['choices'] ) > 8 ? count( $s['choices'] ) . ' options' : implode( ', ', array_keys( $s['choices'] ) ) ) : '';
			$md     .= sprintf( "| %s | `%s` | %s | %s | %s |\n", $cell( $s['label'] ?? '' ), $s['name'], $s['kind'] ?? '', $cell( $s['default'] ?? '' ), $cell( $choices ) );
		}
	}
}
file_put_contents( dirname( __DIR__ ) . '/docs/FIELD-TYPES.md', $md ); // phpcs:ignore WordPress.WP.AlternativeFunctions
echo 'Wrote docs/FIELD-TYPES.md (' . count( $types ) . " types)\n";
