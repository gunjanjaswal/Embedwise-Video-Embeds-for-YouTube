<?php
/**
 * Clean up everything the plugin stored.
 *
 * @package AEVF
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'aevf_settings', 'aevf_quota', 'aevf_bulk_running', 'aevf_bulk_scope', 'aevf_lock', 'aevf_last_error', 'aevf_last_recheck' ) as $aevf_option ) {
	delete_option( $aevf_option );
}
foreach ( array( '_aevf_videos', '_aevf_status', '_aevf_checked', '_aevf_error', '_aevf_excluded', '_aevf_disabled', '_aevf_keywords', '_aevf_per', '_aevf_run' ) as $aevf_key ) {
	delete_post_meta_by_key( $aevf_key );
}
foreach ( array( 'aevf_process_queue', 'aevf_process_queue_soon', 'aevf_recheck' ) as $aevf_hook ) {
	wp_clear_scheduled_hook( $aevf_hook );
}

delete_transient( 'aevf_common_words' );

// Cached YouTube searches.
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_aevf\\_s\\_%' OR option_name LIKE '\\_transient\\_timeout\\_aevf\\_s\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
