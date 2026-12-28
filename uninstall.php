<?php
/**
 * Removes the plugin's table, options and scheduled event.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'en_application_drafts' ) );

delete_option( 'en_resume_db_version' );
wp_clear_scheduled_hook( 'en_resume_daily' );
