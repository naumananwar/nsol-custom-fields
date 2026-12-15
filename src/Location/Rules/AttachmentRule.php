<?php
/**
 * Location rule: Attachment.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class AttachmentRule extends AbstractRule {
	public function param(): string {
		return 'attachment';
	}
	public function label(): string {
		return __( 'Attachment', 'nsol-custom-fields' );
	}
	public function group(): string {
		return __( 'Attachment', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		$mime = (string) ( $context['attachment'] ?? '' );
		if ( '' === $mime ) {
			return false;
		}
		return 'all' === $value || $mime === $value || strtok( $mime, '/' ) === $value;
	}
	public function choices(): array {
		return array(
			array( 'value' => 'all', 'label' => __( 'All attachments', 'nsol-custom-fields' ) ),
			array( 'value' => 'image', 'label' => __( 'Images', 'nsol-custom-fields' ) ),
			array( 'value' => 'video', 'label' => __( 'Video', 'nsol-custom-fields' ) ),
			array( 'value' => 'audio', 'label' => __( 'Audio', 'nsol-custom-fields' ) ),
			array( 'value' => 'application', 'label' => __( 'Documents and other applications', 'nsol-custom-fields' ) ),
			array( 'value' => 'application/pdf', 'label' => __( 'PDF', 'nsol-custom-fields' ) ),
			array( 'value' => 'text', 'label' => __( 'Text', 'nsol-custom-fields' ) ),
		);
	}
}
