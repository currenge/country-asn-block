<?php
/**
 * Site-level enforcement (PLAN §3).
 *
 * The decide() method is a pure function of (IP, settings) plus the installed
 * databases, which makes it reusable by the admin "Test an IP" tool, the
 * lock-out guard and the unit tests. run_early() applies it to the current
 * request while WordPress is still loading plugins.
 *
 * Decisions carry a machine-readable rule code and arguments. They are turned
 * into translated text only in the admin (explain()), because translations
 * must not be loaded this early in the request.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Request decision and response.
 */
final class Blocker {

	/**
	 * Decision kept for the deferred administrator check.
	 *
	 * @var array<string,mixed>|null
	 */
	private static $pending = null;

	/**
	 * Was this request already checked (early or on login_init)?
	 *
	 * @var bool
	 */
	private static $checked = false;

	/**
	 * One letter per rule, used in the reference ID shown on the block page.
	 *
	 * @var array<string,string>
	 */
	const RULE_LETTERS = array(
		'blocked-asn'         => 'A',
		'blocked-range'       => 'R',
		'blocked-country'     => 'C',
		'not-allowed-country' => 'O',
		'unknown'             => 'U',
		'invalid-client-ip'   => 'H',
	);

	/**
	 * Entry point called from the main plugin file.
	 *
	 * @return void
	 */
	public static function run_early() {
		if ( self::is_exempt_request() ) {
			return;
		}
		// The emergency sign-in door (secret link) is never blocked; a wrong
		// token is an ordinary request.
		if ( Door::take_over() ) {
			return;
		}
		// The one-click emergency link (needs a code since 1.2.1) and the
		// server's own address probe run before any rule.
		Installer::early_migrate();
		if ( Rescue::maybe_handle() ) {
			return;
		}
		Protection::maybe_handle_self_probe();
		// Unconfirmed rule changes expire on their own (trial mode).
		Trial::maybe_revert();

		$settings = Settings::all();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}
		// "Pause blocking" (plugin stays active, nothing is blocked until the
		// pause ends), for example while the site downloads updates.
		if ( self::paused() ) {
			return;
		}
		// Certificate checks (Let's Encrypt, ZeroSSL, Sectigo, DigiCert) come
		// from many countries and clouds and only read these two folders.
		if ( ! empty( $settings['acme_bypass'] ) && self::is_certificate_check() ) {
			// A real challenge file is a static file: the web server sends it
			// without starting PHP. A request for that folder that reaches
			// WordPress is answered "not found" right here and never reaches
			// WordPress (no REST API, no query arguments) (security review 2026-12-09, #1).
			if ( ! headers_sent() ) {
				status_header( 404 );
				nocache_headers();
				header( 'Content-Type: text/plain; charset=utf-8' );
			}
			echo 'Not found';
			exit;
		}
		if ( 'login' === $settings['scope'] && ! self::is_login_request() ) {
			return;
		}
		self::$checked = true;
		$decision      = self::current_decision( $settings );
		if ( null === $decision ) {
			return;
		}
		if ( 'block' !== $decision['action'] ) {
			return;
		}
		// A browser pass from the emergency sign-in (given when no visitor
		// address could be detected, audit F-01) gets past every rule.
		if ( Door::cookie_pass_valid() ) {
			return;
		}

