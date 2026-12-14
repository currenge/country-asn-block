<?php
/**
 * Trial mode (audit 2026-12-09, lock-out #1).
 *
 * When an administrator saves rules while blocking is on, the previous
 * settings are kept for 10 minutes. The administrator confirms the new rules
 * with a button in their browser, which proves they still have access. If
 * nobody confirms in time, the previous settings come back automatically on
 * the next request (or WP-Cron run), so a mistake undoes itself.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trial mode.
 */
final class Trial {

	/** Seconds before unconfirmed rules are undone. */
	const WINDOW = 600;

	/**
	 * Settings that change who is blocked. Saving only other settings (texts,
	 * database credentials...) does not start a trial.
	 *
	 * @return string[]
	 */
	public static function sensitive_keys() {
		return array( 'enabled', 'scope', 'country_mode', 'countries', 'blocked_asns', 'allowed_asns', 'blocked_cidrs', 'acme_bypass', 'db_mode', 'unknown_action', 'whitelist', 'auto_whitelist_server', 'whitelist_private', 'protected_countries', 'bypass_admins', 'trusted_proxies', 'ip_header', 'admin_ip_days' );
	}

	/**
	 * Start (or extend) a trial if blocking-relevant settings change while
	 * blocking is on after the change.
	 *
	 * @param array<string,mixed> $old Settings before the save.
	 * @param array<string,mixed> $updated Settings after the save.
	 * @return bool|null True when a trial runs, false when none is needed, null
	 *                   when the trial record could not be saved (2.0.2).
	 */
	public static function maybe_start( array $old, array $updated ) {
		if ( empty( $updated['trial_mode'] ) || empty( $updated['enabled'] ) ) {
			return false;
		}
		$changed = false;
		foreach ( self::sensitive_keys() as $key ) {
			if ( ( $old[ $key ] ?? null ) !== ( $updated[ $key ] ?? null ) ) {
				$changed = true;
				break;
			}
		}
		if ( ! $changed ) {
			return self::active();
		}
		$trial = Settings::state()['trial'] ?? array();
		$saved = Settings::update_state(
			array(
				'trial' => array(
					// Keep the ORIGINAL settings across several saves in one trial.
					'previous' => ! empty( $trial['previous'] ) ? $trial['previous'] : $old,
					'until'    => time() + self::WINDOW,
					'user'     => get_current_user_id(),
				),
			)
		);
		// 2.0.2 (QA 2.0.1, B-02): without its record the trial cannot undo the
		// change after 10 minutes. null tells the caller to put the old
		// settings back (see guard()).
		return $saved ? true : null;
	}

	/**
	 * Settings were just saved: start the trial when needed, and when its
	 * record could not be saved (the database could not be read), put the old
	 * settings back, so a rule never stays active without its automatic undo
	 * (2.0.2, QA 2.0.1, B-02). Every place that saves rules calls this.
	 *
	 * @param array<string,mixed> $old Settings before the save.
	 * @return bool|null True when a trial runs, false when none is needed,
	 *                   null when the change was put back.
	 */
	public static function guard( array $old ) {
		$started = self::maybe_start( $old, Settings::all() );
		if ( null === $started ) {
			Settings::update( $old );
		}
		return $started;
	}

	/**
	 * Is a trial running?
	 *
	 * @return bool
	 */
	public static function active() {
		$trial = Settings::state()['trial'] ?? array();
		return ! empty( $trial['until'] ) && (int) $trial['until'] >= time();
	}

	/**
	 * Seconds left in the trial (0 when none).
	 *
	 * @return int
	 */
	public static function seconds_left() {
		$trial = Settings::state()['trial'] ?? array();
		return empty( $trial['until'] ) ? 0 : max( 0, (int) $trial['until'] - time() );
	}

	/**
	 * Keep the new rules.
	 *
	 * @return void
	 */
	public static function confirm() {
		Settings::update_state( array( 'trial' => array() ) );
	}

	/**
	 * Undo now: restore the settings from before the trial.
	 *
	 * @return void
	 */
	public static function undo() {
		$trial = Settings::state()['trial'] ?? array();
		if ( ! empty( $trial['previous'] ) && is_array( $trial['previous'] ) ) {
			// Only the settings that decide who is blocked go back. Texts, the
			// database source, sync frequency or the credit choice saved during
			// the trial stay as they are (audit evidence t12).
			$current = Settings::all();
			foreach ( self::sensitive_keys() as $key ) {
				if ( array_key_exists( $key, $trial['previous'] ) ) {
					$current[ $key ] = $trial['previous'][ $key ];
				}
			}
			update_option( CASNB_OPTION, Settings::sanitize( $current ), true );
			Settings::flush_cache();
		}
		Settings::update_state(
			array(
				'trial'          => array(),
				'trial_reverted' => time(),
			)
		);
		// The server-level list was written from the new rules: write it again
		// from the restored ones, so nginx/Apache/firewall follow the undo.
		// Runs in the background (WP-Cron), because undo can happen inside a
		// visitor's request and a full rebuild takes several seconds.
		if ( Settings::get( 'server_rules_auto' ) && ! wp_next_scheduled( 'casnb_regenerate_rules' ) ) {
			wp_schedule_single_event( time(), 'casnb_regenerate_rules' );
		}
	}

	/**
	 * Called at the start of every request: undo expired, unconfirmed rules.
	 * Cost when no trial runs: one array lookup in an autoloaded option.
	 *
	 * @return void
	 */
	public static function maybe_revert() {
		$trial = Settings::state()['trial'] ?? array();
		if ( ! empty( $trial['until'] ) && (int) $trial['until'] < time() ) {
			self::undo();
		}
	}
}
