<?php
/**
 * Uninstall: drop all FormPulse tables and delete options.
 *
 * Fired by WordPress when the plugin is deleted. Guarded by WP_UNINSTALL_PLUGIN.
 *
 * @package FormPulse
 */

// Exit if not invoked by WordPress uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Load the Schema class (Composer autoload may be absent at uninstall).
require_once __DIR__ . '/src/Database/Schema.php';

FormPulse\Database\Schema::drop_all();

delete_option( 'formpulse_settings' );
delete_option( 'formpulse_version' );

// Clear any lingering scheduled events (defensive; deactivation normally handles this).
wp_clear_scheduled_hook( 'formpulse_aggregate_daily' );
wp_clear_scheduled_hook( 'formpulse_scan_abandoned' );
