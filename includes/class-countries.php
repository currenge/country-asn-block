<?php
/**
 * Country list: ISO 3166-1 alpha-2 codes (two letters) and English names.
 *
 * Country blocking and allowing work on the TWO-LETTER code (ISO 3166-1
 * alpha-2), because that is what all supported IP databases return:
 * DB-IP Lite (country.iso_code), IPinfo Lite (country_code) and MaxMind
 * GeoLite2 (country.iso_code). The three-letter code (alpha-3) is kept in the
 * list for reference only.
 *
 * Where the list comes from:
 *  - data/countries.json ships with the plugin (249 ISO 3166-1 entries + XK
 *    Kosovo, a user-assigned code that IP databases use);
 *  - "Update country list" (Lists & export tab) downloads the current list
 *    from the pycountry project on GitHub, which republishes the Debian
 *    iso-codes data that follows the ISO 3166 Maintenance Agency. ISO itself
 *    sells its machine-readable files (Online Browsing Platform), so there is
 *    no free official JSON to download.
 *  - If the download fails or looks wrong, nothing changes: the plugin keeps
 *    using the last good list (the one that came with the plugin, or the last
 *    successful update).
 * Codes that are stored in rules are never removed by an update.
 *
 * Names are not translated (250 strings in every translation file); the
 * codes are what is stored.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Country code => name map.
 */
final class Countries {

	/** Option holding the last successfully downloaded list. */
	const OPTION = 'casnb_countries';

	/** Download URL of the current ISO 3166-1 list. */
	const SYNC_URL = 'https://api.github.com/repos/pycountry/pycountry/contents/src/pycountry/databases/iso3166-1.json';

	/**
	 * Per-request cache.
	 *
	 * @var array<string,array{alpha3:string,name:string}>|null
	 */
	private static $list = null;

	/**
	 * Full records: code => [alpha3, name], sorted by name.
	 *
	 * @return array<string,array{alpha3:string,name:string}>
	 */
	public static function records() {
		if ( null !== self::$list ) {
			return self::$list;
		}
		$synced = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		if ( is_array( $synced ) && ! empty( $synced['countries'] ) && is_array( $synced['countries'] ) && count( $synced['countries'] ) >= 240 ) {
			self::$list = $synced['countries'];
			return self::$list;
		}
		self::$list = self::bundled();
		return self::$list;
	}

	/**
	 * The list that ships with the plugin.
	 *
	 * @return array<string,array{alpha3:string,name:string}>
	 */
	public static function bundled() {
		$file = CASNB_DIR . 'data/countries.json';
		$json = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file shipped with the plugin.
		return is_array( $json ) && isset( $json['countries'] ) && is_array( $json['countries'] ) ? $json['countries'] : array();
	}

	/**
	 * All countries: code => name, sorted by name.
	 *
	 * @return array<string,string>
	 */
	public static function all() {
		$out = array();
		foreach ( self::records() as $code => $row ) {
			$out[ (string) $code ] = (string) $row['name'];
		}
		return $out;
	}

	/**
	 * Name for a code, or the code itself when unknown.
	 *
	 * @param string $code ISO code.
	 * @return string
	 */
	public static function name( $code ) {
		$all = self::records();
		$key = strtoupper( (string) $code );
		return isset( $all[ $key ] ) ? (string) $all[ $key ]['name'] : (string) $code;
	}

	/**
	 * Three-letter code (alpha-3) for a two-letter code, or ''.
	 *
	 * @param string $code ISO alpha-2 code.
	 * @return string
	 */
	public static function alpha3( $code ) {
		$all = self::records();
		$key = strtoupper( (string) $code );
		return isset( $all[ $key ] ) ? (string) $all[ $key ]['alpha3'] : '';
	}

	/**
	 * Where the list in use comes from, and when it was updated.
	 *
	 * @return array{source:string,updated:int,count:int,last_error:string,last_try:int}
	 */
	public static function info() {
		$o = get_option( self::OPTION, array() );
		$o = is_array( $o ) ? $o : array();
		return array(
			'source'     => ! empty( $o['countries'] ) ? 'synced' : 'bundled',
			'updated'    => (int) ( $o['updated'] ?? 0 ),
			'count'      => count( self::records() ),
			'last_error' => (string) ( $o['last_error'] ?? '' ),
			'last_try'   => (int) ( $o['last_try'] ?? 0 ),
		);
	}

	/**
	 * Parse the pycountry / iso-codes JSON. Pure function (tested).
	 *
	 * @param mixed $json Decoded JSON.
	 * @return array<string,array{alpha3:string,name:string}> Empty when invalid.
	 */
	public static function parse_iso_json( $json ) {
		if ( ! is_array( $json ) || empty( $json['3166-1'] ) || ! is_array( $json['3166-1'] ) ) {
			return array();
		}
		$out = array();
		foreach ( $json['3166-1'] as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$a2   = strtoupper( (string) ( $row['alpha_2'] ?? '' ) );
			$a3   = strtoupper( (string) ( $row['alpha_3'] ?? '' ) );
			$name = (string) ( $row['common_name'] ?? ( $row['name'] ?? '' ) );
			if ( ! preg_match( '/^[A-Z]{2}$/', $a2 ) || ! preg_match( '/^[A-Z]{3}$/', $a3 ) || '' === $name ) {
				continue;
			}
			$out[ $a2 ] = array(
				'alpha3' => $a3,
				'name'   => wp_strip_all_tags( $name ),
			);
		}
		return $out;
	}

