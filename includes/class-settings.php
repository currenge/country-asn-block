<?php
/**
 * Settings storage, defaults and sanitisation.
 *
 * All user-editable settings live in ONE autoloaded option (CASNB_OPTION) so the
 * early blocker can read everything it needs with a single, already cached
 * get_option() call. Machine state (database metadata, last sync result, ...)
 * lives in a second option (CASNB_STATE_OPTION) so that saving settings never
 * races with a background sync.
 *
 * Secrets (IPinfo token, MaxMind key) can also be supplied as constants in
 * wp-config.php, which keeps them out of database backups:
 *
 *     define( 'CASNB_IPINFO_TOKEN', '...' );
 *     define( 'CASNB_MAXMIND_ACCOUNT_ID', '123456' );
 *     define( 'CASNB_MAXMIND_LICENSE_KEY', '...' );
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static helper around the settings and state options.
 */
final class Settings {

	/**
	 * Per-request cache of the merged settings array.
	 *
	 * @var array<string,mixed>|null
	 */
	private static $cache = null;

	/**
	 * Default value of every setting. This is also the schema: keys that are
	 * not listed here are dropped on save.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			// Master switch for site-level (WordPress) blocking.
			'enabled'               => false,
			// 'all'   = every request that reaches WordPress.
			// 'login' = only wp-login.php, xmlrpc.php, wp-admin (not admin-ajax / admin-post) and REST authentication routes.
			'scope'                 => 'all',
			// 'block' = block the listed countries; 'allow' = allow ONLY the listed countries.
			'country_mode'          => 'block',
			// ISO 3166-1 alpha-2 codes, upper case.
			'countries'             => array(),
			// Autonomous system numbers to block (integers).
			'blocked_asns'          => array(),
			// Extra IP ranges to block (CIDR), e.g. published AI-crawler ranges or
			// an attacker's network. Never wider than /8 (IPv4) or /16 (IPv6).
			'blocked_cidrs'         => array(),
			// ASNs that are never blocked, even if their country is (e.g. a search engine or your CDN).
			'allowed_asns'          => array(),
			// What to do when an IP is not found in the database: 'allow' or 'block'.
			'unknown_action'        => 'allow',
			// Manual allow list: rows with a cidr (for example 1.2.3.4/32) and a note.
			'whitelist'             => array(),
			// Automatically allow the server's own addresses (SERVER_ADDR, host name and site domain A/AAAA records).
			'auto_whitelist_server' => true,
			// Automatically allow loopback, private (RFC 1918 / ULA), link-local and CGNAT ranges.
			'whitelist_private'     => true,
			// Countries that are never blocked AS A COUNTRY (ASN rules still apply). Anti-lockout.
			'protected_countries'   => array(),
			// Days an administrator's IP stays allowed after a login (1-30). Audit #5: kept short.
			'admin_ip_days'         => 7,
			// Rule changes must be confirmed from the browser within 10 minutes or they are undone.
			'trial_mode'            => true,
			// Never block a visitor who is logged in with the manage_options capability.
			'bypass_admins'         => true,
			// HTTP status code sent to blocked visitors.
			'response_code'         => 403,
			// Block page texts (plain text). Written in the site's language by the admin.
			'block_title'           => '',
			'block_message'         => '',
			// E-mail address or URL shown on the block page so blocked people can reach you.
			'block_contact'         => '',
			// Data credit required by the DB-IP / IPinfo / MaxMind licenses:
			// '' = not chosen yet (blocking cannot be turned on), 'footer' = a small line
			// at the bottom of every page, 'elsewhere' = the admin confirmed a credit
			// elsewhere on the site. 'block_page' was removed in 2.0.2 (the block page
			// shows only that access is blocked); a stored 'block_page' asks again.
			'attribution_mode'      => '',
			// Count blocked requests per day, country and ASN (no IP addresses stored).
			'stats'                 => true,
			// Write one line per blocked request to the PHP / web server error log.
			'log_blocks'            => true,
			// Reverse proxies whose forwarding headers are trusted (CIDR list).
			'trusted_proxies'       => array( '127.0.0.1/32', '::1/128' ),
			// Which header carries the real client IP: remote_addr|x_real_ip|x_forwarded_for|cf_connecting_ip|true_client_ip.
			// No "automatic" mode: the admin picks the header their proxy sets (audit #1).
			'ip_header'             => 'remote_addr',
			// Database provider: dbip|iptoasn|ipinfo|maxmind (see Sources).
			'source'                => 'dbip',
			// Extra databases kept next to the main one (up to 3, in priority order).
			'extra_sources'         => array(),
			// primary = main database only; fallback = fill unknown fields from the
			// extra databases; strict = block when ANY installed database matches a rule.
			'db_mode'               => 'fallback',
			'ipinfo_token'          => '',
			'maxmind_account_id'    => '',
			'maxmind_license_key'   => '',
			// Automatic database synchronisation through WP-Cron.
			'auto_sync'             => true,
			// daily|weekly|monthly.
			'sync_frequency'        => 'daily',
			// Re-generate server-level rule files after each database update / settings save.
			'server_rules_auto'     => false,
			// Server level: leave TCP port 80 open for everybody (Let's Encrypt and
			// other certificate checks use plain HTTP from many countries).
			'server_keep_port80'    => true,
			// Site level: never block /.well-known/acme-challenge/ (certificate checks).
			'acme_bypass'           => true,
			// Keep Cloudflare's edge list fresh even when the plugin does not read
			// the Cloudflare header itself (nginx real_ip set-ups).
			'cf_refresh'            => false,
			// Opt-in: read messages from the developer once a week (guideline 7).
			'dev_news'              => false,
			// Countries the admin deliberately removed from the protected list;
			// the lock-out guard does not add them back by itself.
			'protected_opt_out'     => array(),
		);
	}

	/**
	 * Return all settings merged over the defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( CASNB_OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * Read one setting.
	 *
	 * @param string $key Setting key (see defaults()).
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Read a secret, preferring a wp-config.php constant over the stored value.
	 *
	 * @param string $key One of ipinfo_token|maxmind_account_id|maxmind_license_key.
	 * @return string
	 */
	public static function secret( $key ) {
		$constant = 'CASNB_' . strtoupper( $key );
		if ( defined( $constant ) && is_string( constant( $constant ) ) && '' !== constant( $constant ) ) {
			return (string) constant( $constant );
		}
		return (string) self::get( $key );
	}

