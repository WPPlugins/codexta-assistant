<?php
/**
 * Cart links signed by Codexta: ?codexta_cart=<base64url json>&s=<base64url hmac> offers the given lines; once the visitor confirms they fill a fresh cart.
 *
 * @package Codexta_Assistant
 */

defined( 'ABSPATH' ) || exit;

/**
 * Codexta hands an AI shopping agent (MCP) a link with the lines the shopper chose; the shopper opens it in their own browser. The payload is
 * {"i": [[product_id, variation_id, quantity], ...]} and the signature is HMAC-SHA256("cart|" . payload) with the shared secret, so only Codexta
 * can make one. Nothing is reserved: the lines go into the cart as the shop sells them now.
 */
class Codexta_Cart_Link {

	/**
	 * Register the hook (only while the site is connected).
	 */
	public static function init() {
		add_action(
			'init',
			function () {
				if ( Codexta_Connect::is_connected() ) {
					add_action( 'wp_loaded', array( __CLASS__, 'restore' ), 30 );
				}
			},
			0
		);
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $raw Bytes.
	 * @return string
	 */
	private static function b64( $raw ) {
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * The link's lines once its signature checks out: [[product_id, variation_id, quantity], ...], at most 30. Empty otherwise.
	 *
	 * @param string $payload The codexta_cart value.
	 * @param string $sig     The s value.
	 * @return array
	 */
	private static function lines( $payload, $sig ) {
		$secret = Codexta_Connect::shared_secret();
		if ( '' === $secret || '' === $payload || ! hash_equals( self::b64( hash_hmac( 'sha256', 'cart|' . $payload, $secret, true ) ), $sig ) ) {
			return array();
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a transport encoding, signed above.
		$data  = json_decode( (string) base64_decode( strtr( $payload, '-_', '+/' ) ), true );
		$lines = array();
		if ( ! is_array( $data ) || empty( $data['i'] ) || ! is_array( $data['i'] ) ) {
			return $lines;
		}
		foreach ( array_slice( $data['i'], 0, 30 ) as $line ) {
			if ( is_array( $line ) && count( $line ) >= 3 ) {
				$lines[] = array_map( 'intval', array_slice( $line, 0, 3 ) );
			}
		}
		return $lines;
	}

	/**
	 * Opening the link (GET) shows what it holds and asks the visitor to confirm; their confirmation (POST, with a nonce bound to
	 * their session, see Codexta_Link_Confirm) replaces the cart with those lines and shows it. The signature is checked both times.
	 */
	public static function restore() {
		if ( is_admin() || wp_doing_ajax() || ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'post' === $method ) {
			// The visitor confirmed: the nonce must be the one shown to this session for a cart link, before anything else is read.
			if ( ! isset( $_POST['codexta_cart'], $_POST['codexta_link_nonce'] ) || ! is_string( $_POST['codexta_link_nonce'] ) || ! Codexta_Link_Confirm::load_cart() || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['codexta_link_nonce'] ) ), Codexta_Link_Confirm::action( 'cart' ) ) ) {
				return;
			}
			$post    = true;
			$payload = is_string( $_POST['codexta_cart'] ) ? sanitize_text_field( wp_unslash( $_POST['codexta_cart'] ) ) : '';
			$sig     = isset( $_POST['s'] ) && is_string( $_POST['s'] ) ? sanitize_text_field( wp_unslash( $_POST['s'] ) ) : '';
		} elseif ( 'get' === $method ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- opening the link only shows the confirmation page, it changes nothing.
			if ( ! isset( $_GET['codexta_cart'], $_GET['s'] ) || ! is_string( $_GET['codexta_cart'] ) || ! is_string( $_GET['s'] ) ) {
				return;
			}
			$post    = false;
			$payload = sanitize_text_field( wp_unslash( $_GET['codexta_cart'] ) );
			$sig     = sanitize_text_field( wp_unslash( $_GET['s'] ) );
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		} else {
			return;
		}
		$lines = self::lines( $payload, $sig );
		if ( empty( $lines ) || ! Codexta_Link_Confirm::load_cart() ) {
			return;
		}

		$names = array();
		foreach ( $lines as list( $product_id, $variation_id, $qty ) ) {
			$product = wc_get_product( $variation_id ? $variation_id : $product_id );
			if ( ! $product || 'publish' !== $product->get_status() || ! $product->is_purchasable() || ! $product->is_in_stock()
				|| ( $variation_id && ( ! $product->is_type( 'variation' ) || $product_id !== $product->get_parent_id() ) ) ) {
				return;
			}
			$names[] = Codexta_Link_Confirm::line( $product, max( 1, $qty ) );
		}
		if ( ! $post ) {
			Codexta_Link_Confirm::page(
				'cart',
				WC()->cart->is_empty()
					? __( 'Put these products in your cart?', 'codexta-assistant' )
					: __( 'Replace what is in your cart with these products?', 'codexta-assistant' ),
				$names,
				__( 'Go to cart', 'codexta-assistant' ),
				array(
					'codexta_cart' => $payload,
					's'            => $sig,
				)
			);
		}
		self::replace_cart( WC()->cart, $lines );
		wp_safe_redirect( wc_get_cart_url() );
		exit;
	}

	/**
	 * Replace the cart, restoring the original if WooCommerce rejects any line.
	 *
	 * @param WC_Cart $cart  The shopper's cart.
	 * @param array   $lines The products and quantities to add.
	 */
	private static function replace_cart( $cart, $lines ) {
		$contents = $cart->get_cart_contents();
		$removed  = $cart->get_removed_cart_contents();
		$coupons  = $cart->get_applied_coupons();

		$cart->set_cart_contents( array() );
		$cart->set_removed_cart_contents( array() );
		$cart->set_applied_coupons( array() );
		foreach ( $lines as $line ) {
			list( $product_id, $variation_id, $qty ) = $line;
			$qty        = max( 1, $qty );
			$attributes = array();
			if ( $variation_id ) {
				$variation  = wc_get_product( $variation_id );
				$attributes = $variation ? $variation->get_variation_attributes() : array();
			}
			// Match WooCommerce's storefront form handler so extensions can validate the addition.
			// phpcs:ignore WooCommerce.Commenting.CommentHooks, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
			$allowed = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $qty, $variation_id, $attributes );
			if ( ! $allowed || ! $cart->add_to_cart( $product_id, $qty, $variation_id, $attributes ) ) {
				$cart->set_cart_contents( $contents );
				$cart->set_removed_cart_contents( $removed );
				$cart->set_applied_coupons( $coupons );
				$cart->calculate_totals();
				// Successful earlier lines may already have updated the customer's saved cart.
				$session = new WC_Cart_Session( $cart );
				$session->persistent_cart_update();
				wc_add_notice( __( 'The products in this link could not all be added. Your previous cart has been kept.', 'codexta-assistant' ), 'error' );
				return;
			}
		}
	}
}
