<?php
/**
 * The short-lived signed token the browser hands to the Codexta chat frame.
 *
 * @package Codexta_Assistant
 */

defined( 'ABSPATH' ) || exit;

/**
 * admin-ajax.php?action=codexta_token: an HS256 JWT signed with the shared secret that says who the visitor is.
 */
class Codexta_Token {

	const ACTION = 'codexta_token';
	const TTL    = 120;

	/**
	 * Register the endpoint for logged-in users and guests.
	 */
	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'serve' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( __CLASS__, 'serve' ) );
	}

	/**
	 * The endpoint URL. For a logged-in visitor it carries a nonce of theirs: their token names them, so only their own page may ask for it.
	 * A guest's has none (a guest's token names nobody, and a nonce baked into a cached storefront page would go stale).
	 *
	 * @return string
	 */
	public static function url() {
		$url = admin_url( 'admin-ajax.php?action=' . self::ACTION );
		return is_user_logged_in() ? add_query_arg( '_ajax_nonce', wp_create_nonce( self::ACTION ), $url ) : $url;
	}

	/**
	 * Answer a token request as text/plain.
	 *
	 * A logged-in visitor's request must carry their nonce (see url()). Another site can neither read the answer (no CORS headers are ever sent) nor send the request cross-origin with the
	 * required custom header without a preflight, which fails. Browsers that send Fetch Metadata must say same-origin.
	 */
	public static function serve() {
		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );

		$site = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ) : 'same-origin';
		if ( 'same-origin' !== $site || ! isset( $_SERVER['HTTP_X_CODEXTA_REQUEST'] ) ) {
			status_header( 403 );
			exit;
		}
		if ( is_user_logged_in() && false === check_ajax_referer( self::ACTION, '_ajax_nonce', false ) ) {
			status_header( 403 );
			exit;
		}
		$token = self::mint();
		if ( '' === $token ) {
			status_header( 404 );
			exit;
		}
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $token ); // A base64url JWT: escaping leaves it as it is.
		exit;
	}

	/**
	 * Build a token for the current visitor. Empty when the site is not connected.
	 *
	 * @return string
	 */
	public static function mint() {
		if ( ! Codexta_Connect::is_connected() ) {
			return '';
		}
		$secret = Codexta_Connect::shared_secret();
		if ( '' === $secret ) {
			return '';
		}

		$now    = time();
		$claims = array(
			'iss' => Codexta_Connect::site_uuid(),
			'aud' => 'codexta',
		);

		$user = wp_get_current_user();
		if ( $user->exists() ) {
			$claims['sub']   = (string) $user->ID;
			$claims['email'] = $user->user_email;
		}
		$cart = self::cart_token();
		if ( '' !== $cart ) {
			$claims['cart'] = $cart;
		}
		$claims['checkout'] = wc_get_checkout_url();
		$claims['cartUrl']  = wc_get_cart_url();
		$claims['locale']   = get_locale();
		$claims['iat']      = $now;
		$claims['exp']      = $now + self::TTL;
		$claims['jti']      = bin2hex( random_bytes( 16 ) );

		return self::sign( $claims, $secret );
	}

	/**
	 * The single-use token of the "Open Codexta" button: who the signed-in staff member is and what they may do, valid for a minute.
	 * Codexta accepts it once, at its admin page only (aud codexta-admin), and answers with a session of its own. Empty when not connected.
	 *
	 * @return string
	 */
	public static function launch() {
		$secret = Codexta_Connect::shared_secret();
		$user   = wp_get_current_user();
		if ( '' === $secret || ! $user->exists() ) {
			return '';
		}
		$now = time();
		return self::sign(
			array(
				'iss'   => Codexta_Connect::site_uuid(),
				'aud'   => 'codexta-admin',
				'sub'   => (string) $user->ID,
				'email' => $user->user_email,
				'caps'  => array_values( array_filter( array( 'manage_options', 'manage_woocommerce' ), array( $user, 'has_cap' ) ) ),
				'iat'   => $now,
				'exp'   => $now + 60,
				'jti'   => bin2hex( random_bytes( 16 ) ),
			),
			$secret
		);
	}

	/**
	 * An HS256 JWT of the claims.
	 *
	 * @param array  $claims Claims.
	 * @param string $secret The shared secret.
	 * @return string
	 */
	private static function sign( $claims, $secret ) {
		$signing = self::b64( wp_json_encode( array( 'alg' => 'HS256', 'typ' => 'JWT' ) ) ) . '.' . self::b64( wp_json_encode( $claims ) );
		return $signing . '.' . self::b64( hash_hmac( 'sha256', $signing, $secret, true ) );
	}

	/**
	 * The Store API Cart-Token of the visitor's own WooCommerce session, so the agent edits the cart the browser shows.
	 *
	 * @return string
	 */
	private static function cart_token() {
		if ( ! function_exists( 'WC' ) || ! WC()->session instanceof WC_Session_Handler ) {
			return '';
		}
		// A guest has no session until something is in the cart: start one so the token and the browser cookie name the same cart.
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		$customer_id = (string) WC()->session->get_customer_id();
		if ( '' === $customer_id ) {
			return '';
		}
		if ( class_exists( '\Automattic\WooCommerce\StoreApi\Utilities\CartTokenUtils' ) ) {
			return \Automattic\WooCommerce\StoreApi\Utilities\CartTokenUtils::get_cart_token( $customer_id );
		}
		// WooCommerce before CartTokenUtils: the same JWT built by JsonWebToken.
		if ( class_exists( '\Automattic\WooCommerce\StoreApi\Utilities\JsonWebToken' ) ) {
			return \Automattic\WooCommerce\StoreApi\Utilities\JsonWebToken::create(
				array(
					'user_id' => $customer_id,
					'exp'     => time() + intval( apply_filters( 'wc_session_expiration', DAY_IN_SECONDS * 2 ) ), // phpcs:ignore WooCommerce.Commenting.CommentHooks, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
					'iss'     => 'store-api',
				),
				'@' . wp_salt()
			);
		}
		return '';
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $data Raw bytes.
	 * @return string
	 */
	private static function b64( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}
}
