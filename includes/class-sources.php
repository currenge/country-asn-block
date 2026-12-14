<?php
/**
 * Database providers (PLAN §2).
 *
 * Every provider describes WHERE its files come from and under WHICH terms.
 * The download URLs are the only outbound requests the plugin ever makes, and
 * they are listed in readme.txt under "External services".
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provider registry.
 */
final class Sources {

	/** Base URL of the ip-location-db GitHub release mirror (no account needed). */
	const MIRROR = 'https://github.com/sapics/ip-location-db/releases/download/latest/';

	/** Checksum release of the same mirror. */
	const MIRROR_SHA = 'https://github.com/sapics/ip-location-db/releases/download/checksum/';

	/**
	 * All providers.
	 *
	 * Keys of each entry:
	 * - label, website, license, license_url, cadence (human text)
	 * - attribution: HTML credit required by the license ('' when not required)
	 * - needs: '' | 'ipinfo_token' | 'maxmind'
	 * - roles: list of file roles the provider delivers (asn|country|combined)
	 * - downloadable: false for the manual upload source
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function all() {
		return array(
			'dbip'    => array(
				'label'        => 'DB-IP Lite (free, no account)',
				'website'      => 'https://db-ip.com/db/lite.php',
				'license'      => 'CC BY 4.0',
				'license_url'  => 'https://creativecommons.org/licenses/by/4.0/',
				'cadence'      => 'Monthly (new file at the start of each month)',
				'attribution'  => '<a href="https://db-ip.com" rel="noopener">IP Geolocation by DB-IP</a>',
				'needs'        => '',
				'roles'        => array( 'asn', 'country' ),
				'downloadable' => true,
			),
			'iptoasn' => array(
				'label'        => 'IPtoASN (public domain, no account, via GitHub mirror)',
				'website'      => 'https://iptoasn.com/',
				'license'      => 'PDDL 1.0 (public domain)',
				'license_url'  => 'https://opendatacommons.org/licenses/pddl/1-0/',
				'cadence'      => 'Daily',
				'attribution'  => '',
				'needs'        => '',
				'roles'        => array( 'asn', 'country' ),
				'downloadable' => true,
			),
			'ipinfo'  => array(
				'label'        => 'IPinfo Lite (free token required)',
				'website'      => 'https://ipinfo.io/lite',
				'license'      => 'CC BY-SA 4.0',
				'license_url'  => 'https://creativecommons.org/licenses/by-sa/4.0/',
				'cadence'      => 'Daily',
				'attribution'  => 'IP address data powered by <a href="https://ipinfo.io" rel="noopener">IPinfo</a>',
				'needs'        => 'ipinfo_token',
				'roles'        => array( 'combined' ),
				'downloadable' => true,
			),
			'maxmind' => array(
				'label'        => 'MaxMind GeoLite2 (free account and license key required)',
				'website'      => 'https://www.maxmind.com/en/geolite2/signup',
				'license'      => 'GeoLite End User License Agreement + CC BY-SA 4.0',
				'license_url'  => 'https://www.maxmind.com/en/geolite/eula',
				'cadence'      => 'ASN: every weekday. Country: twice a week',
				'attribution'  => 'This product includes GeoLite Data created by MaxMind, available from <a href="https://www.maxmind.com" rel="noopener">https://www.maxmind.com</a>.',
				'needs'        => 'maxmind',
				'roles'        => array( 'asn', 'country' ),
				'downloadable' => true,
			),
			'custom'  => array(
				'label'        => 'My own MMDB files (manual upload)',
				'website'      => '',
				'license'      => 'Depends on the file you upload',
				'license_url'  => '',
				'cadence'      => 'Manual: you upload new files yourself',
				'attribution'  => '',
				'needs'        => '',
				'roles'        => array( 'asn', 'country', 'combined' ),
				'downloadable' => false,
			),
		);
	}

	/**
	 * Where each database comes from and how to get access, in plain steps.
	 * Shown on the Database tab next to each source (owner's request).
	 *
	 * @param string $key Source key.
	 * @return array{links:array<int,array{0:string,1:string}>,steps:string[],secret:string}
	 */
	public static function how_to( $key ) {
		switch ( $key ) {
			case 'dbip':
				return array(
					'links'  => array(
						array( __( 'DB-IP Lite page (free databases)', 'country-asn-block' ), 'https://db-ip.com/db/lite.php' ),
						array( __( 'Download folder (monthly files)', 'country-asn-block' ), 'https://download.db-ip.com/free/' ),
						array( __( 'License: CC BY 4.0', 'country-asn-block' ), 'https://creativecommons.org/licenses/by/4.0/' ),
					),
					'steps'  => array(
						__( 'No account and no key. Choose "DB-IP Lite" below and click "Save changes" (or "Download now" in Setup).', 'country-asn-block' ),
						__( 'The plugin downloads "IP to Country Lite" and "IP to ASN Lite" (MMDB format) from download.db-ip.com, or from the GitHub mirror if that fails, and checks each file before using it.', 'country-asn-block' ),
						__( 'A new edition appears at the start of every month; the plugin fetches it by itself.', 'country-asn-block' ),
						__( 'By hand: download the two .mmdb.gz files from the download folder, unpack them, and upload them below ("Upload your own MMDB file").', 'country-asn-block' ),
						__( 'The country part (December 2026 edition) is already included in the plugin, so country blocking works before the first download.', 'country-asn-block' ),
						__( 'Required: credit DB-IP on your public site (block page, footer line or the [casnb_credit] shortcode).', 'country-asn-block' ),
					),
					'secret' => '',
				);
			case 'iptoasn':
				return array(
					'links'  => array(
						array( __( 'IPtoASN website', 'country-asn-block' ), 'https://iptoasn.com/' ),
						array( __( 'ip-location-db mirror on GitHub (MMDB files)', 'country-asn-block' ), 'https://github.com/sapics/ip-location-db' ),
						array( __( 'License: PDDL 1.0 (public domain)', 'country-asn-block' ), 'https://opendatacommons.org/licenses/pddl/1-0/' ),
					),
					'steps'  => array(
						__( 'No account, no key and no credit needed. Choose "IPtoASN" below and click "Save changes".', 'country-asn-block' ),
						__( 'The plugin downloads iptoasn-asn.mmdb and iptoasn-country.mmdb from the ip-location-db releases on GitHub and checks their SHA-256 checksums.', 'country-asn-block' ),
						__( 'Updated daily. Its country is the country where the network is registered, which can differ from where a visitor really is.', 'country-asn-block' ),
					),
					'secret' => '',
				);
			case 'ipinfo':
				return array(
					'links'  => array(
						array( __( '1. Create a free IPinfo account', 'country-asn-block' ), 'https://ipinfo.io/signup' ),
						array( __( '2. Copy your token (Account, Token)', 'country-asn-block' ), 'https://ipinfo.io/account/token' ),
						array( __( 'About IPinfo Lite', 'country-asn-block' ), 'https://ipinfo.io/lite' ),
						array( __( 'License: CC BY-SA 4.0', 'country-asn-block' ), 'https://creativecommons.org/licenses/by-sa/4.0/' ),
					),
					'steps'  => array(
						__( 'Create a free account at ipinfo.io (link 1) and confirm your e-mail address.', 'country-asn-block' ),
						__( 'On the main page of your IPinfo dashboard, make sure the free "IPinfo Lite" plan is active (one click if it is not).', 'country-asn-block' ),
						__( 'Open the token page (link 2) and copy your access token: a short string of letters and digits.', 'country-asn-block' ),
						__( 'Paste it into "IPinfo token" right below, choose "IPinfo Lite" as the source and click "Save changes". The plugin downloads ipinfo_lite.mmdb (about 45 MB: networks and countries in one file), updated daily.', 'country-asn-block' ),
						__( 'Treat the token like a password. It is stored hidden and never shown again; you can also put it in wp-config.php instead (see the tip below).', 'country-asn-block' ),
						__( 'Required: credit IPinfo on your public site.', 'country-asn-block' ),
					),
					'secret' => 'ipinfo',
				);
			case 'maxmind':
				return array(
					'links'  => array(
						array( __( '1. Create a free MaxMind GeoLite account', 'country-asn-block' ), 'https://www.maxmind.com/en/geolite2/signup' ),
						array( __( '2. Manage license keys (after login)', 'country-asn-block' ), 'https://www.maxmind.com/en/accounts/current/license-key' ),
						array( __( 'GeoLite license (EULA)', 'country-asn-block' ), 'https://www.maxmind.com/en/geolite/eula' ),
					),
					'steps'  => array(
						__( 'Sign up for a free GeoLite account (link 1). MaxMind may refuse sign-ups from VPN addresses or throw-away e-mail addresses. Set your password from the e-mail they send.', 'country-asn-block' ),
						__( 'Log in and open Account, "Manage License Keys" (link 2). Click "Generate new license key". If asked whether the key is for GeoIP Update, answer No.', 'country-asn-block' ),
						__( 'Copy the license key immediately: MaxMind shows it only once. Also note your Account ID, shown above the list of keys.', 'country-asn-block' ),
						__( 'Enter the Account ID and the license key right below, choose "MaxMind GeoLite2" as the source and click "Save changes". The plugin downloads GeoLite2-ASN and GeoLite2-Country and verifies their checksums.', 'country-asn-block' ),
						__( 'MaxMind license: update daily or weekly, and delete data older than 30 days. If updates keep failing, the plugin deletes the MaxMind files 30 days after the last successful update and shows that date in red beforehand.', 'country-asn-block' ),
						__( 'MaxMind data may not be redistributed or bundled with other software without a paid MaxMind license, so the plugin never ships MaxMind files.', 'country-asn-block' ),
					),
					'secret' => 'maxmind',
				);
			case 'custom':
				return array(
					'links'  => array(),
					'steps'  => array(
						__( 'Upload MMDB files that you are legally allowed to use on this website ("Upload your own MMDB file" on this tab), or copy them into the "incoming" folder and click "Import".', 'country-asn-block' ),
						__( 'They are never updated automatically; you replace them yourself. Give the credit their license asks for.', 'country-asn-block' ),
					),
					'secret' => '',
				);
		}
		return array(
			'links'  => array(),
			'steps'  => array(),
			'secret' => '',
		);
	}

