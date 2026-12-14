<?php
/**
 * Admin tab "Emergency login": verify an e-mail address with a one-time
 * code, create the secret link and the backup codes, see who used the door.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Emergency login screen and its actions.
 */
final class Admin_Door {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		foreach ( array( 'door_email_send', 'door_email_verify', 'door_email_remove', 'door_link_new', 'door_codes_new', 'door_revoke', 'door_ack', 'door_notify_test' ) as $action ) {
			add_action( 'admin_post_casnb_' . $action, array( __CLASS__, 'handle_' . substr( $action, 5 ) ) );
		}
		add_action(
			'admin_notices',
			static function () {
				Admin::collect_notices( array( Admin_Door::class, 'notices' ) );
			},
			6
		);
	}

	/**
	 * Secrets shown once: kept 10 minutes for the current user only.
	 *
	 * @param array<string,mixed>|null $value Value to keep, or null to read (and delete).
	 * @return array<string,mixed>
	 */
	private static function once( $value = null ) {
		$key = 'casnb_door_once_' . get_current_user_id();
		if ( null !== $value ) {
			set_transient( $key, $value, 10 * MINUTE_IN_SECONDS );
			return $value;
		}
		$v = get_transient( $key );
		delete_transient( $key );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Reminder until emergency login is set up; notice after the door was used.
	 *
	 * @return void
	 */
	public static function notices() {
		if ( ! current_user_can( Admin::CAP ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ours   = $screen && false !== strpos( (string) $screen->id, Admin::SLUG );
		$st     = Door::status();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( ! $st['complete'] && 'door' !== $tab && ( $ours || ( $screen && in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) ) ) {
			echo '<div class="notice notice-warning casnb-door-notice"><p><strong>' . esc_html__( 'Country & ASN Block: set up emergency login (3 minutes).', 'country-asn-block' ) . '</strong> '
				. esc_html__( 'If a rule ever blocks you, a secret link with a backup code or a code sent to your verified e-mail gets you back in, without FTP or SSH.', 'country-asn-block' )
				. ' <a class="button button-primary" href="' . esc_url( Admin::url( 'door' ) ) . '">' . esc_html__( 'Set it up now', 'country-asn-block' ) . '</a></p></div>';
		}
		if ( Door::login_url_changed() ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Country & ASN Block: your WordPress login address changed after the emergency link was created.', 'country-asn-block' ) . '</strong> ';
			/* translators: 1: saved address, 2: current address */
			echo esc_html( sprintf( __( 'The emergency sign-in would send you to %1$s, but the login page is now %2$s. Create a new secret link: the old one is erased and the new one points to the current login address.', 'country-asn-block' ), Door::login_url(), Door::live_login_url() ) );
			echo ' <a class="button button-primary" href="' . esc_url( Admin::url( 'door' ) . '#casnb-door-link' ) . '">' . esc_html__( 'Create a new link', 'country-asn-block' ) . '</a></p></div>';
		}
		$used = Settings::state()['door_used'] ?? array();
		if ( ! empty( $used['time'] ) ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Country & ASN Block: the emergency sign-in was used', 'country-asn-block' ) . '</strong> ';
			if ( 'cookie' === ( $used['pass'] ?? '' ) ) {
				/* translators: 1: date, 2: connection address */
				echo esc_html( sprintf( __( 'on %1$s (connection address %2$s). No visitor address could be detected, so only that browser is let through for 24 hours. Fix IP detection, and if this was not you, remove the browser pass under Emergency login, change your password and create a new link and new codes.', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) $used['time'] ), '' !== (string) ( $used['raw'] ?? '' ) ? (string) $used['raw'] : __( 'unknown', 'country-asn-block' ) ) ) . '</p><p>';
			} else {
				/* translators: 1: date, 2: IP address */
				echo esc_html( sprintf( __( 'on %1$s from %2$s. That address is let through for 24 hours. If this was not you, remove it under Emergency login, change your password and create a new link and new codes.', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) $used['time'] ), '' !== (string) ( $used['ip'] ?? '' ) ? (string) $used['ip'] : (string) ( $used['raw'] ?? '' ) ) ) . '</p><p>';
			}
			Admin::action_button( 'door_ack', __( 'I know, hide this', 'country-asn-block' ), 'button' );
			echo ' <a class="button" href="' . esc_url( Admin::url( 'door' ) ) . '">' . esc_html__( 'Open Emergency login', 'country-asn-block' ) . '</a></p></div>';
		}
	}

	/**
	 * The tab.
	 *
	 * @return void
	 */
	public static function render() {
		$d    = Door::data();
		$st   = Door::status();
		$once = self::once();
		$me   = wp_get_current_user();

		echo '<section class="casnb-card casnb-door-intro"><h2>' . esc_html__( 'Emergency login: get back in when a rule blocks you', 'country-asn-block' ) . '</h2>';
		echo '<p class="casnb-big">' . esc_html__( 'Prepare this once, now, while you can still log in. If your country or network is ever blocked (for example while you travel), you open your secret link from any device and type ONE code: a backup code, or a 6-digit code that the site e-mails to your verified address. Your device is then let through for 24 hours and you log in to WordPress with your normal user name and password.', 'country-asn-block' ) . '</p>';
		echo '<ol class="casnb-door-steps">';
		$steps = array(
			array( $st['email'], __( 'Verify your e-mail address', 'country-asn-block' ) ),
			array( $st['link'], __( 'Create and save the secret link', 'country-asn-block' ) ),
			array( $st['codes'], __( 'Create and save the backup codes', 'country-asn-block' ) ),
		);
		foreach ( $steps as $i => $step ) {
			echo '<li class="' . ( $step[0] ? 'is-done' : 'is-todo' ) . '"><span class="casnb-door-num">' . ( $step[0] ? '✓' : (int) ( $i + 1 ) ) . '</span> ' . esc_html( $step[1] ) . '</li>';
		}
		echo '</ol>';
		if ( $st['complete'] ) {
			echo '<p class="casnb-ok-line">' . esc_html__( 'Emergency login is ready.', 'country-asn-block' ) . ( $st['email'] && $st['codes'] ? '' : ' ' . esc_html__( 'Tip: set up both the e-mail and the backup codes, so you have a second way in.', 'country-asn-block' ) ) . '</p>';
		}
		echo '</section>';

		// Step 1: e-mail.
		echo '<section class="casnb-card" id="casnb-door-email"><h2>' . esc_html__( 'Step 1 — Verify your e-mail address', 'country-asn-block' ) . '</h2>';
		echo '<p>' . esc_html__( 'Sign-in codes are sent only to an address that you confirmed with a 6-digit code (the last one confirmed); the secret link is never e-mailed. Use an address you can read when the site is down, preferably not one hosted on this site.', 'country-asn-block' ) . '</p>';
		$email   = Door::verified_email();
		$pending = (array) ( $d['pending'] ?? array() );
		if ( '' !== $email ) {
			/* translators: 1: e-mail address, 2: date */
			echo '<p class="casnb-ok-line">' . esc_html( sprintf( __( 'Verified: %1$s (on %2$s).', 'country-asn-block' ), $email, wp_date( 'Y-m-d H:i', (int) $d['email_verified'] ) ) ) . '</p>';
		}
		if ( ! empty( $pending['hash'] ) && (int) $pending['expires'] > time() ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="casnb-door-form">';
			echo '<input type="hidden" name="action" value="casnb_door_email_verify">';
			wp_nonce_field( 'casnb_door_email_verify' );
			/* translators: 1: e-mail address, 2: time */
			echo '<p><label for="casnb-door-otp">' . esc_html( sprintf( __( 'We sent a 6-digit code to %1$s. Type it here before %2$s:', 'country-asn-block' ), $pending['email'], wp_date( 'H:i', (int) $pending['expires'] ) ) ) . '</label></p>';
			echo '<input id="casnb-door-otp" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="casnb-door-otp" dir="ltr" placeholder="123456" required> ';
			echo '<button type="submit" class="button button-primary button-hero">' . esc_html__( 'Verify', 'country-asn-block' ) . '</button></form>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="casnb-door-form">';
		echo '<input type="hidden" name="action" value="casnb_door_email_send">';
		wp_nonce_field( 'casnb_door_email_send' );
		echo '<p><label for="casnb-door-mail">' . esc_html( '' !== $email ? __( 'Use another address:', 'country-asn-block' ) : __( 'Your e-mail address:', 'country-asn-block' ) ) . '</label><br>';
		echo '<input type="email" id="casnb-door-mail" name="email" class="regular-text" dir="ltr" required value="' . esc_attr( ! empty( $pending['email'] ) ? $pending['email'] : ( '' !== $email ? '' : $me->user_email ) ) . '"> ';
		echo '<button type="submit" class="button' . ( '' === $email ? ' button-primary' : '' ) . '">' . esc_html__( 'Send a confirmation code', 'country-asn-block' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'The code is valid for 10 minutes; 5 wrong tries cancel it. The verified address changes only after the new one is confirmed.', 'country-asn-block' ) . '</p></form>';
		if ( '' !== $email ) {
			Admin::action_button( 'door_email_remove', __( 'Remove the verified address', 'country-asn-block' ), 'button button-link-delete' );
		}
		echo '</section>';

		// Step 2: link.
		echo '<section class="casnb-card" id="casnb-door-link"><h2>' . esc_html__( 'Step 2 — Your secret emergency link', 'country-asn-block' ) . '</h2>';
		echo '<p>' . esc_html__( 'A very long, secret address that opens the emergency sign-in page even when your country or network is blocked. Anyone without it sees nothing special. Save it in your password manager or print it.', 'country-asn-block' ) . '</p>';
		// The live link first: a link shown "once" after an earlier refresh may
		// already be replaced (found by the QA tests: a dead link was shown).
		$link_now = Door::current_link();
		if ( '' === $link_now && '' !== (string) ( $once['link'] ?? '' ) ) {
			$t        = (string) wp_parse_url( (string) $once['link'], PHP_URL_QUERY );
			$link_now = ( preg_match( '/casnb_door=([A-Za-z0-9]+)/', $t, $m ) && Door::token_valid( $m[1] ) ) ? (string) $once['link'] : '';
		}
		if ( '' !== $link_now ) {
			echo '<div class="casnb-door-secret"><p><strong>' . esc_html__( 'Your secret link:', 'country-asn-block' ) . '</strong></p>';
			Admin::copy_line( $link_now, __( 'Secret emergency sign-in link', 'country-asn-block' ) );
			echo '<p class="description">' . esc_html__( 'Shown here to administrators only and never e-mailed. Copy it to your password manager or print it. It is stored encrypted with the keys in wp-config.php, so a copy of the database alone does not reveal it.', 'country-asn-block' ) . '</p></div>';
		}
		if ( $st['link'] ) {
			/* translators: %s: login address */
			echo '<p>' . esc_html( sprintf( __( 'After a correct code the page sends you to this login address (saved when the link was created): %s', 'country-asn-block' ), Door::login_url() ) ) . '</p>';
			if ( Door::login_url_changed() ) {
				/* translators: %s: current login address */
				echo '<p class="casnb-bad-line">' . esc_html( sprintf( __( 'Your login address is now %s (a security plugin or a setting changed it). Create a new link below: the old link is erased and the new one points to the new login address.', 'country-asn-block' ), Door::live_login_url() ) ) . '</p>';
			} else {
				echo '<p class="description">' . esc_html__( 'If a plugin or setting later changes your login address, create a new link here; this page warns you when that happens.', 'country-asn-block' ) . '</p>';
			}
		}
		if ( '' === $link_now && $st['link'] ) {
			if ( '' === (string) ( $d['token_sealed'] ?? '' ) ) {
				/* translators: %s: date */
				echo '<p class="casnb-ok-line">' . esc_html( sprintf( __( 'A secret link exists (created %s) but was made by version 1.2.0 or older, which kept only a scrambled form, so it cannot be shown. Click "Refresh link" to get one you can copy here; the old one stops working.', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) ( $d['link_made'] ?? 0 ) ) ) ) . '</p>';
			} else {
				// QA 1.2.2, M-02: the encrypted copy exists but cannot be opened.
				/* translators: %s: date */
				echo '<p class="casnb-ok-line">' . esc_html( sprintf( __( 'A secret link exists (created %s) and still works, but it cannot be shown here: its encrypted copy can no longer be opened (for example after the security keys in wp-config.php were changed). If you have no saved copy, click "Refresh link"; the old one then stops working.', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) ( $d['link_made'] ?? 0 ) ) ) ) . '</p>';
			}
		}
		Admin::action_button( 'door_link_new', $st['link'] ? __( 'Refresh link (make a new one)', 'country-asn-block' ) : __( 'Create my secret link', 'country-asn-block' ), $st['link'] ? 'button' : 'button button-primary' );
		if ( $st['link'] ) {
			echo '<p class="description">' . esc_html__( 'Refresh link: the old link stops working at once, and devices it let through lose their pass.', 'country-asn-block' ) . '</p>';
		}
		echo '</section>';

		// Step 3: codes.
		echo '<section class="casnb-card" id="casnb-door-codes"><h2>' . esc_html__( 'Step 3 — Backup codes', 'country-asn-block' ) . '</h2>';
		echo '<p>' . esc_html__( 'Ten codes for the day e-mail does not work. Each code works once. Keep them somewhere safe that is NOT this website: a password manager, a printed page in a drawer.', 'country-asn-block' ) . '</p>';
		if ( ! empty( $once['codes'] ) ) {
			$text = sprintf(
				/* translators: 1: site URL, 2: date */
				__( 'Country & ASN Block backup codes for %1$s, created %2$s. Each code works once.', 'country-asn-block' ),
				home_url( '/' ),
				wp_date( 'Y-m-d H:i' )
			) . "\n\n" . implode( "\n", (array) $once['codes'] ) . "\n";
			echo '<div class="casnb-door-secret"><p><strong>' . esc_html__( 'Your backup codes (shown only now):', 'country-asn-block' ) . '</strong></p>';
			echo '<ol class="casnb-door-codes" dir="ltr">';
			foreach ( (array) $once['codes'] as $code ) {
				echo '<li><code>' . esc_html( $code ) . '</code></li>';
			}
			echo '</ol>';
			Admin::copy_line( $text );
			echo '<p><button type="button" class="button button-primary" data-casnb-download="country-asn-block-backup-codes.txt">' . esc_html__( 'Download as a text file', 'country-asn-block' ) . '</button> <button type="button" class="button" data-casnb-print>' . esc_html__( 'Print', 'country-asn-block' ) . '</button></p></div>';
		} elseif ( $st['codes'] ) {
			/* translators: 1: number of codes, 2: date */
			echo '<p class="casnb-ok-line">' . esc_html( sprintf( _n( '%1$d unused code left (set created %2$s).', '%1$d unused codes left (set created %2$s).', Door::codes_left(), 'country-asn-block' ), Door::codes_left(), wp_date( 'Y-m-d H:i', (int) ( $d['codes_made'] ?? 0 ) ) ) ) . '</p>';
		}
		if ( Door::has_legacy_codes() ) {
			// QA 1.2.2, M-03.
			echo '<p class="casnb-bad-line">' . esc_html__( 'Your backup codes were made by an older version (before 1.2.2). They still work, but checking them is slow, so the page may ask you to paste one at a time. Create new codes now and keep the new list.', 'country-asn-block' ) . '</p>';
		}
		Admin::action_button( 'door_codes_new', $st['codes'] ? __( 'Create new codes (the old ones stop working)', 'country-asn-block' ) : __( 'Create my backup codes', 'country-asn-block' ), $st['codes'] ? 'button' : 'button button-primary' );
		echo '</section>';

		// Devices let through and recent events.
		$allowed = Door::allowed();
		echo '<section class="casnb-card"><h2>' . esc_html__( 'Devices let through by the emergency sign-in', 'country-asn-block' ) . '</h2>';
		if ( ! $allowed && ! Door::passes() ) {
			echo '<p>' . esc_html__( 'None right now.', 'country-asn-block' ) . '</p>';
		}
		$passes = Door::passes();
		foreach ( $passes as $p ) {
			/* translators: 1: date, 2: browser */
			echo '<div class="casnb-row"><strong>' . esc_html__( 'Browser without a detected address', 'country-asn-block' ) . '</strong> ' . esc_html( sprintf( __( 'valid until %1$s · %2$s', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) $p['until'] ), substr( (string) $p['ua'], 0, 80 ) ) ) . ' ';
			Admin::action_button( 'door_revoke', __( 'Remove', 'country-asn-block' ), 'button button-small', array( 'pass' => $p['id'] ) );
			echo '</div>';
		}
		foreach ( $allowed as $row ) {
			/* translators: 1: IP range, 2: date */
			echo '<div class="casnb-row"><code dir="ltr">' . esc_html( $row['cidr'] ) . '</code> ' . esc_html( sprintf( __( 'until %s', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) $row['until'] ) ) ) . ' ';
			Admin::action_button( 'door_revoke', __( 'Remove', 'country-asn-block' ), 'button button-small', array( 'cidr' => $row['cidr'] ) );
			echo '</div>';
		}
		$log = array_reverse( (array) ( $d['log'] ?? array() ) );
		if ( $log ) {
			$names = array(
				'link-created'               => __( 'secret link created', 'country-asn-block' ),
				'codes-created'              => __( 'backup codes created', 'country-asn-block' ),
				'email-verified'             => __( 'e-mail address verified', 'country-asn-block' ),
				'email-removed'              => __( 'e-mail address removed', 'country-asn-block' ),
				'code-sent'                  => __( 'sign-in code e-mailed', 'country-asn-block' ),
				'used-code'                  => __( 'let in with a backup code', 'country-asn-block' ),
				'used-email'                 => __( 'let in with an e-mailed code', 'country-asn-block' ),
				'wrong-code'                 => __( 'wrong backup code', 'country-asn-block' ),
				'wrong-otp'                  => __( 'wrong e-mailed code', 'country-asn-block' ),
				'page-opened'                => __( 'emergency page opened', 'country-asn-block' ),
				'code-requested'             => __( 'code requested (verified address)', 'country-asn-block' ),
				'code-requested-wrong-email' => __( 'code requested with a wrong e-mail address (nothing sent)', 'country-asn-block' ),
				'code-limit'                 => __( 'daily limit of code e-mails reached (only backup codes work until tomorrow)', 'country-asn-block' ),
				'email-changed'              => __( 'verified e-mail address changed', 'country-asn-block' ),
				'grant-failed'               => __( 'correct code, but the pass could not be stored (code kept)', 'country-asn-block' ),
				'used-rescue'                => __( 'one-click link used with a code: blocking paused 60 minutes', 'country-asn-block' ),
				'rescue-opened'              => __( 'one-click emergency link opened', 'country-asn-block' ),
			);
			echo '<h3>' . esc_html__( 'Recent events', 'country-asn-block' ) . '</h3><div class="casnb-table-scroll"><table class="widefat striped casnb-door-log"><thead><tr><th>' . esc_html__( 'Date', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Event', 'country-asn-block' ) . '</th><th>IP</th><th>' . esc_html__( 'Browser', 'country-asn-block' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $log, 0, 50 ) as $e ) {
				$addr = '' !== (string) ( $e['ip'] ?? '' ) ? (string) $e['ip'] : (string) ( $e['raw'] ?? '' );
				echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $e['time'] ) ) . '</td><td>' . esc_html( $names[ $e['event'] ] ?? $e['event'] ) . '</td><td dir="ltr">' . esc_html( $addr ) . '</td><td class="casnb-break">' . esc_html( (string) ( $e['ua'] ?? '' ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</section>';

		// Who is told about emergency events (owner 15:26, audit P-05.9).
		echo '<section class="casnb-card" id="casnb-door-notify"><h2>' . esc_html__( 'Who is told when the emergency sign-in is used', 'country-asn-block' ) . '</h2>';
		echo '<p>' . esc_html__( 'An e-mail is sent every time the emergency page is opened, when a code is requested (with the address that was typed), when someone gets through, and when the page locks after wrong codes. Each e-mail gives the IP address, the browser and the time. It never contains the secret link or a code. The e-mails are sent after the page, so they never slow it down.', 'country-asn-block' ) . '</p>';
		$rec = Door::notify_recipients();
		echo '<p><strong>' . esc_html__( 'Recipients:', 'country-asn-block' ) . '</strong> <span dir="ltr">' . esc_html( $rec ? implode( ', ', $rec ) : __( 'none (no valid address)', 'country-asn-block' ) ) . '</span></p>';
		echo '<p class="description">' . esc_html__( 'Every user with the Administrator role (read from Users; the site address under Settings → General only when no administrator has a valid address). When someone gets through, the verified emergency address is told too. Codes go only to the verified address.', 'country-asn-block' ) . '</p>';
		Admin::action_button( 'door_notify_test', __( 'Send a test notification', 'country-asn-block' ), 'button' );
		echo '</section>';

		echo '<section class="casnb-card casnb-info"><h2>' . esc_html__( 'How it works and what it does not do', 'country-asn-block' ) . '</h2><ul class="casnb-bullets">';
		echo '<li>' . esc_html__( 'The page never logs you in by itself. After a correct code it lets your device (its IP address) through for 24 hours; you then log in on the normal WordPress login page with your user name and password, and any two-factor plugin still asks for its code.', 'country-asn-block' ) . '</li>';
		echo '<li>' . esc_html__( 'If the site cannot detect visitor addresses (a broken proxy or CDN setting blocks everybody), the pass is stored in your browser instead, as a signed cookie, for 24 hours. A code is used up only after the pass was really stored.', 'country-asn-block' ) . '</li>';
		echo '<li>' . esc_html__( 'E-mailed codes have 6 random digits, are valid for 10 minutes, work once and allow 5 tries. Each visitor gets an own code, so somebody else with the link cannot replace or use yours. At most one code a minute and 5 an hour are sent to one address, and 50 a day for the whole site; after that the page says so and backup codes still work.', 'country-asn-block' ) . '</li>';
		echo '<li>' . esc_html__( 'After 10 wrong codes in one hour from one address, the page refuses codes from that address for one hour, and you are told by e-mail. Other addresses are not locked, so strangers cannot lock you out.', 'country-asn-block' ) . '</li>';
		echo '<li>' . esc_html__( 'Server-level rules (nginx / Apache, from this plugin\'s server kit) let the secret link through and receive the 24-hour pass within about a minute. Firewall-level blocking (nftables / ipset) drops blocked addresses before the web server, so the link cannot reach the site from a blocked address: keep an allowed address or SSH access for that case.', 'country-asn-block' ) . '</li>';
		echo '<li>' . esc_html__( 'The pass is for the device\'s IP address. People who share that address (an office network, a hotel, a mobile carrier) are let through too for those 24 hours: remove the address below once you have fixed your rules.', 'country-asn-block' ) . '</li>';
		echo '<li>' . esc_html__( 'The secret link appears in your web server\'s access log, like every address that is opened. Keep the logs private; if they may have leaked, create a new link.', 'country-asn-block' ) . '</li>';
		echo '<li>' . esc_html__( 'Your WordPress password is still your responsibility: the emergency sign-in gets you past the country and network rules, not past the login.', 'country-asn-block' ) . '</li>';
		echo '</ul></section>';
	}

	/**
	 * Send a confirmation code.
	 *
	 * @return void
	 */
	public static function handle_email_send() {
		Admin::require_cap();
		check_admin_referer( 'casnb_door_email_send' );
		$r = Door::start_verify( isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '' );
		Admin::back( 'door', true === $r ? __( 'A 6-digit code was sent. Type it below within 10 minutes.', 'country-asn-block' ) : $r, true === $r );
	}

	/**
	 * Check the confirmation code.
	 *
	 * @return void
	 */
	public static function handle_email_verify() {
		Admin::require_cap();
		check_admin_referer( 'casnb_door_email_verify' );
		$r = Door::finish_verify( isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '' );
		Admin::back( 'door', true === $r ? __( 'The e-mail address is verified. Emergency sign-in codes go only to this address (notices go to the administrators).', 'country-asn-block' ) : $r, true === $r );
	}

	/**
	 * Remove the verified address.
	 *
	 * @return void
	 */
	public static function handle_email_remove() {
		Admin::require_cap();
		check_admin_referer( 'casnb_door_email_remove' );
		Door::remove_email();
		Admin::back( 'door', __( 'The verified address was removed. No emergency e-mails are sent until you verify one again.', 'country-asn-block' ) );
	}

	/**
	 * New secret link.
	 *
	 * @return void
	 */
	public static function handle_link_new() {
		Admin::require_cap();
		check_admin_referer( 'casnb_door_link_new' );
		self::once( array( 'link' => Door::new_link() ) );
		$msg = __( 'Your new secret link is shown below; the old one no longer works. Copy it and keep it safe.', 'country-asn-block' );
		if ( Door::revoke_all_failed() ) {
			// 2.0.2 (QA 2.0.1, B-02): say plainly what did not happen.
			$msg .= ' ' . __( 'Note: the passes given before could not be removed (the database could not be read); they end by themselves within 24 hours. Remove them below if needed.', 'country-asn-block' );
		}
		Admin::back( 'door', $msg, ! Door::revoke_all_failed() );
	}

	/**
	 * New backup codes.
	 *
	 * @return void
	 */
	public static function handle_codes_new() {
		Admin::require_cap();
		check_admin_referer( 'casnb_door_codes_new' );
		self::once( array( 'codes' => Door::new_codes() ) );
		$msg = __( 'Your new backup codes are shown below. Save them now: they are shown only once.', 'country-asn-block' );
		if ( Door::revoke_all_failed() ) {
			$msg .= ' ' . __( 'Note: the passes given before could not be removed (the database could not be read); they end by themselves within 24 hours. Remove them below if needed.', 'country-asn-block' );
		}
		Admin::back( 'door', $msg, ! Door::revoke_all_failed() );
	}

	/**
	 * Remove a device the door let through.
	 *
	 * @return void
	 */
	public static function handle_revoke() {
		Admin::require_cap();
		check_admin_referer( 'casnb_door_revoke' );
		$pass = isset( $_POST['pass'] ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_POST['pass'] ) ) ) : '';
		if ( '' !== $pass ) {
			if ( ! Door::revoke_pass( $pass ) ) {
				Admin::back( 'door', Settings::not_saved_message(), false );
			}
			Admin::back( 'door', __( 'Removed.', 'country-asn-block' ) );
		}
		$cidr = isset( $_POST['cidr'] ) ? (string) Ip_Utils::normalize_cidr( sanitize_text_field( wp_unslash( $_POST['cidr'] ) ) ) : '';
		if ( ! Door::revoke( $cidr ) ) {
			Admin::back( 'door', Settings::not_saved_message(), false );
		}
		Admin::back( 'door', __( 'Removed.', 'country-asn-block' ) );
	}

	/**
	 * Send a test notification to the emergency notice recipients.
	 *
	 * @return void
	 */
	public static function handle_notify_test() {
		Admin::require_cap();
		check_admin_referer( 'casnb_door_notify_test' );
		$ok = Door::notify( 'test' );
		/* translators: %s: e-mail addresses */
		Admin::back( 'door', $ok ? sprintf( __( 'A test notification was handed to WordPress for %s. Check those mailboxes (and spam).', 'country-asn-block' ), implode( ', ', Door::notify_recipients() ) ) : __( 'WordPress could not send the e-mail. Configure e-mail sending (for example with an SMTP plugin) and try again.', 'country-asn-block' ), $ok );
	}

	/**
	 * Hide the "door was used" notice.
	 *
	 * @return void
	 */
	public static function handle_ack() {
		Admin::require_cap();
		check_admin_referer( 'casnb_door_ack' );
		Settings::update_state( array( 'door_used' => array() ) );
		Admin::back( 'door', __( 'Hidden.', 'country-asn-block' ) );
	}
}
