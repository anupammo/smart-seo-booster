<?php
/**
 * Smart SEO Booster Uninstall Script
 * 
 * Fired when the plugin is uninstalled via WordPress admin.
 * Cleans up plugin data and options.
 * 
 * @package SmartSEOBooster
 * @since 2.1.0
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit('Direct access forbidden.');
}

// Check if user has the capability to uninstall plugins
if (!current_user_can('activate_plugins')) {
    exit('Insufficient permissions.');
}

/**
 * Clean up plugin options and data
 */

// Delete plugin settings
delete_option('smart_seo_options');
delete_option('smart_seo_version');
delete_option('smart_seo_installed_date');
delete_option('smart_seo_indexnow');
delete_option('smart_seo_guru_account');
delete_option('smart_seo_guru_db');
delete_option('smart_seo_llms_txt');
delete_transient('smart_seo_guru_score');

// SEO Guru change log (2.3.0)
global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}ssb_seo_guru_changes"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

// Delete site options (for multisite)
delete_site_option('smart_seo_options');

// Clean up any transients
delete_transient('smart_seo_audit_cache');
delete_transient('smart_seo_schema_cache');

/**
 * Optional: Clean up post meta data
 * 
 * Uncomment the following code to remove all Smart SEO meta fields from posts.
 * WARNING: This will permanently delete all SEO meta data for posts/pages.
 */
/*
global $wpdb;
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
        $wpdb->esc_like('_smart_seo_') . '%'
    )
);
*/

/**
 * Optional: Clean up user meta
 * 
 * Uncomment the following code to remove all Smart SEO user preferences.
 */
/*
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
        $wpdb->esc_like('smart_seo_') . '%'
    )
);
*/
