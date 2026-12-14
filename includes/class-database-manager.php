<?php
/**
 * Database download, verification, installation and scheduling (PLAN §2).
 *
 * Life of a database file:
 *   1. download to <data>/tmp-<role>-<random>   (stream to disk, never to memory)
 *   2. decompress .gz / .tar.gz if needed         (pure PHP, no Phar dependency)
 *   3. verify: opens as MMDB, holds the expected fields for its role
 *   4. rename() over <data>/<role>.mmdb           (atomic on the same file system)
 *   5. delete temp files and superseded versions  (MaxMind EULA: within 30 days)
 *
 * A failure in any step keeps the previous file, records the error and shows
 * an admin notice. Visitors are never affected by a failed sync.
 *
 * Manual uploads use the same steps 2-5. Large files are sent in small chunks
 * from the browser, so PHP's upload_max_filesize / post_max_size limits do
 * not apply to the file as a whole.
 *
 * @package Casnb
 */

namespace Casnb;

use Casnb\Vendor\MaxMind\Db\Reader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database lifecycle.
 */
final class Database_Manager {

	/** Transient used as a mutex so two syncs never run at once. */
	const LOCK = 'casnb_sync_lock';

	/** Largest accepted database file (bytes, after decompression). */
	const MAX_BYTES = 1073741824;

	/** Largest accepted chunked upload (bytes). */
	const MAX_UPLOAD_BYTES = 536870912;

	/** Addresses used to check that a file contains the data it claims. */
	const PROBE_IPS = array( '8.8.8.8', '1.1.1.1', '9.9.9.9', '208.67.222.222', '2001:4860:4860::8888', '2606:4700:4700::1111', '81.2.69.142', '212.143.1.1' );

	/**
	 * Metadata of the files of one database set ('' = main: state "db";
	 * otherwise state "extra"[set]).
	 *
	 * @param string $set Set.
	 * @return array<string,array<string,mixed>>
	 */
	public static function meta( $set = '' ) {
		$state = Settings::state();
		if ( '' === $set ) {
			return isset( $state['db'] ) && is_array( $state['db'] ) ? $state['db'] : array();
		}
		return isset( $state['extra'][ $set ] ) && is_array( $state['extra'][ $set ] ) ? $state['extra'][ $set ] : array();
	}

	/**
	 * Store the metadata of one set.
	 *
	 * @param string                            $set  Set.
	 * @param array<string,array<string,mixed>> $meta Metadata.
	 * @return void
	 */
	private static function save_meta( $set, array $meta ) {
		if ( '' === $set ) {
			Settings::update_state( array( 'db' => $meta ) );
			return;
		}
		$extra = Settings::state()['extra'] ?? array();
		$extra = is_array( $extra ) ? $extra : array();
		if ( $meta ) {
			$extra[ $set ] = $meta;
		} else {
			unset( $extra[ $set ] );
		}
		Settings::update_state( array( 'extra' => $extra ) );
	}

	/**
	 * Download / refresh the extra databases (setting "extra_sources") and
	 * remove the files of extra databases that are no longer selected.
	 *
	 * @param bool $force Download even when unchanged.
	 * @return array{ok:bool,updated:bool,messages:string[]}
	 */
	public static function sync_extras( $force = false ) {
		$wanted   = (array) Settings::get( 'extra_sources' );
		$ok       = true;
		$updated  = false;
		$messages = array();
		// Forget extra sets that are not selected any more.
		foreach ( array_keys( (array) ( Settings::state()['extra'] ?? array() ) ) as $set ) {
			if ( ! in_array( $set, $wanted, true ) ) {
				foreach ( array_keys( Lookup::files() ) as $role ) {
					self::remove_role( $role, (string) $set );
				}
			}
		}
		foreach ( $wanted as $set ) {
			$def = Sources::get( $set );
			if ( ! $def['downloadable'] || ! Sources::has_credentials( $set ) ) {
				$messages[] = $def['label'] . ': ' . ( $def['downloadable'] ? 'credentials missing, skipped.' : 'not downloadable.' );
				continue;
			}
			foreach ( Sources::download_plan( $set ) as $role => $plan ) {
				$res        = self::download_role( $set, $role, $plan, $force, $set );
				$messages[] = '[' . preg_replace( '/\s*\(.*$/', '', $def['label'] ) . '] ' . $res['message'];
				$ok         = $ok && $res['ok'];
				$updated    = $updated || $res['updated'];
			}
		}
		return array(
			'ok'       => $ok,
			'updated'  => $updated,
			'messages' => $messages,
		);
	}

	/**
	 * Daily cron job: anti-lockout refresh + database sync when due.
	 *
	 * @return void
	 */
	public static function cron() {
		Settings::update_state( array( 'last_cron' => time() ) );
		Protection::refresh_server_ips();
		Trial::maybe_revert();
		Stats::cleanup();
		self::cleanup_temp();
		$settings = Settings::all();
		self::enforce_maxmind_window( $settings );
		// Never contact a provider before the administrator downloaded a
		// database themselves (WordPress.org guideline 7; audit, bugs #4).
		if ( empty( Settings::state()['db_consent'] ) ) {
			return;
		}
		if ( empty( $settings['auto_sync'] ) || ! Sources::get( $settings['source'] )['downloadable'] ) {
			return;
		}
		if ( ! self::is_due( $settings['sync_frequency'] ) ) {
			return;
		}
		$result = self::sync( false );
		if ( $result['updated'] && ! empty( $settings['server_rules_auto'] ) ) {
			Server_Rules::generate();
		}
	}

