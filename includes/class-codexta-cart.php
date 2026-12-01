<?php
/**
 * Keeps a logged-in customer's saved cart in step with changes the assistant makes.
 *
 * @package Codexta_Assistant
 */

defined( 'ABSPATH' ) || exit;

/**
 * The assistant edits the cart through the Store API with the page's Cart-Token, a request with no logged-in user. WooCommerce
 * saves a customer's cart to user meta (the persistent cart) only when the request has a current user, so those changes never
 * reached it: once the cart emptied, the customer's next page load restored the stale saved copy, and items the shopper had
 * just had removed came back. This mirrors WooCommerce's own persistent-cart hooks for the customer the Cart-Token names.
 */
class Codexta_Cart {

	/**
	 * Register on the hooks WooCommerce itself saves the persistent cart on.
	 */
	public static function init() {
		foreach ( array( 'woocommerce_add_to_cart', 'woocommerce_cart_item_removed', 'woocommerce_cart_item_restored', 'woocommerce_cart_item_set_quantity' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'save' ), 20 );
		}
	}

	/**
	 * Save the cart as the persistent cart of the logged-in customer whose session a Cart-Token request is changing.
	 */
	public static function save() {
		if ( get_current_user_id() || empty( $_SERVER['HTTP_CART_TOKEN'] ) || ! function_exists( 'WC' ) || ! WC()->session || ! WC()->cart ) {
			return; // With a current user WooCommerce saves it itself; without a Cart-Token this is not a Store API cart call.
		}
		// phpcs:ignore WooCommerce.Commenting.CommentHooks, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
		if ( ! apply_filters( 'woocommerce_persistent_cart_enabled', true ) ) {
			return;
		}
		$customer_id = (string) WC()->session->get_customer_id();
		if ( ! ctype_digit( $customer_id ) || ! get_userdata( (int) $customer_id ) ) {
			return; // A guest's session id is a "t_..." string: guests have no saved cart.
		}
		$cart = array();
		foreach ( WC()->cart->get_cart() as $key => $values ) { // What WC_Cart_Session::get_cart_for_session() stores, which WC_Cart keeps protected.
			unset( $values['data'] );
			$cart[ $key ] = $values;
		}
		update_user_meta( (int) $customer_id, '_woocommerce_persistent_cart_' . get_current_blog_id(), array( 'cart' => $cart ) );
	}
}
