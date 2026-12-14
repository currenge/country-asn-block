<?php
/**
 * Messages from the plugin developer to the people who use the plugin.
 *
 * Two sources, shown in one place (the "Messages" tab of the plugin page):
 *
 * 1. Bundled messages: data/notices.json inside the plugin ZIP. They arrive
 *    with a plugin update, so the developer can explain what changed, remind
 *    people of a step, or warn about something. Always available, no network.
 *
 * 2. Remote messages (optional, OFF by default): when the site owner ticks
 *    "Receive messages from the developer", the plugin reads a small JSON
 *    file once a week from the URL in CASNB_NOTICES_URL (default: the
 *    project's GitHub repository). Nothing about the site is sent; it is a
 *    plain GET. WordPress.org guideline 7 requires this opt-in.
 *
 * Safety rules (both sources):
 *   - text only: titles and bodies are escaped, no HTML, no scripts;
 *   - a link must be https://; it is shown as a normal link, never opened
 *     automatically;
 *   - a message can never change a setting or run anything;
 *   - at most 20 messages are kept, each body at most 1,000 characters;
 *   - the page says where each message came from, so a forged message
 *     ("turn blocking off now") is easier to spot.
 *
 * Unread messages add a number badge to the plugin's menu item. Only
 * messages marked "important" also appear as one dismissible notice on the
 * WordPress dashboard (WordPress.org guideline 11: no nagging).
 *
 * File format (same for both sources):
 * {
 *   "messages": [
 *     { "id": "2026-12-cf", "date": "2026-12-09", "type": "info|important",
 *       "title": "Short title", "body": "Plain text.",
 *       "link": "https://...", "min_version": "1.2.0", "max_version": "" }
 *   ]
 * }
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Developer messages.
 */
final class Notices {

	/** Weekly remote refresh. */
	const CRON_HOOK = 'casnb_notices_refresh';

	/** Option: remote messages + fetch status. */
	const OPTION = 'casnb_notices';

	/** User meta: ids the user has read / dismissed. */
	const META = 'casnb_notices_read';

	/**
	 * Remote feed URL (constant can override, filter too).
	 *
	 * @return string
	 */
	public static function remote_url() {
		$url = defined( 'CASNB_NOTICES_URL' ) ? (string) CASNB_NOTICES_URL : 'https://api.github.com/repos/currenge/country-asn-block/contents/notices.json';
		return (string) apply_filters( 'casnb_notices_url', $url );
	}