	/**
	 * Download the current list ("Update country list" button).
	 *
	 * Safety: the new list must have 240..300 entries and contain a set of
	 * well-known codes; codes used in the current rules are always kept. On
	 * any problem the list in use does not change.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function sync() {
		$o             = get_option( self::OPTION, array() );
		$o             = is_array( $o ) ? $o : array();
		$o['last_try'] = time();
		$fail          = static function ( $why ) use ( $o ) {
			$o['last_error'] = $why;
			update_option( self::OPTION, $o, false );
			return array(
				'ok'      => false,
				'message' => $why,
			);
		};

		$r = wp_safe_remote_get(
			self::SYNC_URL,
			array(
				'timeout'             => 20,
				'limit_response_size' => 2 * MB_IN_BYTES,
				// GitHub's contents API returns the file itself with this header.
				'headers'             => array( 'Accept' => 'application/vnd.github.raw+json' ),
			)
		);
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return $fail( __( 'The country list could not be downloaded. The plugin keeps working with the list it already has. If this keeps happening, please contact the plugin support.', 'country-asn-block' ) );
		}
		$list = self::parse_iso_json( json_decode( (string) wp_remote_retrieve_body( $r ), true ) );
		foreach ( array( 'US', 'IL', 'DE', 'CN', 'RU', 'GB', 'FR', 'JP', 'BR', 'IN' ) as $must ) {
			if ( ! isset( $list[ $must ] ) ) {
				$list = array();
				break;
			}
		}
		if ( count( $list ) < 240 || count( $list ) > 300 ) {
			return $fail( __( 'The downloaded country list did not look right, so it was not used. The plugin keeps working with the list it already has. If this keeps happening, please contact the plugin support.', 'country-asn-block' ) );
		}
		// Keep XK and every code the current rules use, even if the new list lacks it.
		$current = self::records();
		$keep    = array_merge( array( 'XK' ), (array) Settings::get( 'countries' ), (array) Settings::get( 'protected_countries' ) );
		foreach ( $keep as $code ) {
			if ( ! isset( $list[ $code ] ) && isset( $current[ $code ] ) ) {
				$list[ $code ] = $current[ $code ];
			}
		}
		uasort(
			$list,
			static function ( $a, $b ) {
				return strcmp( $a['name'], $b['name'] );
			}
		);
		$added   = array_diff( array_keys( $list ), array_keys( $current ) );
		$renamed = 0;
		foreach ( $list as $code => $row ) {
			if ( isset( $current[ $code ] ) && $current[ $code ]['name'] !== $row['name'] ) {
				++$renamed;
			}
		}
		update_option(
			self::OPTION,
			array(
				'countries'  => $list,
				'updated'    => time(),
				'last_try'   => time(),
				'last_error' => '',
			),
			false
		);
		self::$list = null;
		return array(
			'ok'      => true,
			/* translators: 1: number of countries, 2: new codes, 3: changed names */
			'message' => sprintf( __( 'Country list updated: %1$d countries (%2$d new, %3$d renamed).', 'country-asn-block' ), count( $list ), count( $added ), $renamed ),
		);
	}

	/**
	 * Go back to the list that ships with the plugin.
	 *
	 * @return void
	 */
	public static function reset() {
		delete_option( self::OPTION );
		self::$list = null;
	}

	/**
	 * The flag of a country as a small picture from the plugin's own flag file
	 * (assets/flags: one image for all 250 countries, 2.0.2). Emoji flags are
	 * not drawn on Windows, which shows two letters instead; the picture looks
	 * the same everywhere. Safe HTML: the class comes from a checked code.
	 *
	 * @param string $code ISO code.
	 * @return string HTML, or '' for an unknown code.
	 */
	public static function flag_html( $code ) {
		$code = strtoupper( (string) $code );
		if ( ! preg_match( '/^[A-Z]{2}$/', $code ) || ! isset( self::all()[ $code ] ) ) {
			return '';
		}
		return '<span class="casnb-fi casnb-fi-' . strtolower( $code ) . '" role="img" aria-label="' . esc_attr( self::name( $code ) ) . '"></span>';
	}

	/**
	 * Unicode flag emoji for a code (regional indicator symbols). Kept for
	 * plain-text places (CSV files, e-mails, the error log).
	 *
	 * @param string $code ISO code.
	 * @return string
	 */
	public static function flag( $code ) {
		$code = strtoupper( (string) $code );
		if ( ! preg_match( '/^[A-Z]{2}$/', $code ) ) {
			return '';
		}
		// U+1F1E6..U+1F1FF encode as F0 9F 87 A6..BF in UTF-8 (no mbstring needed).
		return "\xF0\x9F\x87" . chr( 0xA6 + ord( $code[0] ) - 65 ) . "\xF0\x9F\x87" . chr( 0xA6 + ord( $code[1] ) - 65 );
	}
}