	/**
	 * Whether a secret is supplied by a constant (so the admin UI can lock the field).
	 *
	 * @param string $key Secret key.
	 * @return bool
	 */
	public static function secret_from_constant( $key ) {
		$constant = 'CASNB_' . strtoupper( $key );
		return defined( $constant ) && '' !== (string) constant( $constant );
	}

	/**
	 * Merge, sanitise and persist settings.
	 *
	 * @param array<string,mixed> $changes Partial settings array (unsanitised).
	 * @return array<string,mixed> The stored settings.
	 */
	public static function update( array $changes ) {
		$merged = array_merge( self::all(), $changes );
		$clean  = self::sanitize( $merged );
		update_option( CASNB_OPTION, $clean, true );
		self::$cache = null;

		/**
		 * Fires after the plugin settings were saved.
		 *
		 * @param array $clean The sanitised settings.
		 */
		do_action( 'casnb_settings_updated', $clean );
		return $clean;
	}

	/**
	 * Drop the in-memory cache (used by tests and after external updates).
	 *
	 * @return void
	 */
	public static function flush_cache() {
		self::$cache = null;
	}

	/**
	 * Sanitise a full settings array. Unknown keys are dropped, every value is
	 * coerced to the type and range the rest of the plugin expects.
	 *
	 * @param array<string,mixed> $in Raw settings.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $in ) {
		$d   = self::defaults();
		$out = array();

		foreach ( array( 'enabled', 'auto_whitelist_server', 'whitelist_private', 'bypass_admins', 'trial_mode', 'stats', 'auto_sync', 'server_rules_auto', 'server_keep_port80', 'acme_bypass', 'cf_refresh', 'dev_news', 'log_blocks' ) as $bool ) {
			// Missing keys keep their default (safe for partial input); present keys are coerced.
			$out[ $bool ] = array_key_exists( $bool, $in ) ? ! empty( $in[ $bool ] ) : (bool) $d[ $bool ];
		}

		$out['scope']            = self::one_of( $in['scope'] ?? '', array( 'all', 'login' ), $d['scope'] );
		$out['country_mode']     = self::one_of( $in['country_mode'] ?? '', array( 'block', 'allow' ), $d['country_mode'] );
		$out['unknown_action']   = self::one_of( $in['unknown_action'] ?? '', array( 'allow', 'block' ), $d['unknown_action'] );
		$out['ip_header']        = self::one_of( $in['ip_header'] ?? '', array_keys( Client_Ip::header_map() ), $d['ip_header'] );
		$out['attribution_mode'] = self::one_of( $in['attribution_mode'] ?? '', array( '', 'footer', 'elsewhere' ), '' );
		$out['admin_ip_days']    = max( 1, min( 30, (int) ( $in['admin_ip_days'] ?? $d['admin_ip_days'] ) ) );
		$out['source']           = self::one_of( $in['source'] ?? '', array_keys( Sources::all() ), $d['source'] );
		$out['db_mode']          = self::one_of( $in['db_mode'] ?? '', array( 'primary', 'fallback', 'strict' ), $d['db_mode'] );
		$extra                   = array();
		foreach ( (array) ( $in['extra_sources'] ?? array() ) as $key ) {
			$key = sanitize_key( (string) $key );
			if ( isset( Sources::all()[ $key ] ) && 'custom' !== $key && $key !== $out['source'] && ! in_array( $key, $extra, true ) && count( $extra ) < 3 ) {
				$extra[] = $key;
			}
		}
		$out['extra_sources']  = $extra;
		$out['sync_frequency'] = self::one_of( $in['sync_frequency'] ?? '', array( 'daily', 'weekly', 'monthly' ), $d['sync_frequency'] );
		if ( 'maxmind' === $out['source'] ) {
			// GeoLite EULA §6.3: outdated copies must go within 30 days of a new
			// release, so MaxMind is always kept current (audit, licensing).
			$out['auto_sync'] = true;
			if ( 'monthly' === $out['sync_frequency'] ) {
				$out['sync_frequency'] = 'weekly';
			}
		}
		$out['response_code'] = (int) self::one_of( (string) ( $in['response_code'] ?? '' ), array( '403', '404', '410', '451', '503' ), (string) $d['response_code'] );

		$out['countries']           = self::sanitize_countries( $in['countries'] ?? array() );
		$out['protected_countries'] = self::sanitize_countries( $in['protected_countries'] ?? array() );
		$out['protected_opt_out']   = array_values( array_diff( self::sanitize_countries( $in['protected_opt_out'] ?? array() ), $out['protected_countries'] ) );
		$out['blocked_asns']        = self::sanitize_asns( $in['blocked_asns'] ?? array() );
		$out['allowed_asns']        = self::sanitize_asns( $in['allowed_asns'] ?? array() );

		$out['whitelist']       = self::sanitize_whitelist( $in['whitelist'] ?? array() );
		$out['trusted_proxies'] = self::sanitize_cidr_list( $in['trusted_proxies'] ?? array() );
		$out['blocked_cidrs']   = self::sanitize_block_cidrs( $in['blocked_cidrs'] ?? array() );

		$out['block_title']   = mb_substr( sanitize_text_field( (string) ( $in['block_title'] ?? '' ) ), 0, 200 );
		$out['block_message'] = mb_substr( sanitize_textarea_field( (string) ( $in['block_message'] ?? '' ) ), 0, 2000 );
		$contact              = trim( (string) ( $in['block_contact'] ?? '' ) );
		if ( '' !== $contact && is_email( $contact ) ) {
			$out['block_contact'] = sanitize_email( $contact );
		} elseif ( '' !== $contact && preg_match( '#^https?://#i', $contact ) ) {
			$out['block_contact'] = esc_url_raw( $contact );
		} else {
			$out['block_contact'] = '';
		}

		$out['ipinfo_token']        = self::sanitize_token( $in['ipinfo_token'] ?? '' );
		$out['maxmind_account_id']  = preg_replace( '/\D/', '', (string) ( $in['maxmind_account_id'] ?? '' ) );
		$out['maxmind_license_key'] = self::sanitize_token( $in['maxmind_license_key'] ?? '' );

		return $out;
	}

	/**
	 * Return $value if it is in $allowed, otherwise $fallback.
	 *
	 * @param mixed    $value    Candidate.
	 * @param string[] $allowed  Allowed values.
	 * @param mixed    $fallback Default.
	 * @return mixed
	 */
	private static function one_of( $value, array $allowed, $fallback ) {
		return in_array( (string) $value, $allowed, true ) ? (string) $value : $fallback;
	}

