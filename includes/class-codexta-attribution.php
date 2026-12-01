<?php
/**
 * Marks the cart lines the assistant adds, so the order they end in can be credited to the conversation.
 *
 * @package Codexta_Assistant
 */

defined( 'ABSPATH' ) || exit;

/**
 * Codexta adds an item through the Store API with an X-Codexta-Chat header naming the conversation. The line keeps it in its cart item data, and
 * at checkout it becomes the hidden line item meta _codexta, which WooCommerce sends in its order.created webhook (guests too).
 */
class Codexta_Attribution {

	const HEADER        = 'HTTP_X_CODEXTA_CHAT';
	const HEADER_FIELDS = 'HTTP_X_CODEXTA_FIELDS';
	const META          = '_codexta';

	/**
	 * Register the hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'mark_line' ) );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'show_fields' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'copy_to_order' ), 10, 3 );
	}

	/**
	 * Keep the conversation on the line being added, when the request names one.
	 *
	 * @param array $data Cart item data.
	 * @return array
	 */
	public static function mark_line( $data ) {
		$chat = isset( $_SERVER[ self::HEADER ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ self::HEADER ] ) ) : '';
		if ( 1 === preg_match( '/^[A-Za-z0-9_-]{8,128}$/', $chat ) ) {
			$data['codexta_chat'] = $chat;
		}
		$fields = self::read_fields();
		if ( $fields ) {
			$data['codexta_fields'] = $fields;
		}
		return $data;
	}

	/**
	 * The merchant-defined custom fields (e.g. "Passport ID") the request carries: X-Codexta-Fields is base64 of a JSON array of {name, value}.
	 * At most 10, name 1-50 and value 1-250 characters after trim, names unique (case-insensitive), _codexta reserved; any violation drops the whole header.
	 *
	 * @return array[] List of array( 'name' => string, 'value' => string ), empty when absent or invalid.
	 */
	private static function read_fields() {
		if ( empty( $_SERVER[ self::HEADER_FIELDS ] ) ) {
			return array();
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a transport encoding for non-ASCII names, not obfuscation.
		$json = base64_decode( sanitize_text_field( wp_unslash( $_SERVER[ self::HEADER_FIELDS ] ) ), true );
		$list = false === $json ? null : json_decode( $json, true );
		if ( ! is_array( $list ) || count( $list ) < 1 || count( $list ) > 10 ) {
			return array();
		}
		$out  = array();
		$seen = array();
		foreach ( $list as $f ) {
			if ( ! is_array( $f ) || ! isset( $f['name'], $f['value'] ) || ! is_string( $f['name'] ) || ! is_string( $f['value'] ) ) {
				return array();
			}
			$name  = sanitize_text_field( trim( $f['name'] ) );
			$value = sanitize_text_field( trim( $f['value'] ) );
			$key   = mb_strtolower( $name );
			$nlen  = mb_strlen( $name );
			$vlen  = mb_strlen( $value );
			if ( $nlen < 1 || $nlen > 50 || $vlen < 1 || $vlen > 250 || '_codexta' === $key || isset( $seen[ $key ] ) ) {
				return array();
			}
			$seen[ $key ] = true;
			$out[]        = array(
				'name'  => $name,
				'value' => $value,
			);
		}
		return $out;
	}

	/**
	 * Show the visible fields (names not starting with _) on the cart line, so the Store API item_data and the cart page carry them.
	 *
	 * @param array $item_data Display rows.
	 * @param array $cart_item The cart line.
	 * @return array
	 */
	public static function show_fields( $item_data, $cart_item ) {
		foreach ( empty( $cart_item['codexta_fields'] ) ? array() : $cart_item['codexta_fields'] as $f ) {
			if ( 0 !== strpos( $f['name'], '_' ) ) {
				$item_data[] = array(
					'key'   => $f['name'],
					'value' => $f['value'],
				);
			}
		}
		return $item_data;
	}

	/**
	 * Write the mark on the order's line item.
	 *
	 * @param WC_Order_Item_Product $item          The order line.
	 * @param string                $cart_item_key Cart line key (unused).
	 * @param array                 $values        The cart line.
	 */
	public static function copy_to_order( $item, $cart_item_key, $values ) {
		unset( $cart_item_key );
		if ( ! empty( $values['codexta_chat'] ) ) {
			$item->add_meta_data( self::META, $values['codexta_chat'], true );
		}
		foreach ( empty( $values['codexta_fields'] ) ? array() : $values['codexta_fields'] as $f ) {
			$item->add_meta_data( $f['name'], $f['value'], true );
		}
	}
}