	/**
	 * One provider definition.
	 *
	 * @param string $key Provider key.
	 * @return array<string,mixed>
	 */
	public static function get( $key ) {
		$all = self::all();
		return $all[ $key ] ?? $all['dbip'];
	}

	/**
	 * Download plan for a provider: one entry per file role, each with an
	 * ordered list of candidates (first that works wins). Every candidate has
	 * its URL, request headers and, where the publisher offers one, the URL of
	 * a SHA-256 checksum that must match before the file is installed
	 * (audit 2026-12-09, security #4).
	 *
	 * @param string $key Provider key.
	 * @param int    $now Unix time (tests pass a fixed value).
	 * @return array<string,array<int,array{url:string,headers:array<string,string>,sha256:string,label:string}>>
	 */
	public static function download_plan( $key, $now = 0 ) {
		$now        = $now ? $now : time();
		$this_month = gmdate( 'Y-m', $now );
		$last_month = gmdate( 'Y-m', strtotime( 'first day of last month', $now ) );

		$c = static function ( $url, $sha256 = '', array $headers = array(), $label = '' ) {
			return array(
				'url'     => $url,
				'headers' => $headers,
				'sha256'  => $sha256,
				'label'   => '' !== $label ? $label : $url,
			);
		};
		// The GitHub mirror publishes "<file>.sha256" in its "checksum" release.
		$mirror = static function ( $file ) use ( $c ) {
			return $c( self::MIRROR . $file, self::MIRROR_SHA . $file . '.sha256' );
		};

		switch ( $key ) {
			case 'dbip':
				// Official files first (HTTPS straight from DB-IP). The new monthly
				// file appears a few hours into the month, so fall back to last
				// month's file and then to the checksummed GitHub mirror.
				return array(
					'asn'     => array(
						$c( 'https://download.db-ip.com/free/dbip-asn-lite-' . $this_month . '.mmdb.gz' ),
						$c( 'https://download.db-ip.com/free/dbip-asn-lite-' . $last_month . '.mmdb.gz' ),
						$mirror( 'dbip-asn.mmdb' ),
					),
					'country' => array(
						$c( 'https://download.db-ip.com/free/dbip-country-lite-' . $this_month . '.mmdb.gz' ),
						$c( 'https://download.db-ip.com/free/dbip-country-lite-' . $last_month . '.mmdb.gz' ),
						$mirror( 'dbip-country.mmdb' ),
					),
				);

			case 'iptoasn':
				return array(
					'asn'     => array( $mirror( 'iptoasn-asn.mmdb' ) ),
					'country' => array( $mirror( 'iptoasn-country.mmdb' ) ),
				);

			case 'ipinfo':
				$token = Settings::secret( 'ipinfo_token' );
				$base  = 'https://ipinfo.io/data/ipinfo_lite.mmdb';
				return array(
					// Token in an Authorization header, not in the URL, so it does
					// not end up in proxy / server logs (audit #7). The query-string
					// form is only a fallback for accounts that reject the header.
					'combined' => array(
						$c( $base, '', array( 'Authorization' => 'Bearer ' . $token ) ),
						$c( $base . '?token=' . rawurlencode( $token ), '', array(), $base . '?token=***' ),
					),
				);

			case 'maxmind':
				$auth = 'Basic ' . base64_encode( Settings::secret( 'maxmind_account_id' ) . ':' . Settings::secret( 'maxmind_license_key' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication header, required by MaxMind.
				$mm   = static function ( $edition ) use ( $c, $auth ) {
					$base = 'https://download.maxmind.com/geoip/databases/' . $edition . '/download?suffix=';
					return array( $c( $base . 'tar.gz', $base . 'tar.gz.sha256', array( 'Authorization' => $auth ) ) );
				};
				return array(
					'asn'     => $mm( 'GeoLite2-ASN' ),
					'country' => $mm( 'GeoLite2-Country' ),
				);
		}
		return array();
	}

	/**
	 * Whether the credentials a provider needs are present.
	 *
	 * @param string $key Provider key.
	 * @return bool
	 */
	public static function has_credentials( $key ) {
		$needs = self::get( $key )['needs'];
		if ( 'ipinfo_token' === $needs ) {
			return '' !== Settings::secret( 'ipinfo_token' );
		}
		if ( 'maxmind' === $needs ) {
			return '' !== Settings::secret( 'maxmind_account_id' ) && '' !== Settings::secret( 'maxmind_license_key' );
		}
		return true;
	}
}
