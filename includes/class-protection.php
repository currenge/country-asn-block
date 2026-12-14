<?php
/**
 * Anti-lockout data (PLAN §4, audit 2026-12-09 "lock-out" section).
 *
 * Addresses that are never blocked:
 * - the manual allow list (visible, editable);
 * - this server's own addresses: SERVER_ADDR / LOCAL_ADDR, the host name, the
 *   site's DNS records when they are NOT a CDN, and the address the server's
 *   own loopback requests arrive from (verified with a one-time secret);
 * - loopback / private / link-local / CGNAT ranges (option);
 * - IPs administrators logged in from during the last N days (default 7).
 *
 * Countries are protected ONLY explicitly (setting "protected_countries").
 * When an administrator saves country rules, their current country is added
 * to that list permanently and visibly, instead of the old silent 30-day
 * "admin was seen here" protection (audit security #5, lock-out #3).
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Anti-lockout helpers.
 */
final class Protection {

	/** Maximum number of remembered administrator logins. */
	const ADMIN_SEEN_MAX = 25;

	/** Query argument of the self-address probe. */
	const PROBE_ARG = 'casnb_selfprobe';

	/**
	 * Every CIDR that is always allowed, with a reason code for each.
	 *
	 * Reason codes: "list:<note>", "server", "private", "admin:<Y-m-d>".
	 *
	 * @param array<string,mixed>|null $settings Settings override (used when previewing a save).
	 * @return array<string,string> cidr => reason code
	 */
	public static function allowed_cidrs( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : Settings::all();
		$state    = Settings::state();
		$out      = array();

		foreach ( (array) $settings['whitelist'] as $row ) {
			$out[ $row['cidr'] ] = 'list:' . $row['note'];
		}
		// This server's own addresses: always, no switch (owner 15:33, audit
		// F-07). The old "auto_whitelist_server" setting has no effect any more.
		foreach ( self::server_ips() as $ip ) {
			$cidr = Ip_Utils::normalize_cidr( $ip );
			if ( null !== $cidr && ! isset( $out[ $cidr ] ) ) {
				$out[ $cidr ] = 'server';
			}
		}
		if ( ! empty( $settings['whitelist_private'] ) ) {
			foreach ( Ip_Utils::private_ranges() as $cidr ) {
				if ( ! isset( $out[ $cidr ] ) ) {
					$out[ $cidr ] = 'private';
				}
			}
		}
		foreach ( self::recent_admins( $settings ) as $seen ) {
			$cidr = Ip_Utils::normalize_cidr( $seen['ip'] );
			if ( null !== $cidr && ! isset( $out[ $cidr ] ) ) {
				$out[ $cidr ] = 'admin:' . gmdate( 'Y-m-d', (int) $seen['time'] );
			}
		}
		// Devices let through by the emergency sign-in door (24 hours).
		foreach ( Door::allowed() as $row ) {
			if ( ! isset( $out[ $row['cidr'] ] ) ) {
				$out[ $row['cidr'] ] = 'door:' . gmdate( 'Y-m-d H:i', (int) $row['until'] );
			}
		}
		unset( $state );
		return $out;
	}

	/**
	 * Human (translated) text for a reason code.
	 *
	 * @param string $code Reason code.
	 * @return string
	 */
	public static function explain_reason( $code ) {
		list( $kind, $extra ) = array_pad( explode( ':', (string) $code, 2 ), 2, '' );
		switch ( $kind ) {
			case 'list':
				return '' !== $extra ? sprintf( /* translators: %s: note */ __( 'allow list (%s)', 'country-asn-block' ), $extra ) : __( 'allow list', 'country-asn-block' );
			case 'server':
				return __( 'this server\'s own address', 'country-asn-block' );
			case 'private':
				return __( 'local / private network', 'country-asn-block' );
			case 'door':
				/* translators: %s: date and time (UTC) */
				return sprintf( __( 'emergency sign-in, until %s UTC', 'country-asn-block' ), $extra );
			case 'admin':
				/* translators: %s: date */
				return sprintf( __( 'an administrator logged in from here on %s', 'country-asn-block' ), $extra );
		}
		return (string) $code;
	}

