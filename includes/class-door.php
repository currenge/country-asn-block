<?php
/**
 * Emergency sign-in door (owner's request 2026-12-09).
 *
 * A very long secret link opens a separate sign-in screen that works even
 * when the visitor's country or network is blocked. On that screen the owner
 * proves who they are with ONE of:
 *   - a backup code (10 one-time codes, created in advance), or
 *   - a 6-digit code e-mailed on request to the ONE address that was verified
 *     beforehand in the admin panel (one-time code, 10 minutes).
 *
 * After a correct code, this device's IP address is allowed for 24 hours
 * (site level, and in the server-level list when automatic server rules are
 * on) and the owner continues to the normal WordPress login page. The plugin
 * does NOT log anyone in by itself: the WordPress user name and password
 * (and any two-factor plugin) are still required, exactly as WordPress
 * normally works. A leaked code therefore never gives admin access alone.
 *
 * Secrets: the link token (48 characters, about 285 bits) is stored as a
 * SHA-256 hash; backup codes (12 characters, 60 bits each) with
 * password_hash(); e-mail codes (6 digits) as an HMAC with a 10-minute
 * lifetime and 5 tries. All random values come from random_int() (CSPRNG).
 * A request with a wrong or missing token is handled like any other request
 * (blocked when its address is blocked), so the door cannot be found.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Emergency sign-in door.
 */
final class Door {

	/** Query argument that carries the secret. */
	const ARG = 'casnb_door';

	/** Option with the door data (not autoloaded). */
	const OPTION = 'casnb_door';

	/** Length of the link token. */
	const TOKEN_LEN = 48;

	/** Number of backup codes in one set. */
	const CODES = 10;

	/** Lifetime of an e-mailed code (seconds). */
	const OTP_TTL = 600;

	/** Wrong tries allowed per e-mailed code. */
	const OTP_TRIES = 5;

	/** Wrong codes per hour from one address before the door closes for it. */
	const MAX_FAILS = 10;

	/**
	 * Real sign-in code e-mails per day for the whole site (QA 1.2.1, N-02:
	 * 20 was easy to use up; above the limit the page says so honestly).
	 */
	const CODE_MAILS_DAY = 50;


	/** Cookie that carries a browser pass when no visitor address is detected. */
	const PASS_COOKIE = 'casnb_pass';

	/** How long a device is let through after a correct code (seconds). */
	const ALLOW_TTL = DAY_IN_SECONDS;

	/** Alphabet of backup codes: no 0/O, 1/I/L. */
	const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

	/**
	 * Token of the current request, once validated in run_early().
	 *
	 * @var string
	 */
	private static $token = '';

	/**
	 * Token of the one-click emergency link handled by this request (the
	 * same form, but a correct code pauses blocking; audit P-04).
	 *
	 * @var string
	 */
	private static $rescue = '';

	// ------------------------------------------------------------------
	// Storage.
	// ------------------------------------------------------------------

	/**
	 * Door data.
	 *
	 * @return array<string,mixed>
	 */
	public static function data() {
		$d = get_option( self::OPTION, array() );
		return is_array( $d ) ? $d : array();
	}

	/**
	 * Merge and save door data.
	 *
	 * @param array<string,mixed> $changes Keys to set.
	 * @return void
	 */
	private static function save( array $changes ) {
		update_option( self::OPTION, array_merge( self::data(), $changes ), false );
	}

	/**
	 * Random string from an alphabet (CSPRNG).
	 *
	 * @param int    $len      Length.
	 * @param string $alphabet Characters.
	 * @return string
	 */
	public static function random( $len, $alphabet ) {
		$out = '';
		$max = strlen( $alphabet ) - 1;
		for ( $i = 0; $i < $len; $i++ ) {
			$out .= $alphabet[ random_int( 0, $max ) ];
		}
		return $out;
	}

	/**
	 * Random 6-digit code, every value from 000000 to 999999 equally likely.
	 *
	 * @return string
	 */
	public static function six_digits() {
		return sprintf( '%06d', random_int( 0, 999999 ) );
	}

	/**
	 * Keyed hash of an e-mailed code. The key is a site secret, so a database
	 * copy alone is not enough to test the million possible codes.
	 *
	 * @param string $purpose verify|login.
	 * @param string $email   Address the code was sent to.
	 * @param string $code    Code.
	 * @return string
	 */
	private static function otp_hash( $purpose, $email, $code ) {
		return hash_hmac( 'sha256', $purpose . '|' . strtolower( $email ) . '|' . $code, wp_salt( 'nonce' ) . '|casnb-door' );
	}

	// ------------------------------------------------------------------
	// Status.
	// ------------------------------------------------------------------

	/**
	 * Verified e-mail address, or ''.
	 *
	 * @return string
	 */
	public static function verified_email() {
		$d = self::data();
		return ! empty( $d['email'] ) && ! empty( $d['email_verified'] ) && is_email( $d['email'] ) ? (string) $d['email'] : '';
	}

	/**
	 * Does a door link exist?
	 *
	 * @return bool
	 */
	public static function has_link() {
		return '' !== (string) ( self::data()['token_hash'] ?? '' );
	}

	/**
	 * Unused backup codes left.
	 *
	 * @return int
	 */
	public static function codes_left() {
		return count( (array) ( self::data()['codes'] ?? array() ) );
	}

	/**
	 * Setup steps done: email, link, codes.
	 *
	 * @return array{email:bool,link:bool,codes:bool,complete:bool}
	 */
	public static function status() {
		$s             = array(
			'email' => '' !== self::verified_email(),
			'link'  => self::has_link(),
			'codes' => self::codes_left() > 0,
		);
		$s['complete'] = $s['link'] && ( $s['email'] || $s['codes'] );
		return $s;
	}

	/**
	 * Mask an address for display on the door page: d***@e***.com.
	 *
	 * @param string $email Address.
	 * @return string
	 */
	public static function mask( $email ) {
		$parts = explode( '@', (string) $email, 2 );
		if ( 2 !== count( $parts ) ) {
			return '***';
		}
		$dot  = strrpos( $parts[1], '.' );
		$host = false === $dot ? $parts[1] : substr( $parts[1], 0, $dot );
		$tld  = false === $dot ? '' : substr( $parts[1], $dot );
		return substr( $parts[0], 0, 1 ) . '***@' . substr( $host, 0, 1 ) . '***' . $tld;
	}

	// ------------------------------------------------------------------
	// Link.
	// ------------------------------------------------------------------

