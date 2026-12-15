<?php
/**
 * Registry of location rule parameters.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location;

use Nsol\CustomFields\Location\Rules\UserRoleRule;
use Nsol\CustomFields\Location\Rules\UserFormRule;
use Nsol\CustomFields\Location\Rules\UserIdRule;
use Nsol\CustomFields\Location\Rules\TaxonomyRule;
use Nsol\CustomFields\Location\Rules\AttachmentRule;
use Nsol\CustomFields\Location\Rules\CommentRule;
use Nsol\CustomFields\Location\Rules\NavMenuRule;
use Nsol\CustomFields\Location\Rules\NavMenuItemRule;
use Nsol\CustomFields\Location\Rules\OptionsPageRule;
use Nsol\CustomFields\Location\Rules\BlockRule;
use Nsol\CustomFields\Location\Rules\WcProductCatRule;
use Nsol\CustomFields\Location\Rules\WcProductTypeRule;
use Nsol\CustomFields\Location\Rules\WcVariationCatRule;
use Nsol\CustomFields\Location\Rules\WcVariationRule;
use Nsol\CustomFields\Location\Rules\PageParentRule;
use Nsol\CustomFields\Location\Rules\PageTemplateRule;
use Nsol\CustomFields\Location\Rules\PageTypeRule;
use Nsol\CustomFields\Location\Rules\PostCategoryRule;
use Nsol\CustomFields\Location\Rules\PostFormatRule;
use Nsol\CustomFields\Location\Rules\PostIdRule;
use Nsol\CustomFields\Location\Rules\PostTaxonomyRule;
use Nsol\CustomFields\Location\Rules\PostTypeRule;

defined( 'ABSPATH' ) || exit;

final class RuleRegistry {

	private static ?RuleRegistry $instance = null;

	/** @var array<string,AbstractRule> */
	private array $rules = array();

	private bool $filtered = false;

	public static function instance(): RuleRegistry {
		return self::$instance ??= new self();
	}

	public static function reset(): void {
		self::$instance = null;
	}

	private function __construct() {
		foreach ( array(
			new PostTypeRule(),
			new PostIdRule(),
			new PostCategoryRule(),
			new PostTaxonomyRule(),
			new PostFormatRule(),
			new PageTemplateRule(),
			new PageParentRule(),
			new PageTypeRule(),
			new UserRoleRule(),
			new UserFormRule(),
			new UserIdRule(),
			new TaxonomyRule(),
			new AttachmentRule(),
			new CommentRule(),
			new NavMenuRule(),
			new NavMenuItemRule(),
			new OptionsPageRule(),
			new BlockRule(),
			new WcProductTypeRule(),
			new WcProductCatRule(),
			new WcVariationRule(),
			new WcVariationCatRule(),
		) as $rule ) {
			$this->rules[ $rule->param() ] = $rule;
		}
	}

	/**
	 * Register a custom rule (also possible through the `nsol/location_rules` filter).
	 */
	public function register( AbstractRule $rule ): void {
		$this->rules[ $rule->param() ] = $rule;
	}

	public function get( string $param ): ?AbstractRule {
		$this->all();
		return $this->rules[ $param ] ?? null;
	}

	/**
	 * @return array<string,AbstractRule>
	 */
	public function all(): array {
		if ( ! $this->filtered && function_exists( 'apply_filters' ) ) {
			$this->filtered = true;
			$extra          = apply_filters( 'nsol/location_rules', array() );
			foreach ( is_array( $extra ) ? $extra : array() as $rule ) {
				if ( $rule instanceof AbstractRule ) {
					$this->rules[ $rule->param() ] = $rule;
				}
			}
		}
		return $this->rules;
	}
}
