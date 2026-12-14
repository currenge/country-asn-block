<?php
/**
 * Normalised IP lookups against the installed MMDB files (PLAN §3.3).
 *
 * Opening an MMDB file only reads its metadata (a few KB from the end of the
 * file); each lookup then reads a handful of tree nodes. A lookup costs a few
 * microseconds, so it is safe to run on every request.
 *
 * @package Casnb
 */

namespace Casnb;

use Casnb\Vendor\MaxMind\Db\Reader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lookup facade.
 */
final class Lookup {

	/**
	 * Open readers, keyed by "set|role". false = not available.
	 *
	 * @var array<string,Reader|false>
	 */
	private static $readers = array();

	/**
	 * Roles and their file names inside the data directory.
	 *
	 * @return array<string,string>
	 */
	public static function files() {
		return array(
			'asn'      => 'asn.mmdb',
			'country'  => 'country.mmdb',
			'combined' => 'combined.mmdb',
		);
	}

	/**
	 * Starter databases shipped inside the plugin, one per role (owner's
	 * decision 2026-12-09: as many databases as fit under WordPress.org's
	 * 10 MB limit). Each is used only as the last resort, until a database
	 * with that kind of data is downloaded or uploaded.
	 *
	 * @return array<string,array{file:string,source:string,label:string,edition:string,license:string}>
	 */
	public static function starters() {
		return array(
			'country' => array(
				'file'    => 'data/starter/dbip-country-lite-2026-12.mmdb',
				'source'  => 'dbip',
				'label'   => 'DB-IP Lite country (IPv4 and IPv6)',
				'edition' => '2026-12',
				'license' => 'CC BY 4.0',
			),
			'asn'     => array(
				'file'    => 'data/starter/dbip-asn-lite-2026-12.mmdb',
				'source'  => 'dbip',
				'label'   => 'DB-IP Lite networks (IPv4 and IPv6)',
				'edition' => '2026-12',
				'license' => 'CC BY 4.0',
			),
		);
	}

	/**
	 * Path of the bundled starter file of a role ('' when there is none).
	 *
	 * @param string $role country|asn.
	 * @return string
	 */
	public static function starter_path( $role = 'country' ) {
		$all = self::starters();
		if ( ! isset( $all[ $role ] ) ) {
			return '';
		}
		$p = CASNB_DIR . $all[ $role ]['file'];
		return is_readable( $p ) ? $p : '';
	}

