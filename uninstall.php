<?php
/**
 * Runs when the plugin is deleted from the Plugins screen: removes its
 * settings and data, unless "Keep data when the plugin is deleted" is ticked
 * in its settings. On multisite every site is cleaned up.
 *
 * Links are added when posts are shown, never saved in them, so no post content changes.
 *
 * @package Internal_Linking
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the plugin's data from the current site.
 */
function internal_linking_uninstall_site() {
	global $wpdb;

	if ( 'yes' === get_option( 'internal_linking_keep_data' ) ) {
		return;
	}

	delete_option( 'internal_linking_options' );
	delete_option( 'internal_linking_analysis' );
	delete_option( 'internal_linking_diagram' );
	delete_option( 'internal_linking_analysis_diagram' );
	delete_option( 'internal_linking_blacklist' );
	delete_option( 'internal_linking_link_map' );
	delete_transient( 'internal_linking_link_map' );
	wp_clear_scheduled_hook( 'internal_linking_build_link_map' );

	delete_option( 'internal_linking_keep_data' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $internal_linking_site_id ) {
		switch_to_blog( $internal_linking_site_id );
		internal_linking_uninstall_site();
		restore_current_blog();
	}
} else {
	internal_linking_uninstall_site();
}