	/**
	 * Keep only valid ISO 3166-1 alpha-2 codes, upper-cased, unique, sorted.
	 *
	 * @param mixed $value Array or comma/space separated string.
	 * @return string[]
	 */
	public static function sanitize_countries( $value ) {
		$items = is_array( $value ) ? $value : preg_split( '/[\s,;]+/', (string) $value );
		$known = Countries::all();
		$out   = array();
		foreach ( (array) $items as $item ) {
			$code = strtoupper( trim( (string) $item ) );
			if ( isset( $known[ $code ] ) ) {
				$out[ $code ] = $code;
			}
		}
		ksort( $out );
		return array_values( $out );
	}

	/**
	 * Entries refused by the last sanitize run, by kind ('asn', 'whitelist',
	 * 'blocked_cidrs'), so the screen can list them (audit P-08.2, P-08.6).
	 *
	 * @var array<string,string[]>
	 */
	private static $rejected = array();

	/**
	 * Return and forget the refused entries.
	 *
	 * @return array<string,string[]>
	 */
	public static function take_rejected() {
		$out            = self::$rejected;
		self::$rejected = array();
		return $out;
	}

	/**
	 * Remember a refused entry.
	 *
	 * @param string $kind  Kind.
	 * @param string $value What was refused (shown to the admin, escaped there).
	 * @return void
	 */
	private static function reject( $kind, $value ) {
		$value = mb_substr( trim( (string) $value ), 0, 80 );
		if ( '' !== $value && ! in_array( $value, self::$rejected[ $kind ] ?? array(), true ) ) {
			self::$rejected[ $kind ][] = $value;
		}
	}

