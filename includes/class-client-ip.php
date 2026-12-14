<?php
/**
 * Resolve the real visitor IP, including behind reverse proxies.
 *
 * Typical Ubuntu stack: visitor -> nginx (TLS, port 443) -> Apache (127.0.0.1:8080)
 * -> PHP. Apache then sees REMOTE_ADDR = 127.0.0.1 and the real address is in
 * X-Real-IP / X-Forwarded-For.
 *
 * Rules (audit 2026-12-09, security #1-#3):
 * - There is no "automatic" header mode any more. The administrator chooses the
 *   one header their proxy sets (the setup wizard detects it), so a visitor
 *   cannot slip in a second header that the plugin would also read.
 * - Headers are only read when REMOTE_ADDR is a trusted proxy.
 * - A private, loopback or reserved address taken from a header is never
 *   believed: the result is "rejected" and the request is treated as suspect.
 * - Cloudflare is recognised from its published ranges, so the admin screens
 *   can refuse to turn blocking on while every visitor looks like Cloudflare.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Client IP detection.
 */
final class Client_Ip {

	/**
	 * Cloudflare's published edge ranges (Cloudflare's published IP ranges, December 2026).
	 * Used for the "Cloudflare" preset and to detect a missing CF configuration.
	 *
	 * @var string[]
	 */
	const CLOUDFLARE = Cloudflare::BUILTIN; // Kept for compatibility; the live list is Cloudflare::ranges().

	/**
	 * Header modes: setting key => $_SERVER key ('' = REMOTE_ADDR only).
	 * Labels are translated separately (header_labels()) because this map is
	 * used while plugins load, before translations may be loaded.
	 *
	 * @return array<string,string>
	 */
	public static function header_map() {
		return array(
			'remote_addr'      => '',
			'x_real_ip'        => 'HTTP_X_REAL_IP',
			'x_forwarded_for'  => 'HTTP_X_FORWARDED_FOR',
			'cf_connecting_ip' => 'HTTP_CF_CONNECTING_IP',
			'true_client_ip'   => 'HTTP_TRUE_CLIENT_IP',
		);
	}

	/**
	 * Translated labels for the admin UI.
	 *
	 * @return array<string,string>
	 */
	public static function header_labels() {
		return array(
			'remote_addr'      => __( 'No proxy: use the connection address (REMOTE_ADDR)', 'country-asn-block' ),
			'x_real_ip'        => __( 'X-Real-IP (nginx in front of Apache, most setups)', 'country-asn-block' ),
			'x_forwarded_for'  => __( 'X-Forwarded-For (load balancers; right-most untrusted address)', 'country-asn-block' ),
			'cf_connecting_ip' => __( 'CF-Connecting-IP (Cloudflare)', 'country-asn-block' ),
			'true_client_ip'   => __( 'True-Client-IP (Akamai, Cloudflare Enterprise)', 'country-asn-block' ),
		);
	}

	/**
	 * Resolve the client IP of the current request.
	 *
	 * @param array<string,mixed>|null $server   $_SERVER-like array (tests inject their own).
	 * @param array<string,mixed>|null $settings Settings (defaults to stored settings).
	 * @return string Canonical IP, or '' when no trustworthy address was found.
	 */
	public static function get( $server = null, $settings = null ) {
		return self::resolve( $server, $settings )['ip'];
	}

	/**
	 * Resolve with details.
	 *
	 * Status values:
	 * - direct:   REMOTE_ADDR used (no proxy configured, or peer not trusted)
	 * - header:   address taken from the configured header
	 * - no-header: peer is a trusted proxy but sent no usable header (REMOTE_ADDR used)
	 * - rejected: the header held a private / reserved / malformed value (ip = '')
	 *
	 * @param array<string,mixed>|null $server   $_SERVER-like array.
	 * @param array<string,mixed>|null $settings Settings.
	 * @return array{ip:string,status:string,remote:string}
	 */
	public static function resolve( $server = null, $settings = null ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value is validated with filter_var() in Ip_Utils::normalize_ip().
		$server   = is_array( $server ) ? $server : $_SERVER;
		$settings = is_array( $settings ) ? $settings : Settings::all();

		$remote = Ip_Utils::normalize_ip( isset( $server['REMOTE_ADDR'] ) ? (string) $server['REMOTE_ADDR'] : '' );
		if ( null === $remote ) {
			return array(
				'ip'     => '',
				'status' => 'rejected',
				'remote' => '',
			);
		}

		$map     = self::header_map();
		$mode    = isset( $settings['ip_header'], $map[ $settings['ip_header'] ] ) ? (string) $settings['ip_header'] : 'remote_addr';
		$trusted = isset( $settings['trusted_proxies'] ) ? (array) $settings['trusted_proxies'] : array();
		if ( 'cf_connecting_ip' === $mode ) {
			// Cloudflare edges are always trusted for the Cloudflare header:
			// built-in ranges + every range learned by a refresh (add-only).
			$trusted = array_merge( $trusted, Cloudflare::ranges() );
		}
		$direct = array(
			'ip'     => $remote,
			'status' => 'direct',
			'remote' => $remote,
		);

		if ( '' === $map[ $mode ] || null === Ip_Utils::match_any( $remote, $trusted ) ) {
			return $direct;
		}

		$raw = isset( $server[ $map[ $mode ] ] ) ? trim( (string) $server[ $map[ $mode ] ] ) : '';
		if ( '' === $raw ) {
			$direct['status'] = 'no-header';
			return $direct;
		}

		$ip = 'x_forwarded_for' === $mode ? self::from_forwarded_for( $raw, $trusted ) : Ip_Utils::normalize_ip( $raw );
		if ( null !== $ip && Ip_Utils::is_non_public( $ip ) && null !== Ip_Utils::match_any( $ip, $trusted ) ) {
			// A request that started on the proxy itself or on your own trusted
			// infrastructure (WP-Cron, Site Health, monitoring on the server):
			// the proxy reports its own address, which is trusted by definition.
			return array(
				'ip'     => $ip,
				'status' => 'header',
				'remote' => $remote,
			);
		}
		if ( null === $ip || Ip_Utils::is_non_public( $ip ) ) {
			// Any other private / reserved / malformed value is never believed
			// (audit #1): it is not treated as "local network, allowed".
			return array(
				'ip'     => '',
				'status' => 'rejected',
				'remote' => $remote,
			);
		}
		return array(
			'ip'     => $ip,
			'status' => 'header',
			'remote' => $remote,
		);
	}

