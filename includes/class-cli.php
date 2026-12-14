<?php
/**
 * WP-CLI commands: `wp casnb <command>`.
 *
 * Useful on servers (cron, provisioning scripts) and as an emergency exit
 * when an administrator is locked out of the dashboard.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manage Country & ASN Block.
 */
final class Cli {

	/**
	 * Show protection and database status.
	 *
	 * ## EXAMPLES
	 *
	 *     wp casnb status
	 *
	 * @return void
	 */
	public function status() {
		$s     = Settings::all();
		$state = Settings::state();
		\WP_CLI::line( 'Blocking:         ' . ( $s['enabled'] ? 'ON' : 'off' ) . ( defined( 'CASNB_DISABLE' ) && CASNB_DISABLE ? ' (overridden by CASNB_DISABLE)' : '' ) );
		\WP_CLI::line( 'Scope:            ' . $s['scope'] );
		\WP_CLI::line( 'Country mode:     ' . $s['country_mode'] . ' ' . implode( ',', $s['countries'] ) );
		\WP_CLI::line( 'Blocked ASNs:     ' . implode( ',', $s['blocked_asns'] ) );
		\WP_CLI::line( 'Source:           ' . $s['source'] );
		\WP_CLI::line( 'Data directory:   ' . Installer::data_dir() );
		\WP_CLI::line( 'Data folder:      ' . Installer::folder_status() );
		foreach ( (array) ( $state['db'] ?? array() ) as $role => $meta ) {
			// Only files that are really used (QA 1.2.2, M-06): with no data
			// folder, or when the starter is in use, the saved facts are old.
			if ( '' === Installer::data_dir() || Lookup::using_starter( (string) $role ) ) {
				continue;
			}
			\WP_CLI::line( sprintf( 'Database %-8s  %s, built %s, %s bytes', $role, (string) ( $meta['type'] ?? '?' ), ! empty( $meta['build_epoch'] ) ? gmdate( 'Y-m-d', (int) $meta['build_epoch'] ) : '?', number_format( (int) ( $meta['size'] ?? 0 ) ) ) );
		}
		if ( ! empty( $state['last_result'] ) ) {
			\WP_CLI::line( 'Last sync:        ' . gmdate( 'Y-m-d H:i', (int) $state['last_result']['time'] ) . ' ' . $state['last_result']['message'] );
		}
		foreach ( Lookup::starters() as $role => $st ) {
			\WP_CLI::line( sprintf( 'Starter %-9s  %s (%s): %s', $role, $st['label'], $st['edition'], Lookup::using_starter( $role ) ? 'in use' : 'not used' ) );
		}
		\WP_CLI::line( 'Server addresses (always allowed, never removed):' );
		foreach ( Protection::known_server_ips() as $ip => $row ) {
			\WP_CLI::line( sprintf( '  %-40s first %s, last %s, found by %s', $ip, gmdate( 'Y-m-d', (int) $row['first'] ), gmdate( 'Y-m-d', (int) $row['last'] ), implode( ', ', (array) $row['sources'] ) ) );
		}
	}

	/**
	 * Download the database now.
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Download even if the remote file did not change.
	 *
	 * ## EXAMPLES
	 *
	 *     wp casnb update-db --force
	 *
	 * @subcommand update-db
	 * @param array<int,string>    $args  Positional arguments.
	 * @param array<string,string> $assoc Options.
	 * @return void
	 */
	public function update_db( $args, $assoc ) {
		unset( $args );
		$res = Database_Manager::sync( ! empty( $assoc['force'] ) );
		foreach ( $res['messages'] as $m ) {
			\WP_CLI::line( $m );
		}
		if ( $res['ok'] ) {
			\WP_CLI::success( 'Done.' );
		} else {
			\WP_CLI::error( 'Database update failed.' );
		}
	}

	/**
	 * Install a local MMDB, .mmdb.gz or .tar.gz file.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to the file. It is copied, the original is kept.
	 *
	 * [--role=<role>]
	 * : asn, country, combined or auto.
	 * ---
	 * default: auto
	 * ---
	 *
	 * @subcommand import-db
	 * @param array<int,string>    $args  Positional arguments.
	 * @param array<string,string> $assoc Options.
	 * @return void
	 */
	public function import_db( $args, $assoc ) {
		$file = (string) $args[0];
		if ( ! is_readable( $file ) ) {
			\WP_CLI::error( 'File not readable: ' . $file );
		}
		$tmp = Installer::data_dir( true ) . 'tmp-cli-' . wp_generate_password( 8, false, false );
		copy( $file, $tmp );
		$role = in_array( $assoc['role'] ?? 'auto', array( 'auto', 'asn', 'country', 'combined' ), true ) ? $assoc['role'] : 'auto';
		$res  = Database_Manager::install_file( $tmp, $role, 'custom', 'Imported with WP-CLI: ' . basename( $file ) );
		if ( true !== $res ) {
			\WP_CLI::error( $res );
		}
		Settings::update( array( 'source' => 'custom' ) );
		\WP_CLI::success( 'Installed. Source set to "My own MMDB files".' );
	}

