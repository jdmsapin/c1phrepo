<?php
/**
 * Runs when the plugin is deleted from wp-admin (not on deactivate).
 *
 * Registrations are kept unless C1PH_REG_DELETE_DATA is set to true in
 * wp-config.php, so deleting the plugin by mistake does not lose them.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! defined( 'C1PH_REG_DELETE_DATA' ) || true !== C1PH_REG_DELETE_DATA ) {
	return;
}

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}c1ph_registrations" ); // phpcs:ignore WordPress.DB
delete_option( 'c1ph_reg_settings' );
delete_option( 'c1ph_reg_db_version' );
