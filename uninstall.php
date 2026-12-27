<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen:
 * its options (bible_plugin_*), cached transients, per-user notice
 * dismissals and the uploads/bible-plugin folder holding local Bibles.
 *
 * WordPress runs this file on its own, without loading the plugin.
 *
 * @package CodeZone\Bible
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Another copy of the plugin is still installed (the GitHub release in
// bible-plugin/ and the WordPress.org one share their settings and uploads):
// deleting this copy mustn't wipe the other's data.
if ( ! function_exists( 'get_plugins' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
foreach ( get_plugins() as $bible_plugin_file => $bible_plugin_data ) {
	if ( $bible_plugin_file !== WP_UNINSTALL_PLUGIN
		&& in_array( $bible_plugin_data['Name'] ?? '', [ 'TBP Bible Reader', 'The Bible Plugin' ], true )
		&& in_array( $bible_plugin_data['TextDomain'] ?? '', [ 'tbp-bible-reader', 'scripture-reader', 'bible-plugin' ], true ) ) {
		return;
	}
}

/**
 * Remove the plugin's data from the current site.
 *
 * @return void
 */
function bible_plugin_uninstall_site() {
	global $wpdb;

	// The background refresh of the shared key list, if one is waiting.
	wp_clear_scheduled_hook( 'bible_plugin_refresh_key_list' );

	// Options and transients (_transient_bible_plugin_*, and the Paratext
	// cache under _transient_bible-plugin.*).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on uninstall.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'bible_plugin_' ) . '%',
			$wpdb->esc_like( '_transient_bible_plugin_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_bible_plugin_' ) . '%',
			$wpdb->esc_like( '_transient_bible-plugin.' ) . '%',
			$wpdb->esc_like( '_transient_timeout_bible-plugin.' ) . '%'
		)
	);

	// Uploaded Paratext Bibles and anything else under uploads/bible-plugin.
	$uploads = wp_upload_dir( null, false );
	if ( empty( $uploads['basedir'] ) ) {
		return;
	}

	$dir = trailingslashit( $uploads['basedir'] ) . 'bible-plugin';
	if ( ! is_dir( $dir ) ) {
		return;
	}

	// Reuse the filesystem delete_plugins() already connected (it may hold
	// FTP/SSH credentials). Calling WP_Filesystem() again would replace that
	// global with an unconnected object, so WordPress then fails to delete
	// the plugin's own files. Without a connected one, only use direct access.
	global $wp_filesystem;
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( ! ( $wp_filesystem instanceof WP_Filesystem_Base ) || ( is_wp_error( $wp_filesystem->errors ) && $wp_filesystem->errors->has_errors() ) ) {
		if ( get_filesystem_method() !== 'direct' || ! WP_Filesystem() ) {
			return;
		}
	}

	$wp_filesystem->delete( $dir, true );
}

if ( is_multisite() ) {
	foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $bible_plugin_site_id ) {
		switch_to_blog( $bible_plugin_site_id );
		bible_plugin_uninstall_site();
		restore_current_blog();
	}
} else {
	bible_plugin_uninstall_site();
}

// Notice dismissals are user meta, which is shared across a network.
delete_metadata( 'user', 0, 'bible_plugin_dismissed_bible_brains_key_notice', '', true );
delete_metadata( 'user', 0, 'bible_plugin_dismissed_bible_brains_keys_failing_notice', '', true );
