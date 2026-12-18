<?php
/**
 * Read and normalize the six UC-01 product criteria.
 *
 * @package Aurelia_Compare
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product reader only; comparison selection and availability rules live elsewhere.
 */
class Aurelia_Compare_Standalone_Reader {

	/**
	 * Read one product for the current WordPress user.
	 *
	 * Empty term collections are arrays. Missing price/ingredients and an unrated
	 * average are null. Price amounts remain decimal strings, including "0".
	 *
	 * @param int $product_id Positive WooCommerce product ID.
	 * @return array|WP_Error Normalized data or a technical/access error.
	 */
	public function read( $product_id ) {
		if ( ! is_int( $product_id ) || $product_id < 1 ) {
			return new WP_Error( 'aurelia_invalid_product_id', 'A positive integer product ID is required.' );
		}

		if (
			! function_exists( 'wc_get_product' ) ||
			! did_action( 'woocommerce_init' ) ||
			! did_action( 'woocommerce_after_register_taxonomy' ) ||
			! did_action( 'woocommerce_after_register_post_type' )
		) {
			return new WP_Error( 'aurelia_woocommerce_not_ready', 'WooCommerce product data is not ready.' );
		}

		$product = wc_get_product( $product_id );

		if ( ! $product instanceof WC_Product ) {
			return new WP_Error( 'aurelia_product_not_found', 'The product could not be read.' );
		}

		if ( ! $this->can_read_product( $product ) ) {
			return new WP_Error( 'aurelia_product_access_denied', 'You do not have permission to read this product.' );
		}

		$terms = array();

		foreach (
			array(
				'brands'     => 'product_brand',
				'skin_types' => 'pa_loai-da',
				'benefits'   => 'pa_cong-dung',
			) as $field => $taxonomy
		) {
			$terms[ $field ] = $this->read_terms( $product_id, $taxonomy );

			if ( is_wp_error( $terms[ $field ] ) ) {
				return $terms[ $field ];
			}
		}

		$amount      = $this->normalize_text( $product->get_price() );
		$ingredients = $this->normalize_text( $product->get_meta( 'aurelia_ingredients', true ) );

		if ( is_wp_error( $amount ) ) {
			return $amount;
		}

		if ( is_wp_error( $ingredients ) ) {
			return $ingredients;
		}

		return array(
			'product_id'  => $product->get_id(),
			'name'        => $product->get_name(),
			'brands'      => $terms['brands'],
			'price'       => array(
				'amount'   => $amount,
				'currency' => get_woocommerce_currency(),
			),
			'skin_types'  => $terms['skin_types'],
			'benefits'    => $terms['benefits'],
			'ingredients' => $ingredients,
			'rating'      => $this->read_rating( $product ),
		);
	}

	/**
	 * Apply native WordPress access checks before returning product fields.
	 *
	 * Ancestors are checked for access only; their criteria are never substituted
	 * for the requested product's data. Catalog visibility and stock are not used
	 * as comparison-availability decisions.
	 *
	 * @param WC_Product $product Product being read.
	 * @return bool
	 */
	private function can_read_product( WC_Product $product ) {
		$post = get_post( $product->get_id() );

		if ( ! $post ) {
			return false;
		}

		$post_ids = array_merge( array( $post->ID ), get_post_ancestors( $post ) );

		foreach ( $post_ids as $post_id ) {
			$related_post = get_post( $post_id );

			if ( ! $related_post ) {
				return false;
			}

			if ( ! is_post_publicly_viewable( $related_post ) && ! current_user_can( 'read_post', $post_id ) ) {
				return false;
			}

			if ( post_password_required( $related_post ) && ! current_user_can( 'edit_post', $post_id ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Read complete term names without splitting punctuation inside a name.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $taxonomy Existing product taxonomy.
	 * @return string[]|WP_Error
	 */
	private function read_terms( $product_id, $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return new WP_Error( 'aurelia_missing_product_taxonomy', 'A required product taxonomy is not registered.' );
		}

		$values = wc_get_product_terms( $product_id, $taxonomy, array( 'fields' => 'names' ) );

		if ( is_wp_error( $values ) ) {
			return $values;
		}

		if ( ! is_array( $values ) ) {
			return new WP_Error( 'aurelia_invalid_product_data', 'Product terms must be a list of names.' );
		}

		$names = array();

		foreach ( $values as $value ) {
			$name = $this->normalize_text( $value );

			if ( is_wp_error( $name ) ) {
				return $name;
			}

			if ( null !== $name ) {
				$names[] = $name;
			}
		}

		return $names;
	}

	/**
	 * Normalize a textual value without treating numeric zero as missing.
	 *
	 * @param mixed $value API value.
	 * @return string|null|WP_Error
	 */
	private function normalize_text( $value ) {
		if ( null === $value ) {
			return null;
		}

		if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
			return new WP_Error( 'aurelia_invalid_product_data', 'A product text value has an unexpected type.' );
		}

		$value = trim( (string) $value );

		return '' === $value ? null : $value;
	}

	/**
	 * Read WooCommerce's approved-review aggregates without recalculating them.
	 *
	 * @param WC_Product $product Product being read.
	 * @return array
	 */
	private function read_rating( WC_Product $product ) {
		$rating_count = (int) $product->get_rating_count();

		return array(
			'average'      => $rating_count > 0 ? (float) $product->get_average_rating() : null,
			'rating_count' => $rating_count,
			'review_count' => (int) $product->get_review_count(),
		);
	}
}
