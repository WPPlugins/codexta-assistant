=== Codexta Assistant ===
Contributors: amelmusic
Tags: woocommerce, ai, assistant, chatbot, shopping assistant
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

An AI shopping assistant for your WooCommerce storefront, managed from your Codexta dashboard. Powered by the Codexta service.

== Description ==

Codexta Assistant connects your store to the Codexta service (https://codexta.codectaapps.com). Once connected, your visitors get a chat assistant that can search your catalogue, answer questions and add products to their own cart, and you get an assistant on the Codexta website that can look up products and orders, opened with the "Open Codexta dashboard" button under WooCommerce > Codexta Assistant.

Requires WooCommerce 8.0 or newer. Compatible with High-Performance Order Storage and the Cart and Checkout blocks.

== External service ==

This plugin is a connector to a third-party service, Codexta, run by Codecta. It does nothing until a store administrator clicks "Connect to Codexta" under WooCommerce > Codexta Assistant and approves the WooCommerce REST API key request on the next screen.

After you connect:

* The storefront loads the chat widget script from the Codexta address shown on the settings page (by default https://codexta.codectaapps.com/widget.js), and shows the chat window from there. Visitors' browsers talk to Codexta directly while they use the chat.
* A page or post with the [codexta_form] shortcode loads Codexta's form script (https://codexta.codectaapps.com/forms.js by default) and shows that form from Codexta; what the visitor submits in it goes to Codexta.
* At most once an hour, your server asks Codexta whether "Let AI shopping agents read my shop" is switched on (a request to <Codexta address>/mcp/<site id> carrying no shop or visitor data). While it is on, the shop serves /llms.txt and a link in its pages pointing AI shopping agents to that Codexta address.
* "Open Codexta dashboard" opens the Codexta website in a new tab. It carries a signed token valid for one minute and usable once, naming the store, your WordPress user id and email and whether you may manage the shop; Codexta signs you in with it for 8 hours. Nothing is loaded from Codexta in the WordPress dashboard.
* When the chat starts, the visitor's browser asks your site for a short-lived signed token (2 minutes) that tells Codexta which store it is, the visitor's shopping-cart token, and the checkout and cart addresses. For a logged-in visitor it also includes the WordPress user id and email.
* The conversations (what visitors and you type into the assistant) are processed by Codexta and by the AI model provider Codexta uses.
* Codexta uses the WooCommerce REST API key you approved to read your catalogue, customers and orders and to edit a visitor's own cart, only as needed to answer in the chat.
* WooCommerce sends Codexta a webhook when an order is created, to credit orders that came from a chat. By default only orders containing a product the assistant added to the cart are included, and the webhook includes only the order number, total, currency, date, customer number and line amounts, with no name, address, phone number or email. You can disable attribution webhooks or change these limits under WooCommerce > Codexta Assistant > Settings. The assistant's WooCommerce API access to look up orders is separate. Deleting a customer in WordPress still tells Codexta the customer number, so their chats can be erased.
* The plugin tells Codexta when you deactivate, re-activate, disconnect or delete it (a signed message with the site id, the event name and the time). Disconnecting or deleting also removes the webhooks and API keys the plugin created in your shop.

Codexta is a paid service. WooCommerce has no app billing, so Codecta agrees the plan with you directly; contact us at https://codecta.com/contact-us/. A newly connected shop starts a free 7-day trial; when it ends, the assistant pauses until Codexta activates your plan. The plugin itself has no locked features and its code is complete and GPL-licensed.

Service: https://codexta.codectaapps.com
Plugin guide: https://codexta.codecta.com/docs/woocommerce.html
Terms of service: https://codexta.codecta.com/legal/terms.html
Privacy policy: https://codexta.codectaapps.com/privacy.html
Data processing agreement and subprocessors: https://codexta.codecta.com/legal/

== Privacy ==

The plugin itself stores a random site id, the Codexta addresses you configure and an encrypted shared secret in the wp_options table. It sets no cookies of its own. It may start a WooCommerce cart session (using WooCommerce's cookie) when a guest opens the chat or a cart confirmation link. Disconnecting removes the shared secret and revokes the WooCommerce REST API key. Deleting the plugin also removes the saved site id and addresses. Site owners should mention the chat assistant and Codexta in their privacy policy and, where the law requires consent, keep the widget off until the visitor agrees by returning false from the `codexta_widget_enabled` filter.

== Installation ==

1. Upload the plugin and activate it.
2. Go to WooCommerce > Codexta Assistant and click Connect to Codexta.
3. Approve the access request.

== Changelog ==

= 0.1.8 =
* Cart links from Codexta (?codexta_cart=, ?codexta_basket=) no longer change the cart when opened: they show the products and change the cart only after the visitor confirms (a nonce bound to their own session).
* Signed cart replacement preserves the shopper's original cart if WooCommerce rejects any replacement item.
* Codexta URLs require HTTPS except on sites configured as local or development. The settings page explains how attribution webhooks differ from the assistant's order lookups.
* The return from WooCommerce's Connect screen is checked with a nonce and the user's capability; the chat token endpoint requires a nonce for logged-in visitors.
* Hardening: the storefront start-up script is a plugin file instead of inline PHP text, /llms.txt escapes every value, request headers sanitised, table names passed as SQL identifiers, settings script loaded on the plugin's page only, uninstall also removes the agent-ready cache.

= 0.1.7 =
* Agent-ready shop: when you switch on "Let AI shopping agents read my shop" in Codexta (Settings), the shop serves /llms.txt and a <link rel="mcp"> pointing AI shopping agents to the shop's read-only MCP endpoint at Codexta (the plugin checks the switch at most once an hour). New public /wp-json/codexta/v1/shop-info (name, currency, language, main categories, policy pages). A cart link signed by Codexta (?codexta_cart=...&s=...) fills a fresh cart in the visitor's browser and opens it.

= 0.1.6 =
* The Codexta dashboard no longer opens inside WordPress: "Open Codexta dashboard" opens it on the Codexta website in a new tab, signed in as you. The storefront chat token no longer says whether the visitor may manage the shop.

= 0.1.5 =
* The assistant can add an item to the cart together with details the shop asks for, such as a passport number. They show on the cart line and are kept on the order line.

= 0.1.4 =
* The REST key Codexta gets when the shop connects can now only make the requests Codexta uses (reading products, orders, customers, coupons and reports; managing webhooks; creating and editing products and coupons; the customer note). Anything else, such as settings, payment methods or deleting orders, is refused with a 403. Keys you made yourself are not touched. Nothing to set up.
* The order settings now also apply to webhooks left by an earlier connection of the shop, which used to send every order with its personal data.

= 0.1.3 =
* The Codexta URL and Server URL can be changed by administrators only; a shop manager sees them read-only. They decide where the chat script on every page comes from.

= 0.1.2 =
* Disconnect and Delete now remove the webhooks and API keys the plugin created in your shop, and a new connection removes the keys of earlier ones.
* A shop behind its own web-server login no longer sends the REST keys in the URL (they go in headers); the plugin hands them to WooCommerce.
* Delete removes everything the plugin stored, the random site id included. Disconnect and updates keep the site id, so connecting again within 48 hours finds your Codexta setup.
* Settings under WooCommerce > Codexta Assistant to send Codexta no orders at all, only the orders the assistant helped with, and only the details needed to credit them (all on by default).

= 0.1.0 =
* First release.