	/**
	 * GeoLite EULA §6.3: a GeoLite copy must not be used more than 30 days
	 * after a newer one was released. If updates have failed for 30 days, the
	 * MaxMind files are deleted (blocking then fails open) and the site owner
	 * is told by e-mail and in the admin (audit, licensing).
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @return void
	 */
	public static function enforce_maxmind_window( array $settings ) {
		$state = Settings::state();
		// The MaxMind copy kept as an EXTRA database follows the same rule.
		$mm_extra = self::meta( 'maxmind' );
		foreach ( $mm_extra as $role => $meta ) {
			$fresh = max( (int) ( $meta['installed_at'] ?? 0 ), (int) ( $meta['checked'] ?? 0 ) );
			if ( $fresh > 0 && time() - $fresh > 30 * DAY_IN_SECONDS ) {
				self::remove_role( (string) $role, 'maxmind' );
			}
		}
		foreach ( (array) ( $state['db'] ?? array() ) as $role => $meta ) {
			if ( 'maxmind' !== ( $meta['source'] ?? '' ) ) {
				continue;
			}
			$fresh = max( (int) ( $meta['installed_at'] ?? 0 ), (int) ( $meta['checked'] ?? 0 ) );
			if ( $fresh > 0 && time() - $fresh > 30 * DAY_IN_SECONDS ) {
				self::remove_role( $role );
				Settings::update_state( array( 'maxmind_expired' => time() ) );
				wp_mail(
					(string) get_option( 'admin_email' ),
					'[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] Country & ASN Block: MaxMind database removed',
					"The MaxMind GeoLite database could not be updated for 30 days. The GeoLite license does not allow using an outdated copy, so it was deleted and country/ASN blocking is paused.\n\nOpen Country Block > Database and click \"Download latest\" (check the account ID and license key).\n"
				);
			}
		}
		unset( $settings );
	}

	/**
	 * Update health for the admin panel.
	 *
	 * Fields: last_ok   = newest successful download or "unchanged" check of any file;
	 * failed    = the last attempt failed (with its time and message);
	 * remove_at = MaxMind only: the day the files are deleted if updates keep
	 *             failing (30 days after last_ok, GeoLite EULA §6.3).
	 *
	 * @return array{last_ok:int,failed:bool,failed_at:int,message:string,remove_at:int,source:string}
	 */
	public static function health() {
		$state   = Settings::state();
		$last_ok = 0;
		$is_mm   = false;
		foreach ( (array) ( $state['db'] ?? array() ) as $meta ) {
			$last_ok = max( $last_ok, (int) ( $meta['installed_at'] ?? 0 ), (int) ( $meta['checked'] ?? 0 ) );
			$is_mm   = $is_mm || 'maxmind' === ( $meta['source'] ?? '' );
		}
		$res    = (array) ( $state['last_result'] ?? array() );
		$failed = isset( $res['ok'] ) && ! $res['ok'];
		return array(
			'last_ok'   => $last_ok,
			'failed'    => $failed,
			'failed_at' => $failed ? (int) ( $res['time'] ?? 0 ) : 0,
			'message'   => $failed ? (string) ( $res['message'] ?? '' ) : '',
			'remove_at' => ( $is_mm && $last_ok ) ? $last_ok + 30 * DAY_IN_SECONDS : 0,
			'source'    => (string) Settings::get( 'source' ),
		);
	}

	/**
	 * Is a sync due for the chosen frequency?
	 *
	 * @param string $frequency daily|weekly|monthly.
	 * @return bool
	 */
	public static function is_due( $frequency ) {
		$state = Settings::state();
		$last  = (int) ( $state['last_check'] ?? 0 );
		$gaps  = array(
			'daily'   => 20 * HOUR_IN_SECONDS,
			'weekly'  => 6 * DAY_IN_SECONDS + 12 * HOUR_IN_SECONDS,
			'monthly' => 29 * DAY_IN_SECONDS,
		);
		$gap   = $gaps[ $frequency ] ?? $gaps['daily'];
		// Missing files are always due.
		foreach ( Sources::get( Settings::get( 'source' ) )['roles'] as $role ) {
			if ( ! is_readable( Lookup::path( $role ) ) ) {
				return true;
			}
		}
		return ( time() - $last ) >= $gap;
	}

