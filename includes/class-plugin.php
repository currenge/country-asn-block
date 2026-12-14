<?php
/**
 * Hook wiring. Keeps the bootstrap file small and makes the plugin's
 * entry points easy to find in one place.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin bootstrap.
 */
final class Plugin {

	/**
	 * Register every hook. Called once from the main plugin file.
	 *
	 * @return void
	 */
	public static function boot() {
		// Daily maintenance: server IP refresh + database sync when due.
		add_action( Installer::CRON_HOOK, array( Database_Manager::class, 'cron' ) );

		// Re-generate server rules after settings changes, when enabled.
		add_action( 'casnb_settings_updated', array( __CLASS__, 'maybe_regenerate_rules' ), 20 );
		// Background rebuild (scheduled after a trial is undone).
		add_action(
			'casnb_regenerate_rules',
			static function () {
				if ( Lookup::available() ) {
					Server_Rules::generate();
				}
			}
		);
		// Cloudflare ranges refresh (daily, merge-only) and developer messages.
		add_action( Cloudflare::CRON_HOOK, array( Cloudflare::class, 'refresh' ) );
		add_action( Notices::CRON_HOOK, array( Notices::class, 'refresh_remote' ) );

		// Remember administrators (anti-lockout, PLAN §4.4).
		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 10, 2 );
		// "Login only" scope: a login page served from another address (login-
		// hiding plugins) and every password check are covered too (audit F-03).
		add_action( 'login_init', array( Blocker::class, 'late_login_check' ), PHP_INT_MIN );
		add_filter( 'authenticate', array( Blocker::class, 'auth_check' ), 1 );

		if ( is_admin() ) {
			Admin::init();
		}
		add_action( 'rest_api_init', array( Rest::class, 'register' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'casnb', Cli::class );
		}

		// Remember when each rule entry was added (Lists & export table).
		Added::init();

		// Data credit: [casnb_credit] shortcode and the optional footer line.
		add_shortcode( 'casnb_credit', array( __CLASS__, 'credit_html' ) );
		add_action( 'wp_footer', array( __CLASS__, 'footer_credit' ) );

		// Make sure the daily event exists even after a migration / restore.
		add_action( 'init', array( __CLASS__, 'ensure_cron' ) );
		// Server addresses: learn a new one at once, and re-collect when the
		// site address changes (owner 15:33, audit P-06.6).
		add_action( 'init', array( Protection::class, 'learn_request_address' ) );
		add_action( 'update_option_home', array( Protection::class, 'refresh_server_ips' ) );
		add_action( 'update_option_siteurl', array( Protection::class, 'refresh_server_ips' ) );
	}

	/**
	 * Credit line for the selected data source ('' when none is needed).
	 *
	 * @return string HTML.
	 */
	public static function credit_html() {
		// The main database and every extra database whose license asks for a credit.
		$credits = array();
		foreach ( array_merge( array( (string) Settings::get( 'source' ) ), (array) Settings::get( 'extra_sources' ) ) as $key ) {
			$c = Sources::get( $key )['attribution'];
			if ( '' !== $c && ! in_array( $c, $credits, true ) ) {
				$credits[] = $c;
			}
		}
		// Credits owed for bundled starter databases in use (DB-IP for its ASN file).
		foreach ( Lookup::starter_credits() as $c ) {
			if ( ! in_array( $c, $credits, true ) ) {
				$credits[] = $c;
			}
		}
		$credit = implode( ' · ', $credits );
		if ( '' === $credit ) {
			return '';
		}
		return '<span class="casnb-credit">' . wp_kses(
			$credit,
			array(
				'a' => array(
					'href' => array(),
					'rel'  => array(),
				),
			)
		) . '</span>';
	}

	/**
	 * Footer credit, only when the site owner chose it (guideline 10: opt-in).
	 *
	 * @return void
	 */
	public static function footer_credit() {
		if ( 'footer' !== Settings::get( 'attribution_mode' ) || ! Lookup::available() ) {
			return;
		}
		$html = self::credit_html();
		if ( '' !== $html ) {
			echo '<p class="casnb-credit-line" style="text-align:center;font-size:12px;opacity:.75;margin:8px 0">' . $html . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with wp_kses() in credit_html().
		}
	}

	/**
	 * Schedule the daily job if it went missing.
	 *
	 * @return void
	 */
	public static function ensure_cron() {
		if ( ! wp_next_scheduled( Installer::CRON_HOOK ) ) {
			wp_schedule_event( time() + 600, 'daily', Installer::CRON_HOOK );
		}
	}

	/**
	 * Record an administrator's IP and country when they log in.
	 *
	 * @param string   $login User login (unused).
	 * @param \WP_User $user  User.
	 * @return void
	 */
	public static function on_login( $login, $user ) {
		unset( $login );
		if ( $user instanceof \WP_User && $user->has_cap( 'manage_options' ) ) {
			Protection::remember_current_admin();
		}
	}

	/**
	 * Regenerate server-level files after a settings change (if enabled and a
	 * database is present). Runs inline because the admin is waiting for it
	 * anyway; generation usually takes a few seconds.
	 *
	 * @param array<string,mixed> $settings Saved settings.
	 * @return void
	 */
	public static function maybe_regenerate_rules( $settings ) {
		if ( ! empty( $settings['server_rules_auto'] ) && Lookup::available() && did_action( 'admin_init' ) ) {
			Server_Rules::generate();
		}
	}
}
