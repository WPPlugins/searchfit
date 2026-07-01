<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package SearchFIT
 * @since   1.0.0
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Delete plugin options.
delete_option( 'searchfit_options' );
delete_option( 'searchfit_version' );
delete_option( 'searchfit_webhook_api_key' );
delete_option( 'searchfit_webhook_log' );
delete_option( 'searchfit_default_author' );
delete_option( 'searchfit_default_post_status' );
delete_option( 'searchfit_default_category' );
delete_option( 'searchfit_default_tags' );
delete_option( 'searchfit_allow_embeds' );
delete_option( 'searchfit_strip_duplicate_hero' );

// Delete post meta for webhook-created posts.
global $wpdb;
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_searchfit_webhook_created' ) );
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_searchfit_webhook_created_at' ) );
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_searchfit_webhook_updated_at' ) );
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_searchfit_webhook_update_count' ) );
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_searchfit_images_count' ) );
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_searchfit_jsonld' ) );
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_searchfit_imported' ) );
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_searchfit_imported_at' ) );
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_searchfit_import_updated_at' ) );

// Remove any leftover CSV import working files.
$searchfit_uploads = wp_upload_dir();
if ( empty( $searchfit_uploads['error'] ) ) {
    $searchfit_import_dir = trailingslashit( $searchfit_uploads['basedir'] ) . 'searchfit-imports';
    if ( is_dir( $searchfit_import_dir ) ) {
        $searchfit_leftovers = glob( trailingslashit( $searchfit_import_dir ) . '*' );
        if ( is_array( $searchfit_leftovers ) ) {
            foreach ( $searchfit_leftovers as $searchfit_leftover ) {
                if ( is_file( $searchfit_leftover ) ) {
                    wp_delete_file( $searchfit_leftover );
                }
            }
        }
        @rmdir( $searchfit_import_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
    }
}

// Clear any cached data.
wp_cache_flush();
