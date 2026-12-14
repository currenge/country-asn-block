<?php
/**
 * Setup wizard, pre-flight checks and safety actions (audit 2026-12-09).
 *
 * Blocking can only be turned on when:
 *   1. the administrator confirmed that the detected address is really theirs
 *      with the current proxy settings ("IP verified");
 *   2. IP detection shows no problem (private address, Cloudflare not set up,
 *      rejected header);
 *   3. a database is installed;
 *   4. the data credit required by the database license was chosen.
 *
 * Every rule change made while blocking is on runs as a 10-minute trial that
 * undoes itself unless confirmed (class Trial), and an emergency link is
 * e-mailed to the owner (class Rescue).
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wizard + safety actions.
 */
final class Admin_Setup {

	/**
	 * Register hooks (called from Admin::init()).
	 *
	 * @return void
	 */
	public static function init() {
		foreach ( array( 'verify_ip', 'proxy_preset', 'trial_confirm', 'trial_undo', 'rescue_refresh', 'forget_admin', 'asn_preset', 'credit', 'left_hide', 'server_src_done', 'server_src_undo', 'delete_copy' ) as $action ) {
			add_action( 'admin_post_casnb_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
		add_action( 'wp_ajax_casnb_asn_search', array( __CLASS__, 'ajax_asn_search' ) );
		add_action( 'admin_init', array( __CLASS__, 'admin_init' ) );
		add_action(
			'admin_notices',
			static function () {
				Admin::collect_notices( array( Admin_Setup::class, 'notices' ) );
			},
			5
		);
	}

	/**
	 * Runs on every admin request: migration, and a new emergency link when
	 * the previous one was used.
	 *
	 * @return void
	 */
	public static function admin_init() {
		Installer::maybe_upgrade();
		Installer::complete_server_src(); // QA 1.2.4, X-01 (also after a re-activation).
		// The one-click emergency link is never e-mailed (owner decision).
		// F-19: the data folder could not be read; an administrator is here,
		// so choose a new folder now (the files are downloaded again by the
		// "Download now" button or the daily job).
		if ( current_user_can( Admin::CAP ) && ! empty( Settings::state()['data_dir_lost']['path'] ) && '' === Installer::data_dir() ) {
			Installer::data_dir( true );
		}
		// QA 1.2.2, M-01: a folder made by an older version (no creator
		// recorded) is left as it is; this site gets a folder of its own.
		$casnb_dir = Installer::data_dir();
		if ( current_user_can( Admin::CAP ) && '' !== $casnb_dir && ( ! defined( 'CASNB_DATA_DIR' ) || '' === (string) CASNB_DATA_DIR ) && '' === Installer::read_owner( $casnb_dir )['created'] ) {
			Installer::data_dir( true );
		}
		if ( ! empty( Settings::state()['data_dir_lost']['path'] ) && Lookup::installed() ) {
			Settings::update_state( array( 'data_dir_lost' => array() ) ); // Repaired and filled.
		}
	}

	/**
	 * Fingerprint of the IP detection settings the admin confirmed.
	 *
	 * @param array<string,mixed> $s Settings.
	 * @return string
	 */
	public static function ip_fingerprint( array $s ) {
		return md5( $s['ip_header'] . '|' . implode( ',', (array) $s['trusted_proxies'] ) );
	}

	/**
	 * Is IP detection confirmed for these settings?
	 *
	 * @param array<string,mixed> $s Settings.
	 * @return bool
	 */
	public static function ip_verified( array $s ) {
		return self::ip_fingerprint( $s ) === ( Settings::state()['ip_verified'] ?? '' );
	}

	/**
	 * Reasons why blocking cannot be turned on with these settings.
	 *
	 * @param array<string,mixed> $s Settings.
	 * @return array<string,string> code => translated text (empty = ready)
	 */
	public static function preflight( array $s ) {
		$out = array();
		if ( ! Lookup::available() ) {
			$out['database'] = __( 'No IP database is installed yet (step 2).', 'country-asn-block' );
		}
		foreach ( Client_Ip::problems( null, $s ) as $code => $text ) {
			$out[ 'ip-' . $code ] = $text;
		}
		if ( ! self::ip_verified( $s ) ) {
			$out['ip-unverified'] = __( 'Confirm that the detected IP address is yours (step 1). This makes sure the plugin sees real visitor addresses behind your proxy or CDN.', 'country-asn-block' );
		}
		if ( '' !== Sources::get( $s['source'] )['attribution'] && '' === $s['attribution_mode'] ) {
			$out['credit'] = __( 'Choose how the database provider is credited, as its license requires (step 2).', 'country-asn-block' );
		}
		return $out;
	}

	/**
	 * Wizard complete?
	 *
	 * @return bool
	 */
	public static function is_complete() {
		$s = Settings::all();
		return ! self::preflight( $s ) && ( $s['countries'] || $s['blocked_asns'] ) && $s['enabled'];
	}

	/**
	 * Render the "Setup" tab.
	 *
	 * @return void
	 */
	public static function render() {
		$s     = Settings::all();
		$res   = Client_Ip::resolve( null, $s );
		$probs = Client_Ip::problems( null, $s );
		$ok_ip = self::ip_verified( $s ) && ! $probs;
		$db    = Lookup::available();
		$need  = '' !== Sources::get( $s['source'] )['attribution'];
		$ok_cr = ! $need || '' !== $s['attribution_mode'];

		echo '<p class="casnb-lead">' . esc_html__( 'Three short steps. Blocking stays off until every step is done, and your own access is protected at each step.', 'country-asn-block' ) . '</p>';

		// Owner's request (16:43): back up before anything else.
		echo '<section class="casnb-card casnb-backup" role="note"><h2>' . esc_html__( 'Before anything else: back up your site', 'country-asn-block' ) . '</h2>';
		echo '<p><strong>' . esc_html__( 'Make a full backup of your WordPress installation before you turn blocking on (best: before you activate the plugin).', 'country-asn-block' ) . '</strong></p><ol>';
		foreach ( array(
			__( 'Full WordPress backup: all files (including wp-content and wp-config.php) and the database. Use your host\'s backup tool or a backup plugin.', 'country-asn-block' ),
			__( 'Server snapshot: if the site runs on a cloud server (for example AWS EC2 or Lightsail, Google Cloud, DigitalOcean, Azure), also take a snapshot of the server or its disk in the provider\'s console.', 'country-asn-block' ),
			__( 'A copy on your own computer: if you can, download the backup, so you still have it when the server or the hosting account cannot be reached.', 'country-asn-block' ),
		) as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol><p>' . esc_html__( 'A wrong blocking rule can lock out your visitors or you. Trial mode and emergency login help, but a backup always takes you back to a working site.', 'country-asn-block' ) . '</p></section>';

		// Step 1.
		echo '<section class="casnb-card ' . ( $ok_ip ? 'casnb-ok' : 'casnb-warn' ) . '"><h2>' . esc_html__( 'Step 1: Confirm your IP address', 'country-asn-block' ) . ( $ok_ip ? ' ✓' : '' ) . '</h2>';
		echo '<dl class="casnb-dl"><dt>' . esc_html__( 'Your address as the plugin sees it', 'country-asn-block' ) . '</dt><dd><code dir="ltr">' . esc_html( '' !== $res['ip'] ? $res['ip'] : '—' ) . '</code></dd>';
		echo '<dt>' . esc_html__( 'Connection comes from', 'country-asn-block' ) . '</dt><dd><code dir="ltr">' . esc_html( $res['remote'] ) . '</code></dd>';
		echo '<dt>' . esc_html__( 'Proxy setting', 'country-asn-block' ) . '</dt><dd>' . esc_html( Client_Ip::header_labels()[ $s['ip_header'] ] ) . '</dd></dl>';
		foreach ( $probs as $text ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $text ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Compare with the address any "what is my IP" website shows you. If they differ, choose how your site is connected:', 'country-asn-block' ) . '</p><p>';
		$suggest = Client_Ip::suggest_mode();
		foreach ( array(
			'none'       => __( 'Directly (no proxy)', 'country-asn-block' ),
			'nginx'      => __( 'nginx or another proxy on this server', 'country-asn-block' ),
			'cloudflare' => __( 'Cloudflare', 'country-asn-block' ),
		) as $preset => $label ) {
			$recommended = ( 'none' === $preset && 'remote_addr' === $suggest ) || ( 'nginx' === $preset && in_array( $suggest, array( 'x_real_ip', 'x_forwarded_for' ), true ) ) || ( 'cloudflare' === $preset && 'cf_connecting_ip' === $suggest );
			Admin::action_button( 'proxy_preset', $label . ( $recommended ? ' ' . __( '(detected)', 'country-asn-block' ) : '' ), $recommended ? 'button casnb-recommended' : 'button', array( 'preset' => $preset ) );
		}
		echo '</p><p class="description">' . wp_kses_post( sprintf( /* translators: %s: link */ __( 'Load balancer or another setup? Use the <a href="%s">IP detection</a> tab.', 'country-asn-block' ), esc_url( Admin::url( 'proxy' ) ) ) ) . '</p>';
		if ( ! $probs && '' !== $res['ip'] && ! Ip_Utils::is_non_public( $res['ip'] ) ) {
			/* translators: %s: IP */
			Admin::action_button( 'verify_ip', sprintf( __( 'Yes, %s is my address', 'country-asn-block' ), $res['ip'] ), $ok_ip ? 'button' : 'button button-primary' );
		}
		echo '</section>';

		// Step 2.
		echo '<section class="casnb-card ' . ( $db && $ok_cr ? 'casnb-ok' : 'casnb-warn' ) . '"><h2>' . esc_html__( 'Step 2: Download the IP database', 'country-asn-block' ) . ( $db && $ok_cr ? ' ✓' : '' ) . '</h2>';
		echo '<p>' . esc_html( Sources::get( $s['source'] )['label'] ) . ' · ' . wp_kses_post( sprintf( /* translators: %s: link */ __( '<a href="%s">other sources</a>', 'country-asn-block' ), esc_url( Admin::url( 'database' ) ) ) ) . '</p>';
		if ( Lookup::using_starter() ) {
			echo '<p class="casnb-big">' . esc_html__( 'Blocking by country and by network already works: the plugin includes two starter databases (DB-IP Lite, December 2026: countries and networks, both for IPv4 and IPv6). Download the database for current data; it is then kept up to date automatically.', 'country-asn-block' ) . '</p>';
		}
		if ( ! Lookup::installed() && Sources::get( $s['source'] )['downloadable'] ) {
			echo '<p class="description">' . esc_html__( 'The file is downloaded from the provider only when you click the button, and is then kept up to date automatically.', 'country-asn-block' ) . '</p>';
			Admin::action_button(
				'sync',
				__( 'Download now', 'country-asn-block' ),
				'button button-primary',
				array(
					'force' => '1',
					'tab'   => 'setup',
				)
			);
		} elseif ( Lookup::installed() ) {
			echo '<p class="casnb-good">' . esc_html__( 'Installed.', 'country-asn-block' ) . '</p>';
		}
		if ( $need ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="casnb-credit-form"><input type="hidden" name="action" value="casnb_credit">';
			wp_nonce_field( 'casnb_credit' );
			echo '<fieldset><legend><strong>' . esc_html__( 'Credit for the data provider (required by its license)', 'country-asn-block' ) . '</strong></legend>';
			echo '<label class="casnb-radio"><input type="radio" name="attribution_mode" value="footer"' . checked( $s['attribution_mode'], 'footer', false ) . ' required> ' . esc_html__( 'Show the credit in a small line at the bottom of every page (most complete)', 'country-asn-block' ) . '</label>';
			echo '<label class="casnb-radio"><input type="radio" name="attribution_mode" value="elsewhere"' . checked( $s['attribution_mode'], 'elsewhere', false ) . '> ' . esc_html__( 'I credit the provider elsewhere on my site myself (for example on the privacy page with the shortcode [casnb_credit])', 'country-asn-block' ) . '</label>';
			echo '<p class="description">' . esc_html__( 'Credit text:', 'country-asn-block' ) . ' <span class="casnb-credit">' . wp_kses(
				Sources::get( $s['source'] )['attribution'],
				array(
					'a' => array(
						'href' => array(),
						'rel'  => array(),
					),
				)
			) . '</span></p>';
			echo '<p class="description">' . esc_html__( 'Nothing is added to your public pages unless you choose so here (WordPress.org guideline 10). IPtoASN is public domain and needs no credit.', 'country-asn-block' ) . '</p>';
			submit_button( __( 'Save credit choice', 'country-asn-block' ), 'secondary', 'submit', false );
			echo '</fieldset></form>';
		}
		echo '</section>';

		// Before step 3: emergency login (owner's request: first-time
		// installers verify their e-mail and store the backup codes first).
		$door = Door::status();
		echo '<section class="casnb-card ' . ( $door['complete'] ? 'casnb-ok' : 'casnb-warn' ) . '"><h2>' . esc_html__( 'Before you block anything: prepare emergency login', 'country-asn-block' ) . ( $door['complete'] ? ' ✓' : '' ) . '</h2>';
		echo '<p class="casnb-big">' . esc_html__( 'Verify your e-mail address, save your secret emergency link and write down your backup codes. If a rule ever blocks you, they get you back in without FTP or SSH.', 'country-asn-block' ) . '</p>';
		echo '<p>' . esc_html( ( $door['email'] ? '✓ ' : '○ ' ) . __( 'E-mail address verified', 'country-asn-block' ) . '   ' . ( $door['link'] ? '✓ ' : '○ ' ) . __( 'Secret link created', 'country-asn-block' ) . '   ' . ( $door['codes'] ? '✓ ' : '○ ' ) . __( 'Backup codes created', 'country-asn-block' ) ) . '</p>';
		echo '<p><a class="button' . ( $door['complete'] ? '' : ' button-primary button-hero' ) . '" href="' . esc_url( Admin::url( 'door' ) ) . '">' . esc_html( $door['complete'] ? __( 'Open Emergency login', 'country-asn-block' ) : __( 'Set up emergency login (3 minutes)', 'country-asn-block' ) ) . '</a></p>';
		echo '</section>';

		// Step 3.
		$pre = self::preflight( $s );
		echo '<section class="casnb-card ' . ( $s['enabled'] ? 'casnb-ok' : 'casnb-info' ) . '"><h2>' . esc_html__( 'Step 3: Choose what to block and turn it on', 'country-asn-block' ) . ( $s['enabled'] ? ' ✓' : '' ) . '</h2>';
		echo '<p>' . wp_kses_post( sprintf( /* translators: %s: link */ __( 'Pick countries and networks on the <a href="%s">Blocking rules</a> tab.', 'country-asn-block' ), esc_url( Admin::url( 'rules' ) ) ) ) . '</p>';
		self::render_rescue_status();
		if ( $pre ) {
			echo '<p><strong>' . esc_html__( 'Blocking cannot be turned on yet:', 'country-asn-block' ) . '</strong></p><ul class="casnb-facts">';
			foreach ( $pre as $text ) {
				echo '<li>' . esc_html( $text ) . '</li>';
			}
			echo '</ul>';
		} elseif ( ! $s['enabled'] ) {
			echo '<p>' . esc_html__( 'When you turn blocking on, you have 10 minutes to confirm that everything works. If you do not confirm (for example because you locked yourself out), the change is undone automatically.', 'country-asn-block' ) . '</p>';
			Admin::action_button(
				'save',
				__( 'Turn blocking on (10-minute trial)', 'country-asn-block' ),
				'button button-primary',
				array(
					'tab'     => 'overview',
					'enabled' => '1',
				)
			);
		}
		echo '</section>';
	}

	/**
	 * One-click emergency link: shown to administrators with Copy and
	 * "Refresh link" (owner decision 15:59/16:20: never e-mailed).
	 *
	 * @return void
	 */
	public static function render_rescue_status() {
		$link = Rescue::current_link();
		echo '<div class="casnb-rescue">';
		// 2.0.2 UX review: say what this box is before anything else.
		echo '<p><strong>' . esc_html__( 'Optional: a one-click emergency pause link', 'country-asn-block' ) . '</strong><br>' . esc_html__( 'A second way back in, next to the secret link of Emergency login: with a backup code or an e-mailed code, it pauses all blocking for 60 minutes. You can skip it.', 'country-asn-block' ) . '</p>';
		if ( '' !== $link ) {
			echo '<p><strong>' . esc_html__( 'Your one-click emergency link:', 'country-asn-block' ) . '</strong></p>';
			Admin::copy_line( $link, __( 'One-click emergency link', 'country-asn-block' ) );
			echo '<p class="description">' . esc_html__( 'Copy it to your password manager or print it. It is shown only here, to administrators, and is never e-mailed. With a backup code or an e-mailed code it pauses blocking for 60 minutes; without a code it changes nothing. It works once.', 'country-asn-block' ) . '</p>';
		} elseif ( Rescue::has_link() ) {
			echo '<p>' . esc_html__( 'A one-click link exists but was made by an older version and cannot be shown. Click "Refresh link" to get one you can copy here.', 'country-asn-block' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'No one-click link yet. Click "Create the link" to make one; it appears here with a Copy button.', 'country-asn-block' ) . '</p>';
		}
		if ( ! Door::codes_left() && '' === Door::verified_email() ) {
			echo '<p class="casnb-bad-line">' . wp_kses_post( sprintf( /* translators: %s: link */ __( 'The link needs a backup code or an e-mailed code, and you have neither yet. <a href="%s">Set up Emergency login</a> first.', 'country-asn-block' ), esc_url( Admin::url( 'door' ) ) ) ) . '</p>';
		}
		Admin::action_button( 'rescue_refresh', Rescue::has_link() ? __( 'Refresh link (make a new one)', 'country-asn-block' ) : __( 'Create the link', 'country-asn-block' ), 'button' );
		echo '</div>';
	}

	/**
	 * Admin notices: IP detection problems, trial countdown, expired MaxMind.
	 *
	 * @return void
	 */
	public static function notices() {
		if ( ! current_user_can( Admin::CAP ) ) {
			return;
		}
		$s     = Settings::all();
		$state = Settings::state();

		if ( Trial::active() ) {
			$mins = (int) ceil( Trial::seconds_left() / 60 );
			echo '<div class="notice notice-warning casnb-trial"><p><strong>' . esc_html__( 'Country & ASN Block: please confirm the new rules.', 'country-asn-block' ) . '</strong> ';
			/* translators: %d: minutes */
			echo esc_html( sprintf( _n( 'If you do not confirm within %d minute, the previous rules come back automatically.', 'If you do not confirm within %d minutes, the previous rules come back automatically.', $mins, 'country-asn-block' ), $mins ) ) . '</p><p>';
			Admin::action_button( 'trial_confirm', __( 'Everything works: keep the new rules', 'country-asn-block' ), 'button button-primary' );
			Admin::action_button( 'trial_undo', __( 'Undo now', 'country-asn-block' ), 'button' );
			echo '</p></div>';
		}
		if ( ! empty( $state['trial_reverted'] ) && (int) $state['trial_reverted'] > time() - DAY_IN_SECONDS ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__( 'Country & ASN Block: unconfirmed rule changes were undone automatically.', 'country-asn-block' ) . '</p></div>';
			Settings::update_state( array( 'trial_reverted' => 0 ) );
		}
		// Detection error: every visitor looks like this server, so nothing is
		// really blocked (audit P-06.9).
		$me = Client_Ip::get();
		if ( $s['enabled'] && '' !== $me && in_array( $me, Protection::server_ips(), true ) ) {
			/* translators: %s: IP address */
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Country & ASN Block: nothing is really blocked.', 'country-asn-block' ) . '</strong> ' . esc_html( sprintf( __( 'Your address is detected as %s, which is this server\'s own address. Every visitor probably looks like the server, and the server is always allowed. Fix the proxy header on the IP detection tab.', 'country-asn-block' ), $me ) ) . ' <a href="' . esc_url( Admin::url( 'proxy' ) ) . '">' . esc_html__( 'IP detection', 'country-asn-block' ) . '</a></p></div>';
		}
		if ( $s['enabled'] ) {
			foreach ( Client_Ip::problems( null, $s ) as $text ) {
				echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Country & ASN Block is not working correctly:', 'country-asn-block' ) . '</strong> ' . esc_html( $text ) . ' <a href="' . esc_url( Admin::url( 'setup' ) ) . '">' . esc_html__( 'Fix it', 'country-asn-block' ) . '</a></p></div>';
			}
		}
		if ( ! empty( $state['paused_by_upgrade'] ) && ! $s['enabled'] ) {
			echo '<div class="notice notice-warning"><p>' . wp_kses_post( sprintf( /* translators: %s: link */ __( '<strong>Country & ASN Block 1.1 paused blocking</strong> because the automatic proxy-header mode was removed for security. <a href="%s">Confirm your IP address in Setup</a> and turn blocking on again.', 'country-asn-block' ), esc_url( Admin::url( 'setup' ) ) ) ) . '</p></div>';
		} elseif ( ! empty( $state['paused_by_upgrade'] ) ) {
			Settings::update_state( array( 'paused_by_upgrade' => 0 ) );
		}
		// Data folder lost (server move, restore, new server rule; audit F-19 / t22 C3).
		$lost = (array) ( $state['data_dir_lost'] ?? array() );
		if ( ! empty( $lost['path'] ) ) {
			echo '<div class="notice notice-error"><p><strong>' . ( 'copy' === ( $lost['reason'] ?? '' ) ? esc_html__( 'Country & ASN Block: this site was using the data folder of another site.', 'country-asn-block' ) : esc_html__( 'Country & ASN Block: the data folder could not be read any more.', 'country-asn-block' ) ) . '</strong> ';
			if ( 'copy' === ( $lost['reason'] ?? '' ) ) {
				$other = '' !== (string) ( $lost['other'] ?? '' ) ? (string) $lost['other'] : __( 'another site', 'country-asn-block' );
				/* translators: 1: folder, 2: date, 3: address of the other site */
				echo esc_html( sprintf( __( 'Saved folder: %1$s (since %2$s). It was made by %3$s, usually the live site this copy (for example a staging site) was made from, so this site does not use it and will never delete it. This site now gets its own folder. Until new files are downloaded, the databases included in the plugin are used.', 'country-asn-block' ), Database_Manager::hide_paths( (string) $lost['path'] ), wp_date( 'Y-m-d H:i', (int) ( $lost['time'] ?? time() ) ), $other ) );
			} else {
				/* translators: 1: folder, 2: date */
				echo esc_html( sprintf( __( 'Saved folder: %1$s (since %2$s). This happens after a server move, a restored backup or a new server rule (open_basedir, permissions). Until new files are downloaded, the databases included in the plugin are used.', 'country-asn-block' ), Database_Manager::hide_paths( (string) $lost['path'] ), wp_date( 'Y-m-d H:i', (int) ( $lost['time'] ?? time() ) ) ) );
			}
			if ( '' !== Installer::data_dir() ) {
				echo ' ' . esc_html__( 'A new data folder was made. Download the database into it now.', 'country-asn-block' ) . ' <a class="button button-primary" href="' . esc_url( Admin::url( 'setup' ) ) . '">' . esc_html__( 'Download now', 'country-asn-block' ) . '</a>';
			}
			echo '</p></div>';
		}
		// QA 1.2.2, M-03: backup codes made before 1.2.2.
		if ( Door::has_legacy_codes() ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Country & ASN Block: your emergency backup codes were made by an older version.', 'country-asn-block' ) . '</strong> ' . esc_html__( 'They work, but it is recommended to create new codes and save them.', 'country-asn-block' ) . ' <a class="button" href="' . esc_url( Admin::url( 'door' ) . '#casnb-door-codes' ) . '">' . esc_html__( 'Create new codes', 'country-asn-block' ) . '</a></p></div>';
		}
		// QA 1.2.3, V-01: the root timer still reads the block list from the
		// old folder. The list is written there too until the owner updates
		// the server; this says exactly how. Not hidden by "I know, hide this".
		// QA 1.2.4, X-02.3: "I updated the server" was clicked, but the
		// server's receipt shows it still reads the old path. On every admin
		// page, with a one-click way back.
		$stale = Server_Rules::stale_after_done();
		if ( $stale ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Country & ASN Block: the server firewall still reads the OLD block list.', 'country-asn-block' ) . '</strong> ';
			/* translators: %s: date and time */
			echo esc_html( sprintf( __( 'It last applied it at %s, after you clicked "I updated the server". Lists are no longer written there, so new protected (always allowed) addresses do not reach the firewall and you could be locked out. Update the server, or keep writing to the old path:', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) $stale['time'] ) ) ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="casnb_server_src_undo">';
			wp_nonce_field( 'casnb_server_src_undo' );
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Keep writing to the old path', 'country-asn-block' ) . '</button></p></form></div>';
		}
		$old_src = Server_Rules::old_src();
		if ( '' !== $old_src ) {
			self::server_path_notice( $old_src, Installer::data_dir() . 'casnb-blocklist.txt', (array) ( $state['server_rules'] ?? array() ) );
		}
		// QA 1.2.2, M-01: this site moved out of a folder made by an older
		// version. The old folder is kept; the administrator decides.
		$left = (array) ( $state['data_dir_left'] ?? array() );
		if ( ! empty( $left['path'] ) && empty( $left['hidden'] ) ) {
			$others = array_filter( array_map( 'strval', (array) ( $left['others'] ?? array() ) ) );
			echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Country & ASN Block: this site now has a data folder of its own.', 'country-asn-block' ) . '</strong> ';
			/* translators: 1: new folder, 2: old folder */
			echo esc_html( sprintf( __( 'The databases were copied to %1$s. The old folder %2$s was made by an older version of the plugin, which could share it with a copy of this site (for example a staging site). It was not changed and is never deleted automatically.', 'country-asn-block' ), (string) ( $left['new'] ?? '' ), (string) $left['path'] ) ) . ' ';
			if ( $others ) {
				/* translators: %s: site addresses */
				echo esc_html( sprintf( __( 'It was also used by: %s. Leave it while that site still runs an older version.', 'country-asn-block' ), implode( ', ', $others ) ) ) . ' ';
			}
			if ( '' !== Server_Rules::old_src() ) {
				// QA 1.2.3, V-01.5: deleting it now would freeze the firewall.
				echo esc_html__( 'Do not delete it yet: your server\'s block list timer still reads it (see the red notice).', 'country-asn-block' ) . '</p>';
			} else {
				echo esc_html__( 'When no site uses it any more, you can delete it yourself (its owner.txt lists the sites that used it).', 'country-asn-block' ) . '</p>';
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="casnb_left_hide">';
			wp_nonce_field( 'casnb_left_hide' );
			echo '<p><button type="submit" class="button">' . esc_html__( 'I know, hide this', 'country-asn-block' ) . '</button></p></form></div>';
		}
		// Network rules need network data (an installed database with countries only).
		if ( ( $s['blocked_asns'] || $s['allowed_asns'] ) && Lookup::available() && ! Lookup::has_asn() ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Country & ASN Block: your network (ASN) rules are not active yet.', 'country-asn-block' ) . '</strong> ' . esc_html__( 'The installed database has countries only. Download a database with networks (for example DB-IP Lite, the default) to use network rules.', 'country-asn-block' ) . ' <a class="button" href="' . esc_url( Admin::url( 'setup' ) ) . '">' . esc_html__( 'Download now', 'country-asn-block' ) . '</a></p></div>';
		}
		// Emergency link used (audit evidence t08): stays until dismissed.
		if ( ! empty( $state['rescue_used']['time'] ) ) {
			$ru   = $state['rescue_used'];
			$addr = '' !== (string) ( $ru['ip'] ?? '' ) ? (string) $ru['ip'] : __( '(no visitor address detected)', 'country-asn-block' );
			if ( ! empty( $ru['raw'] ) && ( $ru['ip'] ?? '' ) !== $ru['raw'] ) {
				/* translators: %s: IP address */
				$addr .= ' ' . sprintf( __( '(connection address %s)', 'country-asn-block' ), $ru['raw'] );
			}
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Country & ASN Block: the one-click emergency link was used', 'country-asn-block' ) . '</strong> ';
			if ( ! empty( $ru['until'] ) ) {
				/* translators: 1: date, 2: IP address, 3: time */
				echo esc_html( sprintf( __( 'on %1$s from %2$s, with a code. Blocking was paused until %3$s and then resumed by itself. If this was not you, change your passwords, refresh the one-click link and create new backup codes.', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) $ru['time'] ), $addr, wp_date( 'H:i', (int) $ru['until'] ) ) );
			} else {
				/* translators: 1: date, 2: IP address */
				echo esc_html( sprintf( __( 'on %1$s from %2$s (version 1.2.0 or older: blocking was turned off). If this was not you, change your passwords. Turn blocking on again on the Overview tab.', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) $ru['time'] ), $addr ) );
			}
			echo '</p><p>';
			Admin::action_button( 'rescue_ack', __( 'I know, hide this', 'country-asn-block' ), 'button' );
			echo '</p></div>';
		}
		// 1.2.1 update: older one-click links no longer work (audit P-04.6).
		if ( ! empty( $state['rescue_retired'] ) ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Country & ASN Block: your old emergency link no longer works', 'country-asn-block' ) . '</strong> ' . esc_html__( 'Links e-mailed by version 1.2.0 or older turned blocking off without any code, so anybody who saw the e-mail could switch your protection off. If you want a one-click link again, make a new one on the Lock-out safety tab and copy it from there: it asks for a backup code or an e-mailed code and only pauses blocking for 60 minutes. The emergency sign-in page with backup codes is the main way in.', 'country-asn-block' ) . '</p><p>';
			echo '<a class="button button-primary" href="' . esc_url( Admin::url( 'safety' ) . '#casnb-rescue-card' ) . '">' . esc_html__( 'Get a new one-click link (Lock-out safety)', 'country-asn-block' ) . '</a>';
			echo ' ';
			Admin::action_button( 'rescue_ack', __( 'I know, hide this', 'country-asn-block' ), 'button' );
			echo '</p></div>';
		}
		// Database update failed: date, reason and (MaxMind) the removal date.
		$h = Database_Manager::health();
		if ( $h['failed'] && $h['last_ok'] ) {
			echo '<div class="notice notice-warning casnb-health"><p><strong>' . esc_html__( 'Country & ASN Block: the database update failed', 'country-asn-block' ) . '</strong></p><p>';
			/* translators: 1: date of the failed attempt, 2: date of the last successful update */
			echo esc_html( sprintf( __( 'Last attempt: %1$s (failed). Last successful update: %2$s.', 'country-asn-block' ), wp_date( 'Y-m-d H:i', $h['failed_at'] ), wp_date( 'Y-m-d', $h['last_ok'] ) ) ) . ' ';
			echo esc_html( $h['message'] ) . ' <a href="' . esc_url( Admin::url( 'database' ) ) . '">' . esc_html__( 'Open the Database tab', 'country-asn-block' ) . '</a></p>';
			if ( $h['remove_at'] ) {
				/* translators: %s: date */
				echo '<p class="casnb-red">' . esc_html( sprintf( __( 'Important: if the update keeps failing, the MaxMind database will be removed on %s (30 days after the last successful update), because the MaxMind GeoLite license does not allow using an older copy. From that day nothing is blocked until a download succeeds.', 'country-asn-block' ), wp_date( 'Y-m-d', $h['remove_at'] ) ) ) . '</p>';
			} else {
				echo '<p>' . esc_html__( 'The installed database keeps working meanwhile; it only gets older. DB-IP, IPtoASN and IPinfo data is not removed automatically.', 'country-asn-block' ) . '</p>';
			}
			echo '</div>';
		}
		// Daily jobs not running (WP-Cron off and no server cron).
		$last_cron = (int) ( $state['last_cron'] ?? 0 );
		if ( $last_cron && $last_cron < time() - 3 * DAY_IN_SECONDS ) {
			/* translators: %s: date */
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( 'Country & ASN Block: the daily update job last ran on %s. WP-Cron may be switched off on this site. The Database tab shows a server cron line that fixes this.', 'country-asn-block' ), wp_date( 'Y-m-d', $last_cron ) ) ) . '</p></div>';
		}
		if ( ! empty( $state['maxmind_expired'] ) ) {
			echo '<div class="notice notice-error"><p>' . wp_kses_post( sprintf( /* translators: %s: link */ __( '<strong>Country & ASN Block:</strong> the MaxMind database could not be updated for 30 days and was deleted, as the GeoLite license requires. Blocking is paused. <a href="%s">Download it again</a>.', 'country-asn-block' ), esc_url( Admin::url( 'database' ) ) ) ) . '</p></div>';
		}
	}

	// ---------------------------------------------------------------------
	// Actions.
	// ---------------------------------------------------------------------

	/**
	 * Confirm IP detection.
	 *
	 * @return void
	 */
	public static function handle_verify_ip() {
		Admin::require_cap();
		check_admin_referer( 'casnb_verify_ip' );
		$s = Settings::all();
		if ( Client_Ip::problems( null, $s ) ) {
			Admin::back( 'setup', __( 'IP detection still has a problem; fix it first.', 'country-asn-block' ), false );
		}
		Settings::update_state( array( 'ip_verified' => self::ip_fingerprint( $s ) ) );
		$ip = Client_Ip::get( null, $s );
		Protection::add_to_whitelist( $ip, 'Confirmed as my address in the setup wizard' );
		Admin::back( 'setup', __( 'IP detection confirmed. Your address was added to the allow list.', 'country-asn-block' ) );
	}

	/**
	 * Apply a proxy preset (none / nginx / cloudflare).
	 *
	 * @return void
	 */
	public static function handle_proxy_preset() {
		Admin::require_cap();
		check_admin_referer( 'casnb_proxy_preset' );
		$preset  = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		$changes = array();
		if ( 'none' === $preset ) {
			$changes = array( 'ip_header' => 'remote_addr' );
		} elseif ( 'nginx' === $preset ) {
			$mode    = ! empty( $_SERVER['HTTP_X_REAL_IP'] ) || empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? 'x_real_ip' : 'x_forwarded_for';
			$changes = array(
				'ip_header'       => $mode,
				'trusted_proxies' => array( '127.0.0.1/32', '::1/128' ),
			);
		} elseif ( 'cloudflare' === $preset ) {
			// Cloudflare's own ranges are trusted automatically for this header
			// (built-in + refreshed, see Cloudflare::ranges()); the loopback
			// entries cover nginx/Apache on this server between Cloudflare and PHP.
			$changes = array(
				'ip_header'       => 'cf_connecting_ip',
				'trusted_proxies' => array( '127.0.0.1/32', '::1/128' ),
			);
		}
		if ( $changes ) {
			$new = array_merge( Settings::all(), $changes );
			if ( $new['enabled'] && ! self::ip_verified( Settings::sanitize( $new ) ) ) {
				// Detection changed: pause blocking until the admin confirms again.
				$changes['enabled'] = false;
			}
			Settings::update( $changes );
			if ( 'cloudflare' === $preset ) {
				Cloudflare::refresh( true );
			}
			Cloudflare::sync_schedule();
		}
		Admin::back( isset( $_POST['tab'] ) && 'proxy' === $_POST['tab'] ? 'proxy' : 'setup', __( 'Proxy settings updated. Check the detected address, then confirm it.', 'country-asn-block' ) );
	}

	/**
	 * Undo "I updated the server" (QA 1.2.4, X-02.4): write to the old path
	 * again and bring it up to date at once.
	 *
	 * @return void
	 */
	public static function handle_server_src_undo() {
		Admin::require_cap();
		check_admin_referer( 'casnb_server_src_undo' );
		$left = (array) ( Settings::state()['data_dir_left'] ?? array() );
		unset( $left['server_src_done'] );
		if ( ! Settings::update_state( array( 'data_dir_left' => $left ) ) ) {
			Admin::back( 'server', Settings::not_saved_message(), false );
		}
		Server_Rules::sync_old_now();
		Admin::back( 'server', __( 'The block list is written to the old path again and was brought up to date now. Update the server when you can.', 'country-asn-block' ) );
	}

	/**
	 * Delete an unused copy of the data folder that this site created (QA
	 * 1.2.3, V-02.5). The conditions are checked again here.
	 *
	 * @return void
	 */
	public static function handle_delete_copy() {
		Admin::require_cap();
		check_admin_referer( 'casnb_delete_copy' );
		$path = isset( $_POST['path'] ) ? trailingslashit( sanitize_text_field( wp_unslash( $_POST['path'] ) ) ) : '';
		if ( '' === $path || ! in_array( $path, Installer::unused_copies(), true ) || ! Installer::is_unused_copy( $path ) ) {
			Admin::back( 'database', __( 'That folder is not an unused copy of this site; nothing was deleted.', 'country-asn-block' ), false );
		}
		$ok = Installer::delete_tree( $path ); // Never follows a symbolic link (QA 1.2.4, X-04).
		/* translators: %s: folder */
		Admin::back( 'database', $ok ? sprintf( __( 'Deleted %s.', 'country-asn-block' ), $path ) : __( 'The folder could not be deleted (permissions). Delete it by hand.', 'country-asn-block' ), (bool) $ok );
	}

	/**
	 * Notice: the server-level firewall still reads the old block list path
	 * (QA 1.2.3, V-01.3; layout after the owner's UI/UX review 00:40,
	 * ticket UI-01). Full notice on the plugin's pages, where its CSS and
	 * JavaScript are loaded; a short notice with a link elsewhere in wp-admin.
	 *
	 * @param string $old_src Path the server reads now.
	 * @param string $new_src Path the plugin writes.
	 * @param array  $rules   Last generation result.
	 * @return void
	 */
	private static function server_path_notice( $old_src, $new_src, array $rules ) {
		$headline = __( 'Server update needed: the firewall still reads the old block list', 'country-asn-block' );
		$page     = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses the layout.
		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses the layout.
		if ( Admin::SLUG !== $page ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html( 'Country & ASN Block: ' . $headline ) . '</strong></p><p>' . esc_html__( 'Your protected (always allowed) IP addresses reach the server firewall only through this list. Update the path on the server so you cannot be locked out.', 'country-asn-block' ) . '</p><p><a class="button button-primary" href="' . esc_url( Admin::url( 'server' ) ) . '">' . esc_html__( 'Show me how', 'country-asn-block' ) . '</a></p></div>';
			return;
		}
		echo '<div class="notice notice-error casnb-path-notice">';
		echo '<h2>' . esc_html( $headline ) . '</h2>';
		if ( ! empty( $rules['mirror_error'] ) ) {
			// QA 1.2.4, X-01.3: the old list cannot be kept up to date.
			echo '<p class="casnb-error"><strong>' . esc_html( (string) $rules['mirror_error'] ) . '</strong></p>';
		}
		echo '<p>' . esc_html__( 'Your data folder moved during an update, but the server-level firewall still reads the block list from the old folder. Run the three steps below on the server, then confirm at the end of the steps. Until then, every list is also written to the old folder (when it is still there), so blocking and your protected addresses keep working.', 'country-asn-block' ) . '</p>';
		echo '<table class="casnb-paths" role="presentation"><tr><th scope="row">' . esc_html__( 'Server reads now', 'country-asn-block' ) . '</th><td><code class="casnb-path-old" dir="ltr">' . esc_html( $old_src ) . '</code></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Set it to', 'country-asn-block' ) . '</th><td><code class="casnb-path-new" dir="ltr">' . esc_html( $new_src ) . '</code></td></tr></table>';
		echo '<details><summary>' . esc_html__( 'Why this matters (lock-out protection)', 'country-asn-block' ) . '</summary>';
		echo '<p>' . esc_html__( 'The firewall blocks visitors before WordPress runs, so being logged in or using the emergency link will not get you through. Your protected addresses (administrator IPs, allow list, this server\'s own IPs) reach the firewall only through this list.', 'country-asn-block' ) . '</p><ul>';
		echo '<li>' . wp_kses( __( 'A <strong>new</strong> protected address (for example a new home or office IP before you travel) is let through only after the server reads the new list. Otherwise you can be locked out.', 'country-asn-block' ), array( 'strong' => array() ) ) . '</li>';
		echo '<li>' . wp_kses( __( 'An <strong>old</strong> address you removed from the protected list stays protected until the server reads the new list.', 'country-asn-block' ), array( 'strong' => array() ) ) . '</li></ul></details>';
		echo '<details' . ( 'server' === $tab ? ' open' : '' ) . '><summary>' . esc_html__( 'Server commands (SSH, with sudo)', 'country-asn-block' ) . '</summary><ol class="casnb-steps">';
		echo '<li><strong>' . esc_html__( 'Point the service at the new file.', 'country-asn-block' ) . '</strong><p>' . esc_html__( 'Run:', 'country-asn-block' ) . '</p>';
		self::cmd_block( 'sudo systemctl edit casnb-apply.service', __( 'Step 1 command', 'country-asn-block' ) );
		echo '<p>' . esc_html__( 'In the editor, change only the path in the line Environment=CASNB_SRC=… and keep every other line (for example CASNB_FW=none behind Cloudflare). If the file is empty, paste these two lines. Save and close.', 'country-asn-block' ) . '</p>';
		self::cmd_block( "[Service]\nEnvironment=CASNB_SRC=" . $new_src, __( 'Step 1 lines', 'country-asn-block' ) );
		echo '</li><li><strong>' . esc_html__( 'Watch the new file instead of the old one.', 'country-asn-block' ) . '</strong><p>' . esc_html__( 'Run:', 'country-asn-block' ) . '</p>';
		self::cmd_block( 'sudo systemctl edit casnb-apply.path', __( 'Step 2 command', 'country-asn-block' ) );
		echo '<p>' . esc_html__( 'Replace the PathChanged lines with these two lines and keep any other line. If the file is empty, paste all three lines. Save and close.', 'country-asn-block' ) . '</p>';
		self::cmd_block( "[Path]\nPathChanged=\nPathChanged=" . $new_src, __( 'Step 2 lines', 'country-asn-block' ) );
		echo '<p class="casnb-note">' . wp_kses( __( 'Keep the empty <code>PathChanged=</code> line. It clears the old path.', 'country-asn-block' ), array( 'code' => array() ) ) . '</p>';
		echo '</li><li><strong>' . esc_html__( 'Reload and apply now.', 'country-asn-block' ) . '</strong>';
		self::cmd_block( "sudo systemctl daemon-reload\nsudo systemctl restart casnb-apply.path\nsudo systemctl start casnb-apply.service && journalctl -u casnb-apply -n 5\nsystemctl show casnb-apply.service -p Environment", __( 'Step 3 commands', 'country-asn-block' ) );
		echo '<p class="casnb-note">' . esc_html__( 'Check that the log shows no errors, that CASNB_SRC shows the new path and that CASNB_FW (if you set it) still has your value.', 'country-asn-block' ) . '</p></li></ol>';
		// QA 1.2.4, X-02.6: the confirmation is at the end of the steps, so it
		// cannot be clicked without seeing them.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="casnb-actions"><input type="hidden" name="action" value="casnb_server_src_done">';
		wp_nonce_field( 'casnb_server_src_done' );
		echo '<p><label><input type="checkbox" name="casnb_ran_steps" value="1" required> ' . esc_html__( 'I ran the three steps on the server', 'country-asn-block' ) . '</label></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'I updated the server', 'country-asn-block' ) . '</button></p>';
		/* translators: %s: link to the Server level tab */
		echo '<p class="description">' . wp_kses( sprintf( __( 'The plugin refuses this while the server\'s receipt shows it still reads the old path. After you click, lists are written only to the new folder. Then open %s and check that "Last applied by the server" shows the new path. Only then delete the old folder.', 'country-asn-block' ), '<a href="' . esc_url( Admin::url( 'server' ) ) . '">' . esc_html__( 'Server level', 'country-asn-block' ) . '</a>' ), array( 'a' => array( 'href' => array() ) ) ) . '</p></form></details>';
		if ( 'server' !== $tab ) {
			echo '<p class="description">' . esc_html__( 'Open "Server commands" above for the steps; the confirmation is at their end.', 'country-asn-block' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * One copyable command block (dark, no wrapping, Copy button).
	 *
	 * @param string $text  Lines.
	 * @param string $label Accessible name.
	 * @return void
	 */
	private static function cmd_block( $text, $label ) {
		echo '<div class="casnb-cmd-wrap"><pre class="casnb-cmd" dir="ltr" tabindex="0" role="region" aria-label="' . esc_attr( $label ) . '">' . esc_html( $text ) . '</pre><button type="button" class="button button-small casnb-cmd-copy" data-casnb-copy aria-label="' . esc_attr( sprintf( /* translators: %s: block name */ __( 'Copy: %s', 'country-asn-block' ), $label ) ) . '">' . esc_html__( 'Copy', 'country-asn-block' ) . '</button></div>';
	}

	/**
	 * The owner pointed the server timer at the new path (QA 1.2.3, V-01.3):
	 * stop writing the list to the old path.
	 *
	 * @return void
	 */
	public static function handle_server_src_done() {
		Admin::require_cap();
		check_admin_referer( 'casnb_server_src_done' );
		// QA 1.2.4, X-02.5: never stop writing to the old path while the
		// server proves it still reads it.
		$receipt = Server_Rules::last_receipt();
		if ( $receipt && Server_Rules::old_path_known() === $receipt['source'] && time() - (int) $receipt['time'] < 30 * MINUTE_IN_SECONDS ) {
			/* translators: %s: date and time */
			Admin::back( 'server', sprintf( __( 'Not saved: the server applied the OLD path at %s. Run step 3 on the server, wait a minute and try again.', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) $receipt['time'] ) ), false );
		}
		if ( empty( $_POST['casnb_ran_steps'] ) ) {
			Admin::back( 'server', __( 'Not saved: tick "I ran the three steps on the server" first.', 'country-asn-block' ), false );
		}
		$left = (array) ( Settings::state()['data_dir_left'] ?? array() );
		if ( $left ) {
			$left['server_src_done'] = time();
			if ( ! Settings::update_state( array( 'data_dir_left' => $left ) ) ) {
				Admin::back( 'server', Settings::not_saved_message(), false );
			}
		}
		Admin::back( 'server', __( 'Saved. The block list is now written only to the new path. Check below that the server applied it ("Last applied by the server").', 'country-asn-block' ) );
	}

	/**
	 * Hide the notice about the old data folder (QA 1.2.2, M-01).
	 *
	 * @return void
	 */
	public static function handle_left_hide() {
		Admin::require_cap();
		check_admin_referer( 'casnb_left_hide' );
		$left = (array) ( Settings::state()['data_dir_left'] ?? array() );
		if ( $left ) {
			$left['hidden'] = time();
			Settings::update_state( array( 'data_dir_left' => $left ) );
		}
		Admin::back( 'database', __( 'Notice hidden. The old folder is still listed on the Database tab.', 'country-asn-block' ) );
	}

	/**
	 * Save the credit choice.
	 *
	 * @return void
	 */
	public static function handle_credit() {
		Admin::require_cap();
		check_admin_referer( 'casnb_credit' );
		$mode = isset( $_POST['attribution_mode'] ) ? sanitize_key( wp_unslash( $_POST['attribution_mode'] ) ) : '';
		Settings::update( array( 'attribution_mode' => $mode ) );
		Admin::back( 'setup', __( 'Credit choice saved.', 'country-asn-block' ) );
	}

	/**
	 * Keep the rules of the running trial.
	 *
	 * @return void
	 */
	public static function handle_trial_confirm() {
		Admin::require_cap();
		check_admin_referer( 'casnb_trial_confirm' );
		Trial::confirm();
		Admin::back( 'overview', __( 'New rules confirmed.', 'country-asn-block' ) );
	}

	/**
	 * Undo the rules of the running trial.
	 *
	 * @return void
	 */
	public static function handle_trial_undo() {
		Admin::require_cap();
		check_admin_referer( 'casnb_trial_undo' );
		Trial::undo();
		Settings::update_state( array( 'trial_reverted' => 0 ) );
		Admin::back( 'overview', __( 'The previous rules are back.', 'country-asn-block' ) );
	}

	/**
	 * Make a new one-click link (the old one stops working) and show it.
	 *
	 * @return void
	 */
	public static function handle_rescue_refresh() {
		Admin::require_cap();
		check_admin_referer( 'casnb_rescue_refresh' );
		Rescue::generate();
		Settings::update_state( array( 'rescue_retired' => 0 ) );
		Admin::back( 'safety', __( 'New one-click emergency link created; the old one no longer works. Copy it from the field below.', 'country-asn-block' ), true, array( 'casnb_focus' => 'rescue' ) );
	}

	/**
	 * Forget a remembered administrator IP.
	 *
	 * @return void
	 */
	public static function handle_forget_admin() {
		Admin::require_cap();
		check_admin_referer( 'casnb_forget_admin' );
		$ip = isset( $_POST['ip'] ) ? (string) Ip_Utils::normalize_ip( sanitize_text_field( wp_unslash( $_POST['ip'] ) ) ) : '';
		Protection::forget_admin_ip( $ip );
		Admin::back( 'safety', __( 'Address removed.', 'country-asn-block' ) );
	}

	/**
	 * Add a ready-made ASN list to the blocked networks.
	 *
	 * @return void
	 */
	public static function handle_asn_preset() {
		Admin::require_cap();
		check_admin_referer( 'casnb_asn_preset' );
		$key     = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		$presets = Asn_Index::presets();
		if ( ! isset( $presets[ $key ] ) ) {
			Admin::back( 'rules', __( 'Unknown list.', 'country-asn-block' ), false );
		}
		$old   = Settings::all();
		$new   = $old;
		$field = 'allowed' === $presets[ $key ]['target'] ? 'allowed_asns' : 'blocked_asns';
		// Adding to one list removes the same networks from the other one.
		$other         = 'allowed_asns' === $field ? 'blocked_asns' : 'allowed_asns';
		$new[ $field ] = array_merge( $old[ $field ], $presets[ $key ]['asns'] );
		$new[ $other ] = array_values( array_diff( $old[ $other ], $presets[ $key ]['asns'] ) );
		$new           = Protection::guard_current_admin( Settings::sanitize( $new ) );
		Settings::update( $new );
		if ( null === Trial::guard( $old ) ) {
			Admin::back( 'rules', Settings::not_saved_message(), false );
		}
		Admin::back(
			'rules',
			'allowed_asns' === $field
				/* translators: %d: number of networks */
				? sprintf( __( '%d networks added to "Always allow these ASNs".', 'country-asn-block' ), count( $presets[ $key ]['asns'] ) )
				/* translators: %d: number of networks */
				: sprintf( __( '%d networks added to the blocked list.', 'country-asn-block' ), count( $presets[ $key ]['asns'] ) )
		);
	}

	/**
	 * Search ASNs by number or company name.
	 *
	 * @return void
	 */
	public static function ajax_asn_search() {
		if ( ! current_user_can( Admin::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'country-asn-block' ) ), 403 );
		}
		check_ajax_referer( 'casnb_ajax', 'nonce' );
		$q = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		if ( mb_strlen( $q ) < 2 ) {
			wp_send_json_success( array( 'results' => array() ) );
		}
		wp_send_json_success( array( 'results' => Asn_Index::search( $q, 25 ) ) );
	}
}
