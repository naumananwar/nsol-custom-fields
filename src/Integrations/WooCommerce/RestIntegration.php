<?php
/**
 * Field values in the WooCommerce REST API: `nsol_fields` on products, variations and product categories.
 *
 *   GET   /wc/v3/products/{id}                -> { ..., "nsol_fields": { "name": value } }
 *   PUT   /wc/v3/products/{id}  { "nsol_fields": { "name": value } }
 *
 * WooCommerce checks who may read or write the product; this adds the same field exposure and validation rules as
 * `/nsol/v1/values` (password fields never exposed, all or nothing, per-field errors).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Integrations\WooCommerce;

use Nsol\CustomFields\Core\Logger;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Rest\FieldAccess;
use Nsol\CustomFields\Storage\ObjectRef;

defined( 'ABSPATH' ) || exit;

final class RestIntegration {

	public const PARAM = 'nsol_fields';

	public function init(): void {
		add_filter( 'woocommerce_rest_prepare_product_object', array( $this, 'prepare_product' ), 20, 3 );
		add_filter( 'woocommerce_rest_pre_insert_product_object', array( $this, 'check_product' ), 20, 3 );
		add_action( 'woocommerce_rest_insert_product_object', array( $this, 'save_post_object' ), 20, 3 );

		add_filter( 'woocommerce_rest_prepare_product_variation_object', array( $this, 'prepare_variation' ), 20, 3 );
		add_filter( 'woocommerce_rest_pre_insert_product_variation_object', array( $this, 'check_variation' ), 20, 3 );
		add_action( 'woocommerce_rest_insert_product_variation_object', array( $this, 'save_post_object' ), 20, 3 );

		add_filter( 'woocommerce_rest_prepare_product_cat', array( $this, 'prepare_category' ), 20, 3 );
		add_filter( 'rest_request_before_callbacks', array( $this, 'check_category' ), 20, 3 );
		add_action( 'woocommerce_rest_insert_product_cat', array( $this, 'save_category' ), 20, 3 );
	}

	/* ------------------------------------------------------------------------------------------ reading */

	/**
	 * @param \WP_REST_Response $response Response.
	 * @param \WC_Product       $object   Product.
	 * @param \WP_REST_Request  $request  Request.
	 */
	public function prepare_product( $response, $object, $request ) {
		$post = get_post( (int) $object->get_id() );
		return $post ? $this->attach( $response, $request, new ObjectRef( ObjectRef::POST, (int) $post->ID ), ContextBuilder::for_post( $post ) ) : $response;
	}

	/**
	 * @param \WP_REST_Response $response Response.
	 * @param \WC_Product       $object   Variation.
	 * @param \WP_REST_Request  $request  Request.
	 */
	public function prepare_variation( $response, $object, $request ) {
		return $this->attach( $response, $request, new ObjectRef( ObjectRef::POST, (int) $object->get_id() ), ContextBuilder::for_variation( (int) $object->get_id() ) );
	}

	/**
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_Term          $item     Category.
	 * @param \WP_REST_Request  $request  Request.
	 */
	public function prepare_category( $response, $item, $request ) {
		return $this->attach( $response, $request, new ObjectRef( ObjectRef::TERM, (int) $item->term_id ), ContextBuilder::for_term( 'product_cat', (int) $item->term_id ) );
	}

	/**
	 * @param \WP_REST_Response   $response Response.
	 * @param \WP_REST_Request    $request  Request.
	 * @param array<string,mixed> $context  Screen context.
	 */
	private function attach( $response, $request, ObjectRef $ref, array $context ) {
		if ( ! $response instanceof \WP_REST_Response || 'embed' === $request->get_param( 'context' ) ) {
			return $response;
		}
		$names = array_keys( FieldAccess::exposed_fields( $context, $ref ) );
		$data  = $response->get_data();
		if ( is_array( $data ) ) {
			$data[ self::PARAM ] = (object) FieldAccess::values( $ref, $names, true );
			$response->set_data( $data );
		}
		return $response;
	}

	/* ------------------------------------------------------------------------------------------ writing */

	/**
	 * Before WooCommerce saves a product: reject the request if the fields are not valid, so nothing is saved.
	 *
	 * @param \WC_Product      $product  Product being prepared.
	 * @param \WP_REST_Request $request  Request.
	 * @param bool             $creating Whether it is new.
	 * @return \WC_Product|\WP_Error
	 */
	public function check_product( $product, $request, $creating ) {
		if ( ! $this->has_fields( $request ) ) {
			return $product;
		}
		if ( $creating || (int) $product->get_id() <= 0 ) {
			$cats    = array_map( static fn( $c ) => (int) ( is_array( $c ) ? ( $c['id'] ?? 0 ) : $c ), (array) $request->get_param( 'categories' ) );
			$context = ContextBuilder::for_new_product( (string) ( $request->get_param( 'type' ) ?: 'simple' ), $cats );
			$ref     = null;
		} else {
			$post = get_post( (int) $product->get_id() );
			if ( ! $post ) {
				return $product;
			}
			$context = ContextBuilder::for_post( $post );
			$ref     = new ObjectRef( ObjectRef::POST, (int) $post->ID );
		}
		return $this->verdict( $product, FieldAccess::validate( $ref, $context, $request->get_param( self::PARAM ) ) );
	}

	/**
	 * @param \WC_Product      $variation Variation being prepared.
	 * @param \WP_REST_Request $request   Request.
	 * @param bool             $creating  Whether it is new.
	 * @return \WC_Product|\WP_Error
	 */
	public function check_variation( $variation, $request, $creating ) {
		if ( ! $this->has_fields( $request ) ) {
			return $variation;
		}
		$id      = (int) $variation->get_id();
		$parent  = (int) ( $request->get_param( 'product_id' ) ?: $variation->get_parent_id() );
		$context = ContextBuilder::for_variation( $id, $parent );
		return $this->verdict( $variation, FieldAccess::validate( $id > 0 ? new ObjectRef( ObjectRef::POST, $id ) : null, $context, $request->get_param( self::PARAM ) ) );
	}

	/**
	 * After WooCommerce saved a product or variation: store the fields.
	 *
	 * @param \WC_Product      $object   Saved object.
	 * @param \WP_REST_Request $request  Request.
	 * @param bool             $creating Whether it is new.
	 */
	public function save_post_object( $object, $request, $creating ): void {
		if ( ! $this->has_fields( $request ) ) {
			return;
		}
		$id      = (int) $object->get_id();
		$context = $object->is_type( 'variation' ) ? ContextBuilder::for_variation( $id ) : ( get_post( $id ) ? ContextBuilder::for_post( get_post( $id ) ) : array() );
		$this->store( new ObjectRef( ObjectRef::POST, $id ), $context, $request );
	}

	/**
	 * Before the category callback runs: reject invalid fields so the category is not created or changed.
	 *
	 * @param mixed            $response Response so far.
	 * @param array            $handler  Matched route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function check_category( $response, $handler, $request ) {
		if ( ! $request instanceof \WP_REST_Request || ! in_array( $request->get_method(), array( 'POST', 'PUT', 'PATCH' ), true ) || ! $this->has_fields( $request ) ) {
			return $response;
		}
		if ( 1 !== preg_match( '#^/wc/v\d+/products/categories(?:/(\d+))?$#', $request->get_route(), $m ) ) {
			return $response;
		}
		$id      = isset( $m[1] ) ? (int) $m[1] : 0;
		$checked = FieldAccess::validate( $id > 0 ? new ObjectRef( ObjectRef::TERM, $id ) : null, ContextBuilder::for_term( 'product_cat', $id ), $request->get_param( self::PARAM ) );
		return is_wp_error( $checked ) ? $checked : $response;
	}

	/**
	 * @param \WP_Term         $term     Saved category.
	 * @param \WP_REST_Request $request  Request.
	 * @param bool             $creating Whether it is new.
	 */
	public function save_category( $term, $request, $creating ): void {
		if ( $this->has_fields( $request ) && $term instanceof \WP_Term ) {
			$this->store( new ObjectRef( ObjectRef::TERM, (int) $term->term_id ), ContextBuilder::for_term( 'product_cat', (int) $term->term_id ), $request );
		}
	}

	/* ------------------------------------------------------------------------------------------ helpers */

	/** @param \WP_REST_Request $request Request. */
	private function has_fields( $request ): bool {
		return $request instanceof \WP_REST_Request && null !== $request->get_param( self::PARAM );
	}

	/**
	 * @param mixed                       $object  What to hand back when the fields are fine.
	 * @param array<string,mixed>|\WP_Error $checked Result of FieldAccess::validate().
	 * @return mixed
	 */
	private function verdict( $object, $checked ) {
		return is_wp_error( $checked ) ? $checked : $object;
	}

	/**
	 * @param array<string,mixed> $context Screen context.
	 * @param \WP_REST_Request    $request Request.
	 */
	private function store( ObjectRef $ref, array $context, $request ): void {
		$result = FieldAccess::write( $ref, $context, $request->get_param( self::PARAM ) );
		if ( is_wp_error( $result ) ) {
			// Validated before the save; reaching this means the groups changed in between. Never fail silently.
			Logger::error( 'WooCommerce REST: custom fields were not saved', array( 'object' => (string) $ref, 'error' => $result->get_error_message() ) );
		}
	}
}