	/**
	 * Strict network-number parser (audit P-08.5): only "AS13335",
	 * "ASN 13335" or "13335" (any letter case), from 1 to 4294967295.
	 * Entries are separated by commas, semicolons, pipes, spaces or new
	 * lines. Anything else ("-4", "AS0x10", "0", "4294967296") is refused,
	 * never turned into another network.
	 *
	 * @param mixed $value String, number or list of those.
	 * @return array{asns:int[],bad:string[]}
	 */
	public static function parse_asns( $value ) {
		$parts = is_array( $value ) ? $value : array( $value );
		$good  = array();
		$bad   = array();
		foreach ( $parts as $part ) {
			if ( is_int( $part ) ) {
				$part = (string) $part;
			}
			if ( ! is_string( $part ) && ! is_float( $part ) ) {
				continue;
			}
			// "AS 13335" / "ASN 13335" are one entry.
			$text = preg_replace( '/(^|[\s,;|])(ASN?)\s+(?=[0-9])/i', '$1$2', (string) $part );
			foreach ( preg_split( '/[\s,;|]+/', (string) $text, -1, PREG_SPLIT_NO_EMPTY ) as $token ) {
				if ( preg_match( '/^(?:ASN?)?([0-9]{1,10})$/i', $token, $m ) && (float) $m[1] >= 1 && (float) $m[1] <= 4294967295 ) {
					$good[ (int) $m[1] ] = (int) $m[1];
				} else {
					$bad[] = $token;
				}
			}
		}
		ksort( $good );
		return array(
			'asns' => array_values( $good ),
			'bad'  => array_values( array_unique( $bad ) ),
		);
	}

	/**
	 * Normalise a list of network numbers (strict, see parse_asns()).
	 *
	 * @param mixed $value Raw value.
	 * @return int[]
	 */
	public static function sanitize_asns( $value ) {
		$res = self::parse_asns( $value );
		foreach ( $res['bad'] as $bad ) {
			self::reject( 'asn', $bad );
		}
		return $res['asns'];
	}

	/**
	 * Normalise a list of IPs / CIDRs; invalid entries are dropped.
	 *
	 * @param mixed $value Array or newline separated string.
	 * @return string[]
	 */
	public static function sanitize_cidr_list( $value ) {
		$items = is_array( $value ) ? $value : preg_split( '/[\r\n,]+/', (string) $value );
		$out   = array();
		foreach ( (array) $items as $item ) {
			$item = trim( preg_replace( '/#.*$/', '', (string) $item ) );
			$cidr = Ip_Utils::normalize_cidr( $item );
			if ( null !== $cidr ) {
				$out[ $cidr ] = $cidr;
			}
		}
		return array_values( $out );
	}