	/**
	 * Is the bundled starter of a role answering (no installed database,
	 * main or extra, has that kind of data)? Without a role: is any starter
	 * in use.
	 *
	 * @param string $role country|asn|'' (any).
	 * @return bool
	 */
	public static function using_starter( $role = '' ) {
		if ( '' === $role ) {
			return self::using_starter( 'country' ) || self::using_starter( 'asn' );
		}
		if ( '' === self::starter_path( $role ) ) {
			return false;
		}
		// Last resort only: any installed database with this kind of data
		// (main or extra) is newer than the starter and wins.
		foreach ( array_merge( array( '' ), (array) Settings::get( 'extra_sources' ) ) as $set ) {
			if ( is_readable( self::path( $role, (string) $set ) ) || is_readable( self::path( 'combined', (string) $set ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Credits (HTML) owed for the starters in use, e.g. DB-IP for its ASN file.
	 *
	 * @return string[]
	 */
	public static function starter_credits() {
		$out = array();
		foreach ( self::starters() as $role => $st ) {
			if ( self::using_starter( $role ) ) {
				$c = (string) Sources::get( $st['source'] )['attribution'];
				if ( '' !== $c && ! in_array( $c, $out, true ) ) {
					$out[] = $c;
				}
			}
		}
		return $out;
	}

	/**
	 * File a reader opens: the installed file, or for the main set the
	 * bundled starter of that role while nothing with that data was
	 * downloaded. path() stays the place where downloads are installed.
	 *
	 * @param string $role Role.
	 * @param string $set  Set ('' = main).
	 * @return string
	 */
	public static function read_path( $role, $set = '' ) {
		if ( '' === $set && in_array( $role, array( 'country', 'asn' ), true ) && self::using_starter( $role ) ) {
			return self::starter_path( $role );
		}
		return self::path( $role, $set );
	}

	/**
	 * Has a real database been downloaded or uploaded (not only the starter)?
	 *
	 * @return bool
	 */
	public static function installed() {
		foreach ( array( 'asn', 'country', 'combined' ) as $role ) {
			if ( is_readable( self::path( $role ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is network (ASN) data available in any set?
	 *
	 * @return bool
	 */
	public static function has_asn() {
		foreach ( self::sets() as $set ) {
			if ( self::reader( 'asn', $set ) || self::reader( 'combined', $set ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Absolute path of a role's file ('' when the data directory is unknown).
	 *
	 * Set '' is the main database (the "source" setting). Extra databases
	 * (setting "extra_sources") live next to it as extra-<source>-<role>.mmdb.
	 *
	 * @param string $role asn|country|combined.
	 * @param string $set  '' for the main database, or a source key.
	 * @return string
	 */
	public static function path( $role, $set = '' ) {
		$dir   = Installer::data_dir();
		$files = self::files();
		if ( '' === $dir || ! isset( $files[ $role ] ) ) {
			return '';
		}
		if ( '' === $set ) {
			return $dir . $files[ $role ];
		}
		return $dir . 'extra-' . sanitize_key( $set ) . '-' . $files[ $role ];
	}

	/**
	 * Database sets in priority order: '' (main) first, then the extra
	 * databases in the order chosen on the Database tab. Only sets with at
	 * least one readable file are returned.
	 *
	 * @return string[]
	 */
	public static function sets() {
		$out = array();
		foreach ( array_merge( array( '' ), (array) Settings::get( 'extra_sources' ) ) as $set ) {
			foreach ( array_keys( self::files() ) as $role ) {
				if ( self::reader( $role, (string) $set ) ) {
					$out[] = (string) $set;
					break;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Label of a set for the admin (provider name).
	 *
	 * @param string $set Set.
	 * @return string
	 */
	public static function set_label( $set ) {
		$key = '' === $set ? (string) Settings::get( 'source' ) : $set;
		$def = Sources::get( $key );
		$lbl = preg_replace( '/\s*\(.*$/', '', (string) $def['label'] );
		return '' === $set ? $lbl . ' (' . __( 'main', 'country-asn-block' ) . ')' : $lbl;
	}

	/**
	 * Whether at least one database usable for blocking is installed.
	 *
	 * @return bool
	 */
	public static function available() {
		return (bool) self::sets();
	}

	/**
	 * Lazily open a reader. Broken files are treated as missing (fail open).
	 *
	 * @param string $role Role.
	 * @param string $set  Set ('' = main).
	 * @return Reader|false
	 */
	public static function reader( $role, $set = '' ) {
		$key = $set . '|' . $role;
		if ( ! array_key_exists( $key, self::$readers ) ) {
			self::$readers[ $key ] = false;
			$path                  = self::read_path( $role, $set );
			if ( '' !== $path && is_readable( $path ) ) {
				try {
					self::$readers[ $key ] = new Reader( $path );
				} catch ( \Throwable $e ) {
					self::$readers[ $key ] = false;
				}
			}
		}
		return self::$readers[ $key ];
	}

	/**
	 * Close all readers (needed before replacing files on Windows, and in tests).
	 *
	 * @return void
	 */
	public static function reset() {
		foreach ( self::$readers as $reader ) {
			if ( $reader ) {
				try {
					$reader->close();
				} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- closing an already closed reader is harmless.
				}
			}
		}
		self::$readers = array();
	}

	/**
	 * Look an IP up, following the "database mode" setting:
	 *  - primary:  the main database only;
	 *  - fallback (default): the main database first; a network or country it
	 *    does not know is taken from the extra databases, in their order;
	 *  - strict:   like fallback for this result; Blocker::decide() also
	 *    checks every database separately (see there).
	 * The field "sources" says which database gave the ASN and the country.
	 *
	 * @param string $ip IP address.
	 * @return array{ip:string,asn:int|null,as_name:string,country:string,found:bool,network:string,sources:array<string,string>}
	 */
	public static function ip( $ip ) {
		$result = self::ip_in( $ip, '' );
		if ( 'primary' === Settings::get( 'db_mode' ) ) {
			return $result;
		}
		if ( null !== $result['asn'] && '' !== $result['country'] ) {
			return $result;
		}
		foreach ( self::sets() as $set ) {
			if ( '' === $set ) {
				continue;
			}
			$more = self::ip_in( $ip, $set );
			if ( null === $result['asn'] && null !== $more['asn'] ) {
				$result['asn']            = $more['asn'];
				$result['as_name']        = $more['as_name'];
				$result['network']        = $more['network'];
				$result['sources']['asn'] = $set;
			}
			if ( '' === $result['country'] && '' !== $more['country'] ) {
				$result['country']            = $more['country'];
				$result['sources']['country'] = $set;
			}
			if ( null !== $result['asn'] && '' !== $result['country'] ) {
				break;
			}
		}
		$result['found'] = null !== $result['asn'] || '' !== $result['country'];
		return $result;
	}

	/**
	 * Look an IP up in every installed database: set => record.
	 *
	 * @param string $ip IP address.
	 * @return array<string,array<string,mixed>>
	 */
	public static function ip_all( $ip ) {
		$out = array();
		foreach ( self::sets() as $set ) {
			$out[ $set ] = self::ip_in( $ip, $set );
		}
		return $out;
	}

	/**
	 * Look an IP up in one database set.
	 *
	 * @param string $ip  IP address.
	 * @param string $set Set ('' = main).
	 * @return array{ip:string,asn:int|null,as_name:string,country:string,found:bool,network:string,sources:array<string,string>}
	 */
	public static function ip_in( $ip, $set = '' ) {
		$result = array(
			'ip'      => (string) $ip,
			'asn'     => null,
			'as_name' => '',
			'country' => '',
			'found'   => false,
			'network' => '',
			'sources' => array(),
		);
		$ip     = Ip_Utils::normalize_ip( $ip );
		if ( null === $ip ) {
			return $result;
		}
		$result['ip'] = $ip;

		foreach ( array( 'combined', 'asn', 'country' ) as $role ) {
			$reader = self::reader( $role, $set );
			if ( ! $reader ) {
				continue;
			}
			try {
				list( $record, $prefix ) = $reader->getWithPrefixLen( $ip );
			} catch ( \Throwable $e ) {
				continue;
			}
			if ( ! is_array( $record ) ) {
				continue;
			}
			$norm = self::normalize_record( $record );
			if ( null === $result['asn'] && null !== $norm['asn'] ) {
				$result['asn']            = $norm['asn'];
				$result['as_name']        = $norm['as_name'];
				$result['network']        = Ip_Utils::normalize_cidr( $ip . '/' . $prefix ) ?? '';
				$result['sources']['asn'] = $set;
			}
			if ( '' === $result['country'] && '' !== $norm['country'] ) {
				$result['country']            = $norm['country'];
				$result['sources']['country'] = $set;
			}
		}
		$result['found'] = null !== $result['asn'] || '' !== $result['country'];
		return $result;
	}

	/**
	 * Map provider-specific field names to {asn, as_name, country}.
	 *
	 * @param array<string,mixed> $record Raw MMDB record.
	 * @return array{asn:int|null,as_name:string,country:string}
	 */
	public static function normalize_record( array $record ) {
		$asn = null;
		if ( isset( $record['autonomous_system_number'] ) && is_numeric( $record['autonomous_system_number'] ) ) {
			$asn = (int) $record['autonomous_system_number'];
		} elseif ( isset( $record['asn'] ) ) {
			$digits = preg_replace( '/^AS/i', '', (string) $record['asn'] );
			$asn    = ctype_digit( $digits ) ? (int) $digits : null;
		}

		$name = '';
		if ( isset( $record['autonomous_system_organization'] ) ) {
			$name = (string) $record['autonomous_system_organization'];
		} elseif ( isset( $record['as_name'] ) ) {
			$name = (string) $record['as_name'];
		}

		$country = '';
		if ( isset( $record['country']['iso_code'] ) ) {
			$country = (string) $record['country']['iso_code'];
		} elseif ( isset( $record['country_code'] ) && is_string( $record['country_code'] ) ) {
			$country = $record['country_code'];
		} elseif ( isset( $record['country'] ) && is_string( $record['country'] ) && 2 === strlen( $record['country'] ) ) {
			$country = $record['country'];
		} elseif ( isset( $record['registered_country']['iso_code'] ) ) {
			$country = (string) $record['registered_country']['iso_code'];
		}
		$country = strtoupper( $country );
		if ( ! preg_match( '/^[A-Z]{2}$/', $country ) ) {
			$country = '';
		}

		return array(
			'asn'     => ( null !== $asn && $asn > 0 ) ? $asn : null,
			'as_name' => $name,
			'country' => $country,
		);
	}
}
