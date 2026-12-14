<?php
/**
 * Server-level rule files (PLAN §5).
 *
 * The plugin only WRITES files. Applying them to nginx, Apache or the kernel
 * firewall is done by the server administrator (or by the bundled root script
 * server/casnb-apply-ipset.sh through a systemd timer). PHP never runs as root
 * and never executes shell commands.
 *
 * Final block list = (networks of blocked ASNs ∪ networks of blocked
 * countries) − (allow list ∪ server IPs ∪ private ranges ∪ admin IPs ∪
 * networks of always-allowed ASNs ∪ networks of protected countries).
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rule generator.
 */
final class Server_Rules {

	/**
	 * Output files (inside the data directory).
	 *
	 * Only a plain CIDR list is written. Web-server and firewall configuration
	 * is rendered by the root script server/casnb-apply.sh from this list, so a
	 * compromised WordPress can never inject configuration that root parses.
	 *
	 * @return array<string,array{file:string,label:string}>
	 */
	public static function outputs() {
		return array(
			'plain' => array(
				'file'  => 'casnb-blocklist.txt',
				'label' => 'Block list (one CIDR per line, read by casnb-apply)',
			),
		);
	}

	/**
	 * Compute the final block list.
	 *
	 * @param array<string,mixed>|null $settings Settings.
	 * @return array{v4:array<int,array{0:string,1:string}>,v6:array<int,array{0:string,1:string}>}|string Ranges or an error.
	 */
	public static function compute( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : Settings::all();
		if ( ! Lookup::available() ) {
			return 'No IP database is installed. Download one on the Database tab first.';
		}

		$blocked_asns = array_flip( array_map( 'intval', (array) $settings['blocked_asns'] ) );
		$allowed_asns = array_flip( array_map( 'intval', (array) $settings['allowed_asns'] ) );
		$countries    = array_flip( (array) $settings['countries'] );
		$protected    = Protection::protected_countries( $settings );
		$mode         = (string) $settings['country_mode'];

		$block = array(
			'v4' => array(),
			'v6' => array(),
		);
		$allow = array(
			'v4' => array(),
			'v6' => array(),
		);

		$add = static function ( array &$target, array $found ) {
			foreach ( array( 'v4', 'v6' ) as $fam ) {
				foreach ( $found[ $fam ] as $range ) {
					$target[ $fam ][] = $range;
				}
			}
		};

		// ASN based sets.
		$asn_path = is_readable( Lookup::read_path( 'asn' ) ) ? Lookup::read_path( 'asn' ) : ( is_readable( Lookup::path( 'combined' ) ) ? Lookup::path( 'combined' ) : '' );
		if ( '' !== $asn_path && ( $blocked_asns || $allowed_asns ) ) {
			$walker = new Mmdb_Walker( $asn_path );
			if ( $blocked_asns ) {
				$add(
					$block,
					$walker->collect(
						static function ( $rec ) use ( $blocked_asns ) {
							$n = Lookup::normalize_record( $rec );
							return null !== $n['asn'] && isset( $blocked_asns[ $n['asn'] ] );
						}
					)
				);
			}
			if ( $allowed_asns ) {
				$add(
					$allow,
					$walker->collect(
						static function ( $rec ) use ( $allowed_asns ) {
							$n = Lookup::normalize_record( $rec );
							return null !== $n['asn'] && isset( $allowed_asns[ $n['asn'] ] );
						}
					)
				);
			}
			unset( $walker );
		}

		// Country based sets.
		$cc_path = is_readable( Lookup::read_path( 'country' ) ) ? Lookup::read_path( 'country' ) : ( is_readable( Lookup::path( 'combined' ) ) ? Lookup::path( 'combined' ) : '' );
		if ( '' !== $cc_path && $countries ) {
			$walker = new Mmdb_Walker( $cc_path );
			$add(
				$block,
				$walker->collect(
					static function ( $rec ) use ( $countries, $mode, $protected ) {
						$code = Lookup::normalize_record( $rec )['country'];
						if ( '' === $code || isset( $protected[ $code ] ) ) {
							return false;
						}
						return 'allow' === $mode ? ! isset( $countries[ $code ] ) : isset( $countries[ $code ] );
					}
				)
			);
			unset( $walker );
		}

		// Manually blocked ranges.
		foreach ( (array) ( $settings['blocked_cidrs'] ?? array() ) as $cidr ) {
			$range = Ip_Utils::cidr_to_range( $cidr );
			if ( null !== $range ) {
				$fam             = ( 4 === strlen( $range[0] ) ) ? 'v4' : 'v6';
				$block[ $fam ][] = $range;
			}
		}

		// Always-allowed addresses (anti-lockout, PLAN §4.8).
		foreach ( array_keys( Protection::allowed_cidrs( $settings ) ) as $cidr ) {
			$range = Ip_Utils::cidr_to_range( $cidr );
			if ( null !== $range ) {
				$fam             = ( 4 === strlen( $range[0] ) ) ? 'v4' : 'v6';
				$allow[ $fam ][] = $range;
			}
		}

		$out = array();
		foreach ( array( 'v4', 'v6' ) as $fam ) {
			$out[ $fam ] = Ip_Utils::subtract_ranges( Ip_Utils::merge_ranges( $block[ $fam ] ), Ip_Utils::merge_ranges( $allow[ $fam ] ) );
		}
		return $out;
	}

