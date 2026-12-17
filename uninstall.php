<?php
/**
 * Explicit opt-in cleanup of only Service Hours storage.
 *
 * @package DigixDataServiceHours
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
if ( is_multisite() || ! get_option( 'digishr_delete_data', false ) ) {
	return;
}
global $wpdb;
foreach ( array( 'digishr_report_rows', 'digishr_reports', 'digishr_entries' ) as $digishr_suffix ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Explicit administrator opt-in; only three whitelisted plugin tables.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $digishr_suffix ) );
}
foreach ( array( 'digishr_schema', 'digishr_delete_data', 'digishr_install_error' ) as $digishr_option ) {
	delete_option( $digishr_option );
}