	/**
	 * Download and install every file of the selected provider.
	 *
	 * @param bool $force Download even when the remote file did not change.
	 * @return array{ok:bool,updated:bool,messages:string[]}
	 */
	public static function sync( $force = false ) {
		$messages = array();
		$source   = (string) Settings::get( 'source' );
		$def      = Sources::get( $source );

		if ( ! $def['downloadable'] ) {
			return array(
				'ok'       => false,
				'updated'  => false,
				'messages' => array( 'The selected source is "manual upload"; there is nothing to download.' ),
			);
		}
		if ( ! Sources::has_credentials( $source ) ) {
			$msg = 'Credentials for ' . $def['label'] . ' are missing. Add them on the Database tab.';
			self::record_result( false, $msg );
			return array(
				'ok'       => false,
				'updated'  => false,
				'messages' => array( $msg ),
			);
		}
		if ( get_transient( self::LOCK ) ) {
			return array(
				'ok'       => false,
				'updated'  => false,
				'messages' => array( 'Another database update is already running. Try again in a few minutes.' ),
			);
		}
		set_transient( self::LOCK, 1, 15 * MINUTE_IN_SECONDS );

		$dir = Installer::data_dir( true );
		if ( '' === $dir || ! wp_is_writable( $dir ) ) {
			delete_transient( self::LOCK );
			$msg = 'The data directory is not writable: ' . $dir;
			self::record_result( false, $msg );
			return array(
				'ok'       => false,
				'updated'  => false,
				'messages' => array( $msg ),
			);
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- large downloads / tree walks; may be disabled on shared hosts.
		}

		$ok      = true;
		$updated = false;
		foreach ( Sources::download_plan( $source ) as $role => $plan ) {
			$res        = self::download_role( $source, $role, $plan, $force );
			$messages[] = $res['message'];
			$ok         = $ok && $res['ok'];
			$updated    = $updated || $res['updated'];
		}

		if ( $ok ) {
			// Remove files of roles this provider does not deliver (after a provider change).
			foreach ( array_keys( Lookup::files() ) as $role ) {
				if ( ! in_array( $role, $def['roles'], true ) ) {
					self::remove_role( $role );
				}
			}
		}

		// Extra databases (fallback / strict mode / comparison). Their failure
		// is reported but does not mark the main update as failed.
		if ( Settings::get( 'extra_sources' ) || ! empty( Settings::state()['extra'] ) ) {
			$extra    = self::sync_extras( $force );
			$messages = array_merge( $messages, $extra['messages'] );
			$updated  = $updated || $extra['updated'];
		}

		Settings::update_state(
			array(
				'last_check' => time(),
				'db_consent' => 1,
			)
		);
		self::record_result( $ok, implode( ' ', $messages ) );
		delete_transient( self::LOCK );

		/**
		 * Fires after a database sync attempt.
		 *
		 * @param bool     $ok       Whether every file succeeded.
		 * @param bool     $updated  Whether at least one file changed.
		 * @param string[] $messages Human readable results.
		 */
		do_action( 'casnb_database_synced', $ok, $updated, $messages );

		return array(
			'ok'       => $ok,
			'updated'  => $updated,
			'messages' => $messages,
		);
	}