	/**
	 * Look up an IP and explain what the current rules do with it.
	 *
	 * ## OPTIONS
	 *
	 * <ip>
	 * : IPv4 or IPv6 address.
	 *
	 * @param array<int,string> $args Positional arguments.
	 * @return void
	 */
	public function lookup( $args ) {
		$ip = Ip_Utils::normalize_ip( $args[0] );
		if ( null === $ip ) {
			\WP_CLI::error( 'Invalid IP address.' );
		}
		$info = Lookup::ip( $ip );
		$dec  = Blocker::decide( $ip, Settings::all() );
		\WP_CLI::line( 'IP:       ' . $ip );
		\WP_CLI::line( 'ASN:      ' . ( $info['asn'] ? 'AS' . $info['asn'] . ' ' . $info['as_name'] : '(unknown)' ) );
		\WP_CLI::line( 'Network:  ' . $info['network'] );
		\WP_CLI::line( 'Country:  ' . ( $info['country'] ? $info['country'] . ' ' . Countries::name( $info['country'] ) : '(unknown)' ) );
		\WP_CLI::line( 'Decision: ' . strtoupper( $dec['action'] ) . ' - ' . $dec['reason'] );
	}

	/**
	 * Generate the server-level rule files.
	 *
	 * @subcommand server-rules
	 * @return void
	 */
	public function server_rules() {
		$res = Server_Rules::generate();
		if ( ! $res['ok'] ) {
			\WP_CLI::error( $res['message'] );
		}
		\WP_CLI::success( $res['message'] );
		\WP_CLI::line( Server_Rules::path( 'plain' ) );
		\WP_CLI::line( 'Apply it as root with server/casnb-apply.sh (see the Server level tab).' );
	}

	/**
	 * Turn site-level blocking off (emergency exit).
	 *
	 * @return void
	 */
	public function disable() {
		Settings::update( array( 'enabled' => false ) );
		\WP_CLI::success( 'Site-level blocking is now OFF. Server-level files are not changed; remove their include lines or ipset rules if needed.' );
	}

	/**
	 * Turn site-level blocking on.
	 *
	 * Runs the same pre-flight checks as the admin screen, except the
	 * browser-only "confirm your IP" step. No trial mode on the command line:
	 * whoever has a shell can always run `wp casnb disable`.
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Turn on even when IP detection was not confirmed in the browser.
	 *
	 * @param array<int,string>    $args  Positional arguments.
	 * @param array<string,string> $assoc Options.
	 * @return void
	 */
	public function enable( $args, $assoc ) {
		unset( $args );
		$problems = Admin_Setup::preflight( Settings::all() );
		if ( ! empty( $assoc['force'] ) ) {
			unset( $problems['ip-unverified'] );
		}
		if ( $problems ) {
			\WP_CLI::error( "Blocking was not turned on:\n- " . implode( "\n- ", array_map( 'wp_strip_all_tags', $problems ) ) );
		}
		Settings::update( array( 'enabled' => true ) );
		\WP_CLI::success( 'Site-level blocking is now ON.' );
	}

	/**
	 * Create a new emergency link, print it and e-mail it to the site address.
	 *
	 * @subcommand rescue-link
	 * @return void
	 */
	public function rescue_link() {
		$url = Rescue::generate();
		\WP_CLI::line( $url );
		\WP_CLI::success( 'Older links no longer work. Keep this one private.' );
	}

	/**
	 * Add an IP or CIDR to the allow list.
	 *
	 * ## OPTIONS
	 *
	 * <ip>
	 * : IP or CIDR.
	 *
	 * [--note=<note>]
	 * : Note shown in the admin.
	 *
	 * @param array<int,string>    $args  Positional arguments.
	 * @param array<string,string> $assoc Options.
	 * @return void
	 */
	public function allow( $args, $assoc ) {
		if ( Protection::add_to_whitelist( $args[0], $assoc['note'] ?? 'Added with WP-CLI' ) ) {
			\WP_CLI::success( 'Added to the allow list.' );
		} else {
			\WP_CLI::warning( 'Invalid address, or already in the allow list.' );
		}
	}
}
