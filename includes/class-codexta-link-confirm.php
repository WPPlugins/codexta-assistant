<?php
/**
 * The confirmation step of the links that change a shopper's cart (Codexta_Cart_Link, Codexta_Basket_Link).
 *
 * @package Codexta_Assistant
 */

defined( 'ABSPATH' ) || exit;

/**
 * Opening a link (GET) never changes the cart: it shows what the link holds and a button. The button posts the link's values back
 * with a nonce bound to the visitor's own WooCommerce session (field codexta_link_nonce, action from action()), and only that POST
 * changes the cart. A link someone else made the visitor open, or a form another site posts, therefore does nothing until the
 * visitor confirms on this shop.
 */
class Codexta_Link_Confirm {

	/**
	 * Load the cart and its session, starting a guest session if there is none, so the nonce can name it.
	 *
	 * @return bool False when WooCommerce has no cart to work with.
	 */
	public static function load_cart() {
		if ( ! function_exists( 'WC' ) || ! function_exists( 'wc_load_cart' ) ) {
			return false;
		}
		if ( null === WC()->session || null === WC()->cart ) {
			wc_load_cart();
		}
		if ( null === WC()->session || null === WC()->cart ) {
			return false;
		}
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		return true;
	}

	/**
	 * The nonce action: one per link kind and per visitor session, so a nonce shown to one visitor is useless to anyone else.
	 *
	 * @param string $kind Link kind, e.g. "cart".
	 * @return string
	 */
	public static function action( $kind ) {
		return 'codexta_' . $kind . '_link|' . WC()->session->get_customer_id();
	}

	/**
	 * Show the confirmation page and stop.
	 *
	 * @param string   $kind   Link kind.
	 * @param string   $intro  What confirming does, plain text.
	 * @param string[] $lines  The products, plain text, one per line.
	 * @param string   $button Button label.
	 * @param array    $fields The link's own values to post back, name => value.
	 */
	public static function page( $kind, $intro, $lines, $button, $fields ) {
		nocache_headers();
		header( 'Content-Security-Policy: frame-ancestors \'none\'' );
		header( 'X-Frame-Options: DENY' );
		header( 'Referrer-Policy: no-referrer' );
		$html  = '<h1>' . esc_html( get_bloginfo( 'name' ) ) . '</h1>';
		$html .= '<p>' . esc_html( $intro ) . '</p><ul>';
		foreach ( $lines as $line ) {
			$html .= '<li>' . esc_html( $line ) . '</li>';
		}
		$html .= '</ul><form method="post" action="' . esc_url( home_url( '/' ) ) . '">';
		foreach ( $fields as $name => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		$html .= '<input type="hidden" name="codexta_link_nonce" value="' . esc_attr( wp_create_nonce( self::action( $kind ) ) ) . '">';
		$html .= '<p><button type="submit" class="button">' . esc_html( $button ) . '</button> ';
		$html .= '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'No thanks', 'codexta-assistant' ) . '</a></p></form>';
		$allowed = array(
			'h1'     => array(),
			'p'      => array(),
			'ul'     => array(),
			'li'     => array(),
			'a'      => array( 'href' => true ),
			'form'   => array(
				'method' => true,
				'action' => true,
			),
			'input'  => array(
				'type'  => true,
				'name'  => true,
				'value' => true,
			),
			'button' => array(
				'type'  => true,
				'class' => true,
			),
		);
		wp_die( wp_kses( $html, $allowed ), esc_html( get_bloginfo( 'name' ) ), array( 'response' => 200 ) );
		exit;
	}

	/**
	 * A product's name for the confirmation list, with the quantity when more than one.
	 *
	 * @param WC_Product $product Product or variation.
	 * @param int        $qty     Quantity.
	 * @return string
	 */
	public static function line( $product, $qty ) {
		$name = wp_strip_all_tags( $product->get_name() );
		/* translators: 1: quantity, 2: product name */
		return $qty > 1 ? sprintf( __( '%1$d × %2$s', 'codexta-assistant' ), $qty, $name ) : $name;
	}
}