	/**
	 * Try each candidate URL for one role until one installs.
	 *
	 * @param string                                                                               $source Provider key.
	 * @param string                                                                               $role   asn|country|combined.
	 * @param array<int,array{url:string,headers:array<string,string>,sha256:string,label:string}> $plan Candidates.
	 * @param bool                                                                                 $force  Ignore Last-Modified.
	 * @param string                                                                               $set    Database set ('' = main).
	 * @return array{ok:bool,updated:bool,message:string}
	 */
	private static function download_role( $source, $role, array $plan, $force, $set = '' ) {
		$meta   = self::meta( $set )[ $role ] ?? array();
		$dir    = Installer::data_dir( true );
		$errors = array();

		foreach ( $plan as $candidate ) {
			$url   = $candidate['url'];
			$label = self::redact( $candidate['label'] );

			// Cheap HEAD request first: skip the download when nothing changed.
			if ( ! $force && is_readable( Lookup::path( $role, $set ) ) && ( $meta['source'] ?? '' ) === $source && ( $meta['url'] ?? '' ) === $label ) {
				$head = wp_safe_remote_head(
					$url,
					array(
						'timeout'     => 30,
						// Never let credentials follow a redirect (see below).
						'redirection' => isset( $candidate['headers']['Authorization'] ) ? 0 : 5,
						'headers'     => $candidate['headers'],
					)
				);
				if ( ! is_wp_error( $head ) && 200 === (int) wp_remote_retrieve_response_code( $head ) ) {
					$fingerprint = self::fingerprint( $head );
					if ( '' !== $fingerprint && ( $meta['remote'] ?? '' ) === $fingerprint ) {
						self::mark_checked( $role, $set );
						return array(
							'ok'      => true,
							'updated' => false,
							'message' => ucfirst( $role ) . ' database is already up to date.',
						);
					}
				}
			}

			$tmp = $dir . 'tmp-' . $role . '-' . wp_generate_password( 8, false, false );

			// Credentials must not follow redirects to a storage CDN (MaxMind
			// redirects to Cloudflare R2): resolve the redirect ourselves and
			// download the target without the Authorization header.
			$headers = $candidate['headers'];
			if ( isset( $headers['Authorization'] ) ) {
				$first = wp_safe_remote_get(
					$url,
					array(
						'timeout'             => 60,
						'redirection'         => 0,
						'headers'             => $headers,
						// Only the redirect target is needed, never the file itself.
						'limit_response_size' => 1,
					)
				);
				$code0 = is_wp_error( $first ) ? 0 : (int) wp_remote_retrieve_response_code( $first );
				if ( $code0 >= 300 && $code0 < 400 ) {
					$location = (string) wp_remote_retrieve_header( $first, 'location' );
					if ( 0 === strpos( $location, 'https://' ) ) {
						$url     = $location;
						$headers = array();
					}
				}
			}

			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 300,
					// With credentials, no redirect may carry them elsewhere.
					'redirection'         => $headers ? 0 : 5,
					'stream'              => true,
					'filename'            => $tmp,
					'headers'             => $headers,
					// No real MMDB of these sources is near 1 GB.
					'limit_response_size' => 1073741824,
				)
			);
			if ( is_wp_error( $response ) ) {
				$errors[] = $label . ': ' . $response->get_error_message();
				wp_delete_file( $tmp );
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( 200 !== $code ) {
				$errors[] = $label . ': HTTP ' . $code . ( in_array( $code, array( 401, 403 ), true ) ? ' (check your token / license key)' : '' );
				wp_delete_file( $tmp );
				continue;
			}

			// Integrity: compare with the publisher's SHA-256 when one exists.
			if ( '' !== $candidate['sha256'] ) {
				$expected = self::fetch_sha256( $candidate['sha256'], $candidate['headers'] );
				if ( '' === $expected ) {
					$errors[] = $label . ': the checksum file could not be downloaded, so the file was not installed';
					wp_delete_file( $tmp );
					continue;
				}
				if ( ! hash_equals( $expected, (string) hash_file( 'sha256', $tmp ) ) ) {
					$errors[] = $label . ': SHA-256 checksum mismatch, the file was rejected';
					wp_delete_file( $tmp );
					continue;
				}
			}

			$installed = self::install_file( $tmp, $role, $source, $label, self::fingerprint( $response ), $set );
			if ( true === $installed ) {
				return array(
					'ok'      => true,
					'updated' => true,
					'message' => ucfirst( $role ) . ' database updated from ' . $label . '.',
				);
			}
			$errors[] = $label . ': ' . $installed;
		}