	/**
	 * Door URL for a token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public static function url( $token ) {
		return add_query_arg( self::ARG, $token, home_url( '/' ) );
	}

	/**
	 * Create a new secret link (the old one stops working) and e-mail it to
	 * the verified address.
	 *
	 * @return string The new URL (shown once).
	 */
	public static function new_link() {
		$token = self::random( self::TOKEN_LEN, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789' );
		self::save(
			array(
				'token_hash' => hash( 'sha256', $token ),
				'link_made'  => time(),
				// The REAL login address right now, with every plugin loaded:
				// security plugins often move wp-login.php (filter "login_url").
				// The door page runs before those plugins add their filters, so
				// it must use this saved address, not compute its own.
				'login_url'  => self::live_login_url(),
			)
		);
		self::save( array( 'token_sealed' => self::seal( $token ) ) );
		self::log( 'link-created' );
		self::revoke_all(); // Passes given with the old link end too (audit P-02.6).
		// Never e-mailed (owner decision 15:59/16:20): the link is shown to
		// administrators in the plugin, with a Copy button.
		return self::url( $token );
	}

	/**
	 * The current secret link, for administrators ('' when there is none or
	 * it was created before 1.2.1, when only a hash was kept).
	 *
	 * @return string
	 */
	public static function current_link() {
		$token = self::unseal( (string) ( self::data()['token_sealed'] ?? '' ) );
		return ( '' !== $token && self::token_valid( $token ) ) ? self::url( $token ) : '';
	}

	/**
	 * Encrypt a secret for storage, so that a copy of the database alone does
	 * not reveal it (key from the WordPress salts in wp-config.php).
	 *
	 * @param string $plain Secret.
	 * @return string
	 */
	public static function seal( $plain ) {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) || ! function_exists( 'wp_salt' ) ) {
			return '';
		}
		try {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return bin2hex( $nonce . sodium_crypto_secretbox( (string) $plain, $nonce, self::seal_key() ) );
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * Decrypt a value made by seal() ('' when it cannot be read, for example
	 * after the salts in wp-config.php were changed).
	 *
	 * @param string $sealed Stored value.
	 * @return string
	 */
	public static function unseal( $sealed ) {
		if ( '' === $sealed || ! function_exists( 'sodium_crypto_secretbox_open' ) || ! function_exists( 'wp_salt' ) ) {
			return '';
		}
		// Stored as hexadecimal text since 1.2.2. Values made by 1.2.1 are
		// base64 text; they are read with sodium's own decoder, so links and
		// codes made by 1.2.1 stay readable after the update (QA 1.2.2 M-02).
		$tries = array();
		if ( ctype_xdigit( $sealed ) && 0 === strlen( $sealed ) % 2 ) {
			$tries[] = hex2bin( $sealed );
		}
		if ( function_exists( 'sodium_base642bin' ) && preg_match( '#^[A-Za-z0-9+/]+={0,2}$#', $sealed ) ) {
			try {
				$tries[] = sodium_base642bin( $sealed, SODIUM_BASE64_VARIANT_ORIGINAL );
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		foreach ( $tries as $raw ) {
			if ( ! is_string( $raw ) || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				continue;
			}
			try {
				$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::seal_key() );
			} catch ( \Throwable $e ) {
				$plain = false;
			}
			if ( is_string( $plain ) ) {
				return $plain;
			}
		}
		return '';
	}

	/**
	 * Was this stored value made by 1.2.1 (base64 text, not hexadecimal)?
	 *
	 * @param string $sealed Stored value.
	 * @return bool
	 */
	public static function is_legacy_sealed( $sealed ) {
		$sealed = (string) $sealed;
		return '' !== $sealed && ! ( ctype_xdigit( $sealed ) && 0 === strlen( $sealed ) % 2 );
	}

	/**
	 * Store the link again in the 1.2.2 form (hexadecimal) when it was made by
	 * 1.2.1. Called by the update routine; nothing changes for the visitor.
	 *
	 * @return void
	 */
	public static function reseal_legacy() {
		$d = self::data();
		if ( self::is_legacy_sealed( $d['token_sealed'] ?? '' ) ) {
			$token = self::unseal( (string) $d['token_sealed'] );
			if ( '' !== $token ) {
				self::save( array( 'token_sealed' => self::seal( $token ) ) );
			}
		}
	}

	/**
	 * Key for seal() / unseal().
	 *
	 * @return string 32 bytes.
	 */
	private static function seal_key() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|casnb-link', true );
	}


	/**
	 * The WordPress login address as WordPress and the active plugins report it
	 * now (wp_login_url() runs the "login_url" filter that login-hiding
	 * plugins use), without a redirect argument.
	 *
	 * @return string
	 */
	public static function live_login_url() {
		return (string) wp_login_url();
	}

	/**
	 * Login address saved with the link (falls back to the live one).
	 *
	 * @return string
	 */
	public static function login_url() {
		$saved = (string) ( self::data()['login_url'] ?? '' );
		return '' !== $saved ? $saved : self::live_login_url();
	}

	/**
	 * Has the login address changed since the link was created? Only
	 * meaningful where every plugin is loaded (admin area).
	 *
	 * @return bool
	 */
	public static function login_url_changed() {
		$saved = (string) ( self::data()['login_url'] ?? '' );
		return self::has_link() && '' !== $saved && untrailingslashit( $saved ) !== untrailingslashit( self::live_login_url() );
	}

	/**
	 * Is this the stored token?
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public static function token_valid( $token ) {
		$hash = (string) ( self::data()['token_hash'] ?? '' );
		return '' !== $hash && self::TOKEN_LEN === strlen( (string) $token ) && hash_equals( $hash, hash( 'sha256', (string) $token ) );
	}

	// ------------------------------------------------------------------
	// E-mail verification (admin panel).
	// ------------------------------------------------------------------

	/**
	 * May another code be sent now? At most one a minute and 5 an hour.
	 *
	 * @param array<int,int> $sends Send times.
	 * @return int 0 when allowed, otherwise seconds to wait.
	 */
	public static function send_wait( array $sends ) {
		$now   = time();
		$sends = array_values(
			array_filter(
				array_map( 'intval', $sends ),
				static function ( $t ) use ( $now ) {
					return $t > $now - HOUR_IN_SECONDS;
				}
			)
		);
		if ( $sends && max( $sends ) > $now - MINUTE_IN_SECONDS ) {
			return max( $sends ) + MINUTE_IN_SECONDS - $now;
		}
		if ( count( $sends ) >= 5 ) {
			return min( $sends ) + HOUR_IN_SECONDS - $now;
		}
		return 0;
	}

	/**
	 * Send a verification code to a new address.
	 *
	 * @param string $email Address typed in the admin panel.
	 * @return true|string True, or an error message.
	 */
	public static function start_verify( $email ) {
		$email = sanitize_email( (string) $email );
		if ( ! is_email( $email ) ) {
			return __( 'Enter a valid e-mail address.', 'country-asn-block' );
		}
		$d    = self::data();
		$wait = self::send_wait( (array) ( $d['verify_sends'] ?? array() ) );
		if ( $wait ) {
			/* translators: %d: seconds */
			return sprintf( __( 'Please wait %d seconds before sending another code.', 'country-asn-block' ), $wait );
		}
		$code    = self::six_digits();
		$sends   = (array) ( $d['verify_sends'] ?? array() );
		$sends[] = time();
		self::save(
			array(
				'pending'      => array(
					'email'   => $email,
					'hash'    => self::otp_hash( 'verify', $email, $code ),
					'expires' => time() + self::OTP_TTL,
					'tries'   => 0,
				),
				'verify_sends' => array_slice( $sends, -10 ),
			)
		);
		$ok = self::mail(
			$email,
			__( 'Confirm your e-mail address for emergency sign-in', 'country-asn-block' ),
			/* translators: %s: 6-digit code */
			sprintf( __( 'Your confirmation code is: %s', 'country-asn-block' ), $code ) . "\n\n"
			. __( 'Type it in WordPress → Country Block → Emergency login. It is valid for 10 minutes. If you did not ask for this, ignore this e-mail.', 'country-asn-block' )
		);
		return $ok ? true : __( 'WordPress could not send the e-mail. Configure e-mail sending (for example with an SMTP plugin) and try again.', 'country-asn-block' );
	}

	/**
	 * Check the verification code typed in the admin panel.
	 *
	 * @param string $code Code.
	 * @return true|string True, or an error message.
	 */
	public static function finish_verify( $code ) {
		$d = self::data();
		$p = (array) ( $d['pending'] ?? array() );
		if ( empty( $p['hash'] ) ) {
			return __( 'Send a code first.', 'country-asn-block' );
		}
		$check = self::check_otp_record( $p, 'verify', (string) $p['email'], $code );
		if ( true !== $check ) {
			self::save( array( 'pending' => 'expired' === $check || 'tries' === $check ? array() : $p ) );
			return 'expired' === $check ? __( 'The code has expired. Send a new one.', 'country-asn-block' ) : ( 'tries' === $check ? __( 'Too many wrong codes. Send a new one.', 'country-asn-block' ) : __( 'Wrong code. Check the e-mail and try again.', 'country-asn-block' ) );
		}
		$old = strtolower( (string) ( $d['email'] ?? '' ) );
		self::save(
			array(
				'email'          => (string) $p['email'],
				'email_verified' => time(),
				'pending'        => array(),
				'otps'           => array(),
			)
		);
		self::log( 'email-verified' );
		// QA 1.2.1, N-08: a change of the address that receives the sign-in
		// codes is told to the administrators and to the OLD address.
		if ( '' !== $old && strtolower( (string) $p['email'] ) !== $old ) {
			self::log( 'email-changed' );
			self::notify(
				'email-changed',
				array(
					'old'  => $old,
					'new'  => (string) $p['email'],
					'also' => array( $old ),
				)
			);
		}
		return true;
	}

	/**
	 * Check a code against a stored record. Counts the try in $rec.
	 *
	 * @param array<string,mixed> $rec     Record (hash, expires, tries); updated.
	 * @param string              $purpose verify|login.
	 * @param string              $email   Address.
	 * @param string              $code    Typed code.
	 * @return true|string True, or expired|tries|wrong.
	 */
	public static function check_otp_record( array &$rec, $purpose, $email, $code ) {
		if ( (int) ( $rec['expires'] ?? 0 ) < time() ) {
			return 'expired';
		}
		if ( (int) ( $rec['tries'] ?? 0 ) >= self::OTP_TRIES ) {
			return 'tries';
		}
		$code         = preg_replace( '/\D/', '', (string) $code );
		$rec['tries'] = (int) ( $rec['tries'] ?? 0 ) + 1;
		$ok           = 6 === strlen( $code ) && hash_equals( (string) $rec['hash'], self::otp_hash( $purpose, $email, $code ) );
		return $ok ? true : ( $rec['tries'] >= self::OTP_TRIES ? 'tries' : 'wrong' );
	}

	/**
	 * Forget the verified address.
	 *
	 * @return void
	 */
	public static function remove_email() {
		$old = strtolower( (string) ( self::data()['email'] ?? '' ) );
		self::save(
			array(
				'email'          => '',
				'email_verified' => 0,
				'pending'        => array(),
				'otp'            => array(),
				'otps'           => array(),
			)
		);
		self::log( 'email-removed' );
		if ( '' !== $old ) {
			self::notify(
				'email-removed',
				array(
					'old'  => $old,
					'also' => array( $old ),
				)
			);
		}
	}

	// ------------------------------------------------------------------
	// Backup codes.
	// ------------------------------------------------------------------

	/**
	 * Create a new set of backup codes (old codes stop working).
	 *
	 * @return string[] Codes, formatted XXXX-XXXX-XXXX (shown once).
	 */
	public static function new_codes() {
		$plain  = array();
		$hashes = array();
		// A short keyed tag in front of each slow hash (QA 1.2.1, N-07): a
		// wrong paste is answered from the tags alone, in microseconds, instead
		// of up to 100 slow password checks (5 seconds per request). The tag
		// has 16 bits only, so the stored data still needs the slow hash.
		$tag_key = bin2hex( random_bytes( 16 ) );
		for ( $i = 0; $i < self::CODES; $i++ ) {
			$raw      = self::random( 12, self::ALPHABET );
			$plain[]  = implode( '-', str_split( $raw, 4 ) );
			$hashes[] = 't:' . self::code_tag( $raw, $tag_key ) . ':' . password_hash( $raw, PASSWORD_DEFAULT );
		}
		self::save(
			array(
				'codes'        => $hashes,
				'codes_made'   => time(),
				'code_tag_key' => $tag_key,
			)
		);
		self::log( 'codes-created' );
		self::revoke_all();
		return $plain;
	}

	/**
	 * Find the first valid code among pasted text, WITHOUT using it up: one
	 * code, the whole saved list (one per line) or the saved file as it is.
	 * At most 10 code-shaped pieces are tried (audit F-13: each try is a slow
	 * password_verify(); 10 is the size of a full set).
	 *
	 * @param string $input Pasted text.
	 * @return string|null Hash of the matching stored code, or null.
	 */
	public static function find_any_code( $input ) {
		// Every code-shaped piece: 12 letters/digits, with or without the two
		// dashes, standing on its own. Other text (for example the first line
		// of the saved file) is ignored.
		preg_match_all( '/(?<![A-Z0-9])([A-Z0-9]{4})[- ]?([A-Z0-9]{4})[- ]?([A-Z0-9]{4})(?![A-Z0-9])/', strtoupper( (string) $input ), $m, PREG_SET_ORDER );
		$seen = array();
		foreach ( $m as $hit ) {
			$one = $hit[1] . $hit[2] . $hit[3];
			if ( strspn( $one, self::ALPHABET ) === 12 ) {
				$seen[ $one ] = true;
			}
		}
		// Codes made before 1.2.2 have no tag, so each piece costs one slow
		// check per stored old code. All pieces are checked (QA 1.2.2, M-03:
		// the owner pastes the whole saved list), within a budget of 40 slow
		// checks (about 2 seconds) per request; new codes are not affected.
		$budget = self::LEGACY_BUDGET;
		foreach ( array_slice( array_keys( $seen ), 0, self::CODES ) as $one ) {
			$hash = self::find_code( $one, true, $budget );
			if ( null !== $hash ) {
				return $hash;
			}
		}
		return null;
	}

	/**
	 * Most slow checks against codes made before 1.2.2 in one request.
	 */
	const LEGACY_BUDGET = 40;

	/**
	 * Are there backup codes made before 1.2.2 (no tag)?
	 *
	 * @return bool
	 */
	public static function has_legacy_codes() {
		foreach ( (array) ( self::data()['codes'] ?? array() ) as $stored ) {
			if ( 0 !== strpos( (string) $stored, 't:' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * 16-bit keyed tag of a backup code (4 hex characters).
	 *
	 * @param string $raw Code, 12 characters.
	 * @param string $key Tag key of the current set.
	 * @return string
	 */
	private static function code_tag( $raw, $key ) {
		return substr( hash_hmac( 'sha256', (string) $raw, (string) $key ), 0, 4 );
	}

	/**
	 * Find one backup code without using it up.
	 *
	 * @param string $input        Typed code (spaces, dashes and case do not matter).
	 * @param bool   $check_legacy Also check codes made before 1.2.2 (slow).
	 * @param int    $budget       Slow checks still allowed against old codes
	 *                             (counts down); -1 = no limit.
	 * @return string|null Stored entry of the matching code, or null.
	 */
	public static function find_code( $input, $check_legacy = true, &$budget = -1 ) {
		$raw = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $input ) );
		if ( 12 !== strlen( $raw ) ) {
			return null;
		}
		$d   = self::data();
		$tag = self::code_tag( $raw, (string) ( $d['code_tag_key'] ?? '' ) );
		$hit = null;
		foreach ( (array) ( $d['codes'] ?? array() ) as $stored ) {
			$stored = (string) $stored;
			if ( 0 === strpos( $stored, 't:' ) ) {
				// Slow check only when the short tag matches (about 1 in 65,536 for a wrong code).
				if ( hash_equals( substr( $stored, 2, 4 ), $tag ) && password_verify( $raw, substr( $stored, 7 ) ) && null === $hit ) {
					$hit = $stored;
				}
			} elseif ( $check_legacy && 0 !== $budget ) {
				if ( $budget > 0 ) {
					--$budget;
				}
				if ( password_verify( $raw, $stored ) && null === $hit ) {
					$hit = $stored;
				}
			}
		}
		return $hit;
	}

	/**
	 * Use up a backup code (by its stored hash). Called only after the pass
	 * was really stored (audit F-01: a code is never burnt for nothing).
	 *
	 * @param string $hash Stored hash returned by find_code().
	 * @return void
	 */
	public static function consume_code( $hash ) {
		$codes = array_values(
			array_filter(
				(array) ( self::data()['codes'] ?? array() ),
				static function ( $h ) use ( $hash ) {
					return ! hash_equals( (string) $h, (string) $hash );
				}
			)
		);
		self::save( array( 'codes' => $codes ) );
	}

	/**
	 * Find and use up one code in one step (kept for tests and tools).
	 *
	 * @param string $input Pasted text.
	 * @return bool
	 */
	public static function use_any_code( $input ) {
		$hash = self::find_any_code( $input );
		if ( null === $hash ) {
			return false;
		}
		self::consume_code( $hash );
		return true;
	}

	/**
	 * Use one backup code in one step (kept for tests and tools).
	 *
	 * @param string $input Typed code.
	 * @return bool
	 */
	public static function use_code( $input ) {
		$hash = self::find_code( $input );
		if ( null === $hash ) {
			return false;
		}
		self::consume_code( $hash );
		return true;
	}

	/**
	 * Check an e-mailed sign-in code (and count the try).
	 *
	 * @param string $typed Typed code.
	 * @return true|string True, or expired|tries|wrong.
	 */
	public static function check_login_otp( $typed ) {
		$otps = self::live_otps();
		$key  = self::requester_key();
		// A code asked for before the browser had the cookie is kept under
		// the address (QA 1.2.2, S-03.3).
		if ( ! isset( $otps[ $key ] ) && isset( $otps[ self::address_key() ] ) ) {
			$key = self::address_key();
		}
		$rec   = isset( $otps[ $key ] ) ? (array) $otps[ $key ] : array();
		$email = self::verified_email();
		$check = ( '' !== $email && ! empty( $rec['hash'] ) ) ? self::check_otp_record( $rec, 'login', $email, $typed ) : 'expired';
		if ( in_array( $check, array( 'expired', 'tries' ), true ) ) {
			unset( $otps[ $key ] );
		} else {
			$otps[ $key ] = $rec;
		}
		self::save( array( 'otps' => $otps ) );
		return $check;
	}

	/**
	 * Use up this visitor's e-mailed code after the pass was stored.
	 *
	 * @return void
	 */
	public static function consume_login_otp() {
		$otps = self::live_otps();
		unset( $otps[ self::requester_key() ], $otps[ self::address_key() ] );
		self::save( array( 'otps' => $otps ) );
	}

	/**
	 * E-mailed sign-in codes that have not expired, one per visitor (QA
	 * 1.2.1, N-02): a code belongs to the browser and address that asked for
	 * it, so somebody else cannot use it up with wrong tries or replace it by
	 * asking for another one.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function live_otps() {
		$now = time();
		return array_filter(
			(array) ( self::data()['otps'] ?? array() ),
			static function ( $r ) use ( $now ) {
				return is_array( $r ) && (int) ( $r['expires'] ?? 0 ) >= $now;
			}
		);
	}

	/**
	 * Name of the cookie that tells visitors of the emergency page apart.
	 */
	const REQ_COOKIE = 'casnb_req';

	/**
	 * Key of the visitor asking for or typing an e-mailed code: the random
	 * cookie set when the page is opened (people behind the same proxy or
	 * office address still get their own code, and a phone that moves from
	 * Wi-Fi to mobile data keeps it), or the address without the cookie.
	 *
	 * @return string
	 */
	private static function requester_key() {
		$c = ( ! self::$cookie_set_now && isset( $_COOKIE[ self::REQ_COOKIE ] ) ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_COOKIE[ self::REQ_COOKIE ] ) ) ) : '';
		// A device with the page's random cookie keeps its code when its
		// address changes (Wi-Fi to mobile data, QA 1.2.2 M-04); the cookie is
		// HttpOnly and random, so nobody else can present it. Without the
		// cookie the address is the only thing to go by.
		if ( 24 === strlen( (string) $c ) ) {
			return substr( hash( 'sha256', 'c|' . $c ), 0, 20 );
		}
		return self::address_key();
	}

	/**
	 * Key of a visitor without the page's cookie: the address.
	 *
	 * @return string
	 */
	private static function address_key() {
		return substr( hash( 'sha256', 'a|' . self::ip_key() ), 0, 20 );
	}

	/**
	 * True when the cookie was given in this request (the browser has not
	 * sent it back yet, so it does not count for this request).
	 *
	 * @var bool
	 */
	private static $cookie_set_now = false;

	/**
	 * Give the visitor a requester cookie (on opening the page).
	 *
	 * @return void
	 */
	private static function set_requester_cookie() {
		if ( isset( $_COOKIE[ self::REQ_COOKIE ] ) || headers_sent() ) {
			return;
		}
		$value = bin2hex( random_bytes( 12 ) );
		setcookie(
			self::REQ_COOKIE,
			$value,
			array(
				'expires'  => time() + HOUR_IN_SECONDS,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ self::REQ_COOKIE ] = $value;
		self::$cookie_set_now        = true;
	}

	// ------------------------------------------------------------------
	// Failed tries, log, e-mail.
	// ------------------------------------------------------------------

	/**
	 * Short, non-reversible key of the visitor's address (for per-address
	 * counters; the address itself is not stored for this).
	 *
	 * @return string
	 */
	private static function ip_key() {
		$ip = (string) Client_Ip::get();
		if ( '' === $ip ) {
			$ip = self::raw_remote();
		}
		return substr( hash( 'sha256', 'casnb|' . $ip ), 0, 16 );
	}

	/**
	 * Is the door closed after too many wrong codes? Returns the reopening time.
	 *
	 * 10 wrong codes in an hour close the page for THAT address only. There
	 * is no lock for everybody any more (QA 1.2.1, N-02: anyone holding the
	 * link could shut the owner out with 50 wrong codes from 5 addresses).
	 * Guessing stays useless: a backup code has about 59 bits of chance, and
	 * an e-mailed code belongs to the visitor who asked for it, goes only to
	 * the verified address and dies after 5 wrong tries.
	 *
	 * @return int 0 when open.
	 */
	public static function locked_until() {
		$fails = self::recent_fails();
		$key   = self::ip_key();
		$mine  = array_values(
			array_filter(
				$fails,
				static function ( $f ) use ( $key ) {
					return $f['k'] === $key;
				}
			)
		);
		return count( $mine ) >= self::MAX_FAILS ? min( array_column( $mine, 't' ) ) + HOUR_IN_SECONDS : 0;
	}

	/**
	 * Wrong codes during the last hour: list of {t: time, k: address key}.
	 *
	 * @return array<int,array{t:int,k:string}>
	 */
	private static function recent_fails() {
		$now = time();
		$out = array();
		foreach ( (array) ( self::data()['fails'] ?? array() ) as $f ) {
			$t = is_array( $f ) ? (int) ( $f['t'] ?? 0 ) : (int) $f; // 1.2.0 stored plain times.
			if ( $t > $now - HOUR_IN_SECONDS ) {
				$out[] = array(
					't' => $t,
					'k' => is_array( $f ) ? (string) ( $f['k'] ?? '' ) : '',
				);
			}
		}
		return $out;
	}

	/**
	 * Count a wrong code (backup code or e-mailed code; NOT a wrong e-mail
	 * address, which tries no code, audit F-09).
	 *
	 * @param string $what code|otp.
	 * @return void
	 */
	private static function fail( $what ) {
		$fails   = self::recent_fails();
		$fails[] = array(
			't' => time(),
			'k' => self::ip_key(),
		);
		self::save( array( 'fails' => array_slice( $fails, -200 ) ) );
		self::log( 'wrong-' . $what );
		if ( self::locked_until() ) {
			$last = (int) ( self::data()['lock_mailed'] ?? 0 );
			if ( $last < time() - HOUR_IN_SECONDS ) {
				self::save( array( 'lock_mailed' => time() ) );
				self::notify( 'locked' );
			}
		}
	}

	/**
	 * The visitor's browser (User-Agent), cleaned for e-mail and the log:
	 * no tags, no line breaks or control characters, at most 255 characters.
	 *
	 * @return string
	 */
	public static function client_ua() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$ua = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $ua ) );
		return '' === $ua ? '(none)' : substr( $ua, 0, 255 );
	}

	/**
	 * The address the connection really comes from (REMOTE_ADDR), validated.
	 *
	 * @return string
	 */
	public static function raw_remote() {
		$r = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		return (string) Ip_Utils::normalize_ip( $r );
	}

	/**
	 * Add an event to the door log (last 50), with the address, the raw
	 * connection address and the browser.
	 *
	 * @param string $event Event code.
	 * @return void
	 */
	public static function log( $event ) {
		$log   = (array) ( self::data()['log'] ?? array() );
		$log[] = array(
			'time'  => time(),
			'event' => sanitize_key( $event ),
			'ip'    => (string) Client_Ip::get(),
			'raw'   => self::raw_remote(),
			'ua'    => self::client_ua(),
		);
		self::save( array( 'log' => array_slice( $log, -50 ) ) );
	}

	/**
	 * Send a plain-text e-mail from the plugin.
	 *
	 * @param string|string[] $to      Address(es).
	 * @param string          $subject Subject (site name is added).
	 * @param string          $body    Body.
	 * @return bool
	 */
	private static function mail( $to, $subject, $body ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		return (bool) wp_mail( $to, '[' . $site . '] ' . $subject, $body . "\n\n— Country & ASN Block, " . home_url( '/' ) . "\n" );
	}

	// ------------------------------------------------------------------
	// Notices to the site administrator (owner's request 15:26, audit P-05).
	// ------------------------------------------------------------------

	/**
	 * Who receives emergency notices: every user with the administrator
	 * permission (manage_options), read from WordPress (owner decision
	 * 16:20); the site "Administration Email Address" only when no such user
	 * has a valid address. Filter: casnb_door_notify_recipients.
	 *
	 * @return string[] Valid addresses, lower case, no duplicates.
	 */
	public static function notify_recipients() {
		$out = array();
		if ( function_exists( 'wp_roles' ) && function_exists( 'get_users' ) ) {
			wp_roles(); // get_users() needs the roles object (audit t24a: fatal error without it).
			$users = get_users(
				array(
					'capability' => 'manage_options',
					'fields'     => array( 'user_email' ),
					'number'     => 200,
				)
			);
			foreach ( (array) $users as $u ) {
				$e = strtolower( sanitize_email( (string) ( $u->user_email ?? '' ) ) );
				if ( '' !== $e && is_email( $e ) ) {
					$out[ $e ] = $e;
				}
			}
		}
		if ( ! $out ) {
			$e = strtolower( sanitize_email( (string) get_option( 'admin_email' ) ) );
			if ( '' !== $e && is_email( $e ) ) {
				$out[ $e ] = $e;
			}
		}
		/**
		 * Recipients of emergency notices.
		 *
		 * @param string[] $to E-mail addresses.
		 */
		$list = array();
		foreach ( (array) apply_filters( 'casnb_door_notify_recipients', array_values( $out ) ) as $e ) {
			$e = is_string( $e ) ? strtolower( sanitize_email( $e ) ) : '';
			if ( '' !== $e && is_email( $e ) ) {
				$list[ $e ] = $e;
			}
		}
		return array_values( $list );
	}

	/**
	 * Notices waiting to be sent when the request ends (after the page).
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private static $outbox = array();

	/**
	 * Queue an emergency notice; it is sent when the request ends, after the
	 * page was sent, so mailing never slows the visitor down (audit t24).
	 * One notice per event, also for every opening of the page (owner
	 * decision 15:59). "test" is sent at once and returns the result.
	 *
	 * @param string              $event page-opened|code-requested|entered|locked|test.
	 * @param array<string,mixed> $ctx   Extra facts.
	 * @return bool
	 */
	public static function notify( $event, array $ctx = array() ) {
		$item = array(
			'event' => (string) $event,
			'ctx'   => $ctx,
			'time'  => time(),
			'ip'    => (string) Client_Ip::get(),
			'raw'   => self::raw_remote(),
			'ua'    => self::client_ua(),
		);
		if ( 'test' === $event ) {
			return self::send_notice( $item );
		}
		self::$outbox[] = $item;
		if ( 1 === count( self::$outbox ) && function_exists( 'add_action' ) ) {
			add_action( 'shutdown', array( __CLASS__, 'flush_outbox' ), 0 );
		}
		return true;
	}

	/**
	 * Send the queued notices.
	 *
	 * @return void
	 */
	public static function flush_outbox() {
		$box          = self::$outbox;
		self::$outbox = array();
		if ( ! $box ) {
			return;
		}
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request(); // The visitor already has the page.
		}
		foreach ( $box as $item ) {
			self::send_notice( $item );
		}
	}

	/**
	 * Send one notice to the administrators (and, for "entered", also to the
	 * verified address). Plain text; never contains the secret link, a token
	 * or a code; never stops the request.
	 *
	 * @param array<string,mixed> $item Queued notice.
	 * @return bool
	 */
	private static function send_notice( array $item ) {
		try {
			$event = (string) $item['event'];
			$ctx   = (array) $item['ctx'];
			/**
			 * Whether to send this emergency notice.
			 *
			 * @param bool                $send  Send it.
			 * @param string              $event Event.
			 * @param array<string,mixed> $item  Details.
			 */
			if ( ! apply_filters( 'casnb_door_notify_should_send', true, $event, $item ) ) {
				return false;
			}
			$to = self::notify_recipients();
			if ( 'entered' === $event && '' !== self::verified_email() ) {
				$to[] = strtolower( self::verified_email() );
			}
			foreach ( (array) ( $ctx['also'] ?? array() ) as $extra ) {
				if ( is_email( $extra ) ) {
					$to[] = strtolower( (string) $extra );
				}
			}
			$to = array_values( array_unique( $to ) );
			if ( ! $to ) {
				return false;
			}
			$via   = array(
				'code'   => __( 'a backup code', 'country-asn-block' ),
				'email'  => __( 'a code e-mailed to the verified address', 'country-asn-block' ),
				'rescue' => __( 'the one-click emergency link and a code', 'country-asn-block' ),
			);
			$pass  = array(
				'ip'     => __( 'Its IP address is let through for 24 hours.', 'country-asn-block' ),
				'cookie' => __( 'No visitor address could be detected (IP detection is broken), so only that browser is let through, for 24 hours.', 'country-asn-block' ),
				'pause'  => __( 'Blocking is paused for the whole site for 60 minutes; it resumes by itself.', 'country-asn-block' ),
			);
			$texts = array(
				'page-opened'    => array( __( 'Your emergency sign-in page was opened', 'country-asn-block' ), __( 'Somebody opened your secret emergency sign-in page.', 'country-asn-block' ) ),
				'email-changed'  => array( __( 'The e-mail address for emergency sign-in codes was changed', 'country-asn-block' ), sprintf( /* translators: 1: old address, 2: new address */ __( 'Emergency sign-in codes now go to %2$s instead of %1$s. This was confirmed in WordPress with a code sent to the new address. If you did not do this, log in, check your administrators and change the address back on the Emergency login tab.', 'country-asn-block' ), (string) ( $ctx['old'] ?? '' ), (string) ( $ctx['new'] ?? '' ) ) ),
				'email-removed'  => array( __( 'The e-mail address for emergency sign-in codes was removed', 'country-asn-block' ), sprintf( /* translators: %s: old address */ __( 'Emergency sign-in codes are no longer sent to %s; only backup codes work now. If you did not do this, log in and verify an address again on the Emergency login tab.', 'country-asn-block' ), (string) ( $ctx['old'] ?? '' ) ) ),
				'code-limit'     => array( __( 'Daily limit of emergency sign-in codes reached', 'country-asn-block' ), __( 'Your emergency page has sent the most sign-in codes it sends in one day. Somebody may be using your secret link. Until tomorrow, only backup codes work. Create a new secret link (Emergency login tab) if this was not you.', 'country-asn-block' ) ),
				'code-requested' => array( __( 'A sign-in code was requested on your emergency page', 'country-asn-block' ), ( empty( $ctx['matched'] ) ? __( 'Somebody asked for an e-mailed sign-in code, but typed an e-mail address that is NOT the verified one. No code was sent.', 'country-asn-block' ) : __( 'Somebody asked for an e-mailed sign-in code with the verified address. The code was sent to the verified address only.', 'country-asn-block' ) ) . "\n" . sprintf( /* translators: %s: e-mail address typed on the page */ __( 'Address typed on the page: %s', 'country-asn-block' ), (string) ( $ctx['typed'] ?? '' ) ) ),
				'entered'        => array( __( 'Someone entered your site through the emergency sign-in', 'country-asn-block' ), sprintf( /* translators: %s: method */ __( 'The emergency sign-in was used with %s.', 'country-asn-block' ), $via[ $ctx['via'] ?? 'code' ] ?? $via['code'] ) . ' ' . ( $pass[ $ctx['pass'] ?? 'ip' ] ?? '' ) . ' ' . __( 'The WordPress password is still needed to log in.', 'country-asn-block' ) ),
				'locked'         => array( __( 'Emergency sign-in closed after wrong codes', 'country-asn-block' ), __( 'Too many wrong codes were typed on your emergency sign-in page during the last hour. The page refuses codes from that address for one hour; other addresses are not locked.', 'country-asn-block' ) ),
				'test'           => array( __( 'Test notification', 'country-asn-block' ), __( 'This is a test of the emergency notices of Country & ASN Block. Nothing happened on your site.', 'country-asn-block' ) ),
			);
			if ( ! empty( $ctx['rescue'] ) ) {
				$texts['page-opened'] = array( __( 'Your one-click emergency link was opened', 'country-asn-block' ), __( 'Somebody opened the one-click emergency link that was e-mailed to you. Nothing changes unless a backup code or an e-mailed code is entered.', 'country-asn-block' ) );
			}
			if ( ! isset( $texts[ $event ] ) ) {
				return false;
			}
			$ip    = (string) $item['ip'];
			$raw   = (string) $item['raw'];
			$when  = (int) $item['time'];
			$tz    = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : 'UTC';
			$lines = array(
				$texts[ $event ][1],
				'',
				/* translators: 1: site name, 2: site address */
				sprintf( __( 'Site: %1$s (%2$s)', 'country-asn-block' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), home_url( '/' ) ),
				/* translators: 1: date and time in the site's time zone, 2: time zone, 3: UTC date and time */
				sprintf( __( 'Time: %1$s (%2$s) = %3$s UTC', 'country-asn-block' ), wp_date( 'Y-m-d H:i:s', $when ), $tz, gmdate( 'Y-m-d H:i:s', $when ) ),
				/* translators: %s: IP address */
				sprintf( __( 'IP address: %s', 'country-asn-block' ), '' !== $ip ? $ip : __( '(not detected)', 'country-asn-block' ) ),
			);
			if ( '' !== $raw && $raw !== $ip ) {
				/* translators: %s: IP address */
				$lines[] = sprintf( __( 'Connection address (as the server sees it): %s', 'country-asn-block' ), $raw );
			}
			if ( 'test' !== $event ) {
				/* translators: %s: browser identification (User-Agent) */
				$lines[] = sprintf( __( 'Browser: %s', 'country-asn-block' ), (string) $item['ua'] );
				$lines[] = '';
				$lines[] = __( 'If this was not you: log in, open Country Block → Emergency login, remove the devices let through, create a new secret link and new backup codes, and change your WordPress password.', 'country-asn-block' );
			}
			// One e-mail per recipient: administrators do not see each other's addresses.
			$sent = false;
			foreach ( $to as $one ) {
				$sent = self::mail( $one, $texts[ $event ][0], implode( "\n", $lines ) ) || $sent;
			}
			return $sent;
		} catch ( \Throwable $e ) {
			return false; // A notice must never break the emergency sign-in.
		}
	}

	// ------------------------------------------------------------------
	// Letting a device through.
	// ------------------------------------------------------------------

	/**
	 * Addresses let through by the door that have not expired.
	 *
	 * @return array<int,array{cidr:string,until:int,via:string}>
	 */
	public static function allowed() {
		$now  = time();
		$rows = (array) ( Settings::state()['door_allow'] ?? array() );
		return array_values(
			array_filter(
				$rows,
				static function ( $r ) use ( $now ) {
					return is_array( $r ) && ! empty( $r['cidr'] ) && (int) ( $r['until'] ?? 0 ) > $now;
				}
			)
		);
	}

	/**
	 * Browser passes (signed cookie) that have not expired.
	 *
	 * @return array<int,array{id:string,until:int,via:string,created:int,ua:string}>
	 */
	public static function passes() {
		$now = time();
		return array_values(
			array_filter(
				(array) ( Settings::state()['door_passes'] ?? array() ),
				static function ( $p ) use ( $now ) {
					return is_array( $p ) && ! empty( $p['id'] ) && (int) ( $p['until'] ?? 0 ) > $now;
				}
			)
		);
	}

	/**
	 * Secret key for signing browser passes (random, kept in the plugin's state).
	 *
	 * @return string
	 */
	private static function pass_key() {
		$k = (string) ( Settings::state()['door_pass_key'] ?? '' );
		if ( strlen( $k ) < 64 ) {
			$k = bin2hex( random_bytes( 32 ) );
			if ( ! Settings::update_state( array( 'door_pass_key' => $k ) ) ) {
				return ''; // A key that is not stored could never check the pass (2.0.2, B-02).
			}
		}
		return $k;
	}

	/**
	 * Give THIS browser a 24-hour pass (when no visitor address can be
	 * detected, audit F-01). Cookie value: id.until.HMAC; only a hash of the
	 * id is stored, so a database copy cannot forge or reuse a pass. The pass
	 * only gets past the blocking; it never logs anyone in.
	 *
	 * @param string $via code|email.
	 * @return bool
	 */
	private static function issue_cookie_pass( $via ) {
		if ( headers_sent() ) {
			return false;
		}
		$key = self::pass_key();
		if ( '' === $key ) {
			return false;
		}
		$id     = bin2hex( random_bytes( 16 ) );
		$until  = time() + self::ALLOW_TTL;
		$sig    = hash_hmac( 'sha256', $id . '|' . $until, $key );
		$rows   = self::passes();
		$rows[] = array(
			'id'      => hash( 'sha256', $id ),
			'until'   => $until,
			'via'     => $via,
			'created' => time(),
			'ua'      => self::client_ua(),
		);
		if ( ! Settings::update_state( array( 'door_passes' => array_slice( $rows, -10 ) ) ) ) {
			return false; // No cookie for a pass that is not stored (2.0.2, B-02).
		}
		return setcookie(
			self::PASS_COOKIE,
			$id . '.' . $until . '.' . $sig,
			array(
				'expires'  => $until,
				'path'     => '/',
				'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? (string) COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Does this request carry a valid, unexpired, not revoked browser pass?
	 * Runs in Blocker::run_early() (only the state option is read).
	 *
	 * @return bool
	 */
	public static function cookie_pass_valid() {
		$v = isset( $_COOKIE[ self::PASS_COOKIE ] ) ? sanitize_text_field( wp_unslash( (string) $_COOKIE[ self::PASS_COOKIE ] ) ) : '';
		if ( ! preg_match( '/^([a-f0-9]{32})\.(\d{9,11})\.([a-f0-9]{64})$/', $v, $m ) || (int) $m[2] <= time() ) {
			return false;
		}
		$key = (string) ( Settings::state()['door_pass_key'] ?? '' );
		if ( strlen( $key ) < 64 || ! hash_equals( hash_hmac( 'sha256', $m[1] . '|' . $m[2], $key ), $m[3] ) ) {
			return false;
		}
		$id = hash( 'sha256', $m[1] );
		foreach ( self::passes() as $p ) {
			if ( hash_equals( (string) $p['id'], $id ) && (int) $p['until'] === (int) $m[2] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Let the current visitor through for 24 hours: by IP address when one is
	 * detected, otherwise by a signed cookie in this browser (audit F-01).
	 * The caller uses up the code only when this did not fail.
	 *
	 * @param string $via code|email.
	 * @return array{type:string,ip:string} type ip|cookie|fail.
	 */
	public static function grant( $via ) {
		$res  = Client_Ip::resolve( null, Settings::all() );
		$ip   = 'rejected' === $res['status'] ? '' : (string) $res['ip'];
		$cidr = '' !== $ip ? (string) Ip_Utils::normalize_cidr( $ip ) : '';
		$out  = array(
			'type' => 'fail',
			'ip'   => '',
		);
		if ( '' !== $cidr ) {
			$until  = time() + self::ALLOW_TTL;
			$rows   = array_filter(
				self::allowed(),
				static function ( $r ) use ( $cidr ) {
					return $r['cidr'] !== $cidr;
				}
			);
			$rows[] = array(
				'cidr'  => $cidr,
				'until' => $until,
				'via'   => $via,
			);
			// 2.0.2 (QA 2.0.1, B-02): the pass counts only when it is stored;
			// otherwise 'fail', so the code is NOT used up and the page says so.
			if ( Settings::update_state( array( 'door_allow' => array_slice( array_values( $rows ), -10 ) ) ) ) {
				// Server-level rules: write the new list now (the root service
				// applies it within seconds) and once more when the pass expires.
				if ( Settings::get( 'server_rules_auto' ) && Lookup::available() ) {
					Server_Rules::generate();
					wp_schedule_single_event( $until + MINUTE_IN_SECONDS, 'casnb_regenerate_rules' );
				}
				$out = array(
					'type' => 'ip',
					'ip'   => $ip,
				);
			}
		} elseif ( self::issue_cookie_pass( $via ) ) {
			$out['type'] = 'cookie';
		}
		if ( 'fail' === $out['type'] ) {
			self::log( 'grant-failed' );
			return $out;
		}
		Settings::update_state(
			array(
				'door_used' => array(
					'time' => time(),
					'ip'   => $out['ip'],
					'raw'  => self::raw_remote(),
					'via'  => $via,
					'pass' => $out['type'],
				),
			)
		);
		self::log( 'used-' . $via );
		self::notify(
			'entered',
			array(
				'via'  => $via,
				'pass' => $out['type'],
			)
		);
		return $out;
	}

	/**
	 * Remove an address the door let through.
	 *
	 * @param string $cidr CIDR.
	 * @return bool False when it could not be saved (2.0.2, B-02).
	 */
	public static function revoke( $cidr ) {
		$rows = array_values(
			array_filter(
				self::allowed(),
				static function ( $r ) use ( $cidr ) {
					return $r['cidr'] !== $cidr;
				}
			)
		);
		if ( ! Settings::update_state( array( 'door_allow' => $rows ) ) ) {
			return false;
		}
		if ( Settings::get( 'server_rules_auto' ) && ! wp_next_scheduled( 'casnb_regenerate_rules' ) ) {
			wp_schedule_single_event( time(), 'casnb_regenerate_rules' );
		}
		return true;
	}

	/**
	 * Remove a browser pass (by its stored id hash).
	 *
	 * @param string $id Stored id hash.
	 * @return bool False when it could not be saved (2.0.2, B-02).
	 */
	public static function revoke_pass( $id ) {
		$rows = array_values(
			array_filter(
				self::passes(),
				static function ( $p ) use ( $id ) {
					return ! hash_equals( (string) $p['id'], (string) $id );
				}
			)
		);
		return Settings::update_state( array( 'door_passes' => $rows ) );
	}

	/**
	 * Remove every pass (addresses and browsers). Called when a new secret
	 * link or new backup codes are created (audit P-02.6).
	 *
	 * @return bool False when it could not be saved (2.0.2, B-02); then
	 *              revoke_all_failed() tells the administrator page.
	 */
	public static function revoke_all() {
		$had                 = (bool) self::allowed();
		$ok                  = Settings::update_state(
			array(
				'door_allow'  => array(),
				'door_passes' => array(),
			)
		);
		self::$revoke_failed = ! $ok;
		if ( ! $ok ) {
			return false;
		}
		if ( $had && Settings::get( 'server_rules_auto' ) && ! wp_next_scheduled( 'casnb_regenerate_rules' ) ) {
			wp_schedule_single_event( time(), 'casnb_regenerate_rules' );
		}
		return true;
	}

	/**
	 * Did the last revoke_all() in this request fail (2.0.2, B-02)? A new
	 * link or new codes were then made, but the passes given before stay
	 * valid until they expire (at most 24 hours), and the page says so.
	 *
	 * @var bool
	 */
	private static $revoke_failed = false;

	/**
	 * See $revoke_failed.
	 *
	 * @return bool
	 */
	public static function revoke_all_failed() {
		return self::$revoke_failed;
	}

	// ------------------------------------------------------------------
	// The page.
	// ------------------------------------------------------------------

	/**
	 * Called first in Blocker::run_early(). When the request carries the right
	 * token, the page is handled on plugins_loaded (wp_mail() and the hash
	 * keys exist from then on) and no rule is applied to this request.
	 *
	 * @return bool True when this request is the door.
	 */
	public static function take_over() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the secret token is the authentication.
		$token = isset( $_GET[ self::ARG ] ) && is_string( $_GET[ self::ARG ] ) ? preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_GET[ self::ARG ] ) ) ) : '';
		if ( '' === $token || ! self::token_valid( $token ) ) {
			return false; // Unknown token: an ordinary request (no hint that a door exists).
		}
		self::$token = $token;
		add_action( 'after_setup_theme', array( __CLASS__, 'handle' ), PHP_INT_MIN );
		return true;
	}

	/**
	 * The one-click emergency link with a valid token: show the code form on
	 * plugins_loaded (wp_mail() and the hash keys exist from then on).
	 *
	 * @param string $token Valid link token.
	 * @return void
	 */
	public static function take_over_rescue( $token ) {
		self::$rescue = (string) $token;
		add_action( 'after_setup_theme', array( __CLASS__, 'handle' ), PHP_INT_MIN );
	}

	/**
	 * Let the visitor in after a correct code: a 24-hour pass on the secret
	 * sign-in page, a 60-minute pause on the one-click emergency link.
	 *
	 * @param string $via code|email.
	 * @return array{type:string,ip:string}
	 */
	private static function let_in( $via ) {
		if ( '' !== self::$rescue ) {
			return Rescue::token_valid( self::$rescue ) ? Rescue::pause_now( $via ) : array(
				'type' => 'fail',
				'ip'   => '',
			);
		}
		return self::grant( $via );
	}

	/**
	 * Show the page or process its form, then stop.
	 *
	 * @return void
	 */
	public static function handle() {
		if ( '' === self::$token && '' === self::$rescue ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'Referrer-Policy: no-referrer' );
			header( 'X-Frame-Options: DENY' );
			header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'" );
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by cache plugins.
		}
		if ( 'HEAD' === $method ) {
			exit;
		}
		$msg   = '';
		$kind  = 'info';
		$sent  = false;
		$panel = '' !== self::verified_email() ? 'email' : 'code';
		if ( 'GET' === $method ) {
			self::set_requester_cookie();
			// Opening the page is recorded and the administrator is told
			// (owner's request 15:26). A re-shown form after POST is not.
			self::log( '' !== self::$rescue ? 'rescue-opened' : 'page-opened' );
			self::notify( 'page-opened', array( 'rescue' => '' !== self::$rescue ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the secret token in the URL is the authentication; a nonce would need a session the blocked owner does not have.
		if ( 'POST' === $method ) {
			$do = isset( $_POST['casnb_do'] ) ? sanitize_key( wp_unslash( $_POST['casnb_do'] ) ) : '';
			if ( 'send' === $do ) {
				self::set_requester_cookie(); // For the next request (QA 1.2.2, S-03.3).
			}
			if ( in_array( $do, array( 'code', 'otp' ), true ) && self::locked_until() ) {
				$kind = 'error';
				/* translators: %s: time */
				$msg = sprintf( __( 'Too many wrong codes. This page refuses codes from your address until %s (server time). Then try again.', 'country-asn-block' ), wp_date( 'H:i', self::locked_until() ) );
			} elseif ( 'code' === $do ) {
				$panel = 'code';
				$typed = isset( $_POST['casnb_code'] ) ? sanitize_textarea_field( wp_unslash( $_POST['casnb_code'] ) ) : '';
				$hash  = self::find_any_code( $typed );
				if ( null !== $hash ) {
					$granted = self::let_in( 'code' );
					if ( 'fail' !== $granted['type'] ) {
						self::consume_code( $hash ); // Only now: the pass is stored.
						self::success( $granted );
					}
					$kind = 'error';
					$msg  = __( 'The code is correct, but the pass could not be stored. The code was NOT used up. Reload the page and try again.', 'country-asn-block' );
				} else {
					self::fail( 'code' );
					$kind = 'error';
					$msg  = __( 'None of these backup codes is valid (or they were already used).', 'country-asn-block' );
					if ( self::has_legacy_codes() ) {
						// QA 1.2.2, M-03 (says nothing about the codes themselves).
						$msg .= ' ' . __( 'If your codes were made before version 1.2.2, paste one code at a time.', 'country-asn-block' );
					}
				}
			} elseif ( 'send' === $do ) {
				$panel  = 'email';
				$typed  = isset( $_POST['casnb_email'] ) ? sanitize_email( wp_unslash( $_POST['casnb_email'] ) ) : '';
				$result = self::send_login_code( $typed );
				$kind   = $result[0] ? 'ok' : 'error';
				$msg    = $result[1];
				$sent   = $result[0];
			} elseif ( 'otp' === $do ) {
				$panel = 'email';
				$typed = isset( $_POST['casnb_otp'] ) ? sanitize_text_field( wp_unslash( $_POST['casnb_otp'] ) ) : '';
				$check = self::check_login_otp( $typed );
				if ( true === $check ) {
					$granted = self::let_in( 'email' );
					if ( 'fail' !== $granted['type'] ) {
						self::consume_login_otp();
						self::success( $granted );
					}
					$kind = 'error';
					$msg  = __( 'The code is correct, but the pass could not be stored. The code was NOT used up. Reload the page and try again.', 'country-asn-block' );
				} else {
					self::fail( 'otp' );
					$kind = 'error';
					$msg  = 'expired' === $check ? __( 'No code was requested from this browser in the last 10 minutes. Ask for a new code here.', 'country-asn-block' ) : ( 'tries' === $check ? __( 'Too many wrong tries for this code. Send a new code.', 'country-asn-block' ) : __( 'Wrong code. Check the e-mail and try again.', 'country-asn-block' ) );
				}
			}
		}
		// phpcs:enable
		self::render( $msg, $kind, $panel, $sent );
	}

	/**
	 * E-mail a sign-in code when the typed address is the verified one.
	 *
	 * The answer is the same whether or not the address matches, so the page
	 * does not reveal the verified address. Requests are limited per visitor
	 * address (one a minute, 5 an hour), so somebody else holding the link
	 * cannot use up the owner's requests (audit F-09). Each code belongs to
	 * the visitor who asked for it (QA 1.2.1, N-02). At most 50 real codes are
	 * sent a day; above that the page says so. A wrong address is not a wrong
	 * code and does not count toward the lock. Every request is notified.
	 *
	 * @param string $typed Address typed on the page.
	 * @return array{0:bool,1:string} Whether the code form should be shown, message.
	 */
	public static function send_login_code( $typed ) {
		$email = self::verified_email();
		if ( '' === $email ) {
			return array( false, __( 'No e-mail address was verified for emergency sign-in. Use a backup code.', 'country-asn-block' ) );
		}
		if ( ! is_email( $typed ) ) {
			return array( false, __( 'Enter the e-mail address you verified in the plugin.', 'country-asn-block' ) );
		}
		$d     = self::data();
		$key   = self::ip_key();
		$sends = (array) ( $d['login_sends'] ?? array() );
		$mine  = isset( $sends[ $key ] ) && is_array( $sends[ $key ] ) ? $sends[ $key ] : array();
		$wait  = self::send_wait( $mine );
		if ( $wait ) {
			/* translators: %d: seconds */
			return array( false, sprintf( __( 'A code was requested a moment ago. You can ask for another one in %d seconds.', 'country-asn-block' ), $wait ) );
		}
		// Daily limit of real code e-mails reached: say so to everybody (before
		// the address is compared, so the answer does not reveal it).
		$day = array_values(
			array_filter(
				array_map( 'intval', (array) ( $d['codes_mailed'] ?? array() ) ),
				static function ( $t ) {
					return $t > time() - DAY_IN_SECONDS;
				}
			)
		);
		if ( count( $day ) >= self::CODE_MAILS_DAY ) {
			self::log( 'code-limit' );
			if ( (int) ( $d['limit_mailed'] ?? 0 ) < time() - DAY_IN_SECONDS ) {
				self::save( array( 'limit_mailed' => time() ) );
				self::notify( 'code-limit' );
			}
			/* translators: %d: number of e-mails */
			return array( false, sprintf( __( 'This site has already sent %d sign-in codes today, the most it sends in one day (protection against abuse of the link). Use a backup code, or try again tomorrow.', 'country-asn-block' ), self::CODE_MAILS_DAY ) );
		}
		$mine[]        = time();
		$sends         = array_filter(
			$sends,
			static function ( $v ) {
				return is_array( $v ) && max( array_map( 'intval', $v ) ) > time() - DAY_IN_SECONDS;
			}
		);
		$sends[ $key ] = array_slice( $mine, -10 );
		self::save( array( 'login_sends' => array_slice( $sends, -100, null, true ) ) );
		$matched = strtolower( $typed ) === strtolower( $email );
		self::log( $matched ? 'code-requested' : 'code-requested-wrong-email' );
		self::notify(
			'code-requested',
			array(
				'matched' => $matched,
				'typed'   => $typed,
			)
		);
		/* translators: %s: the e-mail address the visitor typed */
		$answer = sprintf( __( 'If %s is the verified address, a 6-digit code is on its way. It is valid for 10 minutes. Type it below.', 'country-asn-block' ), $typed );
		if ( ! $matched ) {
			return array( true, $answer );
		}
		$day[]                         = time();
		$code                          = self::six_digits();
		$otps                          = self::live_otps();
		$otps[ self::requester_key() ] = array(
			'hash'    => self::otp_hash( 'login', $email, $code ),
			'expires' => time() + self::OTP_TTL,
			'tries'   => 0,
		);
		self::save(
			array(
				'otps'         => array_slice( $otps, -30, null, true ),
				'otp'          => array(), // 1.2.1 kept one code for everybody.
				'codes_mailed' => $day,
			)
		);
		self::log( 'code-sent' );
		self::mail(
			$email,
			__( 'Your emergency sign-in code', 'country-asn-block' ),
			/* translators: %s: 6-digit code */
			sprintf( __( 'Your emergency sign-in code is: %s', 'country-asn-block' ), $code ) . "\n\n"
			/* translators: %s: IP address */
			. sprintf( __( 'It is valid for 10 minutes and works once. It was requested from the address %s.', 'country-asn-block' ), '' !== Client_Ip::get() ? Client_Ip::get() : self::raw_remote() ) . "\n"
			/* translators: 1: date and time, 2: time zone, 3: UTC date and time */
			. sprintf( __( 'Time: %1$s (%2$s) = %3$s UTC', 'country-asn-block' ), wp_date( 'Y-m-d H:i:s' ), function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : 'UTC', gmdate( 'Y-m-d H:i:s' ) ) . "\n"
			/* translators: %s: browser identification (User-Agent) */
			. sprintf( __( 'Browser: %s', 'country-asn-block' ), self::client_ua() ) . "\n"
			. __( 'If you did not ask for it, somebody has your secret link: create a new link in WordPress → Country Block → Emergency login.', 'country-asn-block' )
		);
		return array( true, $answer );
	}

	/**
	 * Correct code and stored pass: say exactly what was granted and show the
	 * way to the login (audit F-01/F-14: no "(?)", no promise that was not kept).
	 *
	 * @param array{type:string,ip:string} $granted Result of grant().
	 * @return void
	 */
	private static function success( array $granted ) {
		$server = Settings::get( 'server_rules_auto' );
		$body   = '<div class="ok-icon" aria-hidden="true">✓</div>'
			. '<h1>' . esc_html__( 'You are let through', 'country-asn-block' ) . '</h1>';
		if ( 'pause' === $granted['type'] ) {
			/* translators: %s: time */
			$body .= '<p>' . esc_html( sprintf( __( 'Blocking is paused for the whole site until %s (60 minutes). It resumes by itself. This link is now used up.', 'country-asn-block' ), wp_date( 'H:i', (int) $granted['until'] ) ) ) . '</p>'
				. '<p>' . esc_html__( 'Log in now with your normal WordPress user name and password and fix the rule that blocked you before the pause ends. To keep a way in, create new emergency access afterwards.', 'country-asn-block' ) . '</p>'
				. '<a class="btn" href="' . esc_url( self::login_url() ) . '">' . esc_html__( 'Continue to the WordPress login', 'country-asn-block' ) . '</a>'
				. '<p class="small">' . esc_html__( 'Forgot the password? Use "Lost your password?" on the login page.', 'country-asn-block' ) . '</p>';
			self::page( __( 'Emergency link', 'country-asn-block' ), $body );
		}
		if ( 'ip' === $granted['type'] ) {
			/* translators: %s: IP address */
			$body .= '<p>' . esc_html( sprintf( __( 'This device (%s) may now open the whole site for 24 hours, including the login page.', 'country-asn-block' ), $granted['ip'] ) ) . '</p>';
		} else {
			$body .= '<p>' . esc_html__( 'This browser may now open the whole site for 24 hours, including the login page.', 'country-asn-block' ) . '</p>'
				. '<p class="msg info">' . esc_html__( 'The site cannot detect visitor addresses right now (IP detection is broken, usually a proxy or CDN setting), which is probably why you were blocked. The pass is stored in this browser only. After logging in, fix it under Country Block → IP detection.', 'country-asn-block' ) . '</p>';
		}
		$body .= '<p>' . esc_html__( 'Now log in with your normal WordPress user name and password. Then fix the rule that blocked you.', 'country-asn-block' ) . '</p>'
			. '<a class="btn" href="' . esc_url( self::login_url() ) . '">' . esc_html__( 'Continue to the WordPress login', 'country-asn-block' ) . '</a>'
			. ( $server && 'ip' === $granted['type'] ? '<p class="small">' . esc_html__( 'Server-level rules are on: if the login page says "Forbidden", wait one minute and reload it.', 'country-asn-block' ) . '</p>' : '' )
			. '<p class="small">' . esc_html__( 'Forgot the password? Use "Lost your password?" on the login page.', 'country-asn-block' ) . '</p>';
		self::page( __( 'Emergency sign-in', 'country-asn-block' ), $body );
	}

	/**
	 * The sign-in screen.
	 *
	 * @param string $msg   Message.
	 * @param string $kind  info|ok|error.
	 * @param string $panel code|email (which tab is open).
	 * @param bool   $sent  A code was just requested: show the code field.
	 * @return void
	 */
	private static function render( $msg, $kind, $panel, $sent = false ) {
		$email  = self::verified_email();
		$action = esc_url( '' !== self::$rescue ? Rescue::url( self::$rescue ) : self::url( self::$token ) );
		$locked = self::locked_until();
		if ( $locked && '' === $msg ) {
			$kind = 'error';
			/* translators: %s: time */
			$msg = sprintf( __( 'Too many wrong codes. This page refuses codes from your address until %s (server time). Then try again.', 'country-asn-block' ), wp_date( 'H:i', $locked ) );
		}
		$out = '<div class="shield" aria-hidden="true"><svg viewBox="0 0 24 24" width="40" height="40"><path fill="currentColor" d="M12 2 4 5v6c0 5 3.4 9.7 8 11 4.6-1.3 8-6 8-11V5l-8-3zm0 6a2 2 0 0 1 1 3.7V15h-2v-3.3A2 2 0 0 1 12 8z"/></svg></div>'
			. '<h1>' . ( '' !== self::$rescue ? esc_html__( 'Emergency link', 'country-asn-block' ) : esc_html__( 'Emergency sign-in', 'country-asn-block' ) ) . '</h1>'
			. '<p class="lead">' . ( '' !== self::$rescue
				? esc_html__( 'Blocked from your own site? Prove it is you with one code. Blocking is then paused for the whole site for 60 minutes and you log in to WordPress as usual. Nothing changes without a code.', 'country-asn-block' )
				: esc_html__( 'Blocked from your own site? Prove it is you with one code. Your device is then let through for 24 hours and you log in to WordPress as usual.', 'country-asn-block' ) ) . '</p>';
		if ( '' !== $msg ) {
			$out .= '<div class="msg ' . esc_attr( $kind ) . '" role="' . ( 'error' === $kind ? 'alert' : 'status' ) . '">' . esc_html( $msg ) . '</div>';
		}
		// Exactly what happens, before the form (audit F-06, owner 15:26).
		$out .= '<p class="notice-line">' . esc_html__( 'Opening this page, asking for a code and signing in are each e-mailed to the site administrator, with your IP address, browser and time.', 'country-asn-block' ) . '</p>';
		if ( ! $locked ) {
			$otp_form = '<form method="post" action="' . $action . '" class="row"><input type="hidden" name="casnb_do" value="otp">'
				. '<label for="otp">' . esc_html__( '2. The 6-digit code from the e-mail', 'country-asn-block' ) . '</label>'
				. '<input id="otp" name="casnb_otp" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" placeholder="123456" required dir="ltr"' . ( $sent ? ' autofocus' : '' ) . '>'
				. '<button class="btn" type="submit">' . esc_html__( 'Check the code', 'country-asn-block' ) . '</button></form>';
			$out     .= '<div class="tabs">'
				. '<input type="radio" name="t" id="t-email" ' . checked( 'email', $panel, false ) . '><label for="t-email">' . esc_html__( 'Send me a code', 'country-asn-block' ) . '</label>'
				. '<input type="radio" name="t" id="t-code" ' . checked( 'code', $panel, false ) . '><label for="t-code">' . esc_html__( 'Enter backup codes', 'country-asn-block' ) . '</label>'
				. '<section class="p p-email">';
			if ( '' !== $email ) {
				$out .= '<form method="post" action="' . $action . '" class="row"><input type="hidden" name="casnb_do" value="send">'
					. '<label for="mail">' . esc_html__( '1. Your verified e-mail address', 'country-asn-block' ) . '</label>'
					. '<input id="mail" class="mail" type="email" name="casnb_email" autocomplete="email" required dir="ltr" placeholder="name@example.com">'
					. '<button class="btn ghost" type="submit">' . esc_html__( 'Send code', 'country-asn-block' ) . '</button>'
					. '<p class="small">' . esc_html__( 'Only the address verified in the plugin receives a code. The code is valid for 10 minutes and works once.', 'country-asn-block' ) . '</p></form>';
				$out .= $sent ? $otp_form : '<details><summary>' . esc_html__( 'I already have a code', 'country-asn-block' ) . '</summary>' . $otp_form . '</details>';
			} else {
				$out .= '<p>' . esc_html__( 'No e-mail address was verified for emergency sign-in on this site. Use a backup code.', 'country-asn-block' ) . '</p>';
			}
			$out .= '</section><section class="p p-code">'
				. '<form method="post" action="' . $action . '" class="row"><input type="hidden" name="casnb_do" value="code">'
				. '<label for="code">' . esc_html__( 'Paste your backup codes', 'country-asn-block' ) . '</label>'
				. '<textarea id="code" name="casnb_code" rows="5" autocomplete="off" autocapitalize="characters" spellcheck="false" required dir="ltr" placeholder="ABCD-EFGH-JKMN&#10;PQRS-TUVW-XY23&#10;…"></textarea>'
				. '<div class="hint"><strong>' . esc_html__( 'How to paste:', 'country-asn-block' ) . '</strong> ' . esc_html__( 'one code per line, exactly as saved, for example:', 'country-asn-block' )
				. '<pre dir="ltr">ABCD-EFGH-JKMN' . "\n" . 'PQRS-TUVW-XY23</pre>'
				. esc_html__( 'You may paste one code or the whole saved list (up to 10). Dashes, spaces and small letters do not matter. Only ONE matching code is used up; the others stay valid.', 'country-asn-block' ) . '</div>'
				. '<button class="btn" type="submit">' . esc_html__( 'Use backup code', 'country-asn-block' ) . '</button></form>'
				. '</section></div>';
		}
		$out .= '<p class="foot">' . esc_html__( 'Country & ASN Block · emergency access', 'country-asn-block' ) . '</p>';
		self::page( __( 'Emergency sign-in', 'country-asn-block' ), $out );
	}

	/**
	 * Print a standalone page and stop.
	 *
	 * @param string $title Title.
	 * @param string $body  Escaped HTML.
	 * @return void
	 */
	private static function page( $title, $body ) {
		$locale = function_exists( 'get_locale' ) ? get_locale() : 'en_US';
		$rtl    = function_exists( 'is_rtl' ) && is_rtl();
		$site   = get_bloginfo( 'name' );
		$css    = ':root{color-scheme:light}*{box-sizing:border-box}'
			. 'body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#0f172a;background:radial-gradient(1200px 600px at 10% -10%,#3b82f6 0,transparent 60%),radial-gradient(900px 500px at 110% 110%,#14b8a6 0,transparent 55%),#0b1220}'
			. 'main{width:100%;max-width:440px;background:#fff;border-radius:20px;padding:36px 32px 26px;box-shadow:0 30px 80px rgba(0,0,0,.45),0 0 0 1px rgba(255,255,255,.06)}'
			. '.site{font-size:13px;letter-spacing:.06em;text-transform:uppercase;color:#64748b;margin:0 0 18px;text-align:center}'
			. '.shield{width:72px;height:72px;margin:0 auto 14px;border-radius:20px;display:grid;place-items:center;color:#fff;background:linear-gradient(135deg,#2563eb,#0d9488);box-shadow:0 10px 24px rgba(37,99,235,.35)}'
			. '.ok-icon{width:72px;height:72px;margin:0 auto 14px;border-radius:50%;display:grid;place-items:center;color:#fff;font-size:38px;background:linear-gradient(135deg,#16a34a,#0d9488)}'
			. 'h1{font-size:24px;margin:0 0 8px;text-align:center}.lead{color:#475569;text-align:center;margin:0 0 20px}'
			. '.notice-line{font-size:14px;color:#334155;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:8px 12px;margin:0 0 16px}.msg{border-radius:12px;padding:12px 14px;margin:0 0 18px;font-size:15px}.msg.error{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}.msg.ok{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}.msg.info{background:#eff6ff;color:#1e3a8a;border:1px solid #bfdbfe}'
			. '.tabs{display:flex;flex-wrap:wrap;gap:0}.tabs>input{position:absolute;opacity:0;pointer-events:none}'
			. '.tabs>label{flex:1;text-align:center;padding:10px 8px;cursor:pointer;font-weight:600;color:#64748b;background:#f1f5f9;border:1px solid #e2e8f0}'
			. '.tabs>label:first-of-type{border-radius:12px 0 0 12px}.tabs>label:last-of-type{border-radius:0 12px 12px 0}'
			. '[dir=rtl] .tabs>label:first-of-type{border-radius:0 12px 12px 0}[dir=rtl] .tabs>label:last-of-type{border-radius:12px 0 0 12px}'
			. '#t-email:checked+label,#t-code:checked+label{background:#fff;color:#1d4ed8;border-color:#93c5fd;box-shadow:inset 0 -3px 0 #2563eb}'
			. '.tabs>input:focus-visible+label{outline:3px solid #93c5fd;outline-offset:2px}'
			. '.p{display:none;width:100%;padding-top:18px}#t-email:checked~.p-email,#t-code:checked~.p-code{display:block}'
			. 'form{margin:0 0 12px}.row label{display:block;font-weight:600;margin:4px 0 6px}'
			. 'input[name=casnb_otp],input[name=casnb_code]{width:100%;font:600 22px/1.2 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;letter-spacing:.14em;text-align:center;padding:14px;border:2px solid #cbd5e1;border-radius:12px;margin:0 0 12px;text-transform:uppercase}'
			. 'textarea[name=casnb_code]{width:100%;font:600 18px/1.5 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;letter-spacing:.08em;padding:12px 14px;border:2px solid #cbd5e1;border-radius:12px;margin:0 0 10px;text-transform:uppercase;resize:vertical}'
			. 'input.mail{width:100%;font-size:17px;padding:13px 14px;border:2px solid #cbd5e1;border-radius:12px;margin:0 0 12px}'
			. '.hint{font-size:14px;color:#334155;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:12px;padding:10px 12px;margin:0 0 14px}.hint pre{margin:6px 0;font:600 14px/1.5 ui-monospace,Menlo,Consolas,monospace;color:#1e3a8a}'
			. 'details{margin-top:6px}summary{cursor:pointer;color:#1d4ed8;font-weight:600;margin:0 0 10px}'
			. 'input:focus,textarea:focus{outline:none;border-color:#2563eb;box-shadow:0 0 0 4px rgba(37,99,235,.18)}'
			. '.btn{display:block;width:100%;text-align:center;text-decoration:none;font-family:inherit;font-weight:600;font-size:16px;line-height:1.2;padding:14px 16px;border-radius:12px;border:0;cursor:pointer;color:#fff;background:linear-gradient(135deg,#2563eb,#1d4ed8);box-shadow:0 8px 18px rgba(37,99,235,.3)}'
			. '.btn:hover{filter:brightness(1.07)}.btn.ghost{background:#fff;color:#1d4ed8;border:2px solid #bfdbfe;box-shadow:none}'
			. 'p{margin:0 0 12px}.small{font-size:13px;color:#64748b;margin-top:10px}.foot{font-size:12px;color:#94a3b8;text-align:center;margin:18px 0 0;border-top:1px solid #f1f5f9;padding-top:14px}';
		echo '<!DOCTYPE html><html lang="' . esc_attr( str_replace( '_', '-', $locale ) ) . '" dir="' . ( $rtl ? 'rtl' : 'ltr' ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">'
			. '<title>' . esc_html( $title ) . '</title><style>' . $css . '</style></head><body><main>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $css is a constant string written above.
			. '<p class="site">' . esc_html( $site ) . '</p>'
			. $body // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $body is escaped by the callers.
			. '</main></body></html>';
		exit;
	}
}