	/**
	 * Every address this server was ever seen with: ip => {first, last,
	 * sources}. The list only grows (owner 15:33: after a server move the old
	 * addresses stay; audit P-06). Migrated once from the 1.2.0 fields.
	 *
	 * @return array<string,array{first:int,last:int,sources:string[]}>
	 */
	public static function known_server_ips() {
		$state = Settings::state();
		$known = isset( $state['server_known_ips'] ) && is_array( $state['server_known_ips'] ) ? $state['server_known_ips'] : null;
		if ( null === $known ) {
			$known = array();
			$when  = (int) ( $state['server_ips_checked'] ?? time() );
			foreach ( array(
				'server_ips'     => 'detected (1.2.0)',
				'self_probe_ips' => 'self-check',
			) as $key => $source ) {
				foreach ( (array) ( $state[ $key ] ?? array() ) as $ip ) {
					$ip = Ip_Utils::normalize_ip( (string) $ip );
					if ( null !== $ip ) {
						$known[ $ip ] = array(
							'first'   => $when,
							'last'    => $when,
							'sources' => array( $source ),
						);
					}
				}
			}
			if ( $known ) {
				Settings::update_state( array( 'server_known_ips' => $known ) );
			}
		}
		return $known;
	}

	/**
	 * Add server addresses (merge only: new ones are added, known ones get a
	 * new "last seen" date and source; nothing is ever removed).
	 *
	 * @param array<int,array{0:string,1:string}> $found List of [ip, source].
	 * @return array<string,array{first:int,last:int,sources:string[]}>
	 */
	public static function remember_server_ips( array $found ) {
		$known = self::known_server_ips();
		$now   = time();
		foreach ( $found as $pair ) {
			$ip = Ip_Utils::normalize_ip( (string) ( $pair[0] ?? '' ) );
			// Never record a CDN edge: that would allow the whole CDN.
			if ( null === $ip || Client_Ip::is_cloudflare( $ip ) ) {
				continue;
			}
			$src = (string) ( $pair[1] ?? '' );
			if ( ! isset( $known[ $ip ] ) ) {
				$known[ $ip ] = array(
					'first'   => $now,
					'last'    => $now,
					'sources' => array(),
				);
			}
			$known[ $ip ]['last'] = $now;
			if ( '' !== $src && ! in_array( $src, $known[ $ip ]['sources'], true ) ) {
				$known[ $ip ]['sources'][] = $src;
			}
		}
		Settings::update_state(
			array(
				'server_known_ips'     => $known,
				'server_ips'           => array_keys( $known ), // 1.2.0 readers.
				'server_known_written' => $now,
			)
		);
		return $known;
	}

