<?php
/**
 * Blocked-request counter (audit 2026-12-09, UX: "no block log").
 *
 * Counts blocked requests per day, rule, country and ASN. No IP address, no
 * URL and no user agent is stored. One small JSON file per day in the private
 * data folder, updated under an exclusive lock; files older than 30 days are
 * removed by the daily job. The number of distinct keys per day is capped so
 * a flood of random networks cannot grow the file without limit.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counters.
 */
final class Stats {

	/** Days kept. */
	const KEEP_DAYS = 30;

	/** Maximum distinct keys per day (beyond that, counts go to "other"). */
	const MAX_KEYS = 3000;

	/**
	 * File of one day.
	 *
	 * @param string $ymd Date Ymd.
	 * @return string
	 */
	private static function file( $ymd ) {
		$dir = Installer::data_dir();
		return '' === $dir ? '' : $dir . 'stats-' . $ymd . '.json';
	}

	/**
	 * Count one blocked request.
	 *
	 * @param array<string,mixed> $decision Decision.
	 * @return void
	 */
	public static function record( array $decision ) {
		$file = self::file( gmdate( 'Ymd' ) );
		if ( '' === $file || ! is_dir( dirname( $file ) ) ) {
			return;
		}
		$fh = @fopen( $file, 'c+' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- tiny counter file in our private folder; a failure must never break the block page.
		if ( ! $fh ) {
			return;
		}
		// Non-blocking lock: under a flood of blocked requests (bot swarms,
		// AI-driven scans) a busy counter file must never make block responses
		// wait for each other. A request that finds the file locked is simply
		// not counted, so the numbers are approximate under heavy load.
		if ( flock( $fh, LOCK_EX | LOCK_NB ) ) {
			$raw  = stream_get_contents( $fh );
			$data = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : array();
			$data = is_array( $data ) ? $data : array();
			$keys = array(
				't',
				'r:' . $decision['rule'],
				'c:' . ( '' !== (string) $decision['info']['country'] ? $decision['info']['country'] : '??' ),
			);
			if ( ! empty( $decision['info']['asn'] ) ) {
				$keys[] = 'a:' . (int) $decision['info']['asn'];
				if ( ! isset( $data[ 'n:' . (int) $decision['info']['asn'] ] ) ) {
					$data[ 'n:' . (int) $decision['info']['asn'] ] = mb_substr( (string) $decision['info']['as_name'], 0, 60 );
				}
			}
			foreach ( $keys as $key ) {
				if ( ! isset( $data[ $key ] ) && count( $data ) >= self::MAX_KEYS ) {
					$key = 'other';
				}
				$data[ $key ] = (int) ( $data[ $key ] ?? 0 ) + 1;
			}
			ftruncate( $fh, 0 );
			rewind( $fh );
			fwrite( $fh, (string) wp_json_encode( $data ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			fflush( $fh );
			flock( $fh, LOCK_UN );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}

	/**
	 * Totals for the last $days days.
	 *
	 * @param int $days Days.
	 * @return array{total:int,per_day:array<string,int>,rules:array<string,int>,countries:array<string,int>,asns:array<int,array{asn:int,name:string,count:int}>}
	 */
	public static function summary( $days = 7 ) {
		$out   = array(
			'total'     => 0,
			'per_day'   => array(),
			'rules'     => array(),
			'countries' => array(),
			'asns'      => array(),
		);
		$names = array();
		$asns  = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$ymd  = gmdate( 'Ymd', time() - $i * DAY_IN_SECONDS );
			$file = self::file( $ymd );
			$data = ( '' !== $file && is_readable( $file ) ) ? json_decode( (string) file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			$data = is_array( $data ) ? $data : array();
			$out['per_day'][ gmdate( 'Y-m-d', strtotime( $ymd ) ) ] = (int) ( $data['t'] ?? 0 );
			foreach ( $data as $key => $value ) {
				list( $kind, $id ) = array_pad( explode( ':', (string) $key, 2 ), 2, '' );
				if ( 't' === $kind ) {
					$out['total'] += (int) $value;
				} elseif ( 'r' === $kind ) {
					$out['rules'][ $id ] = ( $out['rules'][ $id ] ?? 0 ) + (int) $value;
				} elseif ( 'c' === $kind ) {
					$out['countries'][ $id ] = ( $out['countries'][ $id ] ?? 0 ) + (int) $value;
				} elseif ( 'a' === $kind ) {
					$asns[ (int) $id ] = ( $asns[ (int) $id ] ?? 0 ) + (int) $value;
				} elseif ( 'n' === $kind ) {
					$names[ (int) $id ] = (string) $value;
				}
			}
		}
		arsort( $out['countries'] );
		arsort( $asns );
		foreach ( array_slice( $asns, 0, 15, true ) as $asn => $count ) {
			$out['asns'][] = array(
				'asn'   => (int) $asn,
				'name'  => $names[ $asn ] ?? '',
				'count' => (int) $count,
			);
		}
		return $out;
	}

	/**
	 * Delete files older than KEEP_DAYS (daily job) or all files (reset).
	 *
	 * @param bool $all Delete everything.
	 * @return void
	 */
	public static function cleanup( $all = false ) {
		$dir = Installer::data_dir();
		if ( '' === $dir ) {
			return;
		}
		$limit = gmdate( 'Ymd', time() - self::KEEP_DAYS * DAY_IN_SECONDS );
		foreach ( (array) glob( $dir . 'stats-*.json' ) as $file ) {
			$ymd = substr( basename( (string) $file ), 6, 8 );
			if ( $all || strcmp( $ymd, $limit ) < 0 ) {
				wp_delete_file( $file );
			}
		}
	}
}
