<?php
/**
 * ASN name index, so administrators can find networks by company name
 * (audit 2026-12-09, UX: "search ASN by company name").
 *
 * Built from the installed ASN database every time it is replaced: the
 * search tree is walked once and every distinct record contributes its
 * number and organisation name. Stored as JSON in the private data folder.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ASN name index.
 */
final class Asn_Index {

	/**
	 * Index file path.
	 *
	 * @return string
	 */
	public static function path() {
		$dir = Installer::data_dir();
		return '' === $dir ? '' : $dir . 'asn-names.json';
	}

	/**
	 * Rebuild from the installed ASN (or combined) database.
	 *
	 * @return int Number of ASNs indexed (0 on failure).
	 */
	public static function build() {
		$db = is_readable( Lookup::read_path( 'asn' ) ) ? Lookup::read_path( 'asn' ) : ( is_readable( Lookup::path( 'combined' ) ) ? Lookup::path( 'combined' ) : '' );
		if ( '' === $db || '' === self::path() ) {
			return 0;
		}
		$names = array();
		try {
			$walker = new Mmdb_Walker( $db );
			$walker->collect(
				static function ( $rec ) use ( &$names ) {
					$n = Lookup::normalize_record( $rec );
					if ( null !== $n['asn'] && '' !== $n['as_name'] && ! isset( $names[ $n['asn'] ] ) ) {
						$names[ $n['asn'] ] = $n['as_name'];
					}
					return false;
				}
			);
		} catch ( \Throwable $e ) {
			return 0;
		}
		ksort( $names );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- private data folder.
		file_put_contents( self::path(), (string) wp_json_encode( $names ) );
		return count( $names );
	}

	/**
	 * Per-request cache of the name index.
	 *
	 * @var array<string,string>|null
	 */
	private static $names = null;

	/**
	 * Network name for an ASN from the index ('' when unknown).
	 *
	 * @param int $asn ASN.
	 * @return string
	 */
	public static function name( $asn ) {
		if ( null === self::$names ) {
			$path        = self::path();
			$json        = ( '' !== $path && is_readable( $path ) ) ? json_decode( (string) file_get_contents( $path ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			self::$names = is_array( $json ) ? $json : array();
		}
		return isset( self::$names[ (string) (int) $asn ] ) ? (string) self::$names[ (string) (int) $asn ] : '';
	}

	/**
	 * Search by number ("AS13335", "13335") or by name ("cloudflare").
	 *
	 * @param string $query Query.
	 * @param int    $limit Max results.
	 * @return array<int,array{asn:int,name:string}>
	 */
	public static function search( $query, $limit = 25 ) {
		$query = trim( (string) $query );
		$path  = self::path();
		if ( '' === $query || '' === $path || ! is_readable( $path ) ) {
			return array();
		}
		$names = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		if ( ! is_array( $names ) ) {
			return array();
		}
		$out    = array();
		$digits = preg_replace( '/^AS\s*/i', '', $query );
		if ( ctype_digit( $digits ) && isset( $names[ $digits ] ) ) {
			$out[] = array(
				'asn'  => (int) $digits,
				'name' => (string) $names[ $digits ],
			);
		}
		$needle = strtolower( $query );
		foreach ( $names as $asn => $name ) {
			if ( count( $out ) >= $limit ) {
				break;
			}
			if ( false !== strpos( strtolower( (string) $name ), $needle ) && (string) $asn !== $digits ) {
				$out[] = array(
					'asn'  => (int) $asn,
					'name' => (string) $name,
				);
			}
		}
		return $out;
	}

	/**
	 * Ready-made lists (numbers checked against the ASN database in December
	 * 2026). Shown with a warning: data-centre blocks also hit VPN users,
	 * uptime monitors and some legitimate services.
	 *
	 * @return array<string,array{label:string,description:string,asns:int[]}>
	 */
	public static function presets() {
		return array(
			'hosting' => array(
				'target'      => 'blocked',
				'label'       => __( 'Large cloud and hosting providers (common bot sources)', 'country-asn-block' ),
				'description' => __( 'Amazon AWS, Microsoft Azure, Google Cloud, DigitalOcean, OVH, Hetzner, Linode/Akamai, Vultr, Contabo, Alibaba, Tencent, Oracle, Scaleway, Leaseweb. Also blocks VPNs, uptime monitors, payment webhooks and some search and AI crawlers hosted there. Do not use together with "Search engines" unless you understand the overlap: Microsoft (AS8075) and Google (AS15169) are in both lists, and "Always allow" wins.', 'country-asn-block' ),
				'asns'        => array( 16509, 14618, 8075, 396982, 14061, 16276, 24940, 63949, 20473, 51167, 45102, 132203, 31898, 12876, 60781 ),
			),
			'search'  => array(
				'target'      => 'allowed',
				'label'       => __( 'Search engines (always allow)', 'country-asn-block' ),
				'description' => __( 'Google (AS15169: Googlebot, Google-Extended, Gemini fetchers), Microsoft (AS8075: Bingbot, Copilot, and OpenAI bots that run on Azure), Apple (AS714: Applebot), Yandex (AS13238). Allowing a whole network also allows everything else on it, for example any Google Cloud or Azure customer on these ASNs.', 'country-asn-block' ),
				'asns'        => array( 15169, 8075, 714, 13238 ),
			),
			'social'  => array(
				'target'      => 'allowed',
				'label'       => __( 'Social network link previews (always allow)', 'country-asn-block' ),
				'description' => __( 'Meta: Facebook, Instagram, WhatsApp previews (AS32934), LinkedIn (AS14413), X / Twitter (AS13414). Without these, shared links show no title or picture.', 'country-asn-block' ),
				'asns'        => array( 32934, 14413, 13414 ),
			),
		);
	}
}
