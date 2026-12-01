<?php
/**
 * Keeps Codexta's WooCommerce REST key to the requests Codexta actually makes.
 *
 * @package Codexta_Assistant
 */

defined( 'ABSPATH' ) || exit;

/**
 * The key Codexta gets when a shop connects has to be read/write (it registers its webhooks and the back-office assistant edits products and coupons), and
 * WooCommerce cannot limit a key to some routes. This does: a request made with one of OUR keys (description "Codexta Assistant ...") is refused unless its
 * method and route are on the list below, so a leaked key cannot reach orders' payments, users, settings, plugins or any other part of the shop.
 *
 * It works by itself: nothing to set, and keys the merchant made for anything else are never looked at. The list is what Codexta's tools and server really
 * call (the seed tools under workspace-seed/tools/woocommerce, WooCommerceAdapter); a route a new Codexta version starts using has to be added here.
 * A developer can widen it with the codexta_allowed_rest_routes filter, or switch the guard off with codexta_rest_guard_enabled.
 */
class Codexta_Rest_Guard {

	/**
	 * Register the filter. Priority 5: before WooCommerce's own permission check (10).
	 */
	public static function init() {
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'check' ), 5, 3 );
	}

	/**
	 * Method => route patterns, under /wc/v3. A write is listed on its own; a read never allows a write.
	 *
	 * @return array<string,string[]>
	 */
	public static function allowed() {
		$id    = '\d{1,12}';
		$read  = array(
			'system_status',
			'data/currencies/current',
			'reports(/[a-z_]{1,30})?',
			'(orders|customers|coupons|products|webhooks)(/' . $id . ')?',
			'orders/' . $id . '/(notes|refunds)(/' . $id . ')?',
			'products/(categories|tags|attributes|reviews)(/' . $id . ')?',
			'products/' . $id . '/variations(/' . $id . ')?',
		);
		$write = array(
			'POST'   => array( 'products', 'coupons', 'webhooks' ),
			'PUT'    => array( 'products/' . $id, 'products/' . $id . '/variations/' . $id, 'customers/' . $id, 'webhooks/' . $id ),
			'DELETE' => array( 'webhooks/' . $id ),
		);
		$list  = array_merge( array( 'GET' => $read, 'HEAD' => $read ), $write );
		return (array) apply_filters( 'codexta_allowed_rest_routes', $list );
	}

	/**
	 * Refuse a request made with a Codexta key that is not on the list.
	 *
	 * @param mixed           $result  Short-circuit value (untouched unless refusing).
	 * @param WP_REST_Server  $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function check( $result, $server, $request ) {
		if ( null !== $result || ! apply_filters( 'codexta_rest_guard_enabled', true ) || ! $request instanceof WP_REST_Request || ! self::is_codexta_key_request() ) {
			return $result;
		}
		$method = strtoupper( $request->get_method() );
		$route  = $request->get_route();
		if ( 0 === strpos( $route, '/wc/v3/' ) ) {
			$route = substr( $route, 6 );
			foreach ( self::allowed() as $verb => $patterns ) {
				if ( $verb !== $method ) {
					continue;
				}
				foreach ( (array) $patterns as $pattern ) {
					if ( preg_match( '#^/' . $pattern . '/?$#', $route ) ) {
						return $result;
					}
				}
			}
		}
		return new WP_Error(
			'codexta_route_not_allowed',
			__( 'The Codexta Assistant key cannot make this request. Update the Codexta Assistant plugin if Codexta needs it.', 'codexta-assistant' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Whether this request was made with a key the plugin's connection created: the key the request carries (Codexta's header, Basic credentials or the
	 * query string, the three ways WooCommerce reads one) is in the keys table with our description, and its user is the one WooCommerce signed in.
	 *
	 * @return bool
	 */
	private static function is_codexta_key_request() {
		$user_id = get_current_user_id();
		if ( $user_id < 1 ) {
			return false;
		}
		$candidates = array();
		foreach ( array( 'HTTP_X_CODEXTA_KEY', 'PHP_AUTH_USER' ) as $name ) {
			if ( ! empty( $_SERVER[ $name ] ) ) {
				$candidates[] = sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) );
			}
		}
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $name ) {
			$header = empty( $_SERVER[ $name ] ) ? '' : sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) );
			if ( 0 === stripos( $header, 'basic ' ) ) {
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- HTTP Basic credentials are base64 by definition.
				$decoded = base64_decode( substr( $header, 6 ), true );
				if ( false !== $decoded && false !== strpos( $decoded, ':' ) ) {
					$candidates[] = sanitize_text_field( strstr( $decoded, ':', true ) );
				}
			}
		}
		// WooCommerce's own query-string key authentication, read only to recognise our key; it never grants anything here.
		if ( ! empty( $_GET['consumer_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a REST API key request, not a form.
			$candidates[] = sanitize_text_field( wp_unslash( $_GET['consumer_key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		global $wpdb;
		foreach ( array_unique( array_filter( $candidates ) ) as $key ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT user_id, description FROM %i WHERE consumer_key = %s', $wpdb->prefix . 'woocommerce_api_keys', wc_api_hash( $key ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $row && (int) $row->user_id === $user_id && 0 === strpos( (string) $row->description, 'Codexta Assistant' ) ) {
				return true;
			}
		}
		return false;
	}
}
