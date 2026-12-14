<?php
/**
 * IP address, CIDR and range arithmetic.
 *
 * Everything is done on packed binary strings (the output of inet_pton()):
 * 4 bytes for IPv4, 16 bytes for IPv6. Binary strings of equal length compare
 * correctly with strcmp(), which lets us do range math on 128-bit addresses
 * without GMP or BCMath (both are optional PHP extensions on shared hosts).
 *
 * See PLAN §3.1 and §5.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure static helpers, no WordPress dependencies (unit-testable).
 */
final class Ip_Utils {

	/**
	 * Validate an IP address (v4 or v6). Returns the canonical text form or null.
	 *
	 * IPv4-mapped IPv6 addresses (::ffff:1.2.3.4) are converted to plain IPv4,
	 * because PHP behind some dual-stack servers reports them that way.
	 *
	 * @param string $ip Candidate address.
	 * @return string|null
	 */
	public static function normalize_ip( $ip ) {
		$ip = trim( (string) $ip );
		// Strip brackets and a port: "[2001:db8::1]:443" or "1.2.3.4:80".
		if ( preg_match( '/^\[([0-9a-fA-F:.]+)\](?::\d+)?$/', $ip, $m ) ) {
			$ip = $m[1];
		} elseif ( preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $ip, $m ) ) {
			$ip = $m[1];
		}
		// Drop an IPv6 zone index (fe80::1%eth0).
		$ip = preg_replace( '/%.*$/', '', $ip );

		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return null;
		}
		$bin = inet_pton( $ip );
		if ( false === $bin ) {
			return null;
		}
		if ( 16 === strlen( $bin ) && 0 === strncmp( $bin, str_repeat( "\0", 10 ) . "\xff\xff", 12 ) ) {
			$bin = substr( $bin, 12 );
		}
		return inet_ntop( $bin );
	}

	/**
	 * Normalise "1.2.3.4", "1.2.3.0/24", "2001:db8::/32" to canonical CIDR
	 * with the host bits cleared. Single IPs become /32 or /128.
	 *
	 * @param string $value Candidate.
	 * @return string|null Canonical CIDR or null when invalid.
	 */
	public static function normalize_cidr( $value ) {
		$parsed = self::parse_cidr( $value );
		if ( null === $parsed ) {
			return null;
		}
		return inet_ntop( $parsed[0] ) . '/' . $parsed[1];
	}

	/**
	 * Parse a CIDR into [ network-binary, prefix-length ].
	 *
	 * @param string $value Candidate.
	 * @return array{0:string,1:int}|null
	 */
	public static function parse_cidr( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}
		$prefix = null;
		if ( false !== strpos( $value, '/' ) ) {
			list( $value, $prefix ) = explode( '/', $value, 2 );
			if ( ! ctype_digit( $prefix ) ) {
				return null;
			}
			$prefix = (int) $prefix;
		}
		$ip = self::normalize_ip( $value );
		if ( null === $ip ) {
			return null;
		}
		$bin  = inet_pton( $ip );
		$bits = strlen( $bin ) * 8;
		if ( null === $prefix ) {
			$prefix = $bits;
		}
		if ( $prefix < 0 || $prefix > $bits ) {
			return null;
		}
		return array( self::apply_mask( $bin, $prefix ), $prefix );
	}

	/**
	 * Clear all bits after $prefix.
	 *
	 * @param string $bin    Packed address.
	 * @param int    $prefix Prefix length.
	 * @return string
	 */
	public static function apply_mask( $bin, $prefix ) {
		$out   = '';
		$bytes = strlen( $bin );
		for ( $i = 0; $i < $bytes; $i++ ) {
			$bits = max( 0, min( 8, $prefix - $i * 8 ) );
			$mask = $bits ? ( 0xFF << ( 8 - $bits ) ) & 0xFF : 0;
			$out .= chr( ord( $bin[ $i ] ) & $mask );
		}
		return $out;
	}

	/**
	 * Last address of a network: set all bits after $prefix.
	 *
	 * @param string $bin    Packed network address.
	 * @param int    $prefix Prefix length.
	 * @return string
	 */
	public static function broadcast( $bin, $prefix ) {
		$out   = '';
		$bytes = strlen( $bin );
		for ( $i = 0; $i < $bytes; $i++ ) {
			$bits = max( 0, min( 8, $prefix - $i * 8 ) );
			$host = $bits >= 8 ? 0 : ( 0xFF >> $bits );
			$out .= chr( ord( $bin[ $i ] ) | $host );
		}
		return $out;
	}

	/**
	 * Is $ip inside any of the CIDRs?
	 *
	 * @param string   $ip    Text IP.
	 * @param string[] $cidrs CIDR list.
	 * @return string|null The matching CIDR, or null.
	 */
	public static function match_any( $ip, array $cidrs ) {
		$ip = self::normalize_ip( $ip );
		if ( null === $ip ) {
			return null;
		}
		$bin = inet_pton( $ip );
		foreach ( $cidrs as $cidr ) {
			$parsed = self::parse_cidr( $cidr );
			if ( null === $parsed || strlen( $parsed[0] ) !== strlen( $bin ) ) {
				continue;
			}
			if ( self::apply_mask( $bin, $parsed[1] ) === $parsed[0] ) {
				return $cidr;
			}
		}
		return null;
	}

	/**
	 * Add one to a packed address (wraps silently at the top, caller checks).
	 *
	 * @param string $bin Packed address.
	 * @return string
	 */
	public static function increment( $bin ) {
		for ( $i = strlen( $bin ) - 1; $i >= 0; $i-- ) {
			$byte = ord( $bin[ $i ] );
			if ( $byte < 255 ) {
				$bin[ $i ] = chr( $byte + 1 );
				return $bin;
			}
			$bin[ $i ] = "\0";
		}
		return $bin;
	}

	/**
	 * Subtract one from a packed address.
	 *
	 * @param string $bin Packed address.
	 * @return string
	 */
	public static function decrement( $bin ) {
		for ( $i = strlen( $bin ) - 1; $i >= 0; $i-- ) {
			$byte = ord( $bin[ $i ] );
			if ( $byte > 0 ) {
				$bin[ $i ] = chr( $byte - 1 );
				return $bin;
			}
			$bin[ $i ] = "\xff";
		}
		return $bin;
	}

	/**
	 * Sort and merge overlapping or adjacent ranges.
	 *
	 * @param array<int,array{0:string,1:string}> $ranges [start, end] pairs of equal byte length.
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function merge_ranges( array $ranges ) {
		if ( empty( $ranges ) ) {
			return array();
		}
		usort(
			$ranges,
			static function ( $a, $b ) {
				return strcmp( $a[0], $b[0] );
			}
		);
		$max = str_repeat( "\xff", strlen( $ranges[0][0] ) );
		$out = array( $ranges[0] );
		$n   = count( $ranges );
		for ( $i = 1; $i < $n; $i++ ) {
			$last = &$out[ count( $out ) - 1 ];
			$cur  = $ranges[ $i ];
			// Adjacent when last end + 1 >= current start (guard against wrap at the top).
			$touch = ( $last[1] === $max ) || strcmp( self::increment( $last[1] ), $cur[0] ) >= 0;
			if ( $touch ) {
				if ( strcmp( $cur[1], $last[1] ) > 0 ) {
					$last[1] = $cur[1];
				}
			} else {
				$out[] = $cur;
			}
			unset( $last );
		}
		return $out;
	}

	/**
	 * Subtract ranges $minus from ranges $from. Both inputs must already be
	 * merged (sorted, non-overlapping) and of the same address family.
	 *
	 * @param array<int,array{0:string,1:string}> $from  Ranges to keep.
	 * @param array<int,array{0:string,1:string}> $minus Ranges to remove.
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function subtract_ranges( array $from, array $minus ) {
		if ( empty( $minus ) ) {
			return $from;
		}
		$out = array();
		$j   = 0;
		$m   = count( $minus );
		foreach ( $from as $range ) {
			list( $start, $end ) = $range;
			// Skip removal ranges that end before this range starts.
			while ( $j < $m && strcmp( $minus[ $j ][1], $start ) < 0 ) {
				++$j;
			}
			$k     = $j;
			$alive = true;
			while ( $k < $m && strcmp( $minus[ $k ][0], $end ) <= 0 ) {
				if ( strcmp( $minus[ $k ][0], $start ) > 0 ) {
					$out[] = array( $start, self::decrement( $minus[ $k ][0] ) );
				}
				if ( strcmp( $minus[ $k ][1], $end ) >= 0 ) {
					$alive = false;
					break;
				}
				$start = self::increment( $minus[ $k ][1] );
				++$k;
			}
			if ( $alive ) {
				$out[] = array( $start, $end );
			}
		}
		return $out;
	}

	/**
	 * Convert a [start, end] range into the minimal list of CIDR blocks.
	 *
	 * @param string $start Packed start.
	 * @param string $end   Packed end.
	 * @return string[] CIDR strings.
	 */
	public static function range_to_cidrs( $start, $end ) {
		$bits = strlen( $start ) * 8;
		$out  = array();
		$max  = str_repeat( "\xff", strlen( $start ) );
		while ( strcmp( $start, $end ) <= 0 ) {
			// Largest block aligned on $start ...
			$prefix = $bits - self::trailing_zero_bits( $start );
			// ... that does not go past $end.
			while ( $prefix < $bits && strcmp( self::broadcast( $start, $prefix ), $end ) > 0 ) {
				++$prefix;
			}
			$out[] = inet_ntop( $start ) . '/' . $prefix;
			$last  = self::broadcast( $start, $prefix );
			if ( $last === $max ) {
				break;
			}
			$start = self::increment( $last );
		}
		return $out;
	}

	/**
	 * Count trailing zero bits of a packed address (all-zero = full width).
	 *
	 * @param string $bin Packed address.
	 * @return int
	 */
	private static function trailing_zero_bits( $bin ) {
		$count = 0;
		for ( $i = strlen( $bin ) - 1; $i >= 0; $i-- ) {
			$byte = ord( $bin[ $i ] );
			if ( 0 === $byte ) {
				$count += 8;
				continue;
			}
			while ( 0 === ( $byte & 1 ) ) {
				++$count;
				$byte >>= 1;
			}
			break;
		}
		return $count;
	}

	/**
	 * Convert a CIDR to a [start, end] range.
	 *
	 * @param string $cidr CIDR.
	 * @return array{0:string,1:string}|null
	 */
	public static function cidr_to_range( $cidr ) {
		$parsed = self::parse_cidr( $cidr );
		if ( null === $parsed ) {
			return null;
		}
		return array( $parsed[0], self::broadcast( $parsed[0], $parsed[1] ) );
	}

	/**
	 * Is this a loopback, private, link-local or CGNAT address?
	 *
	 * @param string $ip Text IP.
	 * @return bool
	 */
	public static function is_private_or_local( $ip ) {
		return null !== self::match_any( $ip, self::private_ranges() );
	}

	/**
	 * Is this address unusable as a real internet visitor (private, loopback,
	 * link-local, CGNAT, documentation, benchmarking, multicast, reserved)?
	 * Such a value inside a proxy header is never believed (audit 2026-12-09 #1).
	 *
	 * @param string $ip Text IP.
	 * @return bool
	 */
	public static function is_non_public( $ip ) {
		return null !== self::match_any( $ip, array_merge( self::private_ranges(), self::reserved_ranges() ) );
	}

	/**
	 * Special-purpose ranges that never appear as real visitors (RFC 6890 etc.).
	 *
	 * @return string[]
	 */
	public static function reserved_ranges() {
		return array(
			'192.0.0.0/24',
			'192.0.2.0/24',
			'198.18.0.0/15',
			'198.51.100.0/24',
			'203.0.113.0/24',
			'224.0.0.0/4',
			'240.0.0.0/4',
			'255.255.255.255/32',
			'100::/64',
			'2001:db8::/32',
			'ff00::/8',
		);
	}

	/**
	 * Local and private ranges that are allowed by default (PLAN §4.3).
	 *
	 * @return string[]
	 */
	public static function private_ranges() {
		return array(
			'127.0.0.0/8',
			'10.0.0.0/8',
			'172.16.0.0/12',
			'192.168.0.0/16',
			'100.64.0.0/10',
			'169.254.0.0/16',
			'0.0.0.0/8',
			'::1/128',
			'::/128',
			'fc00::/7',
			'fe80::/10',
		);
	}
}