	/**
	 * Blocked ranges: valid public CIDRs only, at most /8 wide for IPv4 and
	 * /16 for IPv6 (so a typo like 0.0.0.0/0 cannot block the internet), at
	 * most 5,000 lines.
	 *
	 * @param mixed $value Array or text (one per line, # notes allowed).
	 * @return string[]
	 */
	public static function sanitize_block_cidrs( $value ) {
		$out = array();
		foreach ( self::sanitize_cidr_list( $value ) as $cidr ) {
			list( $net, $bits ) = array_pad( explode( '/', $cidr ), 2, '' );
			$v6                 = false !== strpos( $net, ':' );
			$bits               = '' === $bits ? ( $v6 ? 128 : 32 ) : (int) $bits;
			if ( ( $v6 && $bits < 16 ) || ( ! $v6 && $bits < 8 ) || Ip_Utils::is_non_public( $net ) ) {
				self::reject( 'blocked_cidrs', $cidr );
				continue;
			}
			$out[] = $cidr;
			if ( count( $out ) >= 5000 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Normalise the manual allow list. Accepts either the stored structure or
	 * a textarea string where every line is "IP-or-CIDR  # optional note".
	 *
	 * @param mixed $value Raw value.
	 * @return array<int,array{cidr:string,note:string}>
	 */
	public static function sanitize_whitelist( $value ) {
		$rows = array();
		if ( is_string( $value ) ) {
			foreach ( preg_split( '/\r\n|\r|\n/', $value ) as $line ) {
				$parts  = explode( '#', $line, 2 );
				$rows[] = array(
					'cidr' => trim( $parts[0] ),
					'note' => isset( $parts[1] ) ? trim( $parts[1] ) : '',
				);
			}
		} elseif ( is_array( $value ) ) {
			foreach ( $value as $row ) {
				if ( is_array( $row ) ) {
					$rows[] = array(
						'cidr' => (string) ( $row['cidr'] ?? '' ),
						'note' => (string) ( $row['note'] ?? '' ),
					);
				} elseif ( is_string( $row ) ) {
					$rows[] = array(
						'cidr' => $row,
						'note' => '',
					);
				}
			}
		}

		$out   = array();
		$cover = array(
			'v4' => 0.0,
			'v6' => 0.0,
		);
		foreach ( $rows as $row ) {
			$cidr = Ip_Utils::normalize_cidr( $row['cidr'] );
			if ( null === $cidr ) {
				if ( '' !== trim( (string) $row['cidr'] ) ) {
					self::reject( 'whitelist', $row['cidr'] );
				}
				continue;
			}
			if ( isset( $out[ $cidr ] ) ) {
				continue;
			}
			// Same "too wide" rule as the block list (audit P-08.2): an allow
			// range can never be wider than /8 (IPv4) or /16 (IPv6), and all
			// ranges together may cover at most half of the addresses (P-08.3).
			// Otherwise one line like 0.0.0.0/0 switches all blocking off.
			list( $net, $bits ) = array_pad( explode( '/', $cidr ), 2, '' );
			$fam                = false !== strpos( $net, ':' ) ? 'v6' : 'v4';
			$bits               = '' === $bits ? ( 'v6' === $fam ? 128 : 32 ) : (int) $bits;
			$share              = pow( 2, -$bits );
			if ( ( 'v6' === $fam && $bits < 16 ) || ( 'v4' === $fam && $bits < 8 ) || $cover[ $fam ] + $share > 0.5 ) {
				self::reject( 'whitelist', $cidr );
				continue;
			}
			$cover[ $fam ] += $share;
			$out[ $cidr ]   = array(
				'cidr' => $cidr,
				'note' => mb_substr( sanitize_text_field( $row['note'] ), 0, 200 ),
			);
		}
		return array_values( $out );
	}

	/**
	 * Share of the IPv4 and IPv6 address space covered by the stored allow
	 * list (overlaps counted twice). Used by the Overview to say "Nothing is
	 * blocked" for allow lists saved before 1.2.1 (audit P-08.4).
	 *
	 * @param array<int,array{cidr:string}> $rows Allow list.
	 * @return array{v4:float,v6:float}
	 */
	public static function allow_coverage( array $rows ) {
		$cover = array(
			'v4' => 0.0,
			'v6' => 0.0,
		);
		foreach ( $rows as $row ) {
			$cidr = Ip_Utils::normalize_cidr( (string) ( $row['cidr'] ?? '' ) );
			if ( null === $cidr ) {
				continue;
			}
			list( $net, $bits ) = array_pad( explode( '/', $cidr ), 2, '' );
			$fam                = false !== strpos( $net, ':' ) ? 'v6' : 'v4';
			$bits               = '' === $bits ? ( 'v6' === $fam ? 128 : 32 ) : (int) $bits;
			$cover[ $fam ]     += pow( 2, -$bits );
		}
		return $cover;
	}

	/**
	 * API tokens / license keys: printable ASCII without spaces, max 200 chars.
	 *
	 * @param mixed $value Raw token.
	 * @return string
	 */
	private static function sanitize_token( $value ) {
		$value = preg_replace( '/[^\x21-\x7E]/', '', (string) $value );
		return substr( $value, 0, 200 );
	}

	// ---------------------------------------------------------------------
	// State (not user editable)
	// ---------------------------------------------------------------------

	/**
	 * Read the machine state option.
	 *
	 * @return array<string,mixed>
	 */
	public static function state() {
		$state = get_option( CASNB_STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Merge keys into the machine state option.
	 *
	 * @param array<string,mixed> $changes Keys to set.
	 * @return bool False when nothing was saved because the database could not
	 *              be read (2.0.1); true otherwise.
	 */
	public static function update_state( array $changes ) {
		// 2.0.0 (QA 1.2.5, N-01 / Y-01): one state write at a time, each based
		// on the state as it is stored in the database at that moment.
		// Several administrator requests run at once right after an update.
		// 1.2.5 read the state fresh, but between that read and the write
		// another request could save its change (for example the switch to
		// the new data folder); the older copy written back undid it, and the
		// next request copied the folder a second time. The lock closes that
		// gap; reading past every cache also covers persistent object caches.
		$lock = self::$state_depth > 0 ? null : Installer::file_lock( 'state', 3000 );
		++self::$state_depth;
		try {
			$stored = self::stored_state();
			if ( null === $stored ) {
				// 2.0.1 (QA 2.0.0, B-01): the database read failed. Writing now
				// would replace the whole state with this one change (the data
				// folder, the emergency door, the trial undo and the old server
				// path would be lost), so nothing is written and false comes
				// back. Repeating values (the version, times, counters) are
				// written again on a later request. One-time records are NOT:
				// their callers check the answer and refuse the action with a
				// message (2.0.2, QA 2.0.1, B-02: the trial record, the door
				// passes and their key, removing a pass, "I updated the server").
				self::log_state_not_saved();
				return false;
			}
			$state = array_merge( $stored, $changes );
			// The copy of this request must not compare against an old value.
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( CASNB_STATE_OPTION, 'options' );
			if ( $state !== $stored ) {
				update_option( CASNB_STATE_OPTION, $state, true );
			}
			return true;
		} finally {
			--self::$state_depth;
			Installer::file_unlock( $lock );
		}
	}

	/**
	 * Nesting depth of update_state() in this request (the state lock is
	 * taken once).
	 *
	 * @var int
	 */
	private static $state_depth = 0;

	/**
	 * The machine state exactly as stored in the database now, past the
	 * option cache of this request and past a persistent object cache (QA
	 * 1.2.5, Y-01.2). Used only where a decision must not rest on an old
	 * copy: before every state write and inside the folder copy lock.
	 *
	 * Two different answers that must never be mixed up (QA 2.0.0, B-01):
	 * - an empty array: the read worked and there is no state yet (a new
	 *   site), so a write starts the state;
	 * - null: the read FAILED (a database error, a lost connection), so the
	 *   state is unknown and nothing may be written on top of it.
	 * When the read returns nothing without an error message, a count of the
	 * row tells the two apart, so a driver that leaves no message is safe too.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function stored_state() {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! isset( $wpdb->options ) ) {
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( CASNB_STATE_OPTION, 'options' );
			return self::state();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the point is to bypass every cache: one row by its unique name, prepared.
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", CASNB_STATE_OPTION ) );
		if ( '' !== (string) $wpdb->last_error ) {
			return null;
		}
		if ( null === $raw ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- same row, counted: tells "no state yet" from "read failed".
			$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", CASNB_STATE_OPTION ) );
			if ( '' !== (string) $wpdb->last_error || null === $count ) {
				return null;
			}
			return '0' === (string) $count ? array() : null;
		}
		// A stored value that is not an array is damaged, not unknown: a write
		// may replace it (as before), so the plugin can repair its state.
		$state = maybe_unserialize( $raw );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * The message an administrator sees when an action is refused because its
	 * record could not be saved (2.0.2, QA 2.0.1, B-02).
	 *
	 * @return string
	 */
	public static function not_saved_message() {
		return __( 'The change was not saved: the database could not be read. Nothing was changed. Please try again.', 'country-asn-block' );
	}

	/**
	 * One line in the PHP error log (once per request) when the state was not
	 * saved because the database could not be read (QA 2.0.0, B-01).
	 *
	 * @return void
	 */
	private static function log_state_not_saved() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- deliberate: lets the site owner or support see a database problem; no personal data.
		error_log( 'Country & ASN Block: the state was not saved, the database read failed. It is saved again on the next administrator request.' );
	}
}