	/**
	 * Schedule / unschedule the weekly fetch.
	 *
	 * @return void
	 */
	public static function sync_schedule() {
		$on   = (bool) Settings::get( 'dev_news' );
		$next = wp_next_scheduled( self::CRON_HOOK );
		if ( $on && ! $next ) {
			wp_schedule_event( time() + 120, 'weekly', self::CRON_HOOK );
		} elseif ( ! $on && $next ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * Clean a list of raw messages. Pure function (tested).
	 *
	 * @param mixed  $raw    Decoded JSON.
	 * @param string $source 'bundled' or 'remote'.
	 * @return array<int,array<string,string>>
	 */
	public static function clean( $raw, $source ) {
		$out  = array();
		$list = is_array( $raw ) && isset( $raw['messages'] ) && is_array( $raw['messages'] ) ? $raw['messages'] : array();
		foreach ( array_slice( $list, 0, 20 ) as $m ) {
			if ( ! is_array( $m ) || empty( $m['id'] ) || empty( $m['title'] ) ) {
				continue;
			}
			$link = isset( $m['link'] ) ? (string) $m['link'] : '';
			$host = strtolower( (string) wp_parse_url( $link, PHP_URL_HOST ) );
			// Links only to the project's own pages (GitHub, WordPress.org).
			if ( '' !== $link && ( 0 !== strpos( $link, 'https://' ) || ! preg_match( '/(^|\.)(github\.com|wordpress\.org)$/', $host ) ) ) { // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- host name.
				$link = '';
			}
			$out[] = array(
				'id'          => substr( preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $m['id'] ), 0, 64 ),
				'date'        => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $m['date'] ?? '' ) ) ? (string) $m['date'] : '',
				'type'        => 'important' === ( $m['type'] ?? '' ) ? 'important' : 'info',
				'title'       => mb_substr( wp_strip_all_tags( (string) $m['title'] ), 0, 120 ),
				'body'        => mb_substr( wp_strip_all_tags( (string) ( $m['body'] ?? '' ) ), 0, 1000 ),
				'link'        => esc_url_raw( $link, array( 'https' ) ),
				'min_version' => preg_replace( '/[^0-9.]/', '', (string) ( $m['min_version'] ?? '' ) ),
				'max_version' => preg_replace( '/[^0-9.]/', '', (string) ( $m['max_version'] ?? '' ) ),
				'source'      => 'remote' === $source ? 'remote' : 'bundled',
			);
		}
		return $out;
	}

	/**
	 * Messages for the installed version, newest first.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function all() {
		$bundled = array();
		$file    = CASNB_DIR . 'data/notices.json';
		if ( is_readable( $file ) ) {
			$bundled = self::clean( json_decode( (string) file_get_contents( $file ), true ), 'bundled' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file shipped with the plugin.
		}
		$remote = array();
		if ( Settings::get( 'dev_news' ) ) {
			$o      = get_option( self::OPTION, array() );
			$remote = is_array( $o ) && isset( $o['messages'] ) && is_array( $o['messages'] ) ? $o['messages'] : array();
		}
		$all  = array();
		$seen = array();
		// Bundled messages win on an id clash, so a remote message can never
		// hide a warning that ships with the plugin (review #6).
		foreach ( array_merge( $bundled, $remote ) as $m ) {
			if ( isset( $seen[ $m['id'] ] ) ) {
				continue;
			}
			if ( '' !== $m['min_version'] && version_compare( CASNB_VERSION, $m['min_version'], '<' ) ) {
				continue;
			}
			if ( '' !== $m['max_version'] && version_compare( CASNB_VERSION, $m['max_version'], '>' ) ) {
				continue;
			}
			$seen[ $m['id'] ] = true;
			$all[]            = $m;
		}
		usort(
			$all,
			static function ( $a, $b ) {
				return strcmp( $b['date'], $a['date'] );
			}
		);
		return $all;
	}

	/**
	 * Ids the current user has read.
	 *
	 * @return string[]
	 */
	public static function read_ids() {
		$ids = get_user_meta( get_current_user_id(), self::META, true );
		return is_array( $ids ) ? $ids : array();
	}

	/**
	 * Unread messages of the current user.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function unread() {
		$read = self::read_ids();
		return array_values(
			array_filter(
				self::all(),
				static function ( $m ) use ( $read ) {
					return ! in_array( $m['id'], $read, true );
				}
			)
		);
	}

	/**
	 * Mark every current message as read for the current user.
	 *
	 * @return void
	 */
	public static function mark_all_read() {
		$ids = array_merge( self::read_ids(), wp_list_pluck( self::all(), 'id' ) );
		update_user_meta( get_current_user_id(), self::META, array_values( array_unique( $ids ) ) );
	}

	/**
	 * Weekly fetch of the remote file (only when the owner opted in).
	 *
	 * @param bool $manual Pressed by an administrator.
	 * @return array{ok:bool,message:string}
	 */
	public static function refresh_remote( $manual = false ) {
		if ( ! Settings::get( 'dev_news' ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Messages from the developer are turned off.', 'country-asn-block' ),
			);
		}
		unset( $manual );
		$o             = get_option( self::OPTION, array() );
		$o             = is_array( $o ) ? $o : array();
		$r             = wp_safe_remote_get(
			self::remote_url(),
			array(
				'timeout'             => 10,
				'redirection'         => 2,
				'limit_response_size' => 65536,
				// GitHub's contents API returns the file itself with this header.
				'headers'             => array( 'Accept' => 'application/vnd.github.raw+json' ),
			)
		);
		$o['last_try'] = time();
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			$o['ok'] = false;
			update_option( self::OPTION, $o, false );
			return array(
				'ok'      => false,
				'message' => __( 'The message file could not be read. The messages you already have are kept.', 'country-asn-block' ),
			);
		}
		$messages      = self::clean( json_decode( (string) wp_remote_retrieve_body( $r ), true ), 'remote' );
		$o['ok']       = true;
		$o['last_ok']  = time();
		$o['messages'] = $messages;
		update_option( self::OPTION, $o, false );
		return array(
			'ok'      => true,
			/* translators: %d: number of messages */
			'message' => sprintf( __( 'Messages checked: %d message(s) available.', 'country-asn-block' ), count( $messages ) ),
		);
	}

	/**
	 * One dashboard notice for unread "important" messages (dismissible).
	 *
	 * @return void
	 */
	public static function dashboard_notice() {
		if ( ! current_user_can( Admin::CAP ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'dashboard' !== $screen->id ) {
			return;
		}
		foreach ( self::unread() as $m ) {
			if ( 'important' === $m['type'] ) {
				echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Country & ASN Block:', 'country-asn-block' ) . '</strong> ' . esc_html( $m['title'] ) . ' <a href="' . esc_url( Admin::url( 'messages' ) ) . '">' . esc_html__( 'Read the message', 'country-asn-block' ) . '</a></p></div>';
				return;
			}
		}
	}
}
