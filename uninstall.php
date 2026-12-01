<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * @package Codexta_Assistant
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-codexta-connect.php';
require_once __DIR__ . '/includes/class-codexta-lifecycle.php';

Codexta_Lifecycle::ping( 'uninstalled' );
Codexta_Lifecycle::remove_webhooks();
Codexta_Lifecycle::revoke_api_keys();

// Deleting the plugin removes everything it stored, the random site id included: installing it again starts a new connection. (Disconnect and an update keep
// the site id, so a shop that connects again finds its Codexta setup.)
foreach ( Codexta_Connect::OPTIONS as $codexta_option ) {
	delete_option( $codexta_option );
}
delete_transient( 'codexta_nonce' );
delete_transient( 'codexta_agent_ready' );
