<?php
/**
 * Cloudflare edge ranges: built-in list + refresh from Cloudflare.
 *
 * Why: behind Cloudflare, the real visitor address arrives in the
 * CF-Connecting-IP header. That header is only believed when the connection
 * comes from a Cloudflare edge address, so the plugin needs Cloudflare's list
 * of edge ranges, and that list changes now and then.
 *
 * Safety rule (owner's requirement, 2026-12-09): a refresh can only ADD
 * ranges. It never removes or resets anything:
 *   - the 22 built-in ranges (BUILTIN) are always part of the list;
 *   - every range seen in an earlier successful refresh is kept;
 *   - a failed, empty, malformed or suspicious answer changes nothing.
 * So a Cloudflare outage, a proxy error page or a hijacked answer can never
 * make the plugin stop recognising Cloudflare and block every visitor.
 *
 * When does the plugin contact Cloudflare? Only when the site uses the
 * Cloudflare header (or the administrator presses "Refresh now"): on plugin
 * activation, when the Cloudflare preset is chosen, and once a day. The
 * request is a plain GET of Cloudflare's public list; no site data is sent.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cloudflare ranges.
 */
final class Cloudflare {

	/** Daily refresh event. */
	const CRON_HOOK = 'casnb_cf_refresh';

	/** Option with the ranges learned from Cloudflare (never shrinks). */
	const OPTION = 'casnb_cf_ranges';

	/** Official JSON API (public, no key needed). */
	const API_URL = 'https://api.cloudflare.com/client/v4/ips';

	/**
	 * Built-in list, identical to Cloudflare's published IP ranges (IPv4 and
	 * IPv6 lists) as checked on 2026-12-09 (15 IPv4 + 7 IPv6 ranges).
	 */
	const BUILTIN = array(
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'108.162.192.0/18',
		'131.0.72.0/22',
		'141.101.64.0/18',
		'162.158.0.0/15',
		'172.64.0.0/13',
		'173.245.48.0/20',
		'188.114.96.0/20',
		'190.93.240.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	/**
	 * Per-request cache.
	 *
	 * @var string[]|null
	 */
	private static $cache = null;

	/**
	 * Every range treated as Cloudflare: built-in + learned (union).
	 *
	 * @return string[]
	 */
	public static function ranges() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$learned     = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		$extra       = is_array( $learned ) && isset( $learned['ranges'] ) && is_array( $learned['ranges'] ) ? $learned['ranges'] : array();
		self::$cache = array_values( array_unique( array_merge( self::BUILTIN, array_map( 'strval', $extra ) ) ) );
		return self::$cache;
	}

	/**
	 * Ranges that were added by refreshes (not in the built-in list).
	 *
	 * @return string[]
	 */
	public static function learned() {
		return array_values( array_diff( self::ranges(), self::BUILTIN ) );
	}

	/**
	 * Status of the last refresh.
	 *
	 * @return array<string,mixed>
	 */
	public static function status() {
		$o = get_option( self::OPTION, array() );
		return is_array( $o ) ? $o : array();
	}

	/**
	 * Is the Cloudflare header in use (so refreshing makes sense)?
	 *
	 * @param array<string,mixed>|null $settings Settings.
	 * @return bool
	 */
	public static function in_use( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : Settings::all();
		return 'cf_connecting_ip' === ( $settings['ip_header'] ?? '' ) || ! empty( $settings['cf_refresh'] );
	}

