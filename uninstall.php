<?php
/**
 * Remove all plugin data when the plugin is deleted.
 *
 * @package DynamicMaintenanceMode
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete options and the subscribers table for the current site.
 */
function dmmrd_uninstall_site() {
	global $wpdb;

	$options = array(
		'dmmrd_settings',
		'dmmrd_logs',
		'dmmrd_last_state',
		'dmmrd_emergency',
		'dmmrd_preview_token',
		'dmmrd_db_version',
		'dmmrd_dropins',
		// Version 2.x options, in case the upgrade never ran.
		'dmmrd_enable_mode',
		'dmmrd_mode_scope',
		'dmmrd_custom_page_id',
		'dmmrd_maintenance_type',
		'dmmrd_target_type',
		'dmmrd_url_keyword',
		'dmmrd_start_time',
		'dmmrd_end_time',
		'dmmrd_advanced_mode',
		'dmmrd_custom_message',
		'dmmrd_custom_image',
		'dmmrd_repeat_type',
		'dmmrd_repeat_days',
		'dmmrd_schedule_enable',
		'dmmrd_daily_start',
		'dmmrd_daily_end',
		'dmmrd_repeat_enable',
		'dmmrd_enable_custom_msg',
		'dmmrd_enable_custom_page',
		'dmmrd_custom_display_page',
		'dmmrd_auto_maintenance_on_error',
		'dmmrd_recurring_last_state',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}
	delete_transient( 'dmmrd_error_mail_sent' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own table.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'dmmrd_subscribers' ) );
}

// Deactivation already removes the error-page drop-ins; this is a safety net in case it could not.
foreach ( array( 'php-error.php', 'db-error.php' ) as $dmmrd_dropin ) {
	$dmmrd_path = trailingslashit( WP_CONTENT_DIR ) . $dmmrd_dropin;
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, header only.
	if ( file_exists( $dmmrd_path ) && false !== strpos( (string) file_get_contents( $dmmrd_path, false, null, 0, 600 ), 'Dynamic Maintenance Mode drop-in' ) ) {
		wp_delete_file( $dmmrd_path );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $dmmrd_site_id ) {
		switch_to_blog( $dmmrd_site_id );
		dmmrd_uninstall_site();
		restore_current_blog();
	}
} else {
	dmmrd_uninstall_site();
}