	/**
	 * X-Forwarded-For: walk right to left, skip trusted proxies, return the
	 * first other entry. The right-most entries were appended by our own
	 * proxies, so a visitor cannot forge the one we pick. Returns null on a
	 * malformed entry or when every entry is a trusted proxy.
	 *
	 * @param string   $value   Raw header value.
	 * @param string[] $trusted Trusted proxy CIDRs.
	 * @return string|null
	 */
	public static function from_forwarded_for( $value, array $trusted ) {
		foreach ( array_reverse( explode( ',', $value ) ) as $part ) {
			$ip = Ip_Utils::normalize_ip( trim( $part ) );
			if ( null === $ip ) {
				return null;
			}
			if ( null === Ip_Utils::match_any( $ip, $trusted ) ) {
				return $ip;
			}
		}
		return null;
	}

	/**
	 * Is an address inside Cloudflare's edge ranges?
	 *
	 * @param string $ip IP.
	 * @return bool
	 */
	public static function is_cloudflare( $ip ) {
		return '' !== $ip && null !== Ip_Utils::match_any( $ip, Cloudflare::ranges() );
	}

	/**
	 * Problems with the current request's IP detection, used to refuse turning
	 * blocking on and to show a red notice (audit #2, #3, lock-out #2).
	 *
	 * @param array<string,mixed>|null $server   $_SERVER-like array.
	 * @param array<string,mixed>|null $settings Settings.
	 * @return array<string,string> code => explanation (empty = all good)
	 */
	public static function problems( $server = null, $settings = null ) {
		$settings = is_array( $settings ) ? $settings : Settings::all();
		$res      = self::resolve( $server, $settings );
		$out      = array();
		if ( 'rejected' === $res['status'] ) {
			$out['rejected'] = __( 'IP detection is broken: every visitor is blocked. The proxy header holds a private or invalid address. Check which header your proxy sets (IP detection tab). Logged-in administrators still get in; others can use the emergency sign-in.', 'country-asn-block' );
		}
		if ( self::is_cloudflare( $res['remote'] ) && 'cf_connecting_ip' !== $settings['ip_header'] ) {
			$out['cloudflare'] = __( 'Your site is behind Cloudflare, but the plugin is not set up for it: every visitor looks like a Cloudflare server. Click "Use Cloudflare settings" on the IP detection tab.', 'country-asn-block' );
		} elseif ( '' !== $res['ip'] && self::is_cloudflare( $res['ip'] ) ) {
			$out['cloudflare'] = __( 'The detected visitor address belongs to Cloudflare. Use the Cloudflare settings on the IP detection tab.', 'country-asn-block' );
		}
		if ( '' !== $res['ip'] && Ip_Utils::is_non_public( $res['ip'] ) && ! isset( $out['cloudflare'] ) ) {
			$out['private'] = __( 'WordPress sees a private address instead of your public IP. A proxy or load balancer is in front of the site: choose its header and add its address to "Trusted proxies". Until then every visitor would be treated as a local address and nothing would be blocked.', 'country-asn-block' );
		}
		return $out;
	}

	/**
	 * Diagnostic snapshot for the admin "IP detection" panel.
	 *
	 * @return array<string,string>
	 */
	public static function diagnostics() {
		$keys = array( 'REMOTE_ADDR', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_FORWARDED', 'SERVER_ADDR' );
		$out  = array();
		foreach ( $keys as $key ) {
			$out[ $key ] = isset( $_SERVER[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER[ $key ] ) ) : '';
		}
		$out['resolved'] = self::get();
		return $out;
	}

	/**
	 * Suggest a header mode from the headers of the current request (wizard).
	 *
	 * @return string Header mode key.
	 */
	public static function suggest_mode() {
		$remote = Ip_Utils::normalize_ip( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
		if ( null !== $remote && self::is_cloudflare( $remote ) && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			return 'cf_connecting_ip';
		}
		if ( null === $remote || ! Ip_Utils::is_private_or_local( $remote ) ) {
			return 'remote_addr';
		}
		if ( ! empty( $_SERVER['HTTP_X_REAL_IP'] ) ) {
			return 'x_real_ip';
		}
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			return 'x_forwarded_for';
		}
		return 'remote_addr';
	}
}
