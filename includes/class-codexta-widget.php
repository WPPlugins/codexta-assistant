<?php
/**
 * The storefront chat widget.
 *
 * @package Codexta_Assistant
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads Codexta's widget.js on the storefront once the site is connected.
 */
class Codexta_Widget {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Enqueue widget.js and start it.
	 */
	public static function enqueue() {
		if ( ! Codexta_Connect::is_connected() ) {
			return;
		}
		/**
		 * Lets a consent plugin or a theme keep the assistant off (for example until the visitor accepted it).
		 *
		 * @param bool $enabled Whether to show the widget.
		 */
		if ( ! apply_filters( 'codexta_widget_enabled', true ) ) {
			return;
		}

		// No version query: widget.js finds Codexta's origin from its own script URL.
		wp_enqueue_script( 'codexta-widget', Codexta_Connect::base_url() . '/widget.js', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		$config = array(
			'tenant'  => Codexta_Connect::site_uuid(),
			'origin'  => Codexta_Connect::base_origin(),
			'token'   => Codexta_Token::url(),
			// What the page is about: on a product page the chat opens with that product tagged ("Asking about: ...").
			'context' => self::page_context(),
		);
		wp_enqueue_script( 'codexta-widget-init', plugins_url( 'assets/js/codexta-widget-init.js', CODEXTA_ASSISTANT_FILE ), array( 'codexta-widget' ), CODEXTA_ASSISTANT_VERSION, true );
		wp_add_inline_script( 'codexta-widget-init', 'window.codextaWoo = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * What this page is about, for the chat to tag on the message box: the product of a single-product page, else null.
	 *
	 * @return array|null
	 */
	private static function page_context() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return null;
		}
		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product ) {
			return null;
		}
		return array(
			'kind' => 'product',
			'id'   => (string) $product->get_id(),
			'name' => wp_strip_all_tags( $product->get_name() ),
		);
	}
}
