/**
 * Starts Codexta's chat widget with the config the plugin prints before this file (window.codextaWoo), hands it the visitor's
 * short-lived token, and refreshes WooCommerce's mini-cart after the chat changed the cart.
 *
 * @package Codexta_Assistant
 */
( function () {
	var cfg = window.codextaWoo;
	function getHostToken() {
		return fetch( cfg.token, { credentials: 'same-origin', headers: { 'X-Codexta-Request': '1' } } )
			.then( function ( r ) { return r.ok ? r.text() : null; } );
	}
	if ( window.CodextaWidget ) {
		window.CodextaWidget.init( { channel: 'woo-shopper', tenant: cfg.tenant, expandable: true, context: cfg.context, getHostToken: getHostToken } );
	}
	// The chat frame says it changed the cart: make WooCommerce Blocks (mini-cart, cart, checkout) and classic fragments reload it.
	window.addEventListener( 'message', function ( event ) {
		if ( event.origin !== cfg.origin || ! event.data || event.data.type !== 'codexta:v1:cart-updated' ) { return; }
		try {
			var store = window.wp && window.wp.data && window.wp.data.dispatch( 'wc/store/cart' );
			if ( store && store.invalidateResolutionForStore ) { store.invalidateResolutionForStore(); }
		} catch ( e ) {}
		document.body.dispatchEvent( new CustomEvent( 'wc-blocks_added_to_cart', { bubbles: true, detail: { preserveCartData: false } } ) );
		if ( window.jQuery ) { window.jQuery( document.body ).trigger( 'wc_fragment_refresh' ); }
	} );
} )();
