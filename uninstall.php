<?php
/**
 * Uninstall: remove every trace of the plugin.
 *
 * Runs only when the plugin is deleted from the Plugins screen (not on
 * deactivation). Removes options, the cron event, transients and the private
 * data directory (downloaded databases and generated server rules).
 *
 * Server-level configuration that YOU added (nginx include lines, Apache
 * Include, ipset/iptables rules, systemd timer) is not touched: remove it
 * before deleting the plugin, otherwise nginx/Apache will fail to reload
 * because the included file is gone.
 *
 * @package Casnb
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete the plugin's data directory (only the one this site created, never through a symbolic link).
 *
 * @param string $dir Directory with trailing slash.
 * @return void
 */
function casnb_uninstall_rmdir( $dir ) {
	if ( '' === $dir || ! is_dir( $dir ) || is_link( untrailingslashit( $dir ) ) ) {
		return; // Never through a symbolic link (QA 1.2.4, X-04).
	}
	// Safety: only ever delete a folder created by this plugin.
	if ( false === strpos( basename( untrailingslashit( $dir ) ), 'country-asn-block' ) ) {
		return;
	}
	// ...and only when THIS site created it (QA 1.2.1 N-05, QA 1.2.2 M-01): the
	// owner file must have a "created-by" line with this site's key. A folder
	// this site only used (made by an older version, perhaps shared with a
	// staging copy or the live site) is never deleted; owner.txt in it says
	// which sites used it, so it can be deleted by hand later.
	$casnb_owner_file = trailingslashit( $dir ) . 'owner.txt';
	if ( ! is_readable( $casnb_owner_file ) ) {
		return;
	}
	$casnb_home = strtolower( untrailingslashit( (string) preg_replace( '#^https?://#i', '', (string) get_option( 'home' ) ) ) );
	$casnb_key  = substr( hash( 'sha256', 'casnb-site|' . $casnb_home ), 0, 32 );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- tiny local file.
	if ( ! preg_match( '/^created-by:\s*' . $casnb_key . '\b/m', (string) file_get_contents( $casnb_owner_file ) ) ) {
		return;
	}
	casnb_uninstall_delete_tree( $dir );
}

/**
 * Delete a folder without ever following a symbolic link (QA 1.2.4, X-04):
 * a link inside is removed as a link; the plugin's own copy of this rule is
 * Installer::delete_tree() (the plugin's classes are not loaded here).
 *
 * @param string $dir Folder.
 * @return void
 */
function casnb_uninstall_delete_tree( $dir ) {
	$dir = untrailingslashit( (string) $dir );
	if ( '' === $dir || is_link( $dir ) || ! is_dir( $dir ) ) {
		return;
	}
	foreach ( (array) scandir( $dir ) as $casnb_name ) {
		if ( '.' === $casnb_name || '..' === $casnb_name ) {
			continue;
		}
		$casnb_path = $dir . '/' . $casnb_name;
		if ( is_link( $casnb_path ) || ! is_dir( $casnb_path ) ) {
			@unlink( $casnb_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- a link is removed as a link, never followed.
		} else {
			casnb_uninstall_delete_tree( $casnb_path );
		}
	}
	@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own emptied folder.
}

/**
 * Remove everything for the current site.
 *
 * @return void
 */
function casnb_uninstall_site() {
	$state = get_option( 'casnb_state', array() );
	$dir   = ( is_array( $state ) && ! empty( $state['data_dir'] ) ) ? trailingslashit( (string) $state['data_dir'] ) : '';
	if ( defined( 'CASNB_DATA_DIR' ) && '' !== (string) CASNB_DATA_DIR ) {
		// A custom folder may hold other files: only remove what we created.
		$custom = trailingslashit( (string) CASNB_DATA_DIR );
		foreach ( array( 'asn.mmdb', 'country.mmdb', 'combined.mmdb', 'casnb-blocklist.txt' ) as $file ) {
			if ( file_exists( $custom . $file ) ) {
				wp_delete_file( $custom . $file );
			}
		}
	} else {
		casnb_uninstall_rmdir( $dir );
		// Unused copies this site created next to it (QA 1.2.3, V-02: 1.2.3
		// could make two copies). casnb_uninstall_rmdir() deletes only a
		// folder with this site's created-by line; others are skipped.
		if ( '' !== $dir ) {
			foreach ( (array) glob( dirname( untrailingslashit( $dir ) ) . '/country-asn-block-*', GLOB_ONLYDIR ) as $casnb_sibling ) {
				if ( ! is_link( (string) $casnb_sibling ) && preg_match( '/^country-asn-block-(data-)?[A-Za-z0-9]{12}$/', basename( (string) $casnb_sibling ) ) ) {
					casnb_uninstall_rmdir( trailingslashit( (string) $casnb_sibling ) );
				}
			}
		}
	}

	delete_option( 'casnb_settings' );
	delete_option( 'casnb_state' );
	delete_option( 'casnb_cf_ranges' );
	delete_option( 'casnb_countries' );
	delete_option( 'casnb_notices' );
	delete_option( 'casnb_server_check' );
	delete_option( 'casnb_added' );
	delete_option( 'casnb_door' );
	delete_transient( 'casnb_sync_lock' );
	delete_transient( 'casnb_probe' );
	// Short-lived records with a user or upload id in the name (audit F-12):
	// every transient of this plugin (all start with casnb_), whatever comes after the prefix.
	global $wpdb;
	foreach ( array( 'casnb_' ) as $casnb_prefix ) {
		foreach ( array( '_transient_', '_transient_timeout_' ) as $casnb_kind ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time clean-up on uninstall; there is no API to delete transients by prefix.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $casnb_kind . $casnb_prefix ) . '%' ) );
		}
	}
	wp_clear_scheduled_hook( 'casnb_daily_maintenance' );
	wp_clear_scheduled_hook( 'casnb_cf_refresh' );
	wp_clear_scheduled_hook( 'casnb_notices_refresh' );
	wp_clear_scheduled_hook( 'casnb_regenerate_rules' );
}

// Per-user record of read developer messages (audit F-12); user meta is
// shared by all sites of a network, so it is removed once.
delete_metadata( 'user', 0, 'casnb_notices_read', '', true );
delete_metadata( 'user', 0, 'casnb_notices_seen', '', true ); // Key of early development builds (audit t16).

if ( is_multisite() ) {
	$casnb_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $casnb_sites as $casnb_site_id ) {
		switch_to_blog( $casnb_site_id );
		casnb_uninstall_site();
		restore_current_blog();
	}
} else {
	casnb_uninstall_site();
}
