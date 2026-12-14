<?php
/**
 * When was each country, network or range added to the rules?
 *
 * The Lists & export table shows a "Date added" column and sorts by it
 * (newest first). Settings store only the lists themselves, so this class
 * keeps a separate map "type:value" => Unix time in the option
 * casnb_added (not autoloaded). It listens to every save of the settings
 * option (hook update_option_casnb_settings), so additions from the rules
 * tab, presets, imports, the CLI and trial undo are all recorded:
 *  - a value that appears for the first time gets the current time;
 *  - a value that is removed loses its date (adding it again later starts
 *    a new date);
 *  - values that existed before 1.2.0 have no date ("before 1.2.0").
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Date-added register.
 */
final class Added {

	/** Option name. */
	const OPTION = 'casnb_added';

	/** Settings list => row type. */
	const LISTS = array(
		'countries'     => 'country',
		'blocked_asns'  => 'asn',
		'allowed_asns'  => 'allowed_asn',
		'blocked_cidrs' => 'block_ip',
	);

	/**
	 * Hook into settings saves.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'update_option_' . CASNB_OPTION, array( __CLASS__, 'on_update' ), 10, 2 );
		add_action( 'add_option_' . CASNB_OPTION, array( __CLASS__, 'on_add' ), 10, 2 );
	}

	/**
	 * First save of the settings.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Value.
	 * @return void
	 */
	public static function on_add( $name, $value ) {
		unset( $name );
		self::on_update( array(), $value );
	}

	/**
	 * Settings changed: record new values, forget removed ones.
	 *
	 * @param mixed $old Old settings.
	 * @param mixed $updated New settings.
	 * @return void
	 */
	public static function on_update( $old, $updated ) {
		if ( ! is_array( $updated ) ) {
			return;
		}
		$map   = self::map();
		$first = false === get_option( self::OPTION, false );
		$out   = self::merge( $map, $updated, $first ? $old : null, time() );
		if ( $out !== $map || $first ) {
			update_option( self::OPTION, $out, false );
		}
	}

	/**
	 * Merge the current lists into the date map. Pure function (tested).
	 *
	 * @param array<string,int>        $map      Current map.
	 * @param array<string,mixed>      $settings New settings.
	 * @param array<string,mixed>|null $legacy   Settings that existed before dates were kept
	 *                                           (their values get date 0 = unknown), or null.
	 * @param int                      $now      Time.
	 * @return array<string,int>
	 */
	public static function merge( array $map, array $settings, $legacy, $now ) {
		$known = array();
		if ( is_array( $legacy ) ) {
			foreach ( self::keys( $legacy ) as $key ) {
				$known[ $key ] = true;
			}
		}
		$out = array();
		foreach ( self::keys( $settings ) as $key ) {
			if ( isset( $map[ $key ] ) ) {
				$out[ $key ] = (int) $map[ $key ];
			} else {
				$out[ $key ] = isset( $known[ $key ] ) ? 0 : (int) $now;
			}
		}
		return $out;
	}

	/**
	 * All "type:value" keys of a settings array.
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @return string[]
	 */
	public static function keys( array $settings ) {
		$keys = array();
		foreach ( self::LISTS as $list => $type ) {
			foreach ( (array) ( $settings[ $list ] ?? array() ) as $value ) {
				$keys[] = $type . ':' . $value;
			}
		}
		return $keys;
	}

	/**
	 * The map.
	 *
	 * @return array<string,int>
	 */
	public static function map() {
		$m = get_option( self::OPTION, array() );
		return is_array( $m ) ? $m : array();
	}

	/**
	 * Date added of one value (0 = unknown).
	 *
	 * @param string $type  Row type (country, asn, allowed_asn, block_ip).
	 * @param string $value Value.
	 * @return int
	 */
	public static function when( $type, $value ) {
		$m = self::map();
		return (int) ( $m[ $type . ':' . $value ] ?? 0 );
	}
}