	/**
	 * Remove one stored server address, only when an administrator confirmed
	 * it on the Lock-out safety tab (owner decision 15:59: shown first, then
	 * removed after a button, never automatically). The address this request
	 * arrived at cannot be removed (it would come back at once).
	 *
	 * @param string $ip Address.
	 * @return bool|string True, or the reason it was not removed.
	 */
	public static function forget_server_ip( $ip ) {
		$ip    = Ip_Utils::normalize_ip( (string) $ip );
		$known = self::known_server_ips();
		if ( null === $ip || ! isset( $known[ $ip ] ) ) {
			return __( 'This address is not in the list.', 'country-asn-block' );
		}
		foreach ( array( 'SERVER_ADDR', 'LOCAL_ADDR' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) && Ip_Utils::normalize_ip( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) ) === $ip ) {
				return __( 'This is the address this server answers on right now, so it cannot be removed (it would be added back at once).', 'country-asn-block' );
			}
		}
		unset( $known[ $ip ] );
		Settings::update_state(
			array(
				'server_known_ips' => $known,
				'server_ips'       => array_keys( $known ),
			)
		);
		return true;
	}

	/**
	 * This server's addresses: every address ever seen, plus the address this
	 * request arrived at (always allowed, even before it is stored).
	 *
	 * @return string[]
	 */
	public static function server_ips() {
		$out = array();
		foreach ( array_keys( self::known_server_ips() ) as $ip ) {
			$out[ $ip ] = $ip;
		}
		foreach ( array( 'SERVER_ADDR', 'LOCAL_ADDR' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$ip = Ip_Utils::normalize_ip( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) );
				if ( null !== $ip ) {
					$out[ $ip ] = $ip;
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * A request arrived at a server address that is not stored yet (for
	 * example right after a server move): store it at once. Writes at most
	 * once per 10 minutes. Called on init.
	 *
	 * @return void
	 */
	public static function learn_request_address() {
		$known = self::known_server_ips();
		$new   = array();
		foreach ( array( 'SERVER_ADDR', 'LOCAL_ADDR' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$ip = Ip_Utils::normalize_ip( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) );
				if ( null !== $ip && ! isset( $known[ $ip ] ) ) {
					$new[] = array( $ip, 'request' );
				}
			}
		}
		if ( $new && (int) ( Settings::state()['server_known_written'] ?? 0 ) < time() - 10 * MINUTE_IN_SECONDS ) {
			self::remember_server_ips( $new );
		}
	}

	/**
	 * Countries that are never blocked as a country (explicit list only).
	 *
	 * @param array<string,mixed>|null $settings Settings override.
	 * @return array<string,string> code => code
	 */
	public static function protected_countries( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : Settings::all();
		$out      = array();
		foreach ( (array) $settings['protected_countries'] as $code ) {
			$out[ $code ] = $code;
		}
		return $out;
	}

	/**
	 * Administrator logins that are still inside the allowed window.
	 *
	 * @param array<string,mixed>|null $settings Settings.
	 * @return array<int,array{ip:string,country:string,time:int}>
	 */
	public static function recent_admins( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : Settings::all();
		$state    = Settings::state();
		$seen     = isset( $state['admin_seen'] ) && is_array( $state['admin_seen'] ) ? $state['admin_seen'] : array();
		$limit    = time() - max( 1, (int) ( $settings['admin_ip_days'] ?? 7 ) ) * DAY_IN_SECONDS;
		return array_values(
			array_filter(
				$seen,
				static function ( $row ) use ( $limit ) {
					return is_array( $row ) && isset( $row['ip'], $row['time'] ) && (int) $row['time'] >= $limit;
				}
			)
		);
	}

	/**
	 * Remember the current administrator's IP. Called ONLY on a successful
	 * login (wp_login) of a user with manage_options, not on every page view,
	 * so a shared office IP is allowed only for the configured number of days
	 * after a real login (audit security #5).
	 *
	 * @return void
	 */
	public static function remember_current_admin() {
		$ip = Client_Ip::get();
		if ( '' === $ip || Ip_Utils::is_non_public( $ip ) ) {
			return;
		}
		$rows = array_values(
			array_filter(
				self::recent_admins(),
				static function ( $row ) use ( $ip ) {
					return $row['ip'] !== $ip;
				}
			)
		);
		$info = Lookup::ip( $ip );
		array_unshift(
			$rows,
			array(
				'ip'      => $ip,
				'country' => (string) $info['country'],
				'time'    => time(),
			)
		);
		Settings::update_state( array( 'admin_seen' => array_slice( $rows, 0, self::ADMIN_SEEN_MAX ) ) );
	}

	/**
	 * Forget one remembered administrator IP (button on the Lock-out safety tab).
	 *
	 * @param string $ip IP.
	 * @return void
	 */
	public static function forget_admin_ip( $ip ) {
		$state = Settings::state();
		$rows  = isset( $state['admin_seen'] ) && is_array( $state['admin_seen'] ) ? $state['admin_seen'] : array();
		$rows  = array_values(
			array_filter(
				$rows,
				static function ( $row ) use ( $ip ) {
					return ! is_array( $row ) || ( $row['ip'] ?? '' ) !== $ip;
				}
			)
		);
		Settings::update_state( array( 'admin_seen' => $rows ) );
	}

	/**
	 * Add an IP or CIDR to the manual allow list (no duplicates).
	 *
	 * @param string $ip_or_cidr Address.
	 * @param string $note       Note shown in the UI.
	 * @return bool True when added.
	 */
	public static function add_to_whitelist( $ip_or_cidr, $note ) {
		$cidr = Ip_Utils::normalize_cidr( $ip_or_cidr );
		if ( null === $cidr ) {
			return false;
		}
		$list = (array) Settings::get( 'whitelist' );
		foreach ( $list as $row ) {
			if ( $row['cidr'] === $cidr ) {
				return false;
			}
		}
		$list[] = array(
			'cidr' => $cidr,
			'note' => $note,
		);
		Settings::update( array( 'whitelist' => $list ) );
		return true;
	}

	/**
	 * Collect this server's addresses from every source and ADD them to the
	 * permanent list (owner 15:33, audit P-06): the address the request
	 * arrived at, the host name, the network interfaces (IPv4 and IPv6,
	 * private and public), the site's DNS records (only when the site is not
	 * behind a proxy or CDN, where they would be the CDN's addresses) and a
	 * self-check request. Runs on activation, on version updates, daily and
	 * when the site address changes.
	 *
	 * @return string[] Every known server address.
	 */
	public static function refresh_server_ips() {
		$found = array();
		foreach ( array(
			'SERVER_ADDR' => 'server address',
			'LOCAL_ADDR'  => 'server address',
		) as $key => $src ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$found[] = array( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ), $src );
			}
		}
		// Network interfaces (PHP 7.3+; may be disabled by the host).
		if ( function_exists( 'net_get_interfaces' ) ) {
			$ifs = @net_get_interfaces(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unavailable on some hosts; handled below.
			foreach ( is_array( $ifs ) ? $ifs : array() as $if_name => $if ) {
				foreach ( (array) ( $if['unicast'] ?? array() ) as $u ) {
					if ( empty( $u['address'] ) ) {
						continue;
					}
					$addr = preg_replace( '/%.*$/', '', (string) $u['address'] );
					// The loopback card (lo) can carry extra addresses, for example
					// a shared service address added by the host. They are not
					// how this server reaches itself, so they are not trusted
					// (QA 1.2.1, v01 step 5). Only 127.x and ::1 count there.
					$loopback_card = preg_match( '/^lo\d*$/', (string) $if_name ) || ( (int) ( $u['flags'] ?? 0 ) & 8 );
					if ( $loopback_card && '::1' !== $addr && 0 !== strpos( $addr, '127.' ) ) {
						continue;
					}
					$found[] = array( $addr, 'network interface' );
				}
			}
		}
		$hosts = array();
		$name  = gethostname();
		if ( is_string( $name ) && '' !== $name ) {
			$hosts[ $name ] = 'host name';
		}
		$settings = Settings::all();
		$proxied  = 'remote_addr' !== ( $settings['ip_header'] ?? 'remote_addr' ) || ! empty( $settings['trusted_proxies'] );
		$domain   = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! $proxied && is_string( $domain ) && '' !== $domain ) {
			$hosts[ $domain ] = 'site DNS';
		}
		foreach ( $hosts as $host => $src ) {
			if ( null !== Ip_Utils::normalize_ip( $host ) ) {
				$found[] = array( $host, $src );
				continue;
			}
			$list = array();
			if ( function_exists( 'dns_get_record' ) ) {
				$records = @dns_get_record( $host, DNS_A | DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DNS failures are expected on offline hosts and handled below.
				foreach ( is_array( $records ) ? $records : array() as $rec ) {
					$list[] = $rec['ip'] ?? ( $rec['ipv6'] ?? '' );
				}
			} else {
				$l    = gethostbynamel( $host );
				$list = is_array( $l ) ? $l : array();
			}
			foreach ( $list as $ip ) {
				if ( '' !== $ip ) {
					$found[] = array( $ip, $src );
				}
			}
		}
		self::remember_server_ips( $found );
		Settings::update_state( array( 'server_ips_checked' => time() ) );
		self::run_self_probe();
		return self::server_ips();
	}

	/**
	 * Ask our own site for a page with a one-time secret and record the
	 * address the request arrives from. That is the address WP-Cron, Site
	 * Health and other loopback requests use, even when the hosting company's
	 * ASN is blocked (audit lock-out #6). Secret: random, single use, 2 min.
	 *
	 * @return void
	 */
	public static function run_self_probe() {
		$secret = wp_generate_password( 32, false, false );
		set_transient( 'casnb_probe', $secret, 2 * MINUTE_IN_SECONDS );
		wp_remote_get(
			add_query_arg( self::PROBE_ARG, $secret, home_url( '/' ) ),
			array(
				'timeout'   => 10,
				'blocking'  => true,
				// Same rule as WordPress's own loopback requests (audit F-08).
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
			)
		);
		delete_transient( 'casnb_probe' );
		// The probe request wrote the state option in another PHP process:
		// drop our cached copy so later writes in this request do not undo it.
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( CASNB_STATE_OPTION, 'options' );
		Settings::flush_cache();
	}

	/**
	 * Handle the probe request (called from Blocker::run_early before rules).
	 *
	 * @return void
	 */
	public static function maybe_handle_self_probe() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- authenticated by a one-time secret.
		if ( empty( $_GET[ self::PROBE_ARG ] ) ) {
			return;
		}
		$given    = sanitize_text_field( wp_unslash( $_GET[ self::PROBE_ARG ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$expected = get_transient( 'casnb_probe' );
		if ( ! is_string( $expected ) || '' === $expected || ! hash_equals( $expected, $given ) ) {
			return;
		}
		delete_transient( 'casnb_probe' );
		$res = Client_Ip::resolve();
		$ips = array();
		foreach ( array( $res['ip'], $res['remote'] ) as $ip ) {
			// Never record a CDN edge: that would allow the whole CDN.
			if ( '' !== $ip && ! Client_Ip::is_cloudflare( $ip ) ) {
				$ips[] = array( $ip, 'self-check' );
			}
		}
		self::remember_server_ips( $ips );
		if ( ! headers_sent() ) {
			http_response_code( 204 );
		}
		exit;
	}

	/**
	 * Lock-out guard used whenever rules are saved (PLAN §4.5):
	 * - the current admin's country goes into protected_countries (permanent,
	 *   visible) when country rules exist (audit lock-out #3);
	 * - if the rules would still block the current admin, their IP is added
	 *   to the allow list with a note.
	 *
	 * @param array<string,mixed> $settings Settings about to be stored.
	 * @return array<string,mixed> Possibly amended settings.
	 */
	public static function guard_current_admin( array $settings ) {
		$res = Client_Ip::resolve( null, $settings );
		$ip  = $res['ip'];
		if ( '' === $ip || Ip_Utils::is_non_public( $ip ) ) {
			return $settings;
		}
		$messages = array();

		if ( ! empty( $settings['countries'] ) && Lookup::available() ) {
			$country   = Lookup::ip( $ip )['country'];
			$opted_out = in_array( $country, (array) ( $settings['protected_opt_out'] ?? array() ), true );
			if ( '' !== $country && $opted_out && ! in_array( $country, $settings['protected_countries'], true ) ) {
				/* translators: %s: country */
				$messages[] = sprintf( __( 'You removed your country (%s) from the protected countries, so it is not added back. Your current IP address is still checked below and allowed if the rules would block it.', 'country-asn-block' ), Countries::name( $country ) );
			} elseif ( '' !== $country && ! in_array( $country, $settings['protected_countries'], true ) ) {
				$settings['protected_countries'][] = $country;
				sort( $settings['protected_countries'] );
				/* translators: %s: country */
				$messages[] = sprintf( __( 'Your country (%s) was added to the protected countries, so country rules never block it. You can remove it on the Lock-out safety tab.', 'country-asn-block' ), Countries::name( $country ) );
			}
		}

		$decision = Blocker::decide( $ip, $settings );
		if ( 'block' === $decision['action'] ) {
			$settings['whitelist'][] = array(
				'cidr' => (string) Ip_Utils::normalize_cidr( $ip ),
				'note' => 'Added automatically: these rules would have blocked you',
			);
			/* translators: 1: IP, 2: reason */
			$messages[] = sprintf( __( 'The new rules would have blocked your own IP %1$s (%2$s), so it was added to the allow list.', 'country-asn-block' ), $ip, Blocker::explain( $decision ) );
		}

		if ( $messages ) {
			set_transient( 'casnb_lockout_notice_' . get_current_user_id(), $messages, 300 );
		}
		return $settings;
	}
}
