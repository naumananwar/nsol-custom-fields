<?php
/**
 * Minimal stand-ins for the parts of Elementor the dynamic tags use, shaped after Elementor's public API
 * (Core\DynamicTags\Tag / Data_Tag, Controls_Manager, Modules\DynamicTags\Module).
 *
 * Elementor itself is not installed on the test site, so the smoke test can only prove that OUR code uses this API
 * consistently. It cannot prove that Elementor behaves as these stand-ins do; that needs a real Elementor.
 */

namespace Elementor {
	class Controls_Manager {
		public const SELECT   = 'select';
		public const SWITCHER = 'switcher';
		public const TEXT     = 'text';
		public const NUMBER   = 'number';
	}
}

namespace Elementor\Modules\DynamicTags {
	class Module {
		public const TEXT_CATEGORY      = 'text';
		public const URL_CATEGORY       = 'url';
		public const IMAGE_CATEGORY     = 'image';
		public const MEDIA_CATEGORY     = 'media';
		public const POST_META_CATEGORY = 'post_meta';
		public const GALLERY_CATEGORY   = 'gallery';
		public const NUMBER_CATEGORY    = 'number';
		public const COLOR_CATEGORY     = 'color';
	}
}

namespace Elementor\Core\DynamicTags {
	abstract class Base_Tag {
		/** @var array<string,mixed> */
		private array $settings;
		/** @var array<string,array<string,mixed>> */
		public array $controls = array();

		public function __construct( array $data = array() ) {
			$this->settings = $data['settings'] ?? array();
		}

		abstract protected function register_controls();

		public function expose_controls(): array {
			$this->controls = array();
			$this->register_controls();
			return $this->controls;
		}

		protected function add_control( $id, array $args ) {
			$this->controls[ $id ] = $args;
		}

		public function get_settings( $key = null ) {
			return null === $key ? $this->settings : ( $this->settings[ $key ] ?? null );
		}

		abstract public function get_name();
		abstract public function get_title();
		abstract public function get_group();
		abstract public function get_categories();
	}

	abstract class Tag extends Base_Tag {
		abstract public function render();
	}

	abstract class Data_Tag extends Base_Tag {
		abstract public function get_value( array $options = array() );
	}
}
