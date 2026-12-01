<?php
/**
 * Lets Codexta send its WooCommerce REST keys in headers when the Authorization header is taken.
 *
 * @package Codexta_Assistant
 */

defined( 'ABSPATH' ) || exit;

/**
 * A shop behind its own web-server login (a staging site) uses the Authorization header for that login, so WooCommerce's Basic authentication has no
 * room for the REST keys; they used to travel in the URL, where the shop's access log keeps them. Codexta now sends them as X-Codexta-Key and
 * X-Codexta-Secret instead, and this hands them to WooCommerce as the Basic credentials it expects. WooCommerce still checks them exactly as before:
 * a header that is not a valid key and secret authenticates nobody.
 */
class Codexta_Rest_Auth {

	/**
	 * Register the filter, ahead of WooCommerce's own (priority 15).
	 */
	public static function init() {
		add_filter( 'determine_current_user', array( __CLASS__, 'from_headers' ), 1 );
	}

	/**
	 * Copy the two headers into the credentials WooCommerce reads, on a REST request only.
	 *
	 * @param int|false $user The user so far (untouched).
	 * @return int|false
	 */
	public static function from_headers( $user ) {
		$key    = isset( $_SERVER['HTTP_X_CODEXTA_KEY'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_CODEXTA_KEY'] ) ) : '';
		$secret = isset( $_SERVER['HTTP_X_CODEXTA_SECRET'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_CODEXTA_SECRET'] ) ) : '';
		if ( '' === $key || '' === $secret ) {
			return $user;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( false !== strpos( $uri, '/' . rest_get_url_prefix() . '/' ) || false !== strpos( $uri, 'rest_route=' ) ) {
			$_SERVER['PHP_AUTH_USER'] = $key;
			$_SERVER['PHP_AUTH_PW']   = $secret;
		}
		return $user;
	}
}
