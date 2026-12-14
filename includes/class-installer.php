<?php
/**
 * Activation, deactivation and the private data directory.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lifecycle helpers.
 */
final class Installer {

	/** WP-Cron hook for the daily database / anti-lockout maintenance. */
	const CRON_HOOK = 'casnb_daily_maintenance';

	/**
	 * Activation: create the data directory, store defaults, allow-list the
	 * activating administrator (PLAN §4.1) and schedule the daily job.
	 * Blocking stays OFF until the admin turns it on (PLAN §4.9).
	 *
	 * @return void
	 */
	public static function activate() {
		if ( false === get_option( CASNB_OPTION, false ) ) {
			add_option( CASNB_OPTION, Settings::defaults(), '', true );
		}
		Settings::flush_cache();
		self::data_dir( true );

		$ip = Client_Ip::get();
		if ( '' !== $ip && ! Ip_Utils::is_private_or_local( $ip ) ) {
			Protection::add_to_whitelist( $ip, 'Added automatically on activation' );
		}
		Protection::refresh_server_ips();
		self::ensure_asn_index();

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'daily', self::CRON_HOOK );
		}
		Settings::update_state( array( 'version' => CASNB_VERSION ) );

		// Cloudflare ranges: refreshed on every activation when the site uses
		// the Cloudflare header (add-only, see Cloudflare), then daily.
		if ( Cloudflare::in_use() ) {
			Cloudflare::refresh( false );
		}
		Cloudflare::sync_schedule();
		Notices::sync_schedule();

		// The one-click emergency link is no longer sent by itself (audit F-04):
		// the owner asks for it on the Lock-out safety tab.
	}

	/**
	 * Settings migration after an update (runs once per version, on admin_init).
	 *
	 * 1.1.0: "automatic" header mode removed (audit #1): sites that used it fall
	 * back to REMOTE_ADDR and must confirm IP detection again; the silent
	 * "countries administrators were seen in" protection becomes an explicit,
	 * visible list; the attribution toggle becomes an explicit choice.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$state = Settings::state();
		if ( CASNB_VERSION === ( $state['version'] ?? '' ) ) {
			return;
		}
		$raw = get_option( CASNB_OPTION, array() );
		$raw = is_array( $raw ) ? $raw : array();
		// 2.0.2 (owner 18:15): the block page shows no credit any more. A site
		// that chose "credit on the block page" chooses again (footer or
		// elsewhere); blocking keeps working meanwhile, and a notice says why.
		if ( isset( $raw['attribution_mode'] ) && 'block_page' === $raw['attribution_mode'] ) {
			$raw['attribution_mode'] = '';
			Settings::update_state( array( 'credit_moved' => time() ) );
		}
		if ( isset( $raw['ip_header'] ) && 'auto' === $raw['ip_header'] ) {
			$raw['ip_header'] = 'remote_addr';
			if ( ! empty( $raw['enabled'] ) ) {
				// Behind a proxy, REMOTE_ADDR alone would let everybody in: pause
				// blocking until the owner confirms IP detection in Setup.
				$raw['enabled'] = false;
				Settings::update_state( array( 'paused_by_upgrade' => 1 ) );
			}
			Settings::update_state( array( 'ip_verified' => '' ) );
		}
		if ( ! empty( $raw['protect_admin_country'] ) ) {
			$countries = (array) ( $raw['protected_countries'] ?? array() );
			foreach ( (array) ( $state['admin_seen'] ?? array() ) as $row ) {
				if ( ! empty( $row['country'] ) ) {
					$countries[] = $row['country'];
				}
			}
			$raw['protected_countries'] = $countries;
		}
		if ( ! isset( $raw['attribution_mode'] ) && ! empty( $raw['show_attribution'] ) ) {
			$raw['attribution_mode'] = ''; // The block page no longer shows a credit (2.0.2): choose again.
		}
		unset( $raw['protect_admin_country'], $raw['show_attribution'] );
		Settings::take_rejected();
		update_option( CASNB_OPTION, Settings::sanitize( array_merge( Settings::defaults(), $raw ) ), true );
		Settings::flush_cache();
		// Entries the stricter 1.2.1 rules removed (for example 0.0.0.0/0 in the
		// allow list, or "-4" read as AS4): shown once on the Overview.
		$gone = Settings::take_rejected();
		if ( $gone ) {
			Settings::update_state( array( 'upgrade_refused' => $gone ) );
		}
		if ( ! empty( $state['db'] ) ) {
			Settings::update_state( array( 'db_consent' => 1 ) );
		}
		self::ensure_asn_index();
		Protection::refresh_server_ips(); // A new version may run on a moved server (audit P-06.6).
		// 1.2.1: one-click links sent by older versions turned blocking off with
		// no code (audit F-04). They stop working now; the owner is told why.
		if ( version_compare( (string) ( $state['version'] ?? '0' ), '1.2.1', '<' ) && ! empty( $state['rescue']['hash'] ) && empty( $state['rescue']['used'] ) && ! Rescue::is_current_format( (array) $state['rescue'] ) ) {
			Settings::update_state(
				array(
					'rescue'         => array(),
					'rescue_retired' => time(),
				)
			);
		}
		// 1.2.3 (QA 1.2.2, M-02): 1.2.1 stored the encrypted copies of the
		// secret link and the one-click link as base64 text; store them again
		// in the current form. The links themselves do not change.
		if ( version_compare( (string) ( $state['version'] ?? '0' ), '1.2.3', '<' ) ) {
			Door::reseal_legacy();
			$r = (array) ( Settings::state()['rescue'] ?? array() );
			if ( Door::is_legacy_sealed( $r['sealed'] ?? '' ) ) {
				$token = Door::unseal( (string) $r['sealed'] );
				if ( '' !== $token ) {
					$r['sealed'] = Door::seal( $token );
					Settings::update_state( array( 'rescue' => $r ) );
				}
			}
			Settings::update_state( array( 'resealed_123' => time() ) );
		}
		Settings::update_state( array( 'version' => CASNB_VERSION ) );
		self::complete_server_src();
	}

	/**
	 * QA 1.2.4, X-01: a site whose data folder moved under 1.2.3 never got
	 * the old block-list path recorded (1.2.3 did not know about it), so 1.2.4
	 * neither mirrored the list nor showed the notice. Fill it in once, for
	 * every site that left an old folder behind and used server-level
	 * blocking (the old list file is still there, or a list was generated
	 * before), then bring the old path up to date at once. Idempotent; runs
	 * on every administrator request until done (also after a re-activation,
	 * which skips the update routine).
	 *
	 * @return void
	 */
	public static function complete_server_src() {
		$state = Settings::state();
		$left  = (array) ( $state['data_dir_left'] ?? array() );
		if ( empty( $left['path'] ) || ! empty( $left['server_src_old'] ) || ! empty( $left['server_src_done'] ) || ! empty( $left['server_src_checked'] ) ) {
			return;
		}
		$old_list                   = trailingslashit( (string) $left['path'] ) . 'casnb-blocklist.txt';
		$used                       = is_file( $old_list ) || ! empty( $state['server_rules']['time'] );
		$left['server_src_checked'] = time();
		if ( $used ) {
			$left['server_src_old'] = $old_list;
		}
		Settings::update_state( array( 'data_dir_left' => $left ) );
		if ( $used ) {
			Server_Rules::sync_old_now();
		}
	}

	/**
	 * Build the network-name index (search by company name, ASN names in the
	 * lists) from the bundled starter ASN database when no index exists yet.
	 *
	 * @return void
	 */
	public static function ensure_asn_index() {
		$path = Asn_Index::path();
		if ( '' !== $path && ! is_readable( $path ) && is_readable( Lookup::read_path( 'asn' ) ) ) {
			Asn_Index::build();
		}
	}

	/**
	 * Deactivation: stop cron. Data and settings stay until uninstall.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( Cloudflare::CRON_HOOK );
		wp_clear_scheduled_hook( Notices::CRON_HOOK );
		wp_clear_scheduled_hook( 'casnb_regenerate_rules' );
	}

	/**
	 * Absolute path of the private data directory (with trailing slash).
	 *
	 * Resolution order:
	 * 1. CASNB_DATA_DIR constant (recommended: a folder outside the web root).
	 * 2. Path stored in the state option (set once, so the early blocker never
	 *    needs wp_upload_dir(), which is not safe that early).
	 * 3. Create wp-content/uploads/country-asn-block-<random>/.
	 *
	 * @param bool $create Create the directory when missing.
	 * @return string Path, or '' when unavailable.
	 */
	public static function data_dir( $create = false ) {
		return self::data_dir_now( $create );
	}

	/**
	 * Security steps of an update that must not wait for an administrator
	 * (QA 1.2.1, N-04: the update routine ran only on the first admin
	 * request, so a 1.2.0 one-click link stayed valid until then). Cheap: a
	 * version compare on every request, real work once.
	 *
	 * @return void
	 */
	public static function early_migrate() {
		$state = Settings::state();
		if ( version_compare( (string) ( $state['version'] ?? '0' ), '1.2.1', '>=' ) ) {
			return;
		}
		if ( ! empty( $state['rescue']['hash'] ) && ! Rescue::is_current_format( (array) $state['rescue'] ) && empty( $state['rescue_retired'] ) ) {
			Settings::update_state(
				array(
					'rescue'         => array(),
					'rescue_retired' => time(),
				)
			);
		}
	}

	/**
	 * Does the work of data_dir().
	 *
	 * @param bool $create Create it when missing.
	 * @return string
	 */
	private static function data_dir_now( $create ) {
		if ( defined( 'CASNB_DATA_DIR' ) && '' !== (string) CASNB_DATA_DIR ) {
			$dir = trailingslashit( (string) CASNB_DATA_DIR );
		} else {
			$state = Settings::state();
			$dir   = isset( $state['data_dir'] ) ? (string) $state['data_dir'] : '';
			// A saved path only says where the folder WAS (audit F-19). After a
			// server move, a restored backup or a new server rule (open_basedir,
			// permissions) PHP may not reach it any more. Check it the same way
			// on every server, without warnings, and repair: find the folder
			// where the site now lives, or record the loss and choose a new
			// folder when an administrator or the daily job is running.
			// A folder that another site wrote its name into (QA 1.2.1, N-05:
			// a staging copy made from the live site shares the saved path, and
			// two sites under one parent folder share the folder name pattern)
			// is never used or deleted by this site.
			$foreign = '' !== $dir && self::dir_usable( $dir ) && ! self::owned_here( $dir, false );
			if ( '' !== $dir && ( $foreign || ! self::dir_usable( $dir ) ) ) {
				$moved = $foreign ? '' : self::find_moved( $dir );
				if ( '' !== $moved ) {
					Settings::update_state(
						array(
							'data_dir'      => $moved,
							'data_dir_lost' => array(),
						)
					);
					$dir = $moved;
				} else {
					if ( empty( $state['data_dir_lost']['path'] ) ) {
						Settings::update_state(
							array(
								'data_dir_lost' => array(
									'path'   => $dir,
									'time'   => time(),
									'reason' => $foreign ? 'copy' : 'unreadable',
									'other'  => $foreign ? self::read_owner( $dir )['created_home'] : '',
								),
							)
						);
					}
					if ( $create ) {
						Settings::update_state( array( 'data_dir' => '' ) );
					}
					$dir = '';
				}
			}
			// A folder created by another user (for example WP-CLI run as root)
			// that the web server cannot write to: choose a new one.
			if ( '' !== $dir && $create && is_dir( $dir ) && ! wp_is_writable( $dir ) ) {
				$dir = '';
				Settings::update_state( array( 'data_dir' => '' ) );
			}
			if ( '' === $dir && $create ) {
				$dir = self::outside_webroot_candidate();
				if ( '' !== $dir && wp_mkdir_p( $dir ) ) {
					self::$made[ $dir ] = true;
					Settings::update_state( array( 'data_dir' => $dir ) );
				} else {
					$dir = '';
				}
			}
			if ( '' === $dir && $create && function_exists( 'wp_upload_dir' ) ) {
				$uploads = wp_upload_dir( null, false );
				if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
					$dir = trailingslashit( $uploads['basedir'] ) . 'country-asn-block-' . wp_generate_password( 12, false, false ) . '/';
					Settings::update_state( array( 'data_dir' => $dir ) );
				}
			}
		}

		if ( '' === $dir ) {
			return '';
		}
		if ( $create && ! is_dir( $dir ) && wp_mkdir_p( $dir ) ) {
			self::$made[ $dir ] = true;
		}
		if ( $create && is_dir( $dir ) ) {
			self::protect_dir( $dir );
			if ( ! defined( 'CASNB_DATA_DIR' ) || '' === (string) CASNB_DATA_DIR ) {
				$dir = self::claim_dir( $dir );
			}
		}
		return $dir;
	}

	/**
	 * Folders this request created (they become "created by this site").
	 *
	 * @var array<string,bool>
	 */
	private static $made = array();

	/**
	 * Mark a folder this site created, or give this site a folder of its own
	 * when it is using a folder it did not create (QA 1.2.2, M-01).
	 *
	 * A folder from 1.2.2 or older says nothing reliable about who created
	 * it: the live site and a staging copy made from it can both point at it.
	 * Neither may take it over. So this site makes a new folder of its own,
	 * copies the database files into it and switches to it; the old folder is
	 * left exactly as it is (only a line saying this site used it is added),
	 * and it is never deleted automatically. The administrator is told.
	 * Runs only when an administrator or the daily job is at work ($create).
	 *
	 * @param string $dir Folder in use.
	 * @return string Folder to use from now on.
	 */
	private static function claim_dir( $dir ) {
		$owner = self::read_owner( $dir );
		if ( isset( self::$made[ $dir ] ) && '' === $owner['created'] && ! $owner['exists'] ) {
			self::write_owner( $dir, $owner, 'created' );
			return $dir;
		}
		if ( '' !== $owner['created'] ) {
			return $dir; // Ours (owned_here() was checked before).
		}
		// QA 1.2.3, V-02.4: after a failed copy (for example a full disk),
		// wait an hour before trying again instead of copying on every page.
		$failed = (array) ( Settings::state()['claim_failed'] ?? array() );
		if ( ! empty( $failed['time'] ) && time() - (int) $failed['time'] < HOUR_IN_SECONDS ) {
			return $dir;
		}
		// QA 1.2.3, V-02.1/2/3: one request at a time. Several administrator
		// requests arrive together right after the update (page, Heartbeat,
		// another tab); without a lock each made its own copy. flock() is
		// atomic in the kernel and is released when the process ends, also
		// after a timeout or a crash, so a lock can never stay stuck.
		$lock = self::claim_lock();
		if ( false === $lock ) {
			return $dir; // Another request is copying: use the old folder for this request.
		}
		try {
			// Another request may have finished the copy just before. Ask the
			// database itself, not a cache (QA 1.2.5, Y-01.2).
			$stored = Settings::stored_state();
			if ( null === $stored ) {
				// The database cannot be read right now (QA 2.0.0, B-01): keep
				// the old folder, which still works, and try again on the next
				// request. A copy made now could not be recorded.
				return $dir;
			}
			$now = (string) ( $stored['data_dir'] ?? '' );
			if ( '' !== $now && $now !== $dir && self::dir_usable( $now ) && self::site_key() === self::read_owner( $now )['created'] ) {
				wp_cache_delete( 'alloptions', 'options' );
				wp_cache_delete( CASNB_STATE_OPTION, 'options' );
				return $now;
			}
			return self::move_out( $dir, $owner );
		} finally {
			self::file_unlock( $lock );
		}
	}

	/**
	 * A copy this site already made of this very old folder (created-by line
	 * with this site's key and a copied-from line naming the old folder),
	 * next to the old folder, next to the WordPress folder or in the uploads
	 * folder. Never a symbolic link, never the old folder, never a folder of
	 * another site, never a folder made for another reason. The newest one
	 * when there are several.
	 *
	 * @param string $old Folder the site moves out of.
	 * @return string Folder with a trailing slash, or ''.
	 */
	private static function find_own_copy( $old ) {
		$old     = trailingslashit( (string) $old );
		$parents = array( dirname( untrailingslashit( $old ) ) );
		$parent  = dirname( untrailingslashit( ABSPATH ) );
		if ( self::basedir_allows( $parent ) ) {
			$parents[] = $parent;
		}
		if ( function_exists( 'wp_upload_dir' ) ) {
			$uploads = wp_upload_dir( null, false );
			if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
				$parents[] = untrailingslashit( (string) $uploads['basedir'] );
			}
		}
		$best = '';
		$time = -1;
		foreach ( array_unique( $parents ) as $p ) {
			foreach ( (array) glob( $p . '/country-asn-block-*', GLOB_ONLYDIR ) as $d ) {
				$d = (string) $d;
				if ( is_link( $d ) || ! preg_match( '/^country-asn-block-(data-)?[A-Za-z0-9]{12}$/', basename( $d ) ) ) {
					continue; // A link is never a folder this plugin made (QA 1.2.4, X-04).
				}
				$d = trailingslashit( $d );
				if ( $d === $old || ! self::dir_usable( $d ) ) {
					continue;
				}
				$own = self::read_owner( $d );
				if ( self::site_key() !== $own['created'] || $own['copied_from'] !== $old ) {
					continue; // Not a copy this site made of THIS old folder (another site, staging, the folder in use).
				}
				$t = (int) @filemtime( $d . self::OWNER_FILE ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- checked above; quiet on odd hosts.
				if ( $t > $time ) {
					$best = $d;
					$time = $t;
				}
			}
		}
		return $best;
	}

	/**
	 * Take the copy lock without waiting.
	 *
	 * @return resource|bool See file_lock().
	 */
	private static function claim_lock() {
		return self::file_lock( 'claim', 0 );
	}

	/**
	 * Take a named lock of this site (a file in the temp folder, flock()).
	 * The kernel releases it when the process ends, also after a timeout or
	 * a crash, so a lock never stays stuck.
	 *
	 * @param string $name    Lock name (claim, state).
	 * @param int    $wait_ms How long to wait for it; 0: do not wait.
	 * @return resource|bool A file handle when taken; true when no lock is
	 *                       possible on this server (work goes on without
	 *                       one, as before); false when another request
	 *                       holds it after the wait.
	 */
	public static function file_lock( $name, $wait_ms ) {
		$file = trailingslashit( get_temp_dir() ) . 'casnb-' . $name . '-' . self::site_key() . '.lock';
		$fh   = @fopen( $file, 'c' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- lock file only; no lock is possible when the temp folder is not writable.
		if ( false === $fh ) {
			// Made by another user (for example WP-CLI as root): a read handle can be locked too.
			$fh = @fopen( $file, 'r' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- lock file only.
		}
		if ( false === $fh ) {
			return true;
		}
		$until = microtime( true ) + $wait_ms / 1000;
		while ( ! flock( $fh, LOCK_EX | LOCK_NB ) ) {
			if ( microtime( true ) >= $until ) {
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- lock file handle.
				return false;
			}
			usleep( 5000 );
		}
		return $fh;
	}

	/**
	 * Release a lock from file_lock() (anything else is ignored).
	 *
	 * @param mixed $lock What file_lock() returned.
	 * @return void
	 */
	public static function file_unlock( $lock ) {
		if ( is_resource( $lock ) ) {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- lock file handle.
		}
	}

	/**
	 * Copy the database files into a new folder of this site's own and
	 * switch to it (called with the copy lock held).
	 *
	 * @param string $dir   Old folder.
	 * @param array  $owner What read_owner() returned for it.
	 * @return string Folder to use from now on.
	 */
	private static function move_out( $dir, array $owner ) {
		// An older folder: note that this site used it, then move out.
		self::write_owner( $dir, $owner, 'adopted' );
		$owner = self::read_owner( $dir );
		// QA 1.2.5, Y-01.3/4: a copy of this old folder that this site already
		// made (by a request that raced, for example on another web server
		// with its own temp folder) is used instead of a new one, so there is
		// never a second copy. Only missing files are copied into it.
		$new    = self::find_own_copy( $dir );
		$reused = '' !== $new;
		if ( ! $reused ) {
			$new = self::outside_webroot_candidate();
		}
		if ( ! $reused && ( '' === $new || ! wp_mkdir_p( $new ) ) ) {
			$new = '';
			if ( function_exists( 'wp_upload_dir' ) ) {
				$uploads = wp_upload_dir( null, false );
				if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
					$new = trailingslashit( $uploads['basedir'] ) . 'country-asn-block-' . wp_generate_password( 12, false, false ) . '/';
					if ( ! wp_mkdir_p( $new ) ) {
						$new = '';
					}
				}
			}
		}
		if ( '' === $new ) {
			self::claim_failed( __( 'no folder could be created', 'country-asn-block' ) );
			return $dir; // Keep using the old one; try again in an hour.
		}
		$copied = true;
		foreach ( (array) glob( $dir . '*' ) as $file ) {
			$name = basename( (string) $file );
			if ( ! is_file( $file ) || in_array( $name, array( self::OWNER_FILE, '.htaccess', 'index.php', 'index.html', 'casnb-applied.txt' ), true ) ) {
				continue;
			}
			if ( $reused && is_file( $new . $name ) ) {
				continue; // Already there (QA 1.2.5, Y-01.4: copy only what is missing).
			}
			if ( ! @copy( $file, $new . $name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_copy -- local copy into our own new folder; a full disk is handled below.
				$copied = false;
				break;
			}
		}
		if ( ! $copied && $reused ) {
			self::claim_failed( __( 'the files could not be copied (disk full or permissions)', 'country-asn-block' ) );
			return $dir; // Never delete a folder this request did not make.
		}
		if ( ! $copied ) {
			foreach ( (array) glob( $new . '*' ) as $file ) {
				wp_delete_file( $file );
			}
			@rmdir( $new ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own empty new folder.
			self::claim_failed( __( 'the files could not be copied (disk full or permissions)', 'country-asn-block' ) );
			return $dir;
		}
		self::$made[ $new ] = true;
		self::protect_dir( $new );
		$mine                = self::read_owner( $new );
		$mine['copied_from'] = $dir;
		self::write_owner( $new, $mine, 'created' );
		$others = array();
		foreach ( $owner['adopted'] as $key => $home ) {
			if ( self::site_key() !== $key ) {
				$others[] = '' !== $home ? $home : __( 'another site', 'country-asn-block' );
			}
		}
		Settings::update_state(
			array(
				'data_dir'      => $new,
				'data_dir_lost' => array(),
				'claim_failed'  => array(),
				'data_dir_left' => array(
					'path'           => $dir,
					'new'            => $new,
					'time'           => time(),
					'others'         => array_values( array_unique( $others ) ),
					// QA 1.2.3, V-01: a server-level block list in the old folder
					// is read by the root timer from that fixed path. Keep writing
					// it there until the owner points the server at the new path.
					'server_src_old' => is_file( $dir . 'casnb-blocklist.txt' ) ? $dir . 'casnb-blocklist.txt' : '',
				),
			)
		);
		return $new;
	}

	/**
	 * One line about the data folder for support (wp casnb status, Database
	 * tab): created by this site, used without being created (older
	 * version), belongs to another site, or not available.
	 *
	 * @return string
	 */
	public static function folder_status() {
		if ( defined( 'CASNB_DATA_DIR' ) && '' !== (string) CASNB_DATA_DIR ) {
			return 'set by CASNB_DATA_DIR';
		}
		$dir   = self::data_dir();
		$state = Settings::state();
		if ( '' === $dir ) {
			$lost = (array) ( $state['data_dir_lost'] ?? array() );
			if ( ! empty( $lost['path'] ) ) {
				return sprintf( 'not available (reason: %s, since %s%s); using the files included in the plugin', (string) ( $lost['reason'] ?? '?' ), wp_date( 'Y-m-d H:i', (int) ( $lost['time'] ?? 0 ) ), '' !== (string) ( $lost['other'] ?? '' ) ? ', belongs to ' . $lost['other'] : '' );
			}
			return 'none yet; using the files included in the plugin';
		}
		$owner = self::read_owner( $dir );
		if ( self::site_key() === $owner['created'] ) {
			$line = 'created by this site';
		} elseif ( '' !== $owner['created'] ) {
			$line = 'belongs to ' . ( '' !== $owner['created_home'] ? $owner['created_home'] : 'another site' );
		} else {
			$line = 'made by an older version (no creator recorded); this site moves to a folder of its own at the next administrator visit';
		}
		$left = (array) ( $state['data_dir_left'] ?? array() );
		if ( ! empty( $left['path'] ) ) {
			$line .= '; old folder left in place: ' . $left['path'];
		}
		return $line;
	}

	/**
	 * Remember a failed copy, so it is tried again only after an hour.
	 *
	 * @param string $reason Short reason.
	 * @return void
	 */
	private static function claim_failed( $reason ) {
		Settings::update_state(
			array(
				'claim_failed' => array(
					'time'   => time(),
					'reason' => (string) $reason,
				),
			)
		);
	}

	/**
	 * Unused copies of the data folder that this site created next to its
	 * current folder (QA 1.2.3, V-02.5: 1.2.3 could make two copies when
	 * several requests arrived together). Never the folder in use, never a
	 * folder set by CASNB_DATA_DIR, never one another site created.
	 *
	 * @return array<int,string> Paths with a trailing slash.
	 */
	public static function unused_copies() {
		if ( defined( 'CASNB_DATA_DIR' ) && '' !== (string) CASNB_DATA_DIR ) {
			return array();
		}
		$cur = self::data_dir();
		if ( '' === $cur ) {
			return array();
		}
		$out = array();
		foreach ( (array) glob( dirname( untrailingslashit( $cur ) ) . '/country-asn-block-*', GLOB_ONLYDIR ) as $d ) {
			if ( is_link( (string) $d ) ) {
				continue; // QA 1.2.4, X-04: a copy this plugin made is always a real folder.
			}
			$d = trailingslashit( (string) $d );
			if ( self::is_unused_copy( $d ) ) {
				$out[] = $d;
			}
		}
		return $out;
	}

	/**
	 * Delete a folder of this plugin without ever following a symbolic link
	 * (QA 1.2.4, X-04): a link inside is removed as a link, a link given as
	 * the folder itself is refused. Same rule as uninstall.php.
	 *
	 * @param string $dir Folder.
	 * @return bool True when the folder is gone.
	 */
	public static function delete_tree( $dir ) {
		$dir = untrailingslashit( (string) $dir );
		if ( '' === $dir || is_link( $dir ) || ! is_dir( $dir ) ) {
			return false;
		}
		foreach ( (array) scandir( $dir ) as $name ) {
			if ( '.' === $name || '..' === $name ) {
				continue;
			}
			$path = $dir . '/' . $name;
			if ( is_link( $path ) || ! is_dir( $path ) ) {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- a link is removed as a link, never followed.
			} else {
				self::delete_tree( $path );
			}
		}
		return @rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own emptied folder.
	}

	/**
	 * Is this folder an unused copy this site created (checked again right
	 * before deleting)?
	 *
	 * @param string $d Folder with trailing slash.
	 * @return bool
	 */
	public static function is_unused_copy( $d ) {
		$d   = trailingslashit( (string) $d );
		$cur = self::data_dir();
		if ( is_link( untrailingslashit( $d ) ) ) {
			return false; // QA 1.2.4, X-04.
		}
		if ( '' === $cur || $d === $cur || ( defined( 'CASNB_DATA_DIR' ) && trailingslashit( (string) CASNB_DATA_DIR ) === $d ) ) {
			return false;
		}
		if ( dirname( untrailingslashit( $d ) ) !== dirname( untrailingslashit( $cur ) ) || ! preg_match( '/^country-asn-block-(data-)?[A-Za-z0-9]{12}$/', basename( untrailingslashit( $d ) ) ) ) {
			return false;
		}
		$left = (array) ( Settings::state()['data_dir_left'] ?? array() );
		if ( ! empty( $left['path'] ) && trailingslashit( (string) $left['path'] ) === $d ) {
			return false;
		}
		return self::dir_usable( $d ) && self::site_key() === self::read_owner( $d )['created'];
	}

	/**
	 * Read a folder's owner file.
	 *
	 * Format since 1.2.3: one "created-by: <key> <home>" line for the site
	 * that made the folder, and "adopted-by: <key> <home>" lines for sites
	 * that used a folder they did not make. A 1.2.2 file ("data folder of
	 * site key <key>") cannot tell the two apart, so it counts as adopted.
	 *
	 * @param string $dir Folder.
	 * @return array{exists:bool,created:string,created_home:string,adopted:array<string,string>,copied_from:string}
	 */
	public static function read_owner( $dir ) {
		$file = trailingslashit( (string) $dir ) . self::OWNER_FILE;
		$out  = array(
			'exists'       => false,
			'created'      => '',
			'created_home' => '',
			'adopted'      => array(),
			'copied_from'  => '',
		);
		$text = @is_readable( $file ) ? (string) @file_get_contents( $file ) : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- tiny local file in our own folder; quiet when unreadable.
		if ( '' === trim( $text ) ) {
			return $out;
		}
		$out['exists'] = true;
		foreach ( preg_split( '/\R/', $text ) as $line ) {
			if ( preg_match( '/^created-by:\s*([a-f0-9]{32})\s*(\S*)/', $line, $m ) ) {
				$out['created']      = $m[1];
				$out['created_home'] = $m[2];
			} elseif ( preg_match( '/^copied-from:\s*(\S.*)$/', $line, $m ) ) {
				$out['copied_from'] = trailingslashit( trim( $m[1] ) );
			} elseif ( preg_match( '/^adopted-by:\s*([a-f0-9]{32})\s*(\S*)/', $line, $m ) ) {
				$out['adopted'][ $m[1] ] = $m[2];
			} elseif ( preg_match( '/data folder of site key ([a-f0-9]{32})/', $line, $m ) ) {
				$out['adopted'][ $m[1] ] = isset( $out['adopted'][ $m[1] ] ) ? $out['adopted'][ $m[1] ] : '';
			}
		}
		return $out;
	}

	/**
	 * This site's home address as used for the key (no http/https).
	 *
	 * @return string
	 */
	public static function site_home() {
		return strtolower( untrailingslashit( (string) preg_replace( '#^https?://#i', '', (string) get_option( 'home' ) ) ) );
	}

	/**
	 * Write the owner file with this site as creator or as one more user.
	 *
	 * @param string $dir   Folder with trailing slash.
	 * @param array  $owner What read_owner() returned.
	 * @param string $how   'created' or 'adopted'.
	 * @return void
	 */
	private static function write_owner( $dir, array $owner, $how ) {
		$key  = self::site_key();
		$home = self::site_home();
		if ( 'created' === $how ) {
			$owner['created']      = $key;
			$owner['created_home'] = $home;
		} elseif ( isset( $owner['adopted'][ $key ] ) && '' !== $owner['adopted'][ $key ] ) {
			return; // Already noted.
		} else {
			$owner['adopted'][ $key ] = $home;
		}
		$text = "Country & ASN Block data folder.\n";
		if ( '' !== $owner['created'] ) {
			$text .= 'created-by: ' . $owner['created'] . ' ' . $owner['created_home'] . "\n";
		}
		if ( ! empty( $owner['copied_from'] ) ) {
			// 2.0.0: the old folder this one is a copy of, so a request that
			// raced can use this copy instead of making another (find_own_copy).
			$text .= 'copied-from: ' . $owner['copied_from'] . "\n";
		}
		foreach ( $owner['adopted'] as $k => $h ) {
			$text .= 'adopted-by: ' . $k . ' ' . $h . "\n";
		}
		$text .= "Only the site in the created-by line deletes this folder (when the plugin is deleted there).\nSites in adopted-by lines used a folder made by an older version; they never delete it.\nDo not copy this file to another site's folder.\n";
		@file_put_contents( trailingslashit( $dir ) . self::OWNER_FILE, $text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- tiny text file in our own folder; a read-only folder is handled by the caller.
	}

	/**
	 * Results of dir_usable() for this request.
	 *
	 * @var array<string,bool>
	 */
	private static $usable = array();

	/**
	 * Can PHP on this server read the folder right now? Same answer on every
	 * server, and no warning when a server rule (open_basedir) forbids it.
	 *
	 * @param string $dir Folder.
	 * @return bool
	 */
	public static function dir_usable( $dir ) {
		$dir = (string) $dir;
		if ( '' === $dir ) {
			return false;
		}
		if ( ! isset( self::$usable[ $dir ] ) ) {
			self::$usable[ $dir ] = self::basedir_allows( $dir ) && @is_dir( $dir ) && @is_readable( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a forbidden path answers with a warning; checked before.
		}
		return self::$usable[ $dir ];
	}

	/**
	 * Is the path inside open_basedir (or is there no such rule)?
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function basedir_allows( $path ) {
		$basedir = (string) ini_get( 'open_basedir' );
		if ( '' === $basedir ) {
			return true;
		}
		$path = trailingslashit( wp_normalize_path( (string) $path ) );
		foreach ( explode( PATH_SEPARATOR, $basedir ) as $allowed ) {
			$allowed = trailingslashit( wp_normalize_path( trim( $allowed ) ) );
			if ( '/' !== $allowed && 0 === strpos( $path, $allowed ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The site was moved together with its data folder: look for the same
	 * folder name in the two places this plugin uses (next to the WordPress
	 * folder, and the uploads folder).
	 *
	 * @param string $old Saved path that cannot be read.
	 * @return string New path, or ''.
	 */
	private static function find_moved( $old ) {
		$name = basename( untrailingslashit( $old ) );
		if ( ! preg_match( '/^country-asn-block-(data-)?[A-Za-z0-9]{12}$/', $name ) ) {
			return '';
		}
		$places = array( dirname( untrailingslashit( ABSPATH ) ) );
		if ( function_exists( 'wp_upload_dir' ) ) {
			$uploads = wp_upload_dir( null, false );
			if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
				$places[] = $uploads['basedir'];
			}
		}
		foreach ( $places as $place ) {
			$try = trailingslashit( $place ) . $name . '/';
			// Only a folder that carries THIS site's name (QA 1.2.1, N-05: a
			// same-named folder of another site was adopted silently).
			if ( $try !== $old && self::dir_usable( $try ) && self::owned_here( $try, true ) ) {
				return $try;
			}
		}
		return '';
	}

	/**
	 * Name of the file that says which site a data folder belongs to.
	 */
	const OWNER_FILE = 'owner.txt';

	/**
	 * This site's key: a hash of its home address (without http/https), so a
	 * copy under another address (staging) gets a different key, and a move
	 * to another server under the same address keeps it.
	 *
	 * @return string
	 */
	public static function site_key() {
		return substr( hash( 'sha256', 'casnb-site|' . self::site_home() ), 0, 32 );
	}

	/**
	 * Does the folder belong to this site?
	 *
	 * @param string $dir    Folder.
	 * @param bool   $strict True: this site's key must be in the owner file.
	 *                       False: a folder with no creator recorded (made by
	 *                       1.2.2 or older) may be used for now.
	 * @return bool
	 */
	public static function owned_here( $dir, $strict ) {
		$owner = self::read_owner( $dir );
		if ( '' !== $owner['created'] ) {
			return self::site_key() === $owner['created'];
		}
		// No creator recorded (made by 1.2.2 or older): usable, never deleted;
		// claim_dir() gives this site a folder of its own. A moved folder is
		// only found again when this site's key is in it.
		return $strict ? isset( $owner['adopted'][ self::site_key() ] ) : true;
	}

	/**
	 * A folder next to the WordPress folder, outside the public web root, when
	 * the server allows it (audit #9: nginx ignores .htaccess). Returns '' when
	 * the parent is not writable, is inside DOCUMENT_ROOT, or open_basedir
	 * would not allow it; the uploads folder is used then.
	 *
	 * @return string
	 */
	private static function outside_webroot_candidate() {
		$parent = dirname( untrailingslashit( ABSPATH ) );
		if ( ! self::basedir_allows( $parent ) ) {
			return ''; // open_basedir: no warning, use the uploads folder.
		}
		$real = @realpath( $parent ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- checked against open_basedir above; still quiet on odd hosts.
		if ( false === $real || ! wp_is_writable( $real ) ) {
			return '';
		}
		$docroot = isset( $_SERVER['DOCUMENT_ROOT'] ) ? realpath( sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) ) : false;
		if ( false === $docroot || '' === $docroot || 0 === strpos( trailingslashit( $real ), trailingslashit( $docroot ) ) ) {
			return '';
		}
		$basedir = (string) ini_get( 'open_basedir' );
		if ( '' !== $basedir ) {
			$ok = false;
			foreach ( explode( PATH_SEPARATOR, $basedir ) as $allowed ) {
				$allowed = realpath( $allowed );
				if ( false !== $allowed && 0 === strpos( trailingslashit( $real ), trailingslashit( $allowed ) ) ) {
					$ok = true;
				}
			}
			if ( ! $ok ) {
				return '';
			}
		}
		return trailingslashit( $real ) . 'country-asn-block-data-' . wp_generate_password( 12, false, false ) . '/';
	}

	/**
	 * Is the data folder inside the public web root?
	 *
	 * @return bool
	 */
	public static function data_dir_is_public() {
		$dir     = realpath( self::data_dir() );
		$docroot = isset( $_SERVER['DOCUMENT_ROOT'] ) ? realpath( sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) ) : false;
		if ( false === $dir ) {
			return false;
		}
		if ( false === $docroot || '' === $docroot ) {
			return 0 === strpos( $dir, realpath( ABSPATH ) );
		}
		return 0 === strpos( trailingslashit( $dir ), trailingslashit( $docroot ) );
	}

	/**
	 * Put deny rules in the data directory. Apache honours .htaccess; nginx
	 * does not, which is why the folder name has a random part and the docs
	 * show an nginx `location` rule. Licenses (MaxMind) forbid making the
	 * database publicly downloadable.
	 *
	 * @param string $dir Directory with trailing slash.
	 * @return void
	 */
	private static function protect_dir( $dir ) {
		$files = array(
			'.htaccess'  => "# Country & ASN Block: private data, never served.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
			'index.html' => '',
		);
		// The owner file is written by claim_dir() (QA 1.2.2, M-01).
		foreach ( $files as $name => $content ) {
			if ( ! file_exists( $dir . $name ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- tiny static files in our own directory; WP_Filesystem may require FTP credentials in this context.
				file_put_contents( $dir . $name, $content );
			}
		}
	}
}
