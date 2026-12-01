<?php
/**
 * Plugin Name:       Codexta Assistant
 * Plugin URI:        https://codexta.codecta.com/woocommerce.html
 * Description:       Adds the Codexta AI shopping assistant to your WooCommerce storefront. Store staff can open the Codexta dashboard in a new tab after connecting the store.
 * Version:           0.1.8
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Codecta
 * Author URI:        https://codecta.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       codexta-assistant
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package Codexta_Assistant
 */

defined( 'ABSPATH' ) || exit;

define( 'CODEXTA_ASSISTANT_VERSION', '0.1.8' );
define( 'CODEXTA_ASSISTANT_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-codexta-agent-ready.php';
require_once __DIR__ . '/includes/class-codexta-attribution.php';
require_once __DIR__ . '/includes/class-codexta-basket-link.php';
require_once __DIR__ . '/includes/class-codexta-cart.php';
require_once __DIR__ . '/includes/class-codexta-cart-link.php';
require_once __DIR__ . '/includes/class-codexta-connect.php';
require_once __DIR__ . '/includes/class-codexta-forms.php';
require_once __DIR__ . '/includes/class-codexta-lifecycle.php';
require_once __DIR__ . '/includes/class-codexta-link-confirm.php';
require_once __DIR__ . '/includes/class-codexta-orders.php';
require_once __DIR__ . '/includes/class-codexta-rest-auth.php';
require_once __DIR__ . '/includes/class-codexta-rest-guard.php';
require_once __DIR__ . '/includes/class-codexta-token.php';
require_once __DIR__ . '/includes/class-codexta-widget.php';

// The plugin keeps no order data; it is compatible with High-Performance Order Storage.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CODEXTA_ASSISTANT_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CODEXTA_ASSISTANT_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'Codexta_Lifecycle', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Codexta_Lifecycle', 'deactivate' ) );

Codexta_Agent_Ready::init();
Codexta_Attribution::init();
Codexta_Basket_Link::init();
Codexta_Cart::init();
Codexta_Cart_Link::init();
Codexta_Connect::init();
Codexta_Forms::init();
Codexta_Orders::init();
Codexta_Rest_Auth::init();
Codexta_Rest_Guard::init();
Codexta_Token::init();
Codexta_Widget::init();