	/**
	 * Compute and write every output file.
	 *
	 * @return array{ok:bool,message:string,counts:array<string,int>}
	 */
	public static function generate() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- large downloads / tree walks; may be disabled on shared hosts.
		}
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}
		$started = microtime( true );
		try {
			$ranges = self::compute();
		} catch ( \Throwable $e ) {
			$ranges = 'Rule generation failed: ' . $e->getMessage();
		}
		if ( is_string( $ranges ) ) {
			Settings::update_state(
				array(
					'server_rules' => array(
						'ok'      => false,
						'message' => $ranges,
						'time'    => time(),
					),
				)
			);
			return array(
				'ok'      => false,
				'message' => $ranges,
				'counts'  => array(),
			);
		}

		$cidrs = array(
			'v4' => array(),
			'v6' => array(),
		);
		foreach ( $ranges as $fam => $list ) {
			foreach ( $list as $range ) {
				foreach ( Ip_Utils::range_to_cidrs( $range[0], $range[1] ) as $cidr ) {
					$cidrs[ $fam ][] = $cidr;
				}
			}
		}

		$dir  = Installer::data_dir( true );
		$body = self::header_comment() . implode( "\n", array_merge( $cidrs['v4'], $cidrs['v6'] ) ) . "\n";
		// The trailer lets the root script detect a truncated file (PLAN §5).
		// Ports the firewall filters: 443 only (default, keeps port 80 open for
		// certificate checks) or 80 and 443. The root script accepts only these.
		$body .= '# PORTS ' . ( Settings::get( 'server_keep_port80' ) ? '443' : '80,443' ) . "\n";
		// An empty list must be marked as intended, so a broken or emptied file
		// never silently removes all server blocking (audit evidence, EVIDENCE-nft).
		if ( ! $cidrs['v4'] && ! $cidrs['v6'] ) {
			$body .= "# EMPTY intended\n";
		}
		$body .= '# END ' . count( $cidrs['v4'] ) . ' ' . count( $cidrs['v6'] ) . "\n";
		$def   = self::outputs()['plain'];
		$tmp   = $dir . $def['file'] . '.tmp';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- private data directory; atomic replace below.
		$written = file_put_contents( $tmp, $body );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic replace inside our own data directory.
		if ( strlen( $body ) !== $written || ! rename( $tmp, $dir . $def['file'] ) ) {
			wp_delete_file( $tmp );
			$message = 'Could not write the block list into ' . $dir . ' (disk full or permissions).';
			Settings::update_state(
				array(
					'server_rules' => array(
						'ok'      => false,
						'message' => $message,
						'time'    => time(),
					),
				)
			);
			return array(
				'ok'      => false,
				'message' => $message,
				'counts'  => array(),
			);
		}

		$counts  = array(
			'v4' => count( $cidrs['v4'] ),
			'v6' => count( $cidrs['v6'] ),
		);
		$message = sprintf( 'Generated %d IPv4 and %d IPv6 networks in %.1f seconds.', $counts['v4'], $counts['v6'], microtime( true ) - $started );
		$mirror  = self::mirror_old( $body );
		Settings::update_state(
			array(
				'server_rules' => array(
					'ok'           => true,
					'message'      => $message,
					'time'         => time(),
					'counts'       => $counts,
					'mirror'       => true === $mirror ? self::old_src() : '',
					'mirror_error' => is_string( $mirror ) ? $mirror : '',
				),
			)
		);
		return array(
			'ok'      => true,
			'message' => $message,
			'counts'  => $counts,
		);
	}

	/**
	 * Path the root timer still reads after the data folder moved (QA 1.2.3,
	 * V-01), or '' when there is none or the owner said the server was
	 * updated.
	 *
	 * @return string
	 */
	public static function old_src() {
		$left = (array) ( Settings::state()['data_dir_left'] ?? array() );
		if ( empty( $left['server_src_old'] ) || ! empty( $left['server_src_done'] ) ) {
			return '';
		}
		return (string) $left['server_src_old'];
	}

	/**
	 * The old list path, also after the owner said the server was updated
	 * (QA 1.2.4, X-02.1): needed to keep reading the receipt there, which is
	 * the proof when the server still reads the old path.
	 *
	 * @return string
	 */
	public static function old_path_known() {
		$left = (array) ( Settings::state()['data_dir_left'] ?? array() );
		return (string) ( $left['server_src_old'] ?? '' );
	}

	/**
	 * Copy the list the plugin wrote last to the old path now (QA 1.2.4,
	 * X-01.2), without generating a new one: the server then applies the
	 * same rules as the new path, also when automatic generation is off.
	 *
	 * @return void
	 */
	public static function sync_old_now() {
		$cur = Installer::data_dir() . self::outputs()['plain']['file'];
		if ( '' === self::old_src() || ! is_readable( $cur ) ) {
			return;
		}
		$res                   = self::mirror_old( (string) file_get_contents( $cur ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own list file.
		$rules                 = (array) ( Settings::state()['server_rules'] ?? array() );
		$rules['mirror']       = true === $res ? self::old_src() : '';
		$rules['mirror_error'] = is_string( $res ) ? $res : '';
		Settings::update_state( array( 'server_rules' => $rules ) );
	}

	/**
	 * The newest receipt came from the old path although the owner said the
	 * server was updated (QA 1.2.4, X-02.3): the firewall gets no new lists.
	 *
	 * @return array<string,mixed> The receipt, or [] when all is well.
	 */
	public static function stale_after_done() {
		$left = (array) ( Settings::state()['data_dir_left'] ?? array() );
		if ( empty( $left['server_src_done'] ) || '' === self::old_path_known() ) {
			return array();
		}
		$r = self::last_receipt();
		return ( $r && self::old_path_known() === $r['source'] ) ? $r : array();
	}

	/**
	 * The newest receipt the root script left next to a list it applied
	 * (in the current data folder, or next to the old path the server may
	 * still read). Array with time, source, end and path; [] when none.
	 *
	 * @return array<string,mixed>
	 */
	public static function last_receipt() {
		$files = array( Installer::data_dir() . 'casnb-applied.txt' );
		// The old folder is read as long as it exists, also after "I updated
		// the server" (QA 1.2.4, X-02.2): a receipt there proves the server
		// still reads the old path.
		if ( '' !== self::old_path_known() ) {
			$files[] = trailingslashit( dirname( self::old_path_known() ) ) . 'casnb-applied.txt';
		}
		$best = array();
		foreach ( $files as $file ) {
			$text = @is_readable( $file ) ? (string) @file_get_contents( $file, false, null, 0, 4096 ) : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- tiny local file written by the root script.
			if ( ! preg_match( '/^applied (\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ)$/m', $text, $t ) ) {
				continue;
			}
			$time   = (int) strtotime( $t[1] );
			$source = preg_match( '/^source (\S+)$/m', $text, $m ) ? $m[1] : '?';
			$end    = preg_match( '/^(# END \d+ \d+)$/m', $text, $e ) ? $e[1] : '?';
			if ( ! $best || $time > $best['time'] ) {
				$best = array(
					'time'   => $time,
					'source' => $source,
					'end'    => $end,
					'path'   => $file,
				);
			}
		}
		return $best;
	}

	/**
	 * A warning when the server does not apply the list the plugin writes:
	 * it read another path, or it has not applied the newest list 30
	 * minutes after it was generated (the timer runs every 15 minutes).
	 *
	 * @param array<string,mixed> $receipt What last_receipt() returned.
	 * @return string
	 */
	public static function receipt_warning( array $receipt ) {
		$current = Installer::data_dir() . self::outputs()['plain']['file'];
		$rules   = (array) ( Settings::state()['server_rules'] ?? array() );
		$read    = (string) $receipt['source'];
		if ( '' !== self::old_path_known() && self::old_path_known() === $read && '' === self::old_src() ) {
			/* translators: %s: date and time */
			return sprintf( __( 'The server still reads the OLD list (applied %s). Lists are no longer written there, so new protected addresses do not reach the firewall. Update the server, or click "Keep writing to the old path".', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) $receipt['time'] ) );
		}
		if ( $current !== $read && self::old_src() !== $read ) {
			/* translators: 1: path the server read, 2: path the plugin writes */
			return sprintf( __( 'The server read %1$s, but the plugin writes %2$s. Set CASNB_SRC and PathChanged to the path the plugin writes (see step 2).', 'country-asn-block' ), $receipt['source'], $current );
		}
		$generated = (int) ( $rules['time'] ?? 0 );
		if ( ! empty( $rules['ok'] ) && $generated > (int) $receipt['time'] && time() - $generated > 30 * MINUTE_IN_SECONDS ) {
			return __( 'The newest list was generated more than 30 minutes ago and the server has not applied it yet. Check the timer: sudo systemctl status casnb-apply.timer casnb-apply.path, and journalctl -u casnb-apply -n 20.', 'country-asn-block' );
		}
		return '';
	}

	/**
	 * Write the same list to the path the root timer still reads, so the
	 * firewall keeps getting rule changes after the data folder moved.
	 * Only into the old folder this site used (adopted-by line) and only over
	 * a list file that is already there. A failure does not undo the
	 * generation; it is reported.
	 *
	 * @param string $body File content.
	 * @return true|string|null True when written, an error, or null when there is nothing to mirror.
	 */
	private static function mirror_old( $body ) {
		$old = self::old_src();
		if ( '' === $old ) {
			return null;
		}
		$old_dir = trailingslashit( dirname( $old ) );
		$owner   = Installer::read_owner( $old_dir );
		if ( ! is_dir( $old_dir ) || ! is_file( $old ) ) {
			// QA 1.2.4, X-01.3: said plainly at the top of the notice.
			return __( 'The old list is gone, so the server firewall keeps its last rules. Run the three steps now.', 'country-asn-block' );
		}
		if ( ! isset( $owner['adopted'][ Installer::site_key() ] ) ) {
			return __( 'The old folder no longer lists this site as a user, so the list is not written there. Run the three steps now.', 'country-asn-block' );
		}
		$tmp     = $old . '.tmp';
		$written = @file_put_contents( $tmp, $body ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the old private data folder this site used; atomic replace below; reported below.
		if ( strlen( $body ) !== $written || ! @rename( $tmp, $old ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- atomic replace of our own list file; reported below.
			wp_delete_file( $tmp );
			/* translators: %s: path */
			return sprintf( __( 'Could not write the block list to the old path %s (disk full or permissions). Run the three steps now.', 'country-asn-block' ), $old );
		}
		return true;
	}

	/**
	 * Comment header shared by all files.
	 *
	 * @return string
	 */
	private static function header_comment() {
		$settings = Settings::all();
		return '# Generated by Country & ASN Block ' . CASNB_VERSION . ' on ' . gmdate( 'Y-m-d H:i:s' ) . " UTC\n"
			. '# Site: ' . home_url() . "\n"
			. '# Data source: ' . Sources::get( $settings['source'] )['label'] . "\n"
			. "# Do not edit: this file is overwritten on every generation.\n";
	}

	/**
	 * Absolute path of an output file, or '' when it was not generated.
	 *
	 * @param string $key Output key.
	 * @return string
	 */
	public static function path( $key ) {
		$defs = self::outputs();
		if ( ! isset( $defs[ $key ] ) ) {
			return '';
		}
		$path = Installer::data_dir() . $defs[ $key ]['file'];
		return is_readable( $path ) ? $path : '';
	}
}