		// Logged-in administrators may be allowed (PLAN §3.2 #9). The cookie is
		// verified (signature, expiry, session token) as soon as the pluggable
		// functions exist, on plugins_loaded, so a fake cookie gains nothing
		// beyond the load of the other plugins (audit #6).
		if ( ! empty( $settings['bypass_admins'] ) && self::has_login_cookie() ) {
			self::$pending = $decision;
			add_action( 'plugins_loaded', array( __CLASS__, 'deferred_admin_check' ), PHP_INT_MIN );
			return;
		}
		self::respond( $decision, $settings );
	}

	/**
	 * Decision for the current request (client address resolved the same way
	 * everywhere). Null when nothing could be blocked (no rules).
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @return array<string,mixed>|null
	 */
	private static function current_decision( array $settings ) {
		$resolved = Client_Ip::resolve( null, $settings );
		if ( 'rejected' === $resolved['status'] ) {
			if ( ! self::has_rules( $settings ) ) {
				return null;
			}
			// A trusted proxy sent a private / reserved / malformed address: never
			// treat it as "local network, allowed" (audit #1).
			return self::result( 'block', 'invalid-client-ip', array(), self::empty_info( $resolved['remote'] ) );
		}
		return self::decide( $resolved['ip'], $settings );
	}

	/**
	 * "Login only" scope, second check when WordPress's login screen starts
	 * (login_init). Login-hiding plugins (for example WPS Hide Login) serve
	 * wp-login.php from another address and only tell WordPress later, so the
	 * early check cannot recognise it (audit F-03). Same decision, same block
	 * page, same exemptions as the early check.
	 *
	 * @return void
	 */
	public static function late_login_check() {
		if ( self::$checked || self::is_exempt_request() ) {
			return;
		}
		$settings = Settings::all();
		if ( empty( $settings['enabled'] ) || 'login' !== $settings['scope'] || self::paused() ) {
			return;
		}
		self::$checked = true;
		$decision      = self::current_decision( $settings );
		if ( null === $decision || 'block' !== $decision['action'] || Door::cookie_pass_valid() ) {
			return;
		}
		// Logged-in administrators (the cookie is verified here: pluggable
		// functions exist on login_init).
		if ( ! empty( $settings['bypass_admins'] ) && function_exists( 'wp_validate_auth_cookie' ) ) {
			$user_id = (int) wp_validate_auth_cookie( '', 'logged_in' );
			if ( $user_id > 0 && user_can( $user_id, 'manage_options' ) ) {
				return;
			}
		}
		self::respond( $decision, $settings );
	}

	/**
	 * "Login only" scope, third check on every password check (authenticate,
	 * priority 1): a blocked address is refused before WordPress checks the
	 * password, also for login forms of other plugins (audit P-03.3).
	 *
	 * @param mixed $user User, error or null (passed through when allowed).
	 * @return mixed
	 */
	public static function auth_check( $user ) {
		self::late_login_check();
		return $user;
	}

	/**
	 * Is blocking paused right now?
	 *
	 * @return bool
	 */
	public static function paused() {
		$until = (int) ( Settings::state()['paused_until'] ?? 0 );
		return $until > time();
	}

	/**
	 * Is this request a certificate validation (HTTP-01 / file DCV)?
	 *
	 * @param string|null $uri Request URI (tests pass their own).
	 * @return bool
	 */
	public static function is_certificate_check( $uri = null ) {
		$live = null === $uri;
		if ( $live ) {
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		}
		$path = (string) wp_parse_url( (string) $uri, PHP_URL_PATH );
		// Exact folders only; "/.well-known/acme-challenge/../wp-login.php" is
		// not a certificate check (dot segments are refused). Certificate
		// checks are plain GET/HEAD requests without a query string, body or
		// credentials; anything else is a normal request.
		if ( false !== strpos( $path, '..' ) || false !== strpos( $path, '%' ) || false !== strpos( (string) $uri, '?' ) ) {
			return false;
		}
		if ( $live ) {
			$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
			// phpcs:ignore WordPress.Security.NonceVerification -- only checks whether arguments exist.
			if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || ! empty( $_GET ) || ! empty( $_POST ) || ! empty( $_SERVER['QUERY_STRING'] ) || ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) || ! empty( $_SERVER['PHP_AUTH_USER'] ) ) {
				return false;
			}
		}
		return 1 === preg_match( '#^/\.well-known/(acme-challenge|pki-validation)/[A-Za-z0-9._-]+$#', $path );
	}

	/**
	 * Runs on plugins_loaded when a blocked visitor carries a login cookie.
	 *
	 * @return void
	 */
	public static function deferred_admin_check() {
		if ( null === self::$pending ) {
			return;
		}
		$user_id = function_exists( 'wp_validate_auth_cookie' ) ? (int) wp_validate_auth_cookie( '', 'logged_in' ) : 0;
		if ( $user_id > 0 && user_can( $user_id, 'manage_options' ) ) {
			self::$pending = null;
			return;
		}
		self::respond( self::$pending, Settings::all() );
	}

	/**
	 * Are there any rules that can block?
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @return bool
	 */
	public static function has_rules( array $settings ) {
		return ! empty( $settings['countries'] ) || ! empty( $settings['blocked_asns'] ) || ! empty( $settings['blocked_cidrs'] ) || 'block' === $settings['unknown_action'];
	}

	/**
	 * Empty lookup record.
	 *
	 * @param string $ip IP.
	 * @return array<string,mixed>
	 */
	private static function empty_info( $ip ) {
		return array(
			'ip'      => (string) $ip,
			'asn'     => null,
			'as_name' => '',
			'country' => '',
			'found'   => false,
			'network' => '',
		);
	}

	/**
	 * Build a decision array.
	 *
	 * @param string              $action allow|block.
	 * @param string              $rule   Rule code.
	 * @param array<string,mixed> $args   Rule arguments (asn, country, cidr, why...).
	 * @param array<string,mixed> $info   Lookup record.
	 * @return array{action:string,rule:string,args:array<string,mixed>,info:array<string,mixed>,reason:string}
	 */
	private static function result( $action, $rule, array $args, array $info ) {
		$decision           = array(
			'action' => $action,
			'rule'   => $rule,
			'args'   => $args,
			'info'   => $info,
		);
		$decision['reason'] = self::reason_en( $decision );
		return $decision;
	}

	/**
	 * Decide what to do with an IP. Order is documented in PLAN §3.2.
	 *
	 * @param string              $ip       Visitor IP.
	 * @param array<string,mixed> $settings Settings.
	 * @return array{action:string,rule:string,args:array<string,mixed>,info:array<string,mixed>,reason:string}
	 */
	public static function decide( $ip, array $settings ) {
		$info = self::empty_info( $ip );

		// #2 Always-allowed addresses.
		$allowed = Protection::allowed_cidrs( $settings );
		$match   = Ip_Utils::match_any( $ip, array_keys( $allowed ) );
		if ( null !== $match ) {
			return self::result(
				'allow',
				'allowlist',
				array(
					'cidr' => $match,
					'why'  => $allowed[ $match ],
				),
				$info
			);
		}

		if ( ! self::has_rules( $settings ) ) {
			return self::result( 'allow', 'none', array(), $info );
		}
		if ( ! Lookup::available() ) {
			// Fail open (PLAN §8.8).
			return self::result( 'allow', 'no-database', array(), $info );
		}

		$info     = Lookup::ip( $ip );
		$decision = self::decide_info( $ip, $info, $settings );
		// Strict database mode: block when ANY installed database matches a
		// block rule, even if the main database (with fallback) allows.
		if ( 'block' !== $decision['action'] && 'strict' === ( $settings['db_mode'] ?? '' ) ) {
			foreach ( Lookup::ip_all( $ip ) as $set => $one ) {
				$other = self::decide_info( $ip, $one, $settings );
				if ( 'block' === $other['action'] ) {
					$other['args']['db'] = '' === $set ? 'main' : $set;
					return $other;
				}
			}
		}
		return $decision;
	}

	/**
	 * Apply the rules (allowed ASNs, ranges, blocked ASNs, countries, unknown)
	 * to one lookup result.
	 *
	 * @param string              $ip       IP.
	 * @param array<string,mixed> $info     Lookup result.
	 * @param array<string,mixed> $settings Settings.
	 * @return array<string,mixed> Decision.
	 */
	private static function decide_info( $ip, array $info, array $settings ) {
		$asn     = $info['asn'];
		$country = $info['country'];

		// #3 Always-allow ASNs.
		if ( null !== $asn && in_array( $asn, (array) $settings['allowed_asns'], true ) ) {
			return self::result( 'allow', 'allowed-asn', array( 'asn' => $asn ), $info );
		}
		// #3b Blocked IP ranges (manual list).
		if ( ! empty( $settings['blocked_cidrs'] ) ) {
			$hit = Ip_Utils::match_any( $ip, (array) $settings['blocked_cidrs'] );
			if ( null !== $hit ) {
				return self::result( 'block', 'blocked-range', array( 'cidr' => $hit ), $info );
			}
		}
		// #4 Blocked ASNs (apply in every country, protected ones included).
		if ( null !== $asn && in_array( $asn, (array) $settings['blocked_asns'], true ) ) {
			return self::result( 'block', 'blocked-asn', array( 'asn' => $asn ), $info );
		}

		if ( ! empty( $settings['countries'] ) ) {
			// #5 Protected countries skip country rules.
			if ( '' !== $country && in_array( $country, (array) $settings['protected_countries'], true ) ) {
				return self::result( 'allow', 'protected-country', array( 'country' => $country ), $info );
			}
			if ( 'allow' === $settings['country_mode'] ) {
				// Allow-only: a visitor is let in only when their country is known
				// AND listed. Not in the database, or in it without a country, is
				// treated the same way: blocked (audit, consistency bug).
				if ( '' === $country || ! in_array( $country, (array) $settings['countries'], true ) ) {
					return self::result( 'block', 'not-allowed-country', array( 'country' => $country ), $info );
				}
				return self::result( 'allow', 'default', array(), $info );
			}
			// #6 Block mode.
			if ( '' !== $country && in_array( $country, (array) $settings['countries'], true ) ) {
				return self::result( 'block', 'blocked-country', array( 'country' => $country ), $info );
			}
		}

		// #7 Unknown: not in the database, or (block mode with country rules) no
		// country for this IP. Both follow the same setting.
		$unknown = ! $info['found'] || ( '' === $country && ! empty( $settings['countries'] ) );
		if ( $unknown ) {
			return self::result( 'block' === $settings['unknown_action'] ? 'block' : 'allow', 'unknown', array(), $info );
		}
		return self::result( 'allow', 'default', array(), $info );
	}

	/**
	 * Short English reason (logs, WP-CLI, REST). The admin uses explain().
	 *
	 * @param array<string,mixed> $d Decision.
	 * @return string
	 */
	public static function reason_en( array $d ) {
		$a = $d['args'];
		switch ( $d['rule'] ) {
			case 'allowlist':
				return 'Always allowed: ' . $a['why'] . ' (' . $a['cidr'] . ')';
			case 'none':
				return 'No blocking rules are configured';
			case 'no-database':
				return 'No IP database installed yet, nothing is blocked';
			case 'allowed-asn':
				return 'AS' . $a['asn'] . ' is in "Always allow these ASNs"';
			case 'blocked-asn':
				return 'AS' . $a['asn'] . ' (' . $d['info']['as_name'] . ') is blocked';
			case 'blocked-range':
				return $a['cidr'] . ' is in the blocked IP ranges';
			case 'protected-country':
				return $a['country'] . ' is a protected country';
			case 'not-allowed-country':
				return ( '' !== $a['country'] ? $a['country'] : 'Unknown country' ) . ' is not in the list of allowed countries';
			case 'blocked-country':
				return $a['country'] . ' is a blocked country';
			case 'unknown':
				return 'The IP or its country is not in the database';
			case 'invalid-client-ip':
				return 'The proxy header held a private or invalid address';
		}
		return 'No rule matches';
	}

	/**
	 * Translated explanation of a decision (admin screens only).
	 *
	 * @param array<string,mixed> $d Decision.
	 * @return string
	 */
	public static function explain( array $d ) {
		$a  = $d['args'];
		$cn = isset( $a['country'] ) && '' !== $a['country'] ? Countries::name( $a['country'] ) . ' (' . $a['country'] . ')' : __( 'Unknown country', 'country-asn-block' );
		switch ( $d['rule'] ) {
			case 'allowlist':
				/* translators: 1: why the address is allowed, 2: CIDR */
				return sprintf( __( 'Always allowed: %1$s (%2$s)', 'country-asn-block' ), Protection::explain_reason( $a['why'] ), $a['cidr'] );
			case 'none':
				return __( 'No blocking rules are configured.', 'country-asn-block' );
			case 'no-database':
				return __( 'No IP database is installed yet, so nothing is blocked.', 'country-asn-block' );
			case 'allowed-asn':
				/* translators: %d: ASN */
				return sprintf( __( 'AS%d is in "Always allow these ASNs".', 'country-asn-block' ), $a['asn'] );
			case 'blocked-range':
				/* translators: %s: CIDR range */
				return sprintf( __( '%s is in "Blocked IP ranges".', 'country-asn-block' ), $a['cidr'] );
			case 'blocked-asn':
				/* translators: 1: ASN, 2: network name */
				return sprintf( __( 'AS%1$d (%2$s) is blocked.', 'country-asn-block' ), $a['asn'], $d['info']['as_name'] );
			case 'protected-country':
				/* translators: %s: country */
				return sprintf( __( '%s is a protected country: country rules do not apply (network rules still do).', 'country-asn-block' ), $cn );
			case 'not-allowed-country':
				/* translators: %s: country */
				return sprintf( __( '%s is not in the list of allowed countries.', 'country-asn-block' ), $cn );
			case 'blocked-country':
				/* translators: %s: country */
				return sprintf( __( '%s is a blocked country.', 'country-asn-block' ), $cn );
			case 'unknown':
				return __( 'The address or its country is not in the database ("Visitors whose IP is not in the database" applies).', 'country-asn-block' );
			case 'invalid-client-ip':
				return __( 'The proxy header held a private or invalid address, so the request is treated as suspect.', 'country-asn-block' );
		}
		return __( 'No rule matches: allowed.', 'country-asn-block' );
	}

	/**
	 * Requests that are never blocked.
	 *
	 * @return bool
	 */
	private static function is_exempt_request() {
		if ( defined( 'CASNB_DISABLE' ) && CASNB_DISABLE ) {
			return true;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}
		if ( 'cli' === PHP_SAPI ) {
			return true; // System cron, WP-CLI.
		}
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			// Only WordPress's own loopback call is exempt: it carries the
			// lock value WordPress has just stored. Any other request to
			// wp-cron.php is checked like a normal visit (audit F-10), so a
			// blocked visitor cannot start the scheduled tasks again and
			// again. The server's own addresses are always allowed anyway.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- compared with WordPress's own cron lock, not a form.
			$key  = isset( $_GET['doing_wp_cron'] ) && is_string( $_GET['doing_wp_cron'] ) ? sanitize_text_field( wp_unslash( $_GET['doing_wp_cron'] ) ) : '';
			$lock = '' !== $key && function_exists( 'get_transient' ) ? (string) get_transient( 'doing_cron' ) : '';
			return '' !== $lock && hash_equals( $lock, $key );
		}
		return false;
	}

	/**
	 * Login-type request (scope "login", audit lock-out #5): wp-login.php,
	 * xmlrpc.php, wp-admin pages (NOT admin-ajax.php / admin-post.php, which
	 * front-end forms, carts and Contact Form 7 use), and REST requests that
	 * try to authenticate (Authorization header = application passwords) or
	 * enumerate users. The rest of the REST API stays available.
	 *
	 * @return bool
	 */
	public static function is_login_request() {
		global $pagenow;
		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) ) : '';
		if ( in_array( (string) $pagenow, array( 'wp-login.php', 'xmlrpc.php' ), true ) || in_array( $script, array( 'wp-login.php', 'xmlrpc.php' ), true ) ) {
			return true;
		}
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			return true;
		}
		if ( in_array( $script, array( 'admin-ajax.php', 'admin-post.php' ), true ) ) {
			return false;
		}
		if ( is_admin() ) {
			return true;
		}
		// Decode first and compare in lower case: WordPress matches REST routes
		// without regard to case, and %-encoding must not hide a route
		// (security review 2026-12-09, #7).
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and only compared, never output.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? strtolower( rawurldecode( rawurldecode( (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only routing check.
		$route = isset( $_GET['rest_route'] ) ? strtolower( rawurldecode( (string) wp_unslash( $_GET['rest_route'] ) ) ) : '';
		// "?author=1" reveals user names too (author archives).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
		if ( isset( $_GET['author'] ) ) {
			return true;
		}
		$is_rest = '' !== $route || false !== strpos( $uri, '/wp-json/' );
		if ( $is_rest ) {
			if ( ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) || ! empty( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) || ! empty( $_SERVER['PHP_AUTH_USER'] ) ) {
				return true;
			}
			return false !== strpos( $route . ' ' . $uri, '/wp/v2/users' ) || false !== strpos( $route . ' ' . $uri, 'application-passwords' );
		}
		return false;
	}

	/**
	 * Does the request carry a WordPress "logged in" cookie?
	 *
	 * @return bool
	 */
	private static function has_login_cookie() {
		// Only the site's own login cookie, in WordPress's 4-part format, delays
		// the decision; other cookies do not make blocked bots load every plugin.
		$name = defined( 'LOGGED_IN_COOKIE' ) ? LOGGED_IN_COOKIE : '';
		if ( '' === $name || empty( $_COOKIE[ $name ] ) ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only counted, validated later by wp_validate_auth_cookie().
		return 3 === substr_count( (string) wp_unslash( $_COOKIE[ $name ] ), '|' );
	}

	/**
	 * One line for the PHP / web server error log. Pure function (tested).
	 *
	 * PHP's error_log() hands the text to the web server, which puts it in the
	 * MESSAGE part of its error-log line, for example Apache:
	 *   [Wed Dec 09 13:05:01.123 2026] [php:notice] [pid 123] [client 1.0.1.1:5050]
	 *   Country & ASN Block: blocked 1.0.1.1 - country CN (China) - network AS4134 (CHINANET) - ref CAB-…
	 * Apache adds ", referer: …" after the message by itself when the browser
	 * sent one; the plugin never writes a referer or user agent. Everything in
	 * the line is either validated (IP, codes, numbers) or reduced to plain
	 * letters, digits and a few punctuation marks, on one line, so a network
	 * name or a crafted request cannot add fake fields ("referer:", quotes,
	 * new lines) to the log.
	 *
	 * @param array<string,mixed> $d Decision.
	 * @return string
	 */
	public static function log_line( array $d ) {
		$clean   = static function ( $text, $max ) {
			$text = preg_replace( '/[^A-Za-z0-9 .&()_\/-]/', '', (string) $text );
			$text = preg_replace( '/\s+/', ' ', (string) $text );
			return trim( substr( (string) $text, 0, $max ) );
		};
		$ip      = (string) Ip_Utils::normalize_ip( (string) ( $d['info']['ip'] ?? '' ) );
		$country = strtoupper( $clean( $d['info']['country'] ?? '', 2 ) );
		$asn     = (int) ( $d['info']['asn'] ?? 0 );
		$name    = $clean( $d['info']['as_name'] ?? '', 60 );
		$rules   = array(
			'blocked-asn'         => 'blocked network (ASN rule)',
			'blocked-range'       => 'blocked IP range',
			'blocked-country'     => 'blocked country (country rule)',
			'not-allowed-country' => 'country not in the allow-only list',
			'unknown'             => 'not in the IP database',
			'invalid-client-ip'   => 'invalid address from the proxy header',
		);
		$parts   = array( 'Country & ASN Block: blocked ' . ( '' !== $ip ? $ip : 'unknown address' ) );
		$parts[] = 'reason: ' . ( $rules[ $d['rule'] ?? '' ] ?? 'rule' );
		if ( 'blocked-range' === ( $d['rule'] ?? '' ) && ! empty( $d['args']['cidr'] ) ) {
			$parts[] = 'range ' . $clean( $d['args']['cidr'], 45 );
		}
		$parts[] = 'country ' . ( '' !== $country ? $country . ( '' !== Countries::name( $country ) && Countries::name( $country ) !== $country ? ' (' . $clean( Countries::name( $country ), 40 ) . ')' : '' ) : 'unknown' );
		$parts[] = 'network ' . ( $asn ? 'AS' . $asn . ( '' !== $name ? ' (' . $name . ')' : '' ) : 'unknown' );
		$parts[] = 'ref ' . $clean( self::reference( $d ), 40 );
		return implode( ' - ', $parts );
	}

	/**
	 * Reference shown to a blocked visitor, e.g. CAB-261209-C-US-15169-7F3A.
	 * It holds no IP address; the last part is a short keyed hash of the IP so
	 * the owner can confirm "yes, that was this address" with the decoder.
	 *
	 * @param array<string,mixed> $decision Decision.
	 * @return string
	 */
	public static function reference( array $decision ) {
		$letter = self::RULE_LETTERS[ $decision['rule'] ] ?? 'X';
		$cc     = '' !== (string) $decision['info']['country'] ? $decision['info']['country'] : 'XX';
		$asn    = $decision['info']['asn'] ? (string) $decision['info']['asn'] : '0';
		return 'CAB-' . gmdate( 'ymd' ) . '-' . $letter . '-' . $cc . '-' . $asn . '-' . self::ip_tag( (string) $decision['info']['ip'] );
	}

	/**
	 * Four hex characters derived from the IP and a site secret.
	 *
	 * @param string $ip IP.
	 * @return string
	 */
	public static function ip_tag( $ip ) {
		$key = defined( 'AUTH_KEY' ) ? AUTH_KEY : ABSPATH;
		return strtoupper( substr( hash_hmac( 'sha256', $ip, 'casnb-ref|' . $key ), 0, 4 ) );
	}

	/**
	 * Built-in block page texts for a few languages. Admin-defined texts win.
	 * Not run through __(): translations are not loaded this early.
	 *
	 * @param string $locale Site locale.
	 * @return array{title:string,message:string,ip:string,ref:string,contact:string}
	 */
	public static function default_texts( $locale ) {
		$lang  = strtolower( substr( (string) $locale, 0, 2 ) );
		$texts = array(
			'en' => array( 'Access blocked', 'Access to this website is not available from your network or location.', 'Your IP address', 'Reference', 'Contact us' ),
			'he' => array( 'הגישה נחסמה', 'הגישה לאתר זה אינה זמינה מהרשת או מהמיקום שלך.', 'כתובת ה-IP שלך', 'מזהה פנייה', 'צרו קשר' ),
			'ar' => array( 'تم حظر الوصول', 'الوصول إلى هذا الموقع غير متاح من شبكتك أو موقعك.', 'عنوان IP الخاص بك', 'المرجع', 'اتصل بنا' ),
			'ru' => array( 'Доступ заблокирован', 'Доступ к этому сайту недоступен из вашей сети или вашего местоположения.', 'Ваш IP-адрес', 'Номер обращения', 'Связаться с нами' ),
			'fr' => array( 'Accès bloqué', 'L’accès à ce site n’est pas disponible depuis votre réseau ou votre emplacement.', 'Votre adresse IP', 'Référence', 'Nous contacter' ),
			'de' => array( 'Zugriff gesperrt', 'Der Zugriff auf diese Website ist aus Ihrem Netzwerk oder von Ihrem Standort aus nicht möglich.', 'Ihre IP-Adresse', 'Referenz', 'Kontakt' ),
			'es' => array( 'Acceso bloqueado', 'El acceso a este sitio no está disponible desde su red o ubicación.', 'Su dirección IP', 'Referencia', 'Contacto' ),
		);
		$t     = $texts[ $lang ] ?? $texts['en'];
		return array(
			'title'   => $t[0],
			'message' => $t[1],
			'ip'      => $t[2],
			'ref'     => $t[3],
			'contact' => $t[4],
		);
	}

	/**
	 * Right-to-left locale?
	 *
	 * @param string $locale Locale.
	 * @return bool
	 */
	public static function is_rtl_locale( $locale ) {
		return in_array( strtolower( substr( (string) $locale, 0, 2 ) ), array( 'he', 'ar', 'fa', 'ur', 'ps', 'ug', 'yi', 'ckb', 'dv', 'sd', 'ku' ), true )
			|| in_array( strtolower( substr( (string) $locale, 0, 3 ) ), array( 'ckb', 'haz' ), true );
	}

	/**
	 * Send the block page and stop.
	 *
	 * @param array<string,mixed> $decision Decision.
	 * @param array<string,mixed> $settings Settings.
	 * @return void
	 */
	public static function respond( array $decision, array $settings ) {
		/**
		 * Last chance to let a request through (return false to allow).
		 *
		 * @param bool  $block    True to block.
		 * @param array $decision Decision array (action, rule, args, info, reason).
		 */
		if ( ! apply_filters( 'casnb_should_block', true, $decision ) ) {
			return;
		}

		/**
		 * Fires right before a visitor is blocked. Do not do slow work here.
		 *
		 * @param array $decision Decision array.
		 */
		do_action( 'casnb_blocked', $decision );

		if ( ! empty( $settings['stats'] ) ) {
			Stats::record( $decision );
		}
		if ( ! empty( $settings['log_blocks'] ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional, owner-enabled block log line.
			error_log( self::log_line( $decision ) );
		}

		// Tell page-cache plugins not to store this response (audit #8).
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by cache plugins.
		}

		$code = (int) $settings['response_code'];
		if ( ! headers_sent() ) {
			http_response_code( $code );
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
			header( 'Pragma: no-cache' );
			header( 'Expires: 0' );
			header( 'X-Robots-Tag: noindex, nofollow' );
			if ( 503 === $code ) {
				header( 'Retry-After: 86400' );
			}
		}
		echo self::render_page( $decision, $settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_page() escapes every dynamic part.
		exit;
	}

	/**
	 * Block page HTML.
	 *
	 * @param array<string,mixed> $decision Decision.
	 * @param array<string,mixed> $settings Settings.
	 * @return string
	 */
	public static function render_page( array $decision, array $settings ) {
		$locale  = function_exists( 'get_locale' ) ? get_locale() : 'en_US';
		$def     = self::default_texts( $locale );
		$rtl     = self::is_rtl_locale( $locale );
		$title   = '' !== (string) $settings['block_title'] ? (string) $settings['block_title'] : $def['title'];
		$message = '' !== (string) $settings['block_message'] ? (string) $settings['block_message'] : $def['message'];
		$lang    = str_replace( '_', '-', $locale );
		// 2.0.2 (owner 18:15): a blocked visitor is told only that access is
		// blocked. No IP address, no reference, no data credit on this page
		// (the reference stays in the error-log line for the site owner; the
		// credit goes in the footer of the other pages or elsewhere on the site).
		$contact = '';
		$value   = (string) ( $settings['block_contact'] ?? '' );
		if ( '' !== $value ) {
			$href    = is_email( $value ) ? 'mailto:' . $value : $value;
			$contact = '<p><a href="' . esc_url( $href, array( 'http', 'https', 'mailto' ) ) . '">' . esc_html( $def['contact'] ) . '</a></p>';
		}

		$html  = '<!DOCTYPE html><html lang="' . esc_attr( $lang ) . '" dir="' . ( $rtl ? 'rtl' : 'ltr' ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">';
		$html .= '<title>' . esc_html( $title ) . '</title>';
		$html .= '<style>body{font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;background:#f6f7f7;color:#1d2327;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;padding:1rem}main{background:#fff;max-width:36rem;padding:2rem;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,.1)}h1{font-size:1.4rem;margin:0 0 1rem}small{color:#50575e}code{direction:ltr;unicode-bidi:embed;font-size:.9em}a{color:#2271b1}</style></head><body><main>';
		$html .= '<h1>' . esc_html( $title ) . '</h1>';
		$html .= '<p>' . nl2br( esc_html( $message ) ) . '</p>';
		$html .= $contact;
		return $html . '</main></body></html>';
	}

	/**
	 * Decode a reference ID for the admin (Overview → "Decode a reference").
	 *
	 * @param string $ref Reference.
	 * @return array<string,string>|null
	 */
	public static function decode_reference( $ref ) {
		if ( ! preg_match( '/^CAB-(\d{6})-([A-Z])-([A-Z]{2})-(\d+)-([0-9A-F]{4})$/', strtoupper( trim( (string) $ref ) ), $m ) ) {
			return null;
		}
		$rule = array_search( $m[2], self::RULE_LETTERS, true );
		return array(
			'date'    => '20' . substr( $m[1], 0, 2 ) . '-' . substr( $m[1], 2, 2 ) . '-' . substr( $m[1], 4, 2 ),
			'rule'    => false === $rule ? '?' : (string) $rule,
			'country' => 'XX' === $m[3] ? '' : $m[3],
			'asn'     => '0' === $m[4] ? '' : $m[4],
			'tag'     => $m[5],
		);
	}
}