		return array(
			'ok'      => false,
			'updated' => false,
			'message' => ucfirst( $role ) . ' database update failed (' . implode( '; ', $errors ) . '). The previous file, if any, is still in use.',
		);
	}

	/**
	 * Download a ".sha256" file and return the 64-hex digest it contains.
	 * Authorization is not sent to redirect targets (same rule as downloads).
	 *
	 * @param string               $url     Checksum URL.
	 * @param array<string,string> $headers Headers for the first request.
	 * @return string Lower-case hex digest, or '' on failure.
	 */
	private static function fetch_sha256( $url, array $headers ) {
		$args = array(
			'timeout'     => 30,
			'redirection' => empty( $headers['Authorization'] ) ? 5 : 0,
			'headers'     => $headers,
		);
		$res  = wp_safe_remote_get( $url, $args );
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 300 && $code < 400 ) {
			$location = (string) wp_remote_retrieve_header( $res, 'location' );
			$res      = 0 === strpos( $location, 'https://' ) ? wp_safe_remote_get( $location, array( 'timeout' => 30 ) ) : null;
			$code     = ( $res && ! is_wp_error( $res ) ) ? (int) wp_remote_retrieve_response_code( $res ) : 0;
		}
		if ( 200 !== $code ) {
			return '';
		}
		return preg_match( '/\b([a-f0-9]{64})\b/i', (string) wp_remote_retrieve_body( $res ), $m ) ? strtolower( $m[1] ) : '';
	}

	/**
	 * Remember that a role was confirmed current (used by the MaxMind 30-day rule).
	 *
	 * @param string $role Role.
	 * @param string $set  Set ('' = main).
	 * @return void
	 */
	private static function mark_checked( $role, $set = '' ) {
		$meta = self::meta( $set );
		if ( isset( $meta[ $role ] ) ) {
			$meta[ $role ]['checked'] = time();
			self::save_meta( $set, $meta );
		}
	}

	/**
	 * Plausibility checks before a new file replaces a working one
	 * (audit 2026-12-09, security #4). A tampered database could otherwise
	 * block the whole site, or the owner.
	 *
	 * - ASN anchors: 8.8.8.8 must be AS15169 and 1.1.1.1 AS13335.
	 * - The country recorded for each recent administrator login must not change.
	 * - Size must stay within 50 % - 200 % of the file it replaces (same source).
	 *
	 * @param string $path   New MMDB file.
	 * @param string $role   Role it will be installed as.
	 * @param string $source Provider key.
	 * @param string $set    Database set ('' = main).
	 * @return true|string
	 */
	public static function sanity_check( $path, $role, $source, $set = '' ) {
		try {
			$reader = new Reader( $path );
			if ( in_array( $role, array( 'asn', 'combined' ), true ) ) {
				foreach ( array(
					'8.8.8.8' => 15169,
					'1.1.1.1' => 13335,
				) as $ip => $asn ) {
					$rec = Lookup::normalize_record( (array) $reader->get( $ip ) );
					if ( null !== $rec['asn'] && $asn !== $rec['asn'] ) {
						$reader->close();
						return sprintf( 'Sanity check failed: %1$s should belong to AS%2$d but the new file says AS%3$d. The file was not installed.', $ip, $asn, $rec['asn'] );
					}
				}
			}
			if ( in_array( $role, array( 'country', 'combined' ), true ) ) {
				foreach ( Protection::recent_admins() as $seen ) {
					if ( '' === $seen['country'] ) {
						continue;
					}
					$rec = Lookup::normalize_record( (array) $reader->get( $seen['ip'] ) );
					if ( '' !== $rec['country'] && $rec['country'] !== $seen['country'] ) {
						$reader->close();
						return sprintf( 'Sanity check failed: the new file places an administrator\'s address (%1$s) in %2$s instead of %3$s. The file was not installed; you can upload it manually if this is expected.', $seen['ip'], $rec['country'], $seen['country'] );
					}
				}
			}
			$reader->close();
		} catch ( \Throwable $e ) {
			return 'Sanity check failed: ' . $e->getMessage();
		}

		$meta = self::meta( $set )[ $role ] ?? array();
		$old  = (int) ( $meta['size'] ?? 0 );
		if ( $old > 0 && ( $meta['source'] ?? '' ) === $source ) {
			$new = (int) filesize( $path );
			if ( $new < $old / 2 || $new > $old * 2 ) {
				return sprintf( 'Sanity check failed: the new file is %1$s bytes, the current one %2$s bytes (a change of more than 50 %%). The file was not installed.', number_format( $new ), number_format( $old ) );
			}
		}
		return true;
	}

	/**
	 * Decompress, verify and atomically install a downloaded or uploaded file.
	 *
	 * @param string $tmp         Temporary file (deleted in every case).
	 * @param string $role        asn|country|combined, or 'auto' to detect.
	 * @param string $source      Provider key.
	 * @param string $label       Origin shown in the UI (URL without secrets, or file name).
	 * @param string $fingerprint Remote ETag / Last-Modified.
	 * @param string $set         Database set ('' = main, or the source key of an extra database).
	 * @return true|string True or an error message.
	 */
	public static function install_file( $tmp, $role, $source, $label, $fingerprint = '', $set = '' ) {
		$res = self::install_file_now( $tmp, $role, $source, $label, $fingerprint, $set );
		return true === $res ? true : self::hide_paths( (string) $res );
	}

	/**
	 * Remove server paths from an error message (audit F-15): the data folder
	 * becomes "the data folder", any other absolute path just its file name.
	 *
	 * @param string $msg Message.
	 * @return string
	 */
	public static function hide_paths( $msg ) {
		$dir = (string) Installer::data_dir();
		if ( '' !== $dir ) {
			$msg = str_replace( array( $dir, untrailingslashit( $dir ) ), array( '[data folder]/', '[data folder]' ), $msg );
		}
		$abs = defined( 'ABSPATH' ) ? untrailingslashit( (string) ABSPATH ) : '';
		if ( '' !== $abs ) {
			$msg = str_replace( $abs, '[site]', $msg );
		}
		return (string) preg_replace_callback(
			'#(?<![\w\]])(?:/[^\s/()\'"]+){2,}#',
			static function ( $m ) {
				return basename( $m[0] );
			},
			$msg
		);
	}

	/**
	 * Does the work of install_file().
	 *
	 * @param string $tmp         Downloaded / uploaded file.
	 * @param string $role        Role or 'auto'.
	 * @param string $source      Provider key.
	 * @param string $label       Origin shown in the UI.
	 * @param string $fingerprint Remote ETag / Last-Modified.
	 * @param string $set         Database set.
	 * @return true|string
	 */
	private static function install_file_now( $tmp, $role, $source, $label, $fingerprint, $set ) {
		Installer::data_dir( true );
		$mmdb = self::to_mmdb( $tmp );
		if ( $mmdb !== $tmp ) {
			wp_delete_file( $tmp );
		}
		if ( ! is_string( $mmdb ) || '' === $mmdb || ! is_file( $mmdb ) ) {
			return is_string( $mmdb ) && '' !== $mmdb && ! is_file( $mmdb ) ? $mmdb : 'The file is not a valid MMDB, .gz or .tar.gz file.';
		}

		$check = self::verify( $mmdb );
		if ( ! $check['ok'] ) {
			wp_delete_file( $mmdb );
			return $check['error'];
		}
		if ( 'auto' === $role ) {
			$role = $check['role'];
		} elseif ( 'combined' !== $role && ! in_array( $role, $check['provides'], true ) && ! in_array( 'combined', $check['provides'], true ) ) {
			wp_delete_file( $mmdb );
			return 'The file does not contain ' . $role . ' data.';
		}

		$sane = self::sanity_check( $mmdb, $role, $source, $set );
		if ( true !== $sane ) {
			wp_delete_file( $mmdb );
			return $sane;
		}

		Lookup::reset();
		$target = Lookup::path( $role, $set );
		// rename() replaces the old file atomically; the old inode is freed
		// as soon as no request is reading it any more.
		if ( ! @rename( $mmdb, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- atomic replace inside our own data directory.
			wp_delete_file( $mmdb );
			return 'Could not move the file into the data folder. Check that the web server may write to it (Database tab, "Data folder").';
		}

		$db          = self::meta( $set );
		$db[ $role ] = array(
			'source'       => $source,
			'url'          => $label,
			'remote'       => $fingerprint,
			'installed_at' => time(),
			'build_epoch'  => $check['build_epoch'],
			'type'         => $check['type'],
			'ip_version'   => $check['ip_version'],
			'nodes'        => $check['nodes'],
			'size'         => (int) filesize( $target ),
			'sha256'       => (string) hash_file( 'sha256', $target ),
			'provides'     => $check['provides'],
		);
		self::save_meta( $set, $db );

		// A combined file makes separate files redundant and vice versa.
		if ( 'combined' === $role ) {
			self::remove_role( 'asn', $set );
			self::remove_role( 'country', $set );
		} else {
			self::remove_role( 'combined', $set );
		}
		self::cleanup_temp();
		if ( '' === $set && in_array( $role, array( 'asn', 'combined' ), true ) ) {
			Asn_Index::build();
		}
		return true;
	}

	/**
	 * Delete an installed role file and its metadata.
	 *
	 * @param string $role Role.
	 * @param string $set  Set ('' = main).
	 * @return void
	 */
	public static function remove_role( $role, $set = '' ) {
		$path = Lookup::path( $role, $set );
		if ( '' !== $path && file_exists( $path ) ) {
			Lookup::reset();
			wp_delete_file( $path );
		}
		$meta = self::meta( $set );
		if ( isset( $meta[ $role ] ) ) {
			unset( $meta[ $role ] );
			self::save_meta( $set, $meta );
		}
	}

	/**
	 * Turn a downloaded file into a plain .mmdb file.
	 *
	 * @param string $path Downloaded file.
	 * @return string Path of the MMDB file (may equal $path), or an error message.
	 */
	public static function to_mmdb( $path ) {
		$head = (string) file_get_contents( $path, false, null, 0, 512 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.

		if ( 0 === strncmp( $head, "\x1f\x8b", 2 ) ) {
			$out = $path . '.unz';
			$err = self::gunzip( $path, $out );
			if ( true !== $err ) {
				wp_delete_file( $out );
				return $err;
			}
			$inner = self::to_mmdb( $out );
			if ( $inner !== $out ) {
				wp_delete_file( $out );
			}
			return $inner;
		}

		if ( strlen( $head ) >= 262 && 'ustar' === substr( $head, 257, 5 ) ) {
			$out = $path . '.mmdb';
			$err = self::untar_first_mmdb( $path, $out );
			if ( true !== $err ) {
				wp_delete_file( $out );
				return $err;
			}
			return $out;
		}

		return $path;
	}

	/**
	 * Stream-decompress a gzip file.
	 *
	 * @param string $in  Source.
	 * @param string $out Destination.
	 * @return true|string
	 */
	private static function gunzip( $in, $out ) {
		if ( ! function_exists( 'gzopen' ) ) {
			return 'The PHP zlib extension is required to unpack .gz files.';
		}
		$src = gzopen( $in, 'rb' );
		$dst = fopen( $out, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming large files.
		if ( ! $src || ! $dst ) {
			return 'Could not open the file for decompression.';
		}
		$total = 0;
		while ( ! gzeof( $src ) ) {
			$chunk = gzread( $src, 1048576 );
			if ( false === $chunk ) {
				break;
			}
			$total += strlen( $chunk );
			if ( $total > self::MAX_BYTES ) {
				gzclose( $src );
				fclose( $dst ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				return 'The decompressed file is larger than 1 GB.';
			}
			fwrite( $dst, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		}
		gzclose( $src );
		fclose( $dst ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return true;
	}

	/**
	 * Extract the first *.mmdb member of a tar archive (MaxMind format).
	 * Minimal reader: regular files, GNU long names and PAX headers.
	 *
	 * @param string $in  Tar file.
	 * @param string $out Destination.
	 * @return true|string
	 */
	private static function untar_first_mmdb( $in, $out ) {
		$fh = fopen( $in, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			return 'Could not open the archive.';
		}
		$long_name = '';
		while ( ! feof( $fh ) ) {
			$header = fread( $fh, 512 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( false === $header || strlen( $header ) < 512 || trim( $header, "\0" ) === '' ) {
				break;
			}
			$name   = rtrim( substr( $header, 0, 100 ), "\0" );
			$size   = octdec( trim( substr( $header, 124, 12 ), "\0 " ) );
			$type   = $header[156];
			$prefix = rtrim( substr( $header, 345, 155 ), "\0" );
			if ( '' !== $prefix ) {
				$name = $prefix . '/' . $name;
			}
			if ( '' !== $long_name ) {
				$name      = $long_name;
				$long_name = '';
			}
			$padded = (int) ( ceil( $size / 512 ) * 512 );

			if ( 'L' === $type ) {
				$long_name = rtrim( (string) fread( $fh, $padded ), "\0" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				continue;
			}
			if ( ( '0' === $type || "\0" === $type ) && '.mmdb' === substr( $name, -5 ) ) {
				if ( $size > self::MAX_BYTES ) {
					fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					return 'The database inside the archive is larger than 1 GB.';
				}
				$dst  = fopen( $out, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
				$left = $size;
				while ( $left > 0 && ! feof( $fh ) ) {
					$chunk = fread( $fh, (int) min( 1048576, $left ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
					if ( false === $chunk || '' === $chunk ) {
						break;
					}
					fwrite( $dst, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
					$left -= strlen( $chunk );
				}
				fclose( $dst ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				return 0 === $left ? true : 'The archive is truncated.';
			}
			fseek( $fh, $padded, SEEK_CUR );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return 'No .mmdb file was found inside the archive.';
	}

	/**
	 * Open a file as MMDB and work out which data it contains.
	 *
	 * @param string $path MMDB file.
	 * @return array{ok:bool,error:string,role:string,provides:string[],type:string,build_epoch:int,ip_version:int,nodes:int}
	 */
	public static function verify( $path ) {
		$out  = array(
			'ok'          => false,
			'error'       => '',
			'role'        => '',
			'provides'    => array(),
			'type'        => '',
			'build_epoch' => 0,
			'ip_version'  => 0,
			'nodes'       => 0,
		);
		$size = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $size < 1024 ) {
			$out['error'] = 'The file is too small to be an IP database (' . $size . ' bytes). The server may have returned an error page.';
			return $out;
		}
		try {
			$reader = new Reader( $path );
			$meta   = $reader->metadata();
			$has    = array(
				'asn'     => false,
				'country' => false,
			);
			foreach ( self::PROBE_IPS as $ip ) {
				if ( 4 === (int) $meta->ipVersion && false !== strpos( $ip, ':' ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- property names of the MaxMind reader library.
					continue;
				}
				$rec = $reader->get( $ip );
				if ( is_array( $rec ) ) {
					$norm           = Lookup::normalize_record( $rec );
					$has['asn']     = $has['asn'] || null !== $norm['asn'];
					$has['country'] = $has['country'] || '' !== $norm['country'];
				}
			}
			$reader->close();
		} catch ( \Throwable $e ) {
			$out['error'] = 'Not a valid MMDB database: ' . $e->getMessage();
			return $out;
		}

		$provides = array_keys( array_filter( $has ) );
		if ( empty( $provides ) ) {
			$out['error'] = 'The database opened, but none of the test addresses returned an ASN or a country. It may be a sample or an unsupported database type (' . $meta->databaseType . ').'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- property names of the MaxMind reader library.
			return $out;
		}
		$out['ok']          = true;
		$out['provides']    = $provides;
		$out['role']        = 2 === count( $provides ) ? 'combined' : $provides[0];
		$out['type']        = (string) $meta->databaseType; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- property names of the MaxMind reader library.
		$out['build_epoch'] = (int) $meta->buildEpoch; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- property names of the MaxMind reader library.
		$out['ip_version']  = (int) $meta->ipVersion; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- property names of the MaxMind reader library.
		$out['nodes']       = (int) $meta->nodeCount; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- property names of the MaxMind reader library.
		return $out;
	}

	/**
	 * ETag or Last-Modified of a response, used to skip unchanged downloads.
	 *
	 * @param array<string,mixed>|\WP_Error $response HTTP response.
	 * @return string
	 */
	private static function fingerprint( $response ) {
		$etag = (string) wp_remote_retrieve_header( $response, 'etag' );
		$mod  = (string) wp_remote_retrieve_header( $response, 'last-modified' );
		return trim( $etag . '|' . $mod, '|' );
	}

	/**
	 * Remove secrets (tokens) from a URL before it is stored or shown.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function redact( $url ) {
		return (string) preg_replace( '/([?&](token|license_key)=)[^&]+/i', '$1***', $url );
	}

	/**
	 * Store the outcome of the last sync for the status screen and notices.
	 *
	 * @param bool   $ok      Success.
	 * @param string $message Message.
	 * @return void
	 */
	private static function record_result( $ok, $message ) {
		Settings::update_state(
			array(
				'last_result' => array(
					'ok'      => (bool) $ok,
					'message' => (string) $message,
					'time'    => time(),
				),
			)
		);
	}

	/**
	 * Delete leftover temp files older than one hour.
	 *
	 * @return void
	 */
	public static function cleanup_temp() {
		$dir = Installer::data_dir();
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) glob( $dir . 'tmp-*' ) as $file ) {
			if ( is_file( $file ) && filemtime( $file ) < time() - HOUR_IN_SECONDS ) {
				wp_delete_file( $file );
			}
		}
		foreach ( (array) glob( $dir . 'incoming/*.part' ) as $file ) {
			if ( is_file( $file ) && filemtime( $file ) < time() - DAY_IN_SECONDS ) {
				wp_delete_file( $file );
			}
		}
	}

	// ---------------------------------------------------------------------
	// Manual upload (chunked) and server-folder import
	// ---------------------------------------------------------------------

	/**
	 * Folder where chunks and SFTP-uploaded files are received.
	 *
	 * @return string
	 */
	public static function incoming_dir() {
		$dir = Installer::data_dir( true );
		if ( '' === $dir ) {
			return '';
		}
		$in = $dir . 'incoming/';
		if ( ! is_dir( $in ) ) {
			wp_mkdir_p( $in );
		}
		return $in;
	}

	/**
	 * Append one chunk to an upload in progress.
	 *
	 * @param string $upload_id 32 hex characters chosen by the browser.
	 * @param int    $index     Chunk number, starting at 0, strictly sequential.
	 * @param string $chunk_tmp PHP temp file of the chunk ($_FILES[...]['tmp_name']).
	 * @return true|string
	 */
	public static function append_chunk( $upload_id, $index, $chunk_tmp ) {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $upload_id ) ) {
			return 'Invalid upload id.';
		}
		if ( ! is_uploaded_file( $chunk_tmp ) && ! ( defined( 'CASNB_TESTING' ) && CASNB_TESTING ) ) {
			return 'Invalid chunk.';
		}
		$in   = self::incoming_dir();
		$part = $in . $upload_id . '.part';
		$key  = 'casnb_up_' . $upload_id;
		$next = (int) get_transient( $key );
		if ( $index > 0 && $index === $next - 1 ) {
			// Retry of a piece that already arrived (the browser lost our answer): accept, do not append twice.
			return true;
		}
		if ( $index !== $next ) {
			return 'Chunks arrived out of order (expected ' . $next . ', got ' . $index . '). Please retry the upload.';
		}
		if ( 0 === $index && file_exists( $part ) ) {
			wp_delete_file( $part );
		}
		$size = file_exists( $part ) ? (int) filesize( $part ) : 0;
		if ( $size + (int) filesize( $chunk_tmp ) > self::MAX_UPLOAD_BYTES ) {
			wp_delete_file( $part );
			delete_transient( $key );
			return 'The file is larger than 512 MB.';
		}
		$data = file_get_contents( $chunk_tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temp file.
		file_put_contents( $part, $data, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- append to our own private file.
		set_transient( $key, $index + 1, DAY_IN_SECONDS );
		return true;
	}

	/**
	 * Finish a chunked upload: verify and install.
	 *
	 * @param string $upload_id Upload id.
	 * @param string $role      auto|asn|country|combined.
	 * @param string $file_name Original file name (display only).
	 * @return true|string
	 */
	public static function finish_upload( $upload_id, $role, $file_name ) {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $upload_id ) ) {
			return 'Invalid upload id.';
		}
		$part = self::incoming_dir() . $upload_id . '.part';
		delete_transient( 'casnb_up_' . $upload_id );
		if ( ! is_file( $part ) ) {
			return 'Upload not found. Please upload the file again.';
		}
		$tmp = Installer::data_dir() . 'tmp-upload-' . wp_generate_password( 8, false, false );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- move inside our own data directory.
		rename( $part, $tmp );
		$result = self::install_file( $tmp, $role, 'custom', 'Uploaded file: ' . sanitize_file_name( $file_name ) );
		if ( true === $result ) {
			Settings::update( array( 'source' => 'custom' ) );
		}
		return $result;
	}

	/**
	 * Files waiting in the incoming folder (uploaded with SFTP / scp).
	 *
	 * @return string[] File names.
	 */
	public static function incoming_files() {
		$in = self::incoming_dir();
		if ( '' === $in ) {
			return array();
		}
		$out = array();
		foreach ( (array) glob( $in . '*' ) as $file ) {
			$name = basename( (string) $file );
			if ( is_file( $file ) && preg_match( '/\.(mmdb|mmdb\.gz|tar\.gz|gz)$/i', $name ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Import a file from the incoming folder.
	 *
	 * @param string $name File name (basename only).
	 * @param string $role auto|asn|country|combined.
	 * @return true|string
	 */
	public static function import_incoming( $name, $role ) {
		$name = basename( $name );
		if ( ! in_array( $name, self::incoming_files(), true ) ) {
			return 'File not found in the incoming folder.';
		}
		$tmp = Installer::data_dir() . 'tmp-import-' . wp_generate_password( 8, false, false );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- move inside our own data directory.
		if ( ! rename( self::incoming_dir() . $name, $tmp ) ) {
			return 'Could not read the file. Check its permissions.';
		}
		$result = self::install_file( $tmp, $role, 'custom', 'Imported file: ' . $name );
		if ( true === $result ) {
			Settings::update( array( 'source' => 'custom' ) );
		}
		return $result;
	}
}
