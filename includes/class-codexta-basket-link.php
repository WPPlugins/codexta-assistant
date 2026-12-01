<?php
/**
 * The "ready basket" link of the shop's social channels: one address that puts several products into the shopper's cart.
 *
 * @package Codexta_Assistant
 */

defined( 'ABSPATH' ) || exit;

/**
 * An Instagram, Messenger or WhatsApp conversation holds no basket of its own, and WooCommerce's own link (`?add-to-cart=`) adds one
 * product. The assistant therefore sends `https://shop/?codexta_basket=7,8,12`: opening it puts each of those products into the
 * shopper's own cart (one of each) once they confirm on the shop, and shows the cart. Only what the shopper could add by hand is added: a published, simple,
 * purchasable, in-stock product; anything else (a variable product, a sold-out one, an unknown id) is skipped. No price, coupon or
 * quantity travels in the link, and nothing is added for anyone but the visitor who opens it.
 */
class Codexta_Basket_Link {

	const PARAM = 'codexta_basket';

	/** Most products one link can add. */
	const MAX_ITEMS = 9;

	/**
	 * Register after WooCommerce's own `?add-to-cart=` handler (wp_loaded, priority 20), when the cart and its session are ready.
	 */
	public static function init() {
		add_action( 'wp_loaded', array( __CLASS__, 'handle' ), 30 );
	}

	/**
	 * The product ids a link names: digits only, no repeats, at most MAX_ITEMS.
	 *
	 * @param string $raw The `codexta_basket` value, e.g. "7,8,12".
	 * @return int[]
	 */
	public static function parse_ids( $raw ) {
		$ids = array();
		foreach ( explode( ',', (string) $raw ) as $part ) {
			$part = trim( $part );
			if ( '' === $part || strlen( $part ) > 20 || ! ctype_digit( $part ) ) {
				continue;
			}
			$id = (int) $part;
			if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
			if ( count( $ids ) >= self::MAX_ITEMS ) {
				break;
			}
		}
		return $ids;
	}

	/**
	 * Opening the link (GET) shows the products it would add and asks the visitor to confirm; their confirmation (POST, with a nonce
	 * bound to their session, see Codexta_Link_Confirm) adds them to the cart and shows it.
	 */
	public static function handle() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'post' === $method ) {
			// The visitor confirmed: the nonce must be the one shown to this session for a basket link, before the ids are read.
			if ( ! isset( $_POST['codexta_link_nonce'], $_POST[ self::PARAM ] ) || ! is_string( $_POST['codexta_link_nonce'] ) || ! Codexta_Link_Confirm::load_cart() || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['codexta_link_nonce'] ) ), Codexta_Link_Confirm::action( 'basket' ) ) ) {
				return;
			}
			$post = true;
			$ids  = is_string( $_POST[ self::PARAM ] ) ? self::parse_ids( sanitize_text_field( wp_unslash( $_POST[ self::PARAM ] ) ) ) : array();
		} elseif ( 'get' === $method ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- opening the link only shows the confirmation page, it changes nothing.
			if ( ! isset( $_GET[ self::PARAM ] ) || ! is_string( $_GET[ self::PARAM ] ) ) {
				return;
			}
			$post = false;
			$ids  = self::parse_ids( sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) );
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			if ( ! Codexta_Link_Confirm::load_cart() ) {
				return;
			}
		} else {
			return;
		}
		$products = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product && 'publish' === $product->get_status() && $product->is_type( 'simple' ) && $product->is_purchasable() && $product->is_in_stock() ) {
				$products[ $id ] = $product;
			}
		}

		if ( ! $post ) {
			if ( empty( $products ) ) {
				wp_safe_redirect( wc_get_cart_url() );
				exit;
			}
			Codexta_Link_Confirm::page(
				'basket',
				__( 'Add these products to your cart?', 'codexta-assistant' ),
				array_map(
					function ( $product ) {
						return Codexta_Link_Confirm::line( $product, 1 );
					},
					array_values( $products )
				),
				__( 'Add to cart', 'codexta-assistant' ),
				array( self::PARAM => implode( ',', array_keys( $products ) ) )
			);
		}
		foreach ( array_keys( $products ) as $id ) {
			WC()->cart->add_to_cart( $id, 1 );
		}
		wp_safe_redirect( wc_get_cart_url() );
		exit;
	}
}