	/**
	 * Schedule / unschedule the daily refresh to match the settings.
	 *
	 * @return void
	 */
	public static function sync_schedule() {
		$next = wp_next_scheduled( self::CRON_HOOK );
		if ( self::in_use() && ! $next ) {
			wp_schedule_event( time() + 300, 'daily', self::CRON_HOOK );
		} elseif ( ! self::in_use() && $next ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * Validate the ranges in an answer. Only well-formed public ranges of a
	 * sane size are accepted (IPv4 /8../32, IPv6 /16../128).
	 *
	 * @param string[] $cidrs Candidate CIDRs.
	 * @return string[] Valid ranges.
	 */
	public static function validate( array $cidrs ) {
		$out = array();
		foreach ( $cidrs as $cidr ) {
			$cidr = trim( (string) $cidr );
			$norm = Ip_Utils::normalize_cidr( $cidr );
			if ( null === $norm || false === strpos( $norm, '/' ) ) {
				continue;
			}
			list( $net, $bits ) = explode( '/', $norm );
			$bits               = (int) $bits;
			$v6                 = false !== strpos( $net, ':' );
			// Cloudflare's widest ranges are /13 (IPv4) and /29 (IPv6).
			if ( ( ! $v6 && ( $bits < 12 || $bits > 32 ) ) || ( $v6 && ( $bits < 29 || $bits > 128 ) ) ) {
				continue;
			}
			if ( Ip_Utils::is_non_public( $net ) ) {
				continue;
			}
			$out[] = $norm;
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Merge an answer into the stored list. Pure function (tested).
	 *
	 * @param string[] $stored  Learned ranges so far.
	 * @param string[] $fetched Ranges from Cloudflare (already validated).
	 * @return array{ranges:string[],added:string[]}
	 */
	public static function merge( array $stored, array $fetched ) {
		$known = array_merge( self::BUILTIN, $stored );
		$added = array_values( array_diff( $fetched, $known ) );
		return array(
			// Union: nothing that was there before is ever dropped.
			'ranges' => array_values( array_unique( array_merge( $stored, $added ) ) ),
			'added'  => $added,
		);
	}

	/**
	 * Fetch Cloudflare's current list and merge it (add-only).
	 *
	 * @param bool $manual Pressed by an administrator (always runs).
	 * @return array{ok:bool,message:string,added:int}
	 */
	public static function refresh( $manual = false ) {
		if ( ! $manual && ! self::in_use() ) {
			return array(
				'ok'      => true,
				'message' => 'Cloudflare is not in use; nothing fetched.',
				'added'   => 0,
			);
		}
		$fetched = self::fetch_api();
		$via     = 'api.cloudflare.com';
		$fetched = self::validate( $fetched );
		$status  = self::status();
		$stored  = isset( $status['ranges'] ) && is_array( $status['ranges'] ) ? $status['ranges'] : array();

		// Plausibility: Cloudflare publishes about 22 ranges. An answer with
		// fewer than 10 valid ranges, or one that does not contain most of
		// the well-known ones, is ignored as a whole (error page, captive
		// portal, tampering). Nothing is changed in that case.
		$overlap = count( array_intersect( $fetched, self::BUILTIN ) );
		if ( count( $fetched ) < 10 || count( $fetched ) > 200 || $overlap < 10 ) {
			$status['last_try'] = time();
			$status['ok']       = false;
			$status['message']  = sprintf( 'Refresh failed or the answer looked wrong (%d valid ranges, %d known). The list was NOT changed.', count( $fetched ), $overlap );
			update_option( self::OPTION, $status, true );
			self::$cache = null;
			return array(
				'ok'      => false,
				'message' => $status['message'],
				'added'   => 0,
			);
		}

		// A NEW range must also belong to Cloudflare's own networks (AS13335 /
		// AS209242) in the installed IP database, when one with network data is
		// installed, so a tampered answer cannot make arbitrary networks
		// "trusted" (review #5). Skipped when the installed data has no networks.
		if ( Lookup::has_asn() ) {
			$known   = array_merge( self::BUILTIN, $stored );
			$fetched = array_values(
				array_filter(
					$fetched,
					static function ( $cidr ) use ( $known ) {
						if ( in_array( $cidr, $known, true ) ) {
							return true;
						}
						$asn = Lookup::ip( strtok( $cidr, '/' ) )['asn'];
						return in_array( (int) $asn, array( 13335, 209242 ), true );
					}
				)
			);
		}
		$merged             = self::merge( $stored, $fetched );
		$status['ranges']   = $merged['ranges'];
		$status['last_try'] = time();
		$status['last_ok']  = time();
		$status['ok']       = true;
		$status['via']      = $via;
		$status['message']  = $merged['added']
			? sprintf( 'Added %d new range(s): %s', count( $merged['added'] ), implode( ', ', $merged['added'] ) )
			: 'Up to date: Cloudflare lists no range that the plugin did not already know.';
		// Ranges that Cloudflare no longer lists are reported, never removed.
		$status['not_listed'] = array_values( array_diff( array_merge( self::BUILTIN, $merged['ranges'] ), $fetched ) );
		update_option( self::OPTION, $status, true );
		self::$cache = null;
		return array(
			'ok'      => true,
			'message' => $status['message'],
			'added'   => count( $merged['added'] ),
		);
	}

	/**
	 * GET the JSON API. Returns [] on any problem.
	 *
	 * @return string[]
	 */
	private static function fetch_api() {
		$r = wp_safe_remote_get(
			self::API_URL,
			array(
				'timeout'     => 15,
				'redirection' => 2,
			)
		);
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return array();
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $json ) || empty( $json['success'] ) || empty( $json['result'] ) || ! is_array( $json['result'] ) ) {
			return array();
		}
		$v4 = isset( $json['result']['ipv4_cidrs'] ) && is_array( $json['result']['ipv4_cidrs'] ) ? $json['result']['ipv4_cidrs'] : array();
		$v6 = isset( $json['result']['ipv6_cidrs'] ) && is_array( $json['result']['ipv6_cidrs'] ) ? $json['result']['ipv6_cidrs'] : array();
		return array_map( 'strval', array_merge( $v4, $v6 ) );
	}

	/**
	 * The nginx snippet with the current ranges, for the IP detection tab.
	 *
	 * @return string
	 */
	public static function nginx_snippet() {
		$lines = array( 'real_ip_header CF-Connecting-IP;' );
		foreach ( self::ranges() as $cidr ) {
			$lines[] = 'set_real_ip_from ' . $cidr . ';';
		}
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Reset the per-request cache (tests).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = null;
	}
}
