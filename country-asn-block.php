<?php
/**
 * Plugin Name:       Country & ASN Block
 * Plugin URI:        https://github.com/currenge/country-asn-block
 * Description:       Block visitors by country or by network (ASN) using a local, automatically synchronised MMDB database. Works behind reverse proxies (nginx in front of Apache) and can generate server-level rules for nginx, Apache and ipset.
 * Version:           2.0.4
 * Requires at least: 6.4
 * Requires PHP:      8.3
 * Author:            ziegel
 * Author URI:        https://profiles.wordpress.org/ziegel/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       country-asn-block
 *
 * ---------------------------------------------------------------------------
 * Bootstrap file.
 *
 * Responsibilities of this file (and nothing else):
 *   1. Guard against direct access.
 *   2. Define the plugin constants.
 *   3. Register a tiny class autoloader for the plugin and the bundled
 *      (namespace-prefixed) MaxMind DB reader library.
 *   4. Run the request blocker as early as possible (at plugin load time),
 *      so blocked visitors cost as little as possible.
 *   5. Hand everything else over to Casnb\Plugin.
 *
 * Emergency switch: add `define( 'CASNB_DISABLE', true );` to wp-config.php to
 * turn every kind of blocking off without touching the database.
 *
 * This program is free software; you can redistribute it and/or modify it
 * under the terms of the GNU General Public License as published by the Free
 * Software Foundation; either version 2 of the License, or (at your option)
 * any later version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT ANY
 * WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A
 * PARTICULAR PURPOSE. You use it at your own risk. See the GNU General Public
 * License (the LICENSE file) for more details.
 * ---------------------------------------------------------------------------
 *
 * @package Casnb
 */

// Abort if this file is called directly instead of through WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Plugin version. Bump together with readme.txt "Stable tag" and CHANGELOG.md. */
define( 'CASNB_VERSION', '2.0.4' );

/** Absolute path of this file; used for activation hooks and plugin_basename(). */
define( 'CASNB_FILE', __FILE__ );

/** Absolute directory of the plugin, with trailing slash. */
define( 'CASNB_DIR', plugin_dir_path( __FILE__ ) );

/** Public URL of the plugin directory, with trailing slash. */
define( 'CASNB_URL', plugin_dir_url( __FILE__ ) );

/** Name of the single option that stores all user settings. */
define( 'CASNB_OPTION', 'casnb_settings' );

/** Name of the option that stores database / sync state (not user editable). */
define( 'CASNB_STATE_OPTION', 'casnb_state' );

/**
 * PSR-4-like autoloader.
 *
 * - Casnb\Foo_Bar          => includes/class-foo-bar.php
 * - Casnb\Vendor\MaxMind\* => vendor/maxmind-db-reader/src/MaxMind/*
 *
 * A hand-written loader keeps the plugin free of a Composer runtime and
 * avoids clashing with other plugins that ship their own copy of the MaxMind
 * reader (ours lives in a private namespace).
 */
spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'Casnb\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );

		// Bundled third-party library.
		$vendor_prefix = 'Vendor\\MaxMind\\';
		if ( 0 === strpos( $relative, $vendor_prefix ) ) {
			$path = CASNB_DIR . 'vendor/maxmind-db-reader/src/MaxMind/' . str_replace( '\\', '/', substr( $relative, strlen( $vendor_prefix ) ) ) . '.php';
		} else {
			// Plugin classes: Client_Ip => class-client-ip.php.
			$path = CASNB_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $relative ) ) . '.php';
		}

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);

// Activation / deactivation must be registered from the main plugin file.
register_activation_hook( __FILE__, array( 'Casnb\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Casnb\\Installer', 'deactivate' ) );

/*
 * Enforce blocking rules right now, while WordPress is still loading plugins.
 * This happens before themes and most other plugins run, which keeps the
 * cost of a blocked request low. Everything that needs a full WordPress
 * (users, admin UI, cron) is wired up in Plugin::boot().
 */
Casnb\Blocker::run_early();

Casnb\Plugin::boot();
