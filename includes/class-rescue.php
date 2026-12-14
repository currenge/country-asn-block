<?php
/**
 * One-click emergency link (kept as a last resort, audit P-04, owner
 * decision Q4 default: keep, but with a code and a pause).
 *
 * Never e-mailed (owner decision 15:59/16:20): administrators see it on the
 * Lock-out safety tab in a field with a Copy button, and "Refresh link"
 * makes a new one (the old one stops working). Opening it shows the same
 * code form as the emergency sign-in page: a backup code or a code e-mailed
 * to the verified address is required. With a correct
 * code it:
 *   - pauses blocking for the whole site for 60 minutes (it resumes by
 *     itself, also when the owner forgets),
 *   - is used up,
 *   - e-mails the administrator (IP address, connection address, browser,
 *     time) and shows a notice in wp-admin.
 * Opening the link or pressing a button without a code changes nothing.
 * Links e-mailed by 1.2.0 and older stop working with the 1.2.1 update.
 *
 * The token (240 bits of entropy) is stored as a SHA-256 hash for checking
 * and encrypted with the WordPress salts for display to administrators.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Emergency link.
 */
final class Rescue {

	/** Query argument. */
	const ARG = 'casnb_rescue';

	/**
	 * Create a new token, store its hash, return the link.
	 *
	 * @return string URL.
	 */
	public static function generate() {
		$token = wp_generate_password( 40, false, false );
		Settings::update_state(
			array(
				'rescue' => array(
					'hash'    => hash( 'sha256', $token ),
					'v'       => 2,
					'sealed'  => Door::seal( $token ),
					'created' => time(),
					'used'    => 0,
				),
			)
		);
		return add_query_arg( self::ARG, $token, wp_login_url() );
	}

	/**
	 * The current, unused link for administrators ('' when there is none, it
	 * was used, or it was made before 1.2.1 and cannot be shown).
	 *
	 * @return string
	 */
	public static function current_link() {
		$r     = Settings::state()['rescue'] ?? array();
		$token = Door::unseal( (string) ( $r['sealed'] ?? '' ) );
		return ( '' !== $token && self::token_valid( $token ) ) ? self::url( $token ) : '';
	}

	/**
	 * Is there a valid, unused link?
	 *
	 * @return bool
	 */
	public static function has_link() {
		$r = Settings::state()['rescue'] ?? array();
		return ! empty( $r['hash'] ) && empty( $r['used'] );
	}

	/**
	 * Called early in Blocker::run_early(). A request with the right token is
	 * handed to the emergency sign-in form (same codes, same limits, same
	 * notices as the secret sign-in page, audit P-04.3); no rule is applied
	 * to it. A wrong or used token is an ordinary request (no hint).
	 *
	 * @return bool True when this request is the emergency link.
	 */
	public static function maybe_handle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the secret token is the authentication.
		$token = isset( $_GET[ self::ARG ] ) && is_string( $_GET[ self::ARG ] ) ? preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_GET[ self::ARG ] ) ) ) : '';
		if ( '' === $token || ! self::token_valid( $token ) ) {
			return false;
		}
		Door::take_over_rescue( $token );
		return true;
	}

	/**
	 * Link URL for a token (the form posts back to it).
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public static function url( $token ) {
		return add_query_arg( self::ARG, $token, wp_login_url() );
	}

	/**
	 * Is this token the stored, unused one?
	 *
	 * @param string $token Token from the link.
	 * @return bool
	 */
	public static function token_valid( $token ) {
		$r = Settings::state()['rescue'] ?? array();
		// Links made before 1.2.1 have neither a format mark ('v', 1.2.2) nor
		// an encrypted copy ('sealed', 1.2.1): they never work again, even
		// before the update routine has run (QA 1.2.1, N-04).
		return ! empty( $r['hash'] ) && self::is_current_format( $r ) && empty( $r['used'] ) && hash_equals( (string) $r['hash'], hash( 'sha256', (string) $token ) );
	}

	/**
	 * Was this link record made by 1.2.1 or later?
	 *
	 * @param array $r Rescue record.
	 * @return bool
	 */
	public static function is_current_format( $r ) {
		return 2 === (int) ( $r['v'] ?? 0 ) || ! empty( $r['sealed'] );
	}

	/**
	 * A correct code was given on the link's page: pause blocking for 60
	 * minutes (paused_until, so it resumes by itself, audit P-04.4), use the
	 * link up, record and notify (P-04.5, with the connection address,
	 * F-14 / P-02.9). Settings are not changed.
	 *
	 * @param string $via code|email.
	 * @return array{type:string,ip:string,until:int}
	 */
	public static function pause_now( $via ) {
		$r         = Settings::state()['rescue'] ?? array();
		$r['used'] = time();
		$until     = max( time() + HOUR_IN_SECONDS, (int) ( Settings::state()['paused_until'] ?? 0 ) );
		$ip        = (string) Client_Ip::get();
		Settings::update_state(
			array(
				'rescue'       => $r,
				'paused_until' => $until,
				// Shown in wp-admin until dismissed (audit evidence t08).
				'rescue_used'  => array(
					'time'  => time(),
					'ip'    => $ip,
					'raw'   => Door::raw_remote(),
					'via'   => $via,
					'until' => $until,
				),
			)
		);
		Door::log( 'used-rescue' );
		Door::notify(
			'entered',
			array(
				'via'  => 'rescue',
				'pass' => 'pause',
			)
		);
		return array(
			'type'  => 'pause',
			'ip'    => $ip,
			'until' => $until,
		);
	}
}
