<?php
/**
 * Admin screens (Settings live under a top-level "Country Block" menu).
 *
 * UX principles (see docs/kb/ui-guide.md):
 * - One page, tabs in the order an admin works: Overview → Rules → Blocked
 *   list → Allow list & safety → Database → IP detection → Server level → Help.
 * - Every form works without JavaScript; JavaScript only adds search,
 *   chips and the chunked uploader.
 * - Safety first: the Overview always shows "your connection" and whether the
 *   current rules would block you, before anything else.
 * - Every state-changing action: capability check + nonce.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI controller.
 */
final class Admin {

	/**
	 * Text listing entries refused by the last save or import (audit P-08.6).
	 *
	 * @var string
	 */
	private static $refused_note = '';

	/**
	 * This plugin's notices, collected on its own screen and shown together in
	 * one panel under the title (UX review, 2.0.3) instead of a stack of bars.
	 *
	 * @var string
	 */
	private static $attention = '';

	/**
	 * Whether the panel was printed on this request.
	 *
	 * @var bool
	 */
	private static $attention_shown = false;

	/**
	 * Build the text that lists refused entries.
	 *
	 * @param array<string,string[]> $refused From Settings::take_rejected().
	 * @return string
	 */
	public static function refused_text( array $refused ) {
		$parts = array();
		if ( ! empty( $refused['asn'] ) ) {
			$n = count( $refused['asn'] );
			/* translators: 1: number of entries, 2: the entries */
			$parts[] = sprintf( _n( '%1$d network entry was not understood and was not saved: %2$s. Use AS13335, ASN 13335 or 13335 (1 to 4294967295).', '%1$d network entries were not understood and were not saved: %2$s. Use AS13335, ASN 13335 or 13335 (1 to 4294967295).', $n, 'country-asn-block' ), $n, implode( ', ', $refused['asn'] ) );
		}
		if ( ! empty( $refused['whitelist'] ) ) {
			$n = count( $refused['whitelist'] );
			/* translators: 1: number of lines, 2: the lines */
			$parts[] = sprintf( _n( 'Allow list: %1$d line was refused: %2$s. Only valid addresses or ranges are accepted, no range wider than /8 (IPv4) or /16 (IPv6), and all ranges together may cover at most half of all addresses, so that one line cannot switch all blocking off.', 'Allow list: %1$d lines were refused: %2$s. Only valid addresses or ranges are accepted, no range wider than /8 (IPv4) or /16 (IPv6), and all ranges together may cover at most half of all addresses, so that one line cannot switch all blocking off.', $n, 'country-asn-block' ), $n, implode( ', ', $refused['whitelist'] ) );
		}
		if ( ! empty( $refused['blocked_cidrs'] ) ) {
			$n = count( $refused['blocked_cidrs'] );
			/* translators: 1: number of ranges, 2: the ranges */
			$parts[] = sprintf( _n( 'Blocked ranges: %1$d range was refused (wider than /8 for IPv4 or /16 for IPv6, or a private range): %2$s.', 'Blocked ranges: %1$d ranges were refused (wider than /8 for IPv4 or /16 for IPv6, or private ranges): %2$s.', $n, 'country-asn-block' ), $n, implode( ', ', $refused['blocked_cidrs'] ) );
		}
		return implode( ' ', $parts );
	}

	/** Menu slug. */
	const SLUG = 'country-asn-block';

	/** Capability required for every screen and action. */
	const CAP = 'manage_options';

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action(
			'admin_notices',
			static function () {
				Admin::collect_notices( array( Admin::class, 'notices' ) );
			}
		);
		add_action( 'admin_footer', array( __CLASS__, 'attention_fallback' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CASNB_FILE ), array( __CLASS__, 'action_links' ) );

		foreach ( array( 'save', 'sync', 'generate', 'export', 'import', 'download_rules', 'download_kit', 'import_incoming', 'remove_items', 'add_my_ip', 'pause', 'cf_refresh', 'countries_sync', 'countries_reset', 'messages_read', 'messages_check', 'rescue_ack', 'server_ip_remove' ) as $action ) {
			add_action( 'admin_post_casnb_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
		add_action( 'wp_ajax_casnb_upload_chunk', array( __CLASS__, 'ajax_upload_chunk' ) );
		add_action( 'wp_ajax_casnb_upload_finish', array( __CLASS__, 'ajax_upload_finish' ) );
		add_action( 'wp_ajax_casnb_lookup', array( __CLASS__, 'ajax_lookup' ) );
		Admin_Setup::init();
		Admin_Door::init();
		Plugin_Details::init();
		Server_Check::init();
		add_action( 'admin_notices', array( Notices::class, 'dashboard_notice' ) );
	}

	/**
	 * Tabs: slug => label.
	 *
	 * @return array<string,string>
	 */
	public static function tabs() {
		return array(
			'setup'    => __( 'Setup', 'country-asn-block' ),
			'overview' => __( 'Overview', 'country-asn-block' ),
			'rules'    => __( 'Blocking rules', 'country-asn-block' ),
			'list'     => __( 'Lists & export', 'country-asn-block' ),
			'safety'   => __( 'Lock-out safety', 'country-asn-block' ),
			'door'     => __( 'Emergency login', 'country-asn-block' ),
			'database' => __( 'Database', 'country-asn-block' ),
			'proxy'    => __( 'IP detection', 'country-asn-block' ),
			'server'   => __( 'Server level (advanced)', 'country-asn-block' ),
			'check'    => __( 'Server check', 'country-asn-block' ),
			'messages' => __( 'Messages', 'country-asn-block' ),
			'help'     => __( 'Help & legal', 'country-asn-block' ),
		);
	}

	/**
	 * Add the menu page.
	 *
	 * @return void
	 */
	public static function menu() {
		// Its own top-level menu item (not hidden under Settings or Tools),
		// with a badge when there are unread messages from the developer.
		$unread = count( Notices::unread() );
		$badge  = $unread ? ' <span class="awaiting-mod count-' . (int) $unread . '"><span class="pending-count">' . (int) $unread . '</span></span>' : '';
		add_menu_page(
			__( 'Country & ASN Block', 'country-asn-block' ),
			__( 'Country Block', 'country-asn-block' ),
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-shield',
			3
		);
		// Sub-items jump straight to the most used tabs.
		$first = true;
		foreach ( array( 'overview', 'rules', 'list', 'safety', 'door', 'database', 'check', 'messages', 'help' ) as $tab ) {
			$label = self::tabs()[ $tab ];
			if ( 'messages' === $tab && $unread ) {
				$label .= $badge;
			}
			add_submenu_page( self::SLUG, $label, $label, self::CAP, $first ? self::SLUG : self::SLUG . '&tab=' . $tab, $first ? array( __CLASS__, 'render' ) : '__return_null' );
			$first = false;
		}
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'country-asn-block' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin URL of a tab.
	 *
	 * @param string              $tab  Tab slug.
	 * @param array<string,mixed> $args Extra query args.
	 * @return string
	 */
	public static function url( $tab = 'overview', array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Enqueue CSS/JS on our page only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'casnb-admin', CASNB_URL . 'assets/css/admin.css', array(), CASNB_VERSION );
		wp_enqueue_style( 'casnb-flags', CASNB_URL . 'assets/flags/flags.css', array(), CASNB_VERSION );
		wp_enqueue_script( 'casnb-admin', CASNB_URL . 'assets/js/admin.js', array(), CASNB_VERSION, true );
		$max = (int) wp_max_upload_size();
		wp_localize_script(
			'casnb-admin',
			'casnbAdmin',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'casnb_ajax' ),
				// 512 KB pieces stay below PHP limits AND nginx's default client_max_body_size (1 MB).
				'chunkSize' => max( 131072, min( 524288, $max - 65536 ) ),
				'dbUrl'     => self::url( 'database' ),
				'i18n'      => array(
					'unsaved'    => __( 'You have unsaved changes.', 'country-asn-block' ),
					'added'      => __( 'Added. Click "Save changes" to apply.', 'country-asn-block' ),
					/* translators: 1: part number, 2: total parts */
					'parts'      => __( 'Uploading… part %1$d of %2$d', 'country-asn-block' ),
					/* translators: %d: number of selected countries */
					'countSel'   => __( '%d selected', 'country-asn-block' ),
					'narrow'     => __( 'Type more to narrow down to one country.', 'country-asn-block' ),
					'nomatch'    => __( 'No country matches.', 'country-asn-block' ),
					/* translators: 1: rows shown, 2: total rows */
					'shown'      => __( '%1$d of %2$d shown', 'country-asn-block' ),
					'wouldBlock' => __( 'Would be blocked:', 'country-asn-block' ),
					'allowed'    => __( 'Allowed:', 'country-asn-block' ),
					'labels'     => array( __( 'IP', 'country-asn-block' ), __( 'ASN', 'country-asn-block' ), __( 'Network', 'country-asn-block' ), __( 'Country', 'country-asn-block' ), __( 'Decision', 'country-asn-block' ) ),
					'uploading'  => __( 'Uploading…', 'country-asn-block' ),
					'verifying'  => __( 'Verifying and installing…', 'country-asn-block' ),
					'done'       => __( 'Installed. Reloading…', 'country-asn-block' ),
					'failed'     => __( 'Upload failed:', 'country-asn-block' ),
					'noFile'     => __( 'Choose a file first.', 'country-asn-block' ),
					'remove'     => __( 'Remove', 'country-asn-block' ),
					'lookupFail' => __( 'Lookup failed.', 'country-asn-block' ),
					'noAsn'      => __( 'No ASN found for this IP in the installed database.', 'country-asn-block' ),
					'selected'   => __( 'selected', 'country-asn-block' ),
					'none'       => __( 'No countries selected yet.', 'country-asn-block' ),
					'add'        => __( 'Add', 'country-asn-block' ),
					'noMatchAsn' => __( 'No network found. Install a database with ASN data first, or try another name.', 'country-asn-block' ),
					'copied'     => __( 'Copied', 'country-asn-block' ),
					'cmp'        => array(
						'field'   => __( 'Database', 'country-asn-block' ),
						'asn'     => __( 'ASN number', 'country-asn-block' ),
						'name'    => __( 'ASN name', 'country-asn-block' ),
						'country' => __( 'Country', 'country-asn-block' ),
						'network' => __( 'Range in the database', 'country-asn-block' ),
						'none'    => __( 'not found', 'country-asn-block' ),
						'used'    => __( 'Used for the decision:', 'country-asn-block' ),
						'hint'    => __( 'Highlighted cells: the databases disagree.', 'country-asn-block' ),
					),
				),
			)
		);
	}

	// =====================================================================
	// Rendering
	// =====================================================================

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'country-asn-block' ) );
		}
		$default = Admin_Setup::is_complete() ? 'overview' : 'setup';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab selection.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : $default;
		$tabs = self::tabs();
		// Short names people (and the audit, t20) use for tabs.
		$alias = array(
			'ip'        => 'proxy',
			'detection' => 'proxy',
			'lists'     => 'list',
			'emergency' => 'door',
		);
		$tab   = $alias[ $tab ] ?? $tab;
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = $default;
		}

		echo '<div class="wrap casnb-wrap">';
		echo '<h1 class="casnb-title"><span class="dashicons dashicons-shield" aria-hidden="true"></span> ' . esc_html__( 'Country & ASN Block', 'country-asn-block' ) . '</h1>';
		// Data credit at the top of the plugin page (owner's request): the
		// provider of the database in use, its license and a link.
		$src = Sources::get( Settings::get( 'source' ) );
		echo '<p class="casnb-topcredit">' . esc_html__( 'IP data:', 'country-asn-block' ) . ' ' . ( '' !== $src['attribution'] ? Plugin::credit_html() : esc_html( $src['label'] ) ) . ' · ' . esc_html__( 'License:', 'country-asn-block' ) . ' ' . esc_html( $src['license'] ) . ' · ' . esc_html__( 'Provided "as is", use at your own risk.', 'country-asn-block' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- credit_html() is built with wp_kses().
		// Notices of other plugins and of WordPress are placed here by WordPress.
		echo '<hr class="wp-header-end">';
		self::render_flash();
		self::render_attention( $tab );
		echo '<nav class="nav-tab-wrapper casnb-tabs" aria-label="' . esc_attr__( 'Plugin sections', 'country-asn-block' ) . '">';
		foreach ( $tabs as $slug => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%4$s>%3$s</a>',
				esc_url( self::url( $slug ) ),
				$slug === $tab ? ' nav-tab-active' : '',
				esc_html( $label ),
				$slug === $tab ? ' aria-current="page"' : ''
			);
		}
		echo '</nav><div class="casnb-tab-body">';
		call_user_func( array( __CLASS__, 'tab_' . $tab ) );
		echo '</div></div>';
	}

	/**
	 * Whether the current admin screen is one of this plugin's screens.
	 *
	 * @return bool
	 */
	public static function is_own_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && false !== strpos( (string) $screen->id, self::SLUG );
	}

	/**
	 * Run a notice callback. On this plugin's own screen its output is kept for
	 * the panel under the title; on other screens (dashboard, plugins) it is
	 * printed as usual.
	 *
	 * @param callable $callback Prints zero or more notices.
	 * @return void
	 */
	public static function collect_notices( $callback ) {
		if ( ! self::is_own_screen() ) {
			call_user_func( $callback );
			return;
		}
		ob_start();
		call_user_func( $callback );
		self::$attention .= (string) ob_get_clean();
	}

	/**
	 * Safety net: if the panel was not printed (a screen without the tabs),
	 * the collected notices are printed at the end, so none is lost.
	 *
	 * @return void
	 */
	public static function attention_fallback() {
		if ( self::$attention_shown || '' === self::$attention ) {
			return;
		}
		echo '<div class="wrap">' . self::$attention . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by this plugin's notice functions, every part escaped there.
		self::$attention = '';
	}

	/**
	 * One panel with every notice of this plugin: the most serious first,
	 * errors always visible, the rest folded after three (UX review, 2.0.3).
	 *
	 * @param string $tab Current tab.
	 * @return void
	 */
	private static function render_attention( $tab ) {
		$html                  = self::$attention;
		self::$attention       = '';
		self::$attention_shown = true;
		$unread_msgs           = Notices::unread();
		if ( $unread_msgs && 'messages' !== $tab ) {
			/* translators: 1: number, 2: title of the newest message */
			$html .= '<div class="notice notice-info"><p>' . esc_html( sprintf( _n( '%1$d new message from the plugin developer: "%2$s".', '%1$d new messages from the plugin developer, the newest: "%2$s".', count( $unread_msgs ), 'country-asn-block' ), count( $unread_msgs ), $unread_msgs[0]['title'] ) ) . ' <a href="' . esc_url( self::url( 'messages' ) ) . '">' . esc_html__( 'Read', 'country-asn-block' ) . '</a></p></div>';
		}
		if ( 'overview' === $tab && ! Admin_Setup::is_complete() && false === strpos( $html, 'tab=setup' ) ) {
			$html .= '<div class="notice notice-info"><p>' . wp_kses_post( sprintf( /* translators: %s: link */ __( 'Setup is not finished yet. <a href="%s">Continue the 3-step setup</a>.', 'country-asn-block' ), esc_url( self::url( 'setup' ) ) ) ) . '</p></div>';
		}
		$items = array();
		foreach ( (array) preg_split( '/(?=<div class="notice )/', $html, -1, PREG_SPLIT_NO_EMPTY ) as $part ) {
			$part = trim( (string) $part );
			if ( '' === $part ) {
				continue;
			}
			$head  = substr( $part, 0, (int) strpos( $part, '>' ) );
			$level = false !== strpos( $head, 'notice-error' ) ? 0 : ( false !== strpos( $head, 'notice-warning' ) ? 1 : 2 );
			// Inside the panel: "inline" keeps WordPress from moving it, and the
			// plugin's name in front of each message is not needed on its own page.
			$part    = (string) preg_replace( '/^<div class="notice /', '<div class="notice inline casnb-att-item ', $part, 1 );
			$part    = (string) preg_replace_callback(
				'/Country &amp; ASN Block:\s*(<\/strong>\s*)?([A-Za-z])/',
				static function ( $m ) {
					return $m[1] . strtoupper( $m[2] );
				},
				$part
			);
			$items[] = array( $level, $part );
		}
		if ( ! $items ) {
			return;
		}
		usort(
			$items,
			static function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);
		$errors = count(
			array_filter(
				$items,
				static function ( $i ) {
					return 0 === $i[0];
				}
			)
		);
		$n      = count( $items );
		$top    = $items[0][0];
		$class  = array( 'is-error', 'is-warning', 'is-info' )[ $top ];
		/* translators: %d: number of notices */
		$title = 2 === $top ? sprintf( _n( '%d notice', '%d notices', $n, 'country-asn-block' ), $n ) : sprintf( _n( '%d thing needs your attention', '%d things need your attention', $n, 'country-asn-block' ), $n );
		$show  = max( 3, $errors );
		echo '<section class="casnb-attention ' . esc_attr( $class ) . '" aria-labelledby="casnb-att-title"><h2 id="casnb-att-title">' . esc_html( $title ) . '</h2>';
		foreach ( array_slice( $items, 0, $show ) as $item ) {
			echo $item[1]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by this plugin's notice functions, every part escaped there.
		}
		if ( $n > $show ) {
			/* translators: %d: number of folded notices */
			echo '<details class="casnb-att-more"><summary><span class="casnb-att-closed">' . esc_html( sprintf( _n( 'Show %d more', 'Show %d more', $n - $show, 'country-asn-block' ), $n - $show ) ) . '</span><span class="casnb-att-opened">' . esc_html__( 'Show less', 'country-asn-block' ) . '</span></summary>';
			foreach ( array_slice( $items, $show ) as $item ) {
				echo $item[1]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by this plugin's notice functions, every part escaped there.
			}
			echo '</details>';
		}
		echo '</section>';
	}

	/**
	 * Show the result message of the last action (passed via query args).
	 *
	 * @return void
	 */
	private static function render_flash() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( empty( $_GET['casnb_msg'] ) ) {
			return;
		}
		// phpcs:enable
		// The text itself is kept server-side per user, so a crafted link cannot
		// display arbitrary "official" instructions inside wp-admin.
		$flash = get_transient( 'casnb_flash_' . get_current_user_id() );
		delete_transient( 'casnb_flash_' . get_current_user_id() );
		if ( ! is_array( $flash ) ) {
			return;
		}
		$msg  = (string) $flash['msg'];
		$type = $flash['ok'] ? 'success' : 'error';
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $msg ) );
	}

	/**
	 * Start a settings form for a tab.
	 *
	 * @param string $tab Tab slug.
	 * @return void
	 */
	private static function form_open( $tab ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="casnb-form">';
		echo '<input type="hidden" name="action" value="casnb_save">';
		echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		wp_nonce_field( 'casnb_save' );
	}

	/**
	 * Close a settings form with a primary button.
	 *
	 * @return void
	 */
	private static function form_close() {
		submit_button( __( 'Save changes', 'country-asn-block' ) );
		echo '</form>';
	}

	/**
	 * A small action form (one button posting to admin-post.php).
	 *
	 * @param string               $action Action suffix.
	 * @param string               $label  Button text.
	 * @param string               $css_class Button classes.
	 * @param array<string,string> $fields Hidden fields.
	 * @return void
	 */
	public static function action_button( $action, $label, $css_class = 'button', array $fields = array() ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="casnb-inline-form">';
		echo '<input type="hidden" name="action" value="casnb_' . esc_attr( $action ) . '">';
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		wp_nonce_field( 'casnb_' . $action );
		echo '<button type="submit" class="' . esc_attr( $css_class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Networks that well-known services use, and what blocking them breaks.
	 *
	 * @return array<int,string>
	 */
	public static function critical_asns() {
		$cloudflare = __( 'Cloudflare: blocks people using Cloudflare WARP / the 1.1.1.1 app and Cloudflare Workers. If your site is behind Cloudflare and IP detection is not set to Cloudflare, it blocks every visitor.', 'country-asn-block' );
		$amazon     = __( 'Amazon (AWS): many payment, webhook, monitoring and e-mail services (for example Stripe and uptime monitors) call your site from here.', 'country-asn-block' );
		return array(
			13335  => $cloudflare,
			15169  => __( 'Google: blocks Googlebot (your pages drop out of Google Search), Google Ads checks and Google Cloud.', 'country-asn-block' ),
			396982 => __( 'Google Cloud: Google services and many tools hosted there.', 'country-asn-block' ),
			8075   => __( 'Microsoft: blocks Bingbot (Bing and the search behind many AI assistants), Outlook link checks and Azure.', 'country-asn-block' ),
			16509  => $amazon,
			14618  => $amazon,
			32934  => __( 'Meta: link previews on Facebook, Instagram and WhatsApp stop working.', 'country-asn-block' ),
			714    => __( 'Apple: Applebot (Siri and Spotlight suggestions) and some iCloud Private Relay users.', 'country-asn-block' ),
			54113  => __( 'Fastly: a CDN in front of many services.', 'country-asn-block' ),
			20940  => __( 'Akamai: a CDN in front of many services, and some iCloud Private Relay users.', 'country-asn-block' ),
		);
	}

	/**
	 * Search box + CSV buttons above a list table.
	 *
	 * @param string                              $table_id Table id.
	 * @param array<int,array{0:string,1:string}> $buttons  Export format + label.
	 * @param string                              $help     Escaped help text.
	 * @return void
	 */
	private static function list_toolbar( $table_id, array $buttons, $help ) {
		echo '<div class="casnb-toolbar"><div class="casnb-toolbar-search"><input type="search" class="regular-text" data-casnb-filter="#' . esc_attr( $table_id ) . '" placeholder="' . esc_attr__( 'Search…', 'country-asn-block' ) . '" aria-label="' . esc_attr__( 'Search the list', 'country-asn-block' ) . '"> <span class="description" data-casnb-filter-count></span></div>';
		echo '<div class="casnb-toolbar-export"><span class="casnb-toolbar-label">' . esc_html__( 'Download as CSV:', 'country-asn-block' ) . '</span> ';
		foreach ( $buttons as $b ) {
			self::export_button( $b[0], $b[1] );
		}
		echo '</div></div><p class="description casnb-export-help">' . $help . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
	}

	/**
	 * A sortable, scrollable list table (10 rows visible) with removal.
	 * Default order: newest first.
	 *
	 * @param string                      $id      Table id.
	 * @param string[]                    $headers Column titles after "Date added".
	 * @param string[]                    $types   Sort types (num|text).
	 * @param array<int,array<int,mixed>> $rows    [remove value, date, [[sort, text, code?], ...]].
	 * @param string                      $empty_text Text for an empty list.
	 * @return void
	 */
	private static function list_table( $id, array $headers, array $types, array $rows, $empty_text ) {
		usort(
			$rows,
			static function ( $a, $b ) {
				return $b[1] <=> $a[1];
			}
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="casnb_remove_items">';
		wp_nonce_field( 'casnb_remove_items' );
		if ( $rows ) {
			/* translators: %d: number of rows */
			echo '<p class="description">' . esc_html( sprintf( _n( '%d entry. Click a column title to sort; click again to reverse. 10 rows are visible, scroll inside the table for more.', '%d entries. Click a column title to sort; click again to reverse. 10 rows are visible, scroll inside the table for more.', count( $rows ), 'country-asn-block' ), count( $rows ) ) ) . '</p>';
		}
		echo '<div class="casnb-table-scroll" data-casnb-scroll-rows="10" tabindex="0" role="region" aria-label="' . esc_attr__( 'Scrollable list', 'country-asn-block' ) . '">';
		echo '<table class="widefat striped casnb-table casnb-sortable" id="' . esc_attr( $id ) . '"><thead><tr><td class="check-column"><input type="checkbox" data-casnb-checkall aria-label="' . esc_attr__( 'Select all', 'country-asn-block' ) . '"></td>';
		$cols = array_merge( array( array( 'date', __( 'Date added', 'country-asn-block' ), 'descending' ) ), array_map( null, $types, $headers, array_fill( 0, count( $headers ), '' ) ) );
		foreach ( $cols as $i => $col ) {
			printf(
				'<th scope="col" data-casnb-sort="%1$s" data-col="%2$d"%3$s><button type="button" class="casnb-sort-btn">%4$s <span class="casnb-sort-ind" aria-hidden="true">%5$s</span></button></th>',
				esc_attr( $col[0] ),
				(int) $i + 1,
				'' !== $col[2] ? ' aria-sort="' . esc_attr( $col[2] ) . '"' : '',
				esc_html( $col[1] ),
				'descending' === $col[2] ? '&#9660;' : '&#8597;'
			);
		}
		echo '</tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="' . (int) ( count( $headers ) + 2 ) . '">' . esc_html( $empty_text ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$search = '';
			$cells  = '';
			foreach ( $row[2] as $cell ) {
				$search .= ' ' . strtolower( (string) $cell[1] );
				// $cell[3]: optional flag picture from Countries::flag_html() (safe HTML).
				$cells .= '<td data-sort-value="' . esc_attr( (string) $cell[0] ) . '">' . ( ! empty( $cell[3] ) ? $cell[3] . ' ' : '' ) . ( ! empty( $cell[2] ) ? '<code>' . esc_html( (string) $cell[1] ) . '</code>' : esc_html( (string) $cell[1] ) ) . '</td>';
			}
			printf(
				'<tr data-search="%1$s"><th scope="row" class="check-column"><input type="checkbox" name="remove[]" value="%2$s" aria-label="%3$s"></th><td data-sort-value="%4$d">%5$s</td>%6$s</tr>',
				esc_attr( trim( $search ) ),
				esc_attr( $row[0] ),
				esc_attr( (string) $row[2][0][1] ),
				(int) $row[1],
				esc_html( $row[1] ? wp_date( 'Y-m-d H:i', $row[1] ) : __( 'before 1.2.0', 'country-asn-block' ) ),
				$cells // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			);
		}
		echo '</tbody></table></div>';
		if ( $rows ) {
			submit_button( __( 'Remove selected from rules', 'country-asn-block' ), 'delete', 'submit', false, array( 'onclick' => "return confirm('" . esc_js( __( 'Remove the selected items from your rules? In allow-only mode, removing a country blocks it.', 'country-asn-block' ) ) . "');" ) );
		}
		echo '</form>';
	}

	/**
	 * A CSV download button. With JavaScript in Chrome / Edge it opens a
	 * "Save as" window (File System Access API); otherwise a normal download.
	 *
	 * @param string $format Export format.
	 * @param string $label  Label.
	 * @return void
	 */
	private static function export_button( $format, $label ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="casnb-inline-form" data-casnb-saveas>';
		echo '<input type="hidden" name="action" value="casnb_export"><input type="hidden" name="format" value="' . esc_attr( $format ) . '">';
		wp_nonce_field( 'casnb_export' );
		echo '<button type="submit" class="button"><span class="dashicons dashicons-download" aria-hidden="true"></span> ' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Toggle (checkbox) row.
	 *
	 * @param string $name  Setting name.
	 * @param string $label Label.
	 * @param string $help  Help text.
	 * @return void
	 */
	private static function toggle( $name, $label, $help = '' ) {
		$on = ! empty( Settings::get( $name ) );
		echo '<label class="casnb-toggle"><input type="hidden" name="' . esc_attr( $name ) . '" value="0">';
		echo '<input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( $on, true, false ) . '> <span>' . esc_html( $label ) . '</span></label>';
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
	}

	/**
	 * Card wrapper.
	 *
	 * @param string $title Title.
	 * @param string $css_class Extra class.
	 * @return void
	 */
	private static function card_open( $title, $css_class = '' ) {
		echo '<section class="casnb-card ' . esc_attr( $css_class ) . '"><h2>' . esc_html( $title ) . '</h2>';
	}

	/**
	 * Close a card.
	 *
	 * @return void
	 */
	private static function card_close() {
		echo '</section>';
	}

	/**
	 * Searchable country checklist (works without JS as plain checkboxes).
	 *
	 * @param string   $name     Field name.
	 * @param string[] $selected Selected codes.
	 * @param string   $id       DOM id.
	 * @return void
	 */
	private static function country_picker( $name, array $selected, $id ) {
		$selected = array_flip( $selected );
		echo '<div class="casnb-picker" data-casnb-picker id="' . esc_attr( $id ) . '">';
		echo '<div class="casnb-picker-summary" data-casnb-summary></div><span class="screen-reader-text" data-casnb-count aria-live="polite"></span>';
		echo '<input type="search" class="regular-text casnb-picker-search" data-casnb-search placeholder="' . esc_attr__( 'Search countries by name or code…', 'country-asn-block' ) . '" aria-label="' . esc_attr__( 'Search countries', 'country-asn-block' ) . '">';
		echo '<div class="casnb-picker-list" role="group" aria-label="' . esc_attr( 'protected_countries' === $name ? __( 'Protected countries', 'country-asn-block' ) : __( 'Countries', 'country-asn-block' ) ) . '">';
		foreach ( Countries::all() as $code => $label ) {
			printf(
				'<label class="casnb-picker-item" data-search="%1$s"><input type="checkbox" name="%2$s[]" value="%3$s"%4$s> <span class="casnb-fi casnb-fi-%5$s" aria-hidden="true"></span> %6$s <code>%3$s</code></label>',
				esc_attr( strtolower( $label . ' ' . $code ) ),
				esc_attr( $name ),
				esc_attr( $code ),
				checked( isset( $selected[ $code ] ), true, false ),
				esc_attr( strtolower( $code ) ),
				esc_html( $label )
			);
		}
		echo '</div><input type="hidden" name="' . esc_attr( $name ) . '_present" value="1"></div>';
	}

	/**
	 * ASN chip input. Existing values are hidden inputs inside chips; the
	 * text field accepts "AS15169, 13335" and is parsed on save (no-JS path).
	 *
	 * @param string $name  Field name.
	 * @param int[]  $asns  Current ASNs.
	 * @param string $label Accessible label.
	 * @return void
	 */
	private static function asn_input( $name, array $asns, $label ) {
		echo '<div class="casnb-asn" data-casnb-asn data-name="' . esc_attr( $name ) . '">';
		echo '<ul class="casnb-chips" data-casnb-chips>';
		foreach ( $asns as $asn ) {
			printf(
				'<li class="casnb-chip" title="%4$s"><input type="hidden" name="%1$s[]" value="%2$d">AS%2$d%5$s <button type="button" class="casnb-chip-x" aria-label="%3$s">&times;</button></li>',
				esc_attr( $name ),
				(int) $asn,
				esc_attr( sprintf( /* translators: %d: ASN */ __( 'Remove AS%d', 'country-asn-block' ), (int) $asn ) ),
				esc_attr( Asn_Index::name( $asn ) ),
				'' !== Asn_Index::name( $asn ) ? ' <span class="casnb-chip-name">' . esc_html( mb_substr( Asn_Index::name( $asn ), 0, 28 ) ) . '</span>' : ''
			);
		}
		echo '</ul>';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '_present" value="1">';
		echo '<input type="text" dir="ltr" class="regular-text" name="' . esc_attr( $name ) . '_add" data-casnb-asn-text placeholder="AS15169, AS13335" aria-label="' . esc_attr( $label ) . '"> ';
		echo '<button type="button" class="button" data-casnb-asn-add aria-label="' . esc_attr( sprintf( /* translators: %s: field label */ __( 'Add to: %s', 'country-asn-block' ), $label ) ) . '">' . esc_html__( 'Add', 'country-asn-block' ) . '</button> ';
		echo '<span class="casnb-or">' . esc_html__( 'or find the ASN of an IP:', 'country-asn-block' ) . '</span> ';
		echo '<input type="text" class="casnb-ip-find" data-casnb-asn-ip placeholder="203.0.113.7" aria-label="' . esc_attr__( 'IP address to look up', 'country-asn-block' ) . '"> ';
		echo '<button type="button" class="button" data-casnb-asn-lookup aria-label="' . esc_attr( sprintf( /* translators: %s: field label */ __( 'Look up the IP and add its ASN to: %s', 'country-asn-block' ), $label ) ) . '">' . esc_html__( 'Look up & add', 'country-asn-block' ) . '</button>';
		echo '<p class="casnb-asn-msg description" data-casnb-asn-msg aria-live="polite"></p>';
		echo '</div>';
	}

	// ---------------------------------------------------------------------
	// Tab: Overview
	// ---------------------------------------------------------------------

	/**
	 * Overview tab.
	 *
	 * @return void
	 */
	private static function tab_overview() {
		$s     = Settings::all();
		$state = Settings::state();
		$ip    = Client_Ip::get();
		$me    = '' !== $ip ? Blocker::decide( $ip, $s ) : null;
		$info  = '' !== $ip ? Lookup::ip( $ip ) : null;
		$dbm   = isset( $state['db'] ) && is_array( $state['db'] ) ? $state['db'] : array();

		unset( $dbm );

		echo '<div class="casnb-grid">';

		// Protection status.
		$disabled_const = defined( 'CASNB_DISABLE' ) && CASNB_DISABLE;
		$cover          = Settings::allow_coverage( $s['whitelist'] );
		$nothing        = $cover['v4'] > 0.5 || $cover['v6'] > 0.5;
		self::card_open( __( 'Protection', 'country-asn-block' ), $s['enabled'] && ! $disabled_const && ! $nothing ? 'casnb-ok' : 'casnb-warn' );
		if ( $disabled_const ) {
			echo '<p class="casnb-big">' . esc_html__( 'Disabled by CASNB_DISABLE in wp-config.php', 'country-asn-block' ) . '</p>';
		} elseif ( $s['enabled'] && $nothing ) {
				// The allow list cancels every block rule (audit P-08.4).
				echo '<p class="casnb-big casnb-red">' . esc_html__( 'Nothing is blocked', 'country-asn-block' ) . '</p>';
				echo '<p class="casnb-red">' . wp_kses_post( sprintf( /* translators: %s: link */ __( 'The "Always allow" list covers more than half of all addresses, so it overrides every block rule. <a href="%s">Remove the wide ranges</a>.', 'country-asn-block' ), esc_url( self::url( 'safety' ) ) ) ) . '</p>';
		} else {
			echo '<p class="casnb-big">' . ( $s['enabled'] ? ( Blocker::paused() ? esc_html__( 'Blocking is PAUSED', 'country-asn-block' ) : esc_html__( 'Blocking is ON', 'country-asn-block' ) ) : esc_html__( 'Blocking is OFF', 'country-asn-block' ) ) . '</p>';
		}
		$gone = (array) ( Settings::state()['upgrade_refused'] ?? array() );
		if ( $gone ) {
			echo '<p class="casnb-red">' . esc_html( __( 'The update to 1.2.1 removed entries that the stricter checks no longer accept:', 'country-asn-block' ) . ' ' . self::refused_text( $gone ) ) . '</p>';
		}
		echo '<ul class="casnb-facts">';
		/* translators: %d: number of countries */
		echo '<li>' . esc_html( sprintf( _n( '%d country', '%d countries', count( $s['countries'] ), 'country-asn-block' ), count( $s['countries'] ) ) ) . ' · ' . esc_html( 'allow' === $s['country_mode'] ? __( 'allow-only mode', 'country-asn-block' ) : __( 'block mode', 'country-asn-block' ) ) . '</li>';
		/* translators: %d: number of ASNs */
		echo '<li>' . esc_html( sprintf( _n( '%d blocked ASN', '%d blocked ASNs', count( $s['blocked_asns'] ), 'country-asn-block' ), count( $s['blocked_asns'] ) ) ) . '</li>';
		echo '<li>' . esc_html( 'login' === $s['scope'] ? __( 'Scope: login, XML-RPC, REST API and admin only', 'country-asn-block' ) : __( 'Scope: the whole site', 'country-asn-block' ) ) . '</li>';
		echo '</ul>';
		if ( ! $disabled_const && ( $s['enabled'] || ! Admin_Setup::preflight( $s ) ) ) {
			self::action_button(
				'save',
				$s['enabled'] ? __( 'Turn blocking off', 'country-asn-block' ) : __( 'Turn blocking on (10-minute trial)', 'country-asn-block' ),
				$s['enabled'] ? 'button' : 'button button-primary',
				array(
					'tab'     => 'overview',
					'enabled' => $s['enabled'] ? '0' : '1',
				)
			);
		}
		if ( ! $disabled_const ) {
			self::pause_box( $s );
		}
		self::card_close();

		// Your connection.
		self::card_open( __( 'Your connection', 'country-asn-block' ), ( $me && 'block' === $me['action'] ) ? 'casnb-bad' : 'casnb-ok' );
		echo '<dl class="casnb-dl">';
		echo '<dt>' . esc_html__( 'IP address', 'country-asn-block' ) . '</dt><dd><code dir="ltr">' . esc_html( $ip ? $ip : '?' ) . '</code></dd>';
		if ( $info ) {
			echo '<dt>' . esc_html__( 'Network', 'country-asn-block' ) . '</dt><dd>' . esc_html( $info['asn'] ? 'AS' . $info['asn'] . ' ' . $info['as_name'] : __( 'unknown', 'country-asn-block' ) ) . '</dd>';
			echo '<dt>' . esc_html__( 'Country', 'country-asn-block' ) . '</dt><dd>' . ( $info['country'] ? Countries::flag_html( $info['country'] ) . ' ' . esc_html( Countries::name( $info['country'] ) ) : esc_html__( 'unknown', 'country-asn-block' ) ) . '</dd>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- flag_html() is built from a checked code and escaped inside.
		}
		if ( $me ) {
			echo '<dt>' . esc_html__( 'With the current rules', 'country-asn-block' ) . '</dt><dd><strong>' . esc_html( 'block' === $me['action'] ? __( 'You would be BLOCKED', 'country-asn-block' ) : __( 'You are allowed', 'country-asn-block' ) ) . '</strong><br><span class="description">' . esc_html( Blocker::explain( $me ) ) . '</span></dd>';
		}
		echo '</dl>';
		if ( $ip ) {
			self::action_button( 'add_my_ip', __( 'Add my IP to the allow list', 'country-asn-block' ) );
		}
		self::card_close();

		// Database.
		$db = isset( $state['db'] ) && is_array( $state['db'] ) ? $state['db'] : array();
		self::card_open( __( 'IP database', 'country-asn-block' ), $db ? 'casnb-ok' : 'casnb-bad' );
		echo '<p class="casnb-big">' . ( $db ? esc_html__( 'Installed and working', 'country-asn-block' ) : esc_html__( 'Not installed', 'country-asn-block' ) ) . '</p>';
		if ( ! $db ) {
			echo '<p>' . esc_html__( 'No IP database yet. Download one (free, takes under a minute) before anything can be blocked.', 'country-asn-block' ) . '</p>';
		}
		echo '<p>' . esc_html( Sources::get( $s['source'] )['label'] ) . '</p><ul class="casnb-facts">';
		foreach ( $db as $role => $meta ) {
			/* translators: 1: role, 2: date */
			echo '<li>' . esc_html( sprintf( __( '%1$s: built %2$s', 'country-asn-block' ), ucfirst( $role ), ! empty( $meta['build_epoch'] ) ? gmdate( 'Y-m-d', (int) $meta['build_epoch'] ) : '?' ) ) . '</li>';
		}
		echo '</ul>';
		if ( Sources::get( $s['source'] )['downloadable'] ) {
			self::action_button(
				'sync',
				__( 'Download the latest database', 'country-asn-block' ),
				$db ? 'button' : 'button button-primary',
				array(
					'force' => '1',
					'tab'   => 'overview',
				)
			);
		}
		self::card_close();

		echo '</div>';

		// Test any IP.
		self::card_open( __( 'Test an IP address', 'country-asn-block' ) );
		self::test_widget();
		self::card_close();

		self::render_stats();
		self::render_reference_decoder();
	}



	/**
	 * Setup tab (wizard).
	 *
	 * @return void
	 */
	private static function tab_setup() {
		Admin_Setup::render();
	}

	/**
	 * Blocked requests in the last 7 days (no IP addresses are stored).
	 *
	 * @return void
	 */
	private static function render_stats() {
		$s = Settings::all();
		self::card_open( __( 'Blocked requests, last 7 days', 'country-asn-block' ) );
		if ( empty( $s['stats'] ) ) {
			echo '<p class="description">' . esc_html__( 'Counting is turned off (Blocking rules tab).', 'country-asn-block' ) . '</p>';
			self::card_close();
			return;
		}
		$sum = Stats::summary( 7 );
		if ( 0 === $sum['total'] ) {
			echo '<p>' . esc_html__( 'No blocked requests yet.', 'country-asn-block' ) . '</p>';
			self::card_close();
			return;
		}
		/* translators: %s: number */
		echo '<p class="casnb-big">' . esc_html( sprintf( __( '%s blocked', 'country-asn-block' ), number_format_i18n( $sum['total'] ) ) ) . '</p>';
		echo '<table class="widefat striped casnb-narrow"><thead><tr><th>' . esc_html__( 'Day (UTC)', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Blocked', 'country-asn-block' ) . '</th></tr></thead><tbody>';
		foreach ( $sum['per_day'] as $day => $count ) {
			echo '<tr><td>' . esc_html( $day ) . '</td><td>' . esc_html( number_format_i18n( $count ) ) . '</td></tr>';
		}
		echo '</tbody></table><div class="casnb-grid">';
		echo '<div><h3>' . esc_html__( 'Top countries', 'country-asn-block' ) . '</h3><ul class="casnb-facts">';
		foreach ( array_slice( $sum['countries'], 0, 10, true ) as $code => $count ) {
			echo '<li>' . ( '??' === $code ? esc_html__( 'Unknown', 'country-asn-block' ) : Countries::flag_html( $code ) . ' ' . esc_html( Countries::name( $code ) ) ) . ': ' . esc_html( number_format_i18n( $count ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- flag_html() is built from a checked code and escaped inside.
		}
		echo '</ul></div><div><h3>' . esc_html__( 'Top networks', 'country-asn-block' ) . '</h3><ul class="casnb-facts">';
		foreach ( $sum['asns'] as $row ) {
			echo '<li>AS' . (int) $row['asn'] . ' ' . esc_html( $row['name'] . ': ' . number_format_i18n( $row['count'] ) ) . '</li>';
		}
		echo '</ul></div></div>';
		echo '<p class="description">' . esc_html__( 'A country or network you did not expect here can mean a false positive. Test an address below to see which rule applies.', 'country-asn-block' ) . '</p>';
		self::card_close();
	}

	/**
	 * Decode the reference a blocked visitor sends you.
	 *
	 * @return void
	 */
	private static function render_reference_decoder() {
		self::card_open( __( 'Why was someone blocked?', 'country-asn-block' ) );
		// 2.0.2: the block page shows no reference any more (owner 18:15).
		echo '<p class="description">' . esc_html__( 'Blocked visitors see only that access is blocked. If someone tells you he is blocked, ask for his IP address (any "what is my IP" website shows it) and type it in "Test an IP address" above. Each block is also written to the error log with a reference (CAB-…); paste one here to see the country, the network and the rule.', 'country-asn-block' ) . '</p>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup.
		$ref = isset( $_GET['ref'] ) ? sanitize_text_field( wp_unslash( $_GET['ref'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup.
		$rip = isset( $_GET['ref_ip'] ) ? sanitize_text_field( wp_unslash( $_GET['ref_ip'] ) ) : '';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="overview">';
		echo '<p><label>' . esc_html__( 'Reference (CAB-…)', 'country-asn-block' ) . '<br><input type="text" dir="ltr" class="regular-text" name="ref" value="' . esc_attr( $ref ) . '" placeholder="CAB-261209-C-US-15169-7F3A"></label> ';
		echo '<label>' . esc_html__( 'Their IP address (optional, to confirm)', 'country-asn-block' ) . '<br><input type="text" dir="ltr" name="ref_ip" value="' . esc_attr( $rip ) . '"></label> ';
		echo '<button type="submit" class="button">' . esc_html__( 'Decode', 'country-asn-block' ) . '</button></p></form>';
		if ( '' !== $ref ) {
			$d = Blocker::decode_reference( $ref );
			if ( null === $d ) {
				echo '<p class="casnb-error">' . esc_html__( 'This is not a valid reference.', 'country-asn-block' ) . '</p>';
			} else {
				$fake = array(
					'rule' => $d['rule'],
					'args' => array(
						'country' => $d['country'],
						'asn'     => (int) $d['asn'],
					),
					'info' => array( 'as_name' => '' ),
				);
				echo '<dl class="casnb-dl"><dt>' . esc_html__( 'Date', 'country-asn-block' ) . '</dt><dd>' . esc_html( $d['date'] ) . '</dd>';
				echo '<dt>' . esc_html__( 'Rule', 'country-asn-block' ) . '</dt><dd>' . esc_html( Blocker::explain( $fake ) ) . '</dd>';
				echo '<dt>' . esc_html__( 'Country / network', 'country-asn-block' ) . '</dt><dd>' . esc_html( ( $d['country'] ? Countries::name( $d['country'] ) : '?' ) . ' / ' . ( $d['asn'] ? 'AS' . $d['asn'] : '?' ) ) . '</dd>';
				if ( '' !== $rip && null !== Ip_Utils::normalize_ip( $rip ) ) {
					$match = Blocker::ip_tag( (string) Ip_Utils::normalize_ip( $rip ) ) === $d['tag'];
					echo '<dt>' . esc_html__( 'IP matches', 'country-asn-block' ) . '</dt><dd>' . esc_html( $match ? __( 'Yes', 'country-asn-block' ) : __( 'No', 'country-asn-block' ) ) . '</dd>';
				}
				echo '</dl><p class="description">' . esc_html__( 'To let this visitor in: add their IP to the allow list, or their network to "Always allow these ASNs".', 'country-asn-block' ) . '</p>';
			}
		}
		self::card_close();
	}

	// ---------------------------------------------------------------------
	// Tab: Rules
	// ---------------------------------------------------------------------

	/**
	 * "Pause blocking" buttons (Overview and Blocking rules; audit t10/t11
	 * looked for them on the rules tab).
	 *
	 * @param array<string,mixed> $s Settings.
	 * @return void
	 */
	private static function pause_box( array $s ) {
		if ( ! $s['enabled'] || ( defined( 'CASNB_DISABLE' ) && CASNB_DISABLE ) ) {
			return;
		}
		echo '<div class="casnb-pause"><p><strong>' . esc_html__( 'Pause blocking', 'country-asn-block' ) . '</strong><br><span class="description">' . esc_html__( 'The plugin stays active and keeps your rules; nothing is blocked until the pause ends. Useful while you test, or while a service that you blocked by mistake must reach the site.', 'country-asn-block' ) . '</span></p>';
		if ( Blocker::paused() ) {
			/* translators: %s: date and time */
			echo '<p>' . esc_html( sprintf( __( 'Paused until %s.', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) Settings::state()['paused_until'] ) ) ) . '</p>';
			self::action_button( 'pause', __( 'Resume blocking now', 'country-asn-block' ), 'button', array( 'minutes' => '0' ) );
		} else {
			foreach ( array(
				60   => __( 'Pause 1 hour', 'country-asn-block' ),
				360  => __( 'Pause 6 hours', 'country-asn-block' ),
				1440 => __( 'Pause 24 hours', 'country-asn-block' ),
			) as $min => $label ) {
				self::action_button( 'pause', $label, 'button', array( 'minutes' => (string) $min ) );
			}
		}
		echo '</div>';
	}

	/**
	 * Blocking rules tab.
	 *
	 * @return void
	 */
	private static function tab_rules() {
		self::pause_box( Settings::all() );
		$s = Settings::all();
		self::form_open( 'rules' );

		self::card_open( __( 'General', 'country-asn-block' ) );
		self::toggle( 'enabled', __( 'Turn on blocking for this site', 'country-asn-block' ), __( 'Applies to requests that reach WordPress on this site. For whole-server blocking see the Server level tab.', 'country-asn-block' ) );
		echo '<fieldset class="casnb-field"><legend>' . esc_html__( 'Where to block', 'country-asn-block' ) . '</legend>';
		foreach ( array(
			'all'   => __( 'The whole site (front end, admin, REST API, login)', 'country-asn-block' ),
			'login' => __( 'Only login, XML-RPC, the REST API and the admin area (stops brute-force bots, keeps the site public)', 'country-asn-block' ),
		) as $val => $label ) {
			echo '<label class="casnb-radio"><input type="radio" name="scope" value="' . esc_attr( $val ) . '"' . checked( $s['scope'], $val, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '</fieldset>';
		// A login page moved by a login-hiding plugin is covered too (audit F-03).
		$login_url = wp_login_url();
		if ( 'login' === $s['scope'] && untrailingslashit( (string) wp_parse_url( $login_url, PHP_URL_PATH ) ) !== untrailingslashit( (string) wp_parse_url( site_url( 'wp-login.php' ), PHP_URL_PATH ) ) ) {
			/* translators: %s: login address */
			echo '<p class="casnb-ok-line">' . esc_html( sprintf( __( 'Your login page has another address (%s, set by a plugin or setting). It is protected too: blocked visitors get the block page there, and every password check from a blocked address is refused.', 'country-asn-block' ), $login_url ) ) . '</p>';
		}
		self::toggle( 'acme_bypass', __( 'Never block SSL certificate checks (recommended)', 'country-asn-block' ), __( 'Let\'s Encrypt, ZeroSSL, Sectigo and DigiCert check your domain from several countries and cloud networks (for example Amazon AWS in the USA, Sweden and Singapore) and publish no fixed address list. With this on, only the two folders they read, /.well-known/acme-challenge/ and /.well-known/pki-validation/, stay open for everybody; nothing else.', 'country-asn-block' ) );
		self::direction_note();
		self::card_close();

		self::card_open( __( 'Countries', 'country-asn-block' ) );
		echo '<fieldset class="casnb-field"><legend>' . esc_html__( 'Mode', 'country-asn-block' ) . '</legend>';
		echo '<label class="casnb-radio"><input type="radio" name="country_mode" value="block"' . checked( $s['country_mode'], 'block', false ) . '> ' . esc_html__( 'Block the selected countries', 'country-asn-block' ) . '</label>';
		echo '<label class="casnb-radio"><input type="radio" name="country_mode" value="allow"' . checked( $s['country_mode'], 'allow', false ) . '> ' . esc_html__( 'Allow ONLY the selected countries (block every other country)', 'country-asn-block' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Careful: allow-only mode also blocks search engines, payment callbacks (Stripe, PayPal) and monitoring services from every country you do not list. Add their networks under "Always allow these ASNs", or use "Where to block: Only login" instead.', 'country-asn-block' ) . '</p>';
		echo '</fieldset>';
		self::country_picker( 'countries', $s['countries'], 'casnb-countries' );
		echo '<p class="description">' . esc_html__( 'Protected countries (Lock-out safety tab) are never blocked as a country, whatever you select here. Your own country is added there when you save country rules.', 'country-asn-block' ) . '</p>';
		self::card_close();

		self::card_open( __( 'Networks (ASN)', 'country-asn-block' ) );
		echo '<p class="description">' . wp_kses_post( sprintf( /* translators: %s: anchor */ __( 'Ready-made lists (cloud providers to block, search engines and social networks to allow) are at the <a href="%s">bottom of this page</a>.', 'country-asn-block' ), '#casnb-presets' ) ) . '</p>';
		$my_ip   = Client_Ip::get();
		$my_info = '' !== $my_ip ? Lookup::ip( $my_ip ) : null;
		if ( $my_info && $my_info['asn'] && in_array( (int) $my_info['asn'], $s['blocked_asns'], true ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html(
				sprintf(
					/* translators: 1: ASN, 2: network name, 3: IP */
					__( 'Warning: AS%1$d (%2$s) is your own network. Only your current IP %3$s is allowed. If your IP changes (home or mobile internet), you will be locked out. Add the network to "Always allow these ASNs" or remove it from the blocked list.', 'country-asn-block' ),
					(int) $my_info['asn'],
					$my_info['as_name'],
					$my_ip
				)
			) . '</p></div>';
		}
		// Networks that well-known services need (audit t18: no warning for AS13335).
		$critical = array_intersect_key( self::critical_asns(), array_flip( $s['blocked_asns'] ) );
		if ( $critical ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'You block networks that well-known services use. Check that this is what you want:', 'country-asn-block' ) . '</strong></p><ul class="ul-disc">';
			foreach ( $critical as $asn => $text ) {
				echo '<li><strong>AS' . (int) $asn . '</strong>: ' . esc_html( $text ) . '</li>';
			}
			echo '</ul><p>' . esc_html__( 'If you need one of these services, remove the network here or add it to "Always allow these ASNs". The Help tab lists who needs to reach your site.', 'country-asn-block' ) . '</p></div>';
		}
		echo '<h3>' . esc_html__( 'Blocked ASNs', 'country-asn-block' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'An ASN identifies a network operator: a hosting company, a mobile carrier, a cloud. Blocking an ASN blocks all of its addresses in every country.', 'country-asn-block' ) . '</p>';
		self::asn_input( 'blocked_asns', $s['blocked_asns'], __( 'ASNs to block', 'country-asn-block' ) );
		echo '<div class="casnb-asn-search" data-casnb-asn-search data-target="blocked_asns"><label>' . esc_html__( 'Find a network by company name', 'country-asn-block' ) . '<br><input type="search" class="regular-text" data-casnb-asn-q placeholder="' . esc_attr__( 'e.g. hetzner, amazon, ovh', 'country-asn-block' ) . '"></label><ul class="casnb-asn-results" data-casnb-asn-results aria-live="polite"></ul></div>';
		echo '<h3>' . esc_html__( 'Always allow these ASNs', 'country-asn-block' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Never blocked, even when their country is blocked. Useful for your CDN, uptime monitor, payment provider or search engines.', 'country-asn-block' ) . '</p>';
		self::asn_input( 'allowed_asns', $s['allowed_asns'], __( 'ASNs to always allow', 'country-asn-block' ) );
		echo '<p class="description">' . esc_html__( 'Tip: type or paste AS13335, ASN 13335 or 13335 (any letter case), or a whole list separated by commas, spaces, semicolons or new lines. Anything else is not saved and is listed after saving as not understood, so a typo never blocks another network. Everything that is not a number is ignored.', 'country-asn-block' ) . '</p>';
		echo '<h3><label for="casnb-blocked-cidrs">' . esc_html__( 'Blocked IP ranges (optional)', 'country-asn-block' ) . '</label></h3>';
		echo '<p class="description">' . esc_html__( 'One IPv4 / IPv6 address or CIDR range per line, text after # is a note. Use it for ranges that share a network with good services, for example the published address lists of AI crawlers, or the addresses of one attacker. Ranges wider than /8 (IPv4) or /16 (IPv6) and private addresses are ignored.', 'country-asn-block' ) . '</p>';
		echo '<textarea id="casnb-blocked-cidrs" name="blocked_cidrs" rows="4" class="large-text code" dir="ltr">' . esc_textarea( implode( "\n", $s['blocked_cidrs'] ) ) . '</textarea>';
		self::card_close();

		self::card_open( __( 'Unknown visitors and the block page', 'country-asn-block' ) );
		echo '<fieldset class="casnb-field"><legend>' . esc_html__( 'Visitors whose IP is not in the database', 'country-asn-block' ) . '</legend>';
		echo '<label class="casnb-radio"><input type="radio" name="unknown_action" value="allow"' . checked( $s['unknown_action'], 'allow', false ) . '> ' . esc_html__( 'Allow (recommended)', 'country-asn-block' ) . '</label>';
		echo '<label class="casnb-radio"><input type="radio" name="unknown_action" value="block"' . checked( $s['unknown_action'], 'block', false ) . '> ' . esc_html__( 'Block', 'country-asn-block' ) . '</label></fieldset>';
		echo '<p><label for="casnb-code">' . esc_html__( 'Response code for blocked visitors (403 is right for most sites)', 'country-asn-block' ) . '</label><br><select id="casnb-code" name="response_code">';
		foreach ( array(
			403 => '403 Forbidden',
			404 => '404 Not Found',
			410 => '410 Gone',
			451 => '451 Unavailable For Legal Reasons',
			503 => '503 Service Unavailable',
		) as $code => $label ) {
			echo '<option value="' . (int) $code . '"' . selected( (int) $s['response_code'], $code, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		$def = Blocker::default_texts( get_locale() );
		echo '<p><label for="casnb-title-f">' . esc_html__( 'Block page title', 'country-asn-block' ) . '</label><br><input type="text" id="casnb-title-f" name="block_title" class="regular-text" value="' . esc_attr( $s['block_title'] ) . '" placeholder="' . esc_attr( $def['title'] ) . '"></p>';
		echo '<p><label for="casnb-msg">' . esc_html__( 'Message shown to blocked visitors', 'country-asn-block' ) . '</label><br><textarea id="casnb-msg" name="block_message" rows="3" class="large-text" placeholder="' . esc_attr( $def['message'] ) . '">' . esc_textarea( $s['block_message'] ) . '</textarea></p>';
		echo '<p><label for="casnb-contact">' . esc_html__( 'How blocked people can reach you (e-mail address or URL, optional)', 'country-asn-block' ) . '</label><br><input type="text" dir="ltr" id="casnb-contact" name="block_contact" class="regular-text" value="' . esc_attr( $s['block_contact'] ) . '"></p>';
		echo '<p class="description">' . esc_html__( 'Empty fields use a built-in text in your site language (English, Hebrew, Arabic, Russian, French, German, Spanish). The page is right-to-left for Hebrew and Arabic sites and shows a reference you can decode on the Overview tab.', 'country-asn-block' ) . '</p>';
		self::toggle( 'stats', __( 'Count blocked requests per day, country and network (no IP addresses are stored)', 'country-asn-block' ) );
		self::toggle( 'log_blocks', __( 'Write each blocked request to the server\'s error log', 'country-asn-block' ), __( 'One line per block in the PHP error log (with Apache mod_php: the Apache error log; with PHP-FPM: the PHP-FPM log or the file set in php.ini error_log), for example: "Country & ASN Block: blocked 1.0.1.1 - reason: blocked country (country rule) - country CN (China) - network AS4134 (CHINANET) - ref CAB-…". The line holds the visitor\'s IP address; turn it off if your logs must not contain IP addresses, or during very large attacks to keep the log small.', 'country-asn-block' ) );
		self::card_close();

		self::form_close();

		echo '<div id="casnb-presets"></div>';
		self::card_open( __( 'Ready-made network lists', 'country-asn-block' ) );
		echo '<p class="description">' . esc_html__( 'One click adds the whole list. You can remove single networks afterwards. Numbers checked in December 2026; networks change, so check them from time to time.', 'country-asn-block' ) . '</p>';
		foreach ( Asn_Index::presets() as $key => $preset ) {
			echo '<div class="casnb-preset"><p><strong>' . esc_html( $preset['label'] ) . '</strong><br><span class="description">' . esc_html( $preset['description'] ) . '</span><br><code>AS' . esc_html( implode( ', AS', $preset['asns'] ) ) . '</code></p>';
			self::action_button(
				'asn_preset',
				'allowed' === $preset['target']
					/* translators: %s: list name */
					? sprintf( __( 'Add to "Always allow": %s', 'country-asn-block' ), $preset['label'] )
					/* translators: %s: list name */
					: sprintf( __( 'Add to blocked networks: %s', 'country-asn-block' ), $preset['label'] ),
				'button',
				array( 'preset' => $key )
			);
			echo '</div>';
		}
		self::card_close();
	}

	/**
	 * Plain-words box: what direction is blocked, and what blocking can break.
	 *
	 * @return void
	 */
	public static function direction_note() {
		echo '<div class="casnb-plain"><h3>' . esc_html__( 'What is blocked, and what is not', 'country-asn-block' ) . '</h3>';
		echo '<p>' . esc_html__( 'Only INCOMING visits are blocked: people, bots and services that open your website. Connections that your own server starts are never blocked, so WordPress, plugin and theme updates, Ubuntu / Apache / nginx / PHP / Plesk package updates, and outgoing e-mail keep working, whatever countries or networks you block.', 'country-asn-block' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'But some features need other services to come IN to your site.', 'country-asn-block' ) . '</strong> ' . wp_kses_post( sprintf( /* translators: %s: URL */ __( 'Blocking their country or network can break them: SSL certificate renewal, search engines, link previews, payment confirmations (PayPal, Stripe), Jetpack and WordPress.com, uptime monitors, backup services and AI search engines. See the table "Who needs to reach your site" on the <a href="%s">Help tab</a> before you block a cloud or a big country such as the USA.', 'country-asn-block' ), esc_url( self::url( 'help', array() ) . '#casnb-who-needs' ) ) ) . '</p>';
		echo '<p>' . esc_html__( 'Need a break, for example while you test something? Use "Pause blocking" on the Overview tab: the plugin stays active, nothing is blocked until the pause ends.', 'country-asn-block' ) . '</p></div>';
	}

	// ---------------------------------------------------------------------
	// Tab: Blocked list
	// ---------------------------------------------------------------------

	/**
	 * Blocked list tab: searchable table, removal, export and import.
	 *
	 * @return void
	 */
	private static function tab_list() {
		$s   = Settings::all();
		$map = Added::map();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view selection.
		$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'asn';
		$views = array(
			'asn'       => sprintf( /* translators: %d: count */ __( 'Networks (ASN) · %d', 'country-asn-block' ), count( $s['blocked_asns'] ) + count( $s['allowed_asns'] ) ),
			'countries' => sprintf( /* translators: %d: count */ __( 'Countries · %d', 'country-asn-block' ), count( $s['countries'] ) ),
			'ranges'    => sprintf( /* translators: %d: count */ __( 'IP ranges · %d', 'country-asn-block' ), count( $s['blocked_cidrs'] ) ),
		);
		if ( ! isset( $views[ $view ] ) ) {
			$view = 'asn';
		}
		// Separate tabs for networks and countries (owner's request).
		echo '<nav class="casnb-subtabs" aria-label="' . esc_attr__( 'Lists', 'country-asn-block' ) . '">';
		foreach ( $views as $slug => $label ) {
			printf( '<a href="%1$s" class="casnb-subtab%2$s"%3$s>%4$s</a>', esc_url( self::url( 'list', array( 'view' => $slug ) ) ), $slug === $view ? ' is-active' : '', $slug === $view ? ' aria-current="page"' : '', esc_html( $label ) );
		}
		echo '</nav>';

		$help = esc_html__( 'Each download button saves a CSV file (opens in Excel, Google Sheets or LibreOffice). In Chrome and Edge a "Save as" window opens so you can browse to the folder where you want to save it; other browsers save it to your Downloads folder, or ask where to save it if that is set in the browser.', 'country-asn-block' );

		if ( 'asn' === $view ) {
			$rows = array();
			foreach ( $s['blocked_asns'] as $asn ) {
				$rows[] = array( 'asn:' . $asn, (int) ( $map[ 'asn:' . $asn ] ?? 0 ), array( array( (string) $asn, 'AS' . $asn, true ), array( strtolower( Asn_Index::name( $asn ) ), Asn_Index::name( $asn ), false ) ) );
			}
			self::card_open( __( 'Blocked networks (ASN)', 'country-asn-block' ) );
			self::list_toolbar( 'casnb-tbl-asn', array( array( 'blocked_asns', sprintf( /* translators: %d: count */ __( 'Blocked ASNs (%d)', 'country-asn-block' ), count( $s['blocked_asns'] ) ) ), array( 'csv', __( 'All rules', 'country-asn-block' ) ) ), $help . ' ' . esc_html__( 'Columns of the file: BLOCKED ASN NUMBER, BLOCKED ASN NAME.', 'country-asn-block' ) );
			self::list_table( 'casnb-tbl-asn', array( __( 'ASN number', 'country-asn-block' ), __( 'ASN name', 'country-asn-block' ) ), array( 'num', 'text' ), $rows, __( 'No blocked networks yet. Add them on the Blocking rules tab.', 'country-asn-block' ) );
			self::card_close();

			$rows = array();
			foreach ( $s['allowed_asns'] as $asn ) {
				$rows[] = array( 'allowed_asn:' . $asn, (int) ( $map[ 'allowed_asn:' . $asn ] ?? 0 ), array( array( (string) $asn, 'AS' . $asn, true ), array( strtolower( Asn_Index::name( $asn ) ), Asn_Index::name( $asn ), false ) ) );
			}
			self::card_open( __( 'Always-allowed networks (ASN)', 'country-asn-block' ) );
			self::list_table( 'casnb-tbl-asn-allow', array( __( 'ASN number', 'country-asn-block' ), __( 'ASN name', 'country-asn-block' ) ), array( 'num', 'text' ), $rows, __( 'No always-allowed networks.', 'country-asn-block' ) );
			self::card_close();
		} elseif ( 'countries' === $view ) {
			$allow = 'allow' === $s['country_mode'];
			$rows  = array();
			foreach ( $s['countries'] as $code ) {
				$rows[] = array( 'country:' . $code, (int) ( $map[ 'country:' . $code ] ?? 0 ), array( array( strtolower( $code ), $code, true ), array( strtolower( Countries::name( $code ) ), Countries::name( $code ), false, Countries::flag_html( $code ) ) ) );
			}
			self::card_open( $allow ? __( 'Only these countries are allowed (all others are blocked)', 'country-asn-block' ) : __( 'Blocked countries', 'country-asn-block' ) );
			self::list_toolbar(
				'casnb-tbl-cc',
				array(
					$allow ? array( 'allowed_countries', sprintf( /* translators: %d: count */ __( 'Only allowed countries (%d)', 'country-asn-block' ), count( $s['countries'] ) ) ) : array( 'blocked_countries', sprintf( /* translators: %d: count */ __( 'Blocked countries (%d)', 'country-asn-block' ), count( $s['countries'] ) ) ),
					array( 'csv', __( 'All rules', 'country-asn-block' ) ),
				),
				$help . ' ' . ( $allow ? esc_html__( 'Columns of the file: ONLY ALLOWED COUNTRIES ISO, ONLY ALLOWED COUNTRIES COUNTRY.', 'country-asn-block' ) : esc_html__( 'Columns of the file: BLOCKED COUNTRIES ISO, BLOCKED COUNTRIES COUNTRY.', 'country-asn-block' ) )
			);
			self::list_table( 'casnb-tbl-cc', array( __( 'Country code (ISO, 2 letters)', 'country-asn-block' ), __( 'Country', 'country-asn-block' ) ), array( 'text', 'text' ), $rows, __( 'No countries in your rules yet. Add them on the Blocking rules tab.', 'country-asn-block' ) );
			self::card_close();
		} else {
			$rows = array();
			foreach ( $s['blocked_cidrs'] as $cidr ) {
				$rows[] = array( 'block_ip:' . $cidr, (int) ( $map[ 'block_ip:' . $cidr ] ?? 0 ), array( array( $cidr, $cidr, true ) ) );
			}
			self::card_open( __( 'Blocked IP ranges', 'country-asn-block' ) );
			self::list_toolbar( 'casnb-tbl-ranges', array( array( 'csv', __( 'All rules', 'country-asn-block' ) ) ), $help );
			self::list_table( 'casnb-tbl-ranges', array( __( 'IP range', 'country-asn-block' ) ), array( 'text' ), $rows, __( 'No blocked IP ranges.', 'country-asn-block' ) );
			self::card_close();
		}

		self::card_open( __( 'Backup for import (JSON)', 'country-asn-block' ) );
		echo '<p class="description">' . esc_html__( 'Includes your country mode, countries, protected countries, blocked and allowed networks (ASNs), blocked IP ranges and your allow list of IP addresses. Keep the file private: it contains your own IPs.', 'country-asn-block' ) . '</p>';
		self::action_button( 'export', __( 'Download backup for import (JSON)', 'country-asn-block' ), 'button', array( 'format' => 'json' ) );
		echo '<p>' . wp_kses_post( sprintf( /* translators: %s: URL */ __( 'Need the actual IP ranges that are blocked (for a firewall or another tool)? Generate and download the "Plain CIDR list" on the <a href="%s">Server level</a> tab.', 'country-asn-block' ), esc_url( self::url( 'server' ) ) ) ) . '</p>';
		self::card_close();

		self::card_open( __( 'Import', 'country-asn-block' ) );
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="casnb_import">';
		wp_nonce_field( 'casnb_import' );
		echo '<p><label for="casnb-import-file">' . esc_html__( 'Backup file (JSON, CSV or text)', 'country-asn-block' ) . '</label><br><input type="file" id="casnb-import-file" name="casnb_file" accept=".json,.csv,.txt" required></p>';
		echo '<p><label class="casnb-radio"><input type="radio" name="mode" value="merge" checked> ' . esc_html__( 'Add to the current rules', 'country-asn-block' ) . '</label>';
		echo '<label class="casnb-radio"><input type="radio" name="mode" value="replace"> ' . esc_html__( 'Replace the current countries and ASNs', 'country-asn-block' ) . '</label></p>';
		echo '<p class="description">' . esc_html__( 'Accepts the JSON or CSV export of this plugin, or a plain text file with one value per line: "IL", "AS15169", "15169".', 'country-asn-block' ) . '</p>';
		submit_button( __( 'Import', 'country-asn-block' ), 'secondary', 'submit', false );
		echo '</form>';
		self::card_close();

		$ci = Countries::info();
		self::card_open( __( 'Country list (ISO 3166-1)', 'country-asn-block' ) );
		echo '<p>' . esc_html__( 'Countries are blocked or allowed by their two-letter ISO 3166-1 alpha-2 code (for example IL, US, DE), because that is what the IP databases return. The three-letter code is kept for reference only.', 'country-asn-block' ) . '</p>';
		echo '<p>' . esc_html(
			'synced' === $ci['source']
				/* translators: 1: count, 2: date */
				? sprintf( __( 'In use: %1$d countries, updated on %2$s from the ISO 3166-1 data of the Debian iso-codes project (via pycountry on GitHub).', 'country-asn-block' ), $ci['count'], wp_date( 'Y-m-d', $ci['updated'] ) )
				/* translators: %d: count */
				: sprintf( __( 'In use: the list that came with the plugin (%d countries, checked on 2026-12-09).', 'country-asn-block' ), $ci['count'] )
		) . '</p>';
		if ( '' !== $ci['last_error'] ) {
			/* translators: 1: date, 2: message */
			echo '<p class="casnb-error">' . esc_html( sprintf( __( 'Last update attempt %1$s failed: %2$s', 'country-asn-block' ), wp_date( 'Y-m-d H:i', $ci['last_try'] ), $ci['last_error'] ) ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( 'ISO sells its official machine-readable files, so there is no free official JSON. The update button downloads the same ISO data from a free, widely used open-source copy. If it fails, the plugin keeps working with the list it has (the last good update, or the one that came with the plugin). Codes in your rules are never removed by an update.', 'country-asn-block' ) . '</p>';
		self::action_button( 'countries_sync', __( 'Update country list now', 'country-asn-block' ), 'button' );
		if ( 'synced' === $ci['source'] ) {
			self::action_button( 'countries_reset', __( 'Use the list that came with the plugin', 'country-asn-block' ), 'button' );
		}
		self::card_close();
	}

	// ---------------------------------------------------------------------
	// Tab: Allow list & safety
	// ---------------------------------------------------------------------

	/**
	 * Allow list and anti-lockout tab.
	 *
	 * @return void
	 */
	private static function tab_safety() {
		$s     = Settings::all();
		$state = Settings::state();
		// Removal: show the address first, remove only after the button (owner
		// decision 15:59). Printed BEFORE the settings form: a form inside
		// another form is not allowed in HTML (QA 1.2.1, N-06).
		$known = Protection::known_server_ips();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only selects which address to show for confirmation; the removal itself is a nonce-checked POST.
		$ask = isset( $_GET['casnb_server_remove'] ) ? Ip_Utils::normalize_ip( sanitize_text_field( wp_unslash( $_GET['casnb_server_remove'] ) ) ) : null;
		if ( null !== $ask && isset( $known[ $ask ] ) ) {
			echo '<div class="casnb-plain casnb-plain-warn" id="casnb-server-remove"><h3>' . esc_html__( 'Remove this server address?', 'country-asn-block' ) . '</h3>';
			/* translators: 1: IP address, 2: sources, 3: date */
			echo '<p><code dir="ltr">' . esc_html( $ask ) . '</code> · ' . esc_html( sprintf( __( 'found by %1$s, last seen %2$s', 'country-asn-block' ), implode( ', ', (array) $known[ $ask ]['sources'] ), wp_date( 'Y-m-d', (int) $known[ $ask ]['last'] ) ) ) . '</p>';
			echo '<p>' . esc_html__( 'Remove it only if this server will never use this address again (for example the old server after a move). If the server still has it, it is added back at the next check. After removal, visitors from this address are treated like everyone else.', 'country-asn-block' ) . '</p><p>';
			self::action_button( 'server_ip_remove', __( 'Yes, remove this address', 'country-asn-block' ), 'button button-link-delete', array( 'ip' => $ask ) );
			echo ' <a class="button" href="' . esc_url( self::url( 'safety' ) ) . '">' . esc_html__( 'Cancel', 'country-asn-block' ) . '</a></p></div>';
		}
		self::form_open( 'safety' );

		self::card_open( __( 'Allow list (never blocked)', 'country-asn-block' ) );
		$lines = array();
		foreach ( $s['whitelist'] as $row ) {
			$lines[] = $row['cidr'] . ( '' !== $row['note'] ? '  # ' . $row['note'] : '' );
		}
		echo '<p><label for="casnb-wl">' . esc_html__( 'One IPv4 / IPv6 address or CIDR range per line. Text after # is a note.', 'country-asn-block' ) . '</label></p>';
		echo '<textarea id="casnb-wl" name="whitelist" dir="ltr" rows="8" class="large-text code" placeholder="203.0.113.10  # office&#10;2001:db8::/48  # home">' . esc_textarea( implode( "\n", $lines ) ) . '</textarea>';
		self::card_close();

		self::card_open( __( 'Automatic protection', 'country-asn-block' ) );
		// This server's own addresses: permanent, no switch (owner 15:33, audit P-06).
		echo '<h3>' . esc_html__( "This server's own addresses (always allowed)", 'country-asn-block' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Collected from the address requests arrive at, the network interfaces, the host name, the site\'s DNS records (only when there is no proxy or CDN in front) and a self-check request, on activation, on every update, daily and when the site address changes. New addresses are added at once; old ones are never removed automatically, so a server move cannot lock the site out (you can remove an old address yourself with "Remove…", after a confirmation). WP-Cron, Site Health and loopback requests keep working. This protection cannot be switched off.', 'country-asn-block' ) . '</p>';
		$known = Protection::known_server_ips();
		if ( ! $known ) {
			echo '<p>' . esc_html__( 'None stored yet; the address this request arrived at is allowed anyway.', 'country-asn-block' ) . '</p>';
		} else {
			echo '<div class="casnb-table-scroll"><table class="widefat striped casnb-narrow"><thead><tr><th>' . esc_html__( 'Address', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Type', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Found by', 'country-asn-block' ) . '</th><th>' . esc_html__( 'First seen', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Last seen', 'country-asn-block' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Remove', 'country-asn-block' ) . '</span></th></tr></thead><tbody>';
			foreach ( $known as $ip => $row ) {
				$type = ( false !== strpos( $ip, ':' ) ? 'IPv6' : 'IPv4' ) . ' · ' . ( Ip_Utils::is_non_public( $ip ) ? __( 'private', 'country-asn-block' ) : __( 'public', 'country-asn-block' ) );
				echo '<tr><td><code dir="ltr">' . esc_html( $ip ) . '</code></td><td>' . esc_html( $type ) . '</td><td>' . esc_html( implode( ', ', (array) $row['sources'] ) ) . '</td><td>' . esc_html( wp_date( 'Y-m-d', (int) $row['first'] ) ) . '</td><td>' . esc_html( wp_date( 'Y-m-d', (int) $row['last'] ) ) . '</td><td><a href="' . esc_url( self::url( 'safety', array( 'casnb_server_remove' => $ip ) ) . '#casnb-server-remove' ) . '">' . esc_html__( 'Remove…', 'country-asn-block' ) . '</a></td></tr>';
			}
			echo '</tbody></table></div>';
		}
		self::toggle( 'whitelist_private', __( 'Always allow local and private networks', 'country-asn-block' ), __( 'Recommended: keep on.', 'country-asn-block' ) . ' ' . implode( ', ', Ip_Utils::private_ranges() ) );
		self::toggle( 'bypass_admins', __( 'Never block logged-in administrators', 'country-asn-block' ), __( 'Recommended: keep on. If you travel and log in from a blocked place, the site still works once you are logged in. It does not help on the login page while you are logged out, and it does not apply to server-level rules.', 'country-asn-block' ) );
		echo '<p><label for="casnb-days">' . esc_html__( 'Allow the IP an administrator logs in from for this many days', 'country-asn-block' ) . '</label><br><input type="number" id="casnb-days" name="admin_ip_days" min="1" max="30" value="' . (int) $s['admin_ip_days'] . '" class="small-text"></p>';
		echo '<p class="description">' . esc_html__( 'Only real logins count, not page views. Keep this short when administrators share an office or mobile IP with other people.', 'country-asn-block' ) . '</p>';
		self::toggle( 'trial_mode', __( 'Trial mode: undo rule changes automatically unless I confirm them within 10 minutes', 'country-asn-block' ), __( 'Recommended: keep on. It protects you from locking yourself out by mistake.', 'country-asn-block' ) );
		self::card_close();

		self::card_open( __( 'Protected countries', 'country-asn-block' ) );
		echo '<p>' . esc_html__( 'These countries are never blocked as a country. ASN rules still apply: if you block the network you use, allow-list your IP.', 'country-asn-block' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'When you save country rules, your current country is added here automatically and stays until you remove it. Nothing is protected silently.', 'country-asn-block' ) . '</p>';
		self::country_picker( 'protected_countries', $s['protected_countries'], 'casnb-protected' );
		self::card_close();

		self::card_open( __( 'If you are ever locked out', 'country-asn-block' ), 'casnb-info' );
		echo '<ol>';
		echo '<li>' . wp_kses_post( __( 'Add <code>define( \'CASNB_DISABLE\', true );</code> to <code>wp-config.php</code> (above "That\'s all, stop editing"). All site-level blocking stops immediately.', 'country-asn-block' ) ) . '</li>';
		echo '<li>' . wp_kses_post( __( 'Or run <code>wp casnb disable</code> or <code>wp casnb allow 203.0.113.10</code> with WP-CLI.', 'country-asn-block' ) ) . '</li>';
		echo '<li>' . wp_kses_post( __( 'Or rename the folder <code>wp-content/plugins/country-asn-block</code> with SFTP / the hosting file manager.', 'country-asn-block' ) ) . '</li>';
		echo '<li>' . esc_html__( 'Server-level rules are separate: run "sudo casnb-apply --remove" as root.', 'country-asn-block' ) . '</li>';
		echo '</ol>';
		self::card_close();

		self::form_close();

		self::card_open( __( 'Emergency login (secret link + code)', 'country-asn-block' ), 'casnb-info' );
		$door = Door::status();
		echo '<p>' . esc_html( $door['complete'] ? __( 'Emergency login is set up.', 'country-asn-block' ) : __( 'Emergency login is NOT set up yet. Prepare it now, while you can still log in.', 'country-asn-block' ) ) . ' <a class="button' . ( $door['complete'] ? '' : ' button-primary' ) . '" href="' . esc_url( self::url( 'door' ) ) . '">' . esc_html__( 'Open Emergency login', 'country-asn-block' ) . '</a></p>';
		self::card_close();

		echo '<div id="casnb-rescue-card"></div>';
		self::card_open( __( 'One-click emergency link (last resort, no FTP or SSH needed)', 'country-asn-block' ), 'casnb-info' );
		echo '<p>' . esc_html__( 'A last resort. If you lock yourself out, open the link on any device and enter a backup code or a code e-mailed to your verified address: blocking is paused for the whole site for 60 minutes and then resumes by itself. Without a code the link changes nothing.', 'country-asn-block' ) . '</p>';
		Admin_Setup::render_rescue_status();
		self::card_close();

		$admins = Protection::recent_admins();
		/* translators: %d: days */
		self::card_open( sprintf( __( 'Administrator IPs allowed automatically (last %d days)', 'country-asn-block' ), (int) $s['admin_ip_days'] ) );
		if ( ! $admins ) {
			echo '<p>' . esc_html__( 'None yet.', 'country-asn-block' ) . '</p>';
		}
		foreach ( $admins as $row ) {
			echo '<div class="casnb-row"><code dir="ltr">' . esc_html( $row['ip'] ) . '</code> ' . ( $row['country'] ? Countries::flag_html( $row['country'] ) . ' ' . esc_html( Countries::name( $row['country'] ) ) : '' ) . esc_html( ' · ' . gmdate( 'Y-m-d H:i', (int) $row['time'] ) . ' UTC' ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- flag_html() is built from a checked code and escaped inside.
			self::action_button( 'forget_admin', __( 'Remove', 'country-asn-block' ), 'button button-small', array( 'ip' => $row['ip'] ) );
			echo '</div>';
		}
		self::card_close();
		unset( $state );
	}

	/**
	 * Emergency login tab.
	 *
	 * @return void
	 */
	private static function tab_door() {
		Admin_Door::render();
	}

	// ---------------------------------------------------------------------
	// Tab: Database
	// ---------------------------------------------------------------------

	/**
	 * Database tab.
	 *
	 * @return void
	 */
	private static function tab_database() {
		$s     = Settings::all();
		$state = Settings::state();
		$db    = isset( $state['db'] ) && is_array( $state['db'] ) ? $state['db'] : array();

		self::db_health_box();
		self::card_open( __( 'Installed database', 'country-asn-block' ) );
		if ( $db ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'File', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Type', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Built', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Installed', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Size', 'country-asn-block' ) . '</th><th>' . esc_html__( 'From', 'country-asn-block' ) . '</th></tr></thead><tbody>';
			foreach ( $db as $role => $meta ) {
				printf(
					'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td class="casnb-break">%s</td></tr>',
					esc_html( ucfirst( $role ) ),
					esc_html( ( $meta['type'] ?? '?' ) . ' (IPv' . ( $meta['ip_version'] ?? '?' ) . ')' ),
					esc_html( ! empty( $meta['build_epoch'] ) ? gmdate( 'Y-m-d H:i', (int) $meta['build_epoch'] ) : '?' ),
					esc_html( ! empty( $meta['installed_at'] ) ? gmdate( 'Y-m-d H:i', (int) $meta['installed_at'] ) : '?' ),
					esc_html( isset( $meta['size'] ) ? size_format( (int) $meta['size'] ) : '?' ),
					esc_html( (string) ( $meta['url'] ?? '' ) )
				);
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'No database installed yet.', 'country-asn-block' ) . '</p>';
		}
		if ( ! empty( $state['last_result'] ) ) {
			$r = $state['last_result'];
			echo '<p class="' . ( $r['ok'] ? 'casnb-good' : 'casnb-error' ) . '"><strong>' . esc_html__( 'Last update attempt:', 'country-asn-block' ) . '</strong> ' . esc_html( gmdate( 'Y-m-d H:i', (int) $r['time'] ) . ' UTC: ' . $r['message'] ) . '</p>';
		}
		$next = wp_next_scheduled( Installer::CRON_HOOK );
		if ( $next && $s['auto_sync'] ) {
			echo '<p class="description">' . esc_html( sprintf( /* translators: %s: date */ __( 'Next automatic check: %s UTC', 'country-asn-block' ), gmdate( 'Y-m-d H:i', $next ) ) ) . '</p>';
		}
		if ( Sources::get( $s['source'] )['downloadable'] ) {
			/* translators: %s: source name */
			self::action_button( 'sync', sprintf( __( 'Download latest from %s', 'country-asn-block' ), Sources::get( $s['source'] )['label'] ), 'button button-primary', array( 'force' => '1' ) );
			echo '<p class="description">' . esc_html__( 'To use another source, choose it below and click "Save changes": the new files are downloaded right away.', 'country-asn-block' ) . '</p>';
		}
		self::card_close();

		self::form_open( 'database' );
		self::card_open( __( 'Source: where the database comes from', 'country-asn-block' ) );
		echo '<p class="casnb-plain-p">' . esc_html__( 'Choose one source and click "Save changes". Each card says where the files come from, whether you need an account, and the exact steps. Sources that need a key have their fields inside their card.', 'country-asn-block' ) . '</p>';
		echo '<div class="casnb-sources">';
		foreach ( Sources::all() as $key => $def ) {
			$how = Sources::how_to( $key );
			echo '<div class="casnb-source-card' . ( $s['source'] === $key ? ' is-current' : '' ) . '">';
			echo '<label class="casnb-source"><input type="radio" name="source" value="' . esc_attr( $key ) . '"' . checked( $s['source'], $key, false ) . '><span class="casnb-source-body"><strong>' . esc_html( $def['label'] ) . '</strong>';
			echo '<span>' . esc_html__( 'Updates:', 'country-asn-block' ) . ' ' . esc_html( $def['cadence'] ) . '</span>';
			echo '<span>' . esc_html__( 'License:', 'country-asn-block' ) . ' ' . esc_html( $def['license'] ) . ( $def['attribution'] ? ' · ' . esc_html__( 'credit required', 'country-asn-block' ) : '' ) . '</span>';
			echo '</span></label>';
			$open = $s['source'] === $key;
			if ( $how['steps'] || $how['links'] ) {
				echo '<details class="casnb-howto"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html( '' !== $how['secret'] ? __( 'How to get a free key, step by step', 'country-asn-block' ) : __( 'Where it comes from and how it is downloaded', 'country-asn-block' ) ) . '</summary>';
				if ( $how['links'] ) {
					echo '<ul class="casnb-howto-links">';
					foreach ( $how['links'] as $link ) {
						echo '<li><a href="' . esc_url( $link[1] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $link[0] ) . '</a> <span class="casnb-url" dir="ltr">' . esc_html( $link[1] ) . '</span></li>';
					}
					echo '</ul>';
				}
				echo '<ol class="casnb-steps">';
				foreach ( $how['steps'] as $step ) {
					echo '<li>' . esc_html( $step ) . '</li>';
				}
				echo '</ol></details>';
			}
			if ( 'ipinfo' === $how['secret'] ) {
				$locked = Settings::secret_from_constant( 'ipinfo_token' );
				echo '<div class="casnb-secret-box"><p><label for="casnb-ipinfo"><strong>' . esc_html__( 'IPinfo token (secret)', 'country-asn-block' ) . '</strong></label><br><input type="password" autocomplete="off" spellcheck="false" id="casnb-ipinfo" name="ipinfo_token" class="regular-text code" dir="ltr" value="" placeholder="' . esc_attr( '' !== $s['ipinfo_token'] ? __( 'Saved. Leave empty to keep it.', 'country-asn-block' ) : __( 'Paste your token here', 'country-asn-block' ) ) . '"' . disabled( $locked, true, false ) . '> ';
				echo '<span class="casnb-secret-state">' . esc_html( $locked ? __( 'Set in wp-config.php (CASNB_IPINFO_TOKEN).', 'country-asn-block' ) : ( '' !== $s['ipinfo_token'] ? __( '✓ A token is saved (hidden).', 'country-asn-block' ) : __( 'No token saved yet.', 'country-asn-block' ) ) ) . '</span></p></div>';
			} elseif ( 'maxmind' === $how['secret'] ) {
				$id_locked  = Settings::secret_from_constant( 'maxmind_account_id' );
				$key_locked = Settings::secret_from_constant( 'maxmind_license_key' );
				echo '<div class="casnb-secret-box"><p><label for="casnb-mmid"><strong>' . esc_html__( 'MaxMind Account ID', 'country-asn-block' ) . '</strong></label><br><input type="text" inputmode="numeric" autocomplete="off" id="casnb-mmid" name="maxmind_account_id" class="regular-text code" dir="ltr" value="' . esc_attr( $id_locked ? '' : $s['maxmind_account_id'] ) . '" placeholder="123456"' . disabled( $id_locked, true, false ) . '>' . ( $id_locked ? ' <span class="casnb-secret-state">' . esc_html__( 'Set in wp-config.php (CASNB_MAXMIND_ACCOUNT_ID).', 'country-asn-block' ) . '</span>' : '' ) . '</p>';
				echo '<p><label for="casnb-mmkey"><strong>' . esc_html__( 'MaxMind license key (secret)', 'country-asn-block' ) . '</strong></label><br><input type="password" autocomplete="off" spellcheck="false" id="casnb-mmkey" name="maxmind_license_key" class="regular-text code" dir="ltr" value="" placeholder="' . esc_attr( '' !== $s['maxmind_license_key'] ? __( 'Saved. Leave empty to keep it.', 'country-asn-block' ) : __( 'Paste your license key here', 'country-asn-block' ) ) . '"' . disabled( $key_locked, true, false ) . '> ';
				echo '<span class="casnb-secret-state">' . esc_html( $key_locked ? __( 'Set in wp-config.php (CASNB_MAXMIND_LICENSE_KEY).', 'country-asn-block' ) : ( '' !== $s['maxmind_license_key'] ? __( '✓ A license key is saved (hidden).', 'country-asn-block' ) : __( 'No license key saved yet.', 'country-asn-block' ) ) ) . '</span></p></div>';
			}
			echo '</div>';
		}
		echo '</div>';
		echo '<details class="casnb-details"><summary>' . esc_html__( 'Keep the secrets out of the database (wp-config.php)', 'country-asn-block' ) . '</summary>';
		echo '<p>' . esc_html__( 'Instead of typing a token or key above, you can add these lines to wp-config.php (above "That\'s all, stop editing"). The fields above are then locked and the secret is never stored in the WordPress database:', 'country-asn-block' ) . '</p>';
		self::copy_line( "define( 'CASNB_IPINFO_TOKEN', 'your-ipinfo-token' );\ndefine( 'CASNB_MAXMIND_ACCOUNT_ID', '123456' );\ndefine( 'CASNB_MAXMIND_LICENSE_KEY', 'your-maxmind-license-key' );" );
		echo '</details>';
		echo '<p class="description">' . esc_html__( 'Secrets are sent only to their own provider (ipinfo.io or maxmind.com) over HTTPS, are never shown again after saving, and are deleted when the plugin is deleted.', 'country-asn-block' ) . '</p>';
		self::card_close();

		self::multi_db_card( $s );

		self::card_open( __( 'Automatic updates', 'country-asn-block' ) );
		self::toggle( 'auto_sync', __( 'Update the database automatically', 'country-asn-block' ), __( 'Recommended. A daily job checks for a new file and downloads it only when it changed.', 'country-asn-block' ) );
		echo '<details class="casnb-details"><summary>' . esc_html__( 'Make sure the daily job really runs (WP-Cron and server cron)', 'country-asn-block' ) . '</summary>';
		echo '<p>' . esc_html__( 'WordPress runs its scheduled jobs ("WP-Cron") when someone visits the site. On a quiet site, or when DISABLE_WP_CRON is set in wp-config.php, add this line to the server\'s crontab (crontab -e) so the jobs run every 15 minutes:', 'country-asn-block' ) . '</p>';
		$cron_line = '*/15 * * * * cd ' . untrailingslashit( ABSPATH ) . ' && wp cron event run --due-now >/dev/null 2>&1';
		self::copy_line( $cron_line );
		$last_cron = (int) ( $state['last_cron'] ?? 0 );
		/* translators: %s: date or "never" */
		echo '<p class="description">' . esc_html( sprintf( __( 'Last daily job: %s', 'country-asn-block' ), $last_cron ? wp_date( 'Y-m-d H:i', $last_cron ) : __( 'not yet', 'country-asn-block' ) ) ) . ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? ' · ' . esc_html__( 'DISABLE_WP_CRON is set: the line above is required.', 'country-asn-block' ) : '' ) . '</p></details>';
		echo '<p><label for="casnb-freq">' . esc_html__( 'Check for a new version', 'country-asn-block' ) . '</label><br><select id="casnb-freq" name="sync_frequency">';
		foreach ( array(
			'daily'   => __( 'Daily', 'country-asn-block' ),
			'weekly'  => __( 'Weekly', 'country-asn-block' ),
			'monthly' => __( 'Monthly', 'country-asn-block' ),
		) as $val => $label ) {
			echo '<option value="' . esc_attr( $val ) . '"' . selected( $s['sync_frequency'], $val, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p class="description">' . esc_html__( 'Unchanged files are not downloaded again (the plugin compares ETag / Last-Modified first). MaxMind requires deleting old copies within 30 days of a new release; with automatic updates on, this happens for you.', 'country-asn-block' ) . '</p>';
		self::card_close();

		self::card_open( __( 'Credit for the data provider', 'country-asn-block' ) );
		$credit = Sources::get( $s['source'] )['attribution'];
		foreach ( array(
			'footer'    => __( 'Show the credit in a small line at the bottom of every page of my site', 'country-asn-block' ),
			'elsewhere' => __( 'I credit the provider elsewhere on my site myself, for example on my privacy page with the shortcode [casnb_credit]', 'country-asn-block' ),
		) as $val => $label ) {
			echo '<label class="casnb-radio"><input type="radio" name="attribution_mode" value="' . esc_attr( $val ) . '"' . checked( $s['attribution_mode'], $val, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		if ( $credit ) {
			echo '<p class="description">' . esc_html__( 'The license of the selected source requires a credit. Blocking cannot be turned on until you choose. Credit text:', 'country-asn-block' ) . ' <span class="casnb-credit">' . wp_kses(
				$credit,
				array(
					'a' => array(
						'href' => array(),
						'rel'  => array(),
					),
				)
			) . '</span></p>';
		} else {
			echo '<p class="description">' . esc_html__( 'The selected source does not require a credit.', 'country-asn-block' ) . '</p>';
		}
		self::card_close();
		self::form_close();

		self::card_open( __( 'Compare the databases for one IP address', 'country-asn-block' ) );
		self::test_widget();
		self::card_close();

		self::db_location_box();

		// Manual upload.
		self::card_open( __( 'Upload your own MMDB file', 'country-asn-block' ) );
		self::own_risk_db_note();
		$chunk = max( 131072, min( 524288, (int) wp_max_upload_size() - 65536 ) );
		/* translators: 1: piece size, 2: server upload limit */
		echo '<p>' . esc_html( sprintf( __( 'Upload an .mmdb, .mmdb.gz or MaxMind .tar.gz file with ASN and/or country data (GeoLite2 / GeoIP2 ASN or Country, DB-IP, IPinfo, IPtoASN, IP2Location MMDB). Large files are fine: the file is sent in pieces of %1$s, so your PHP upload limit (%2$s) does not matter. A firewall or proxy body limit lower than one piece can still block it; then use SFTP below.', 'country-asn-block' ), size_format( $chunk ), size_format( wp_max_upload_size() ) ) ) . ' <strong>' . esc_html__( 'Uploading switches the source to "My own MMDB files", and automatic updates stop.', 'country-asn-block' ) . '</strong></p>';
		echo '<div class="casnb-upload" data-casnb-upload>';
		echo '<p><input type="file" data-casnb-upload-file accept=".mmdb,.gz,.tgz" aria-label="' . esc_attr__( 'Database file', 'country-asn-block' ) . '"> ';
		echo '<select data-casnb-upload-role aria-label="' . esc_attr__( 'File contains', 'country-asn-block' ) . '"><option value="auto">' . esc_html__( 'Detect automatically', 'country-asn-block' ) . '</option><option value="asn">ASN</option><option value="country">' . esc_html__( 'Country', 'country-asn-block' ) . '</option><option value="combined">' . esc_html__( 'ASN + country', 'country-asn-block' ) . '</option></select> ';
		echo '<button type="button" class="button button-primary" data-casnb-upload-go>' . esc_html__( 'Upload and install', 'country-asn-block' ) . '</button></p>';
		echo '<progress max="100" value="0" hidden data-casnb-upload-progress aria-label="' . esc_attr__( 'Upload progress', 'country-asn-block' ) . '"></progress> <span data-casnb-upload-status aria-live="polite"></span>';
		echo '</div>';
		echo '<details class="casnb-details"><summary>' . esc_html__( 'Upload fails? Upload with SFTP instead', 'country-asn-block' ) . '</summary>';
		echo '<p>' . esc_html__( 'Copy the file with SFTP, scp or the hosting file manager into this folder, then click "Import" below:', 'country-asn-block' ) . '</p>';
		echo '<p><code class="casnb-break">' . esc_html( Database_Manager::incoming_dir() ) . '</code></p>';
		$incoming = Database_Manager::incoming_files();
		if ( $incoming ) {
			foreach ( $incoming as $file ) {
				echo '<div class="casnb-row"><code>' . esc_html( $file ) . '</code> ';
				self::action_button(
					'import_incoming',
					__( 'Import', 'country-asn-block' ),
					'button',
					array(
						'file' => $file,
						'role' => 'auto',
					)
				);
				echo '</div>';
			}
		} else {
			echo '<p class="description">' . esc_html__( 'No files waiting in the folder.', 'country-asn-block' ) . '</p>';
		}
		echo '<p>' . wp_kses_post( __( 'With shell access: <code>wp casnb import-db /path/to/file.mmdb</code>.', 'country-asn-block' ) ) . '</p>';
		echo '<p>' . wp_kses_post( sprintf( /* translators: %s: help tab link */ __( 'Where upload limits come from and how to raise them: see <a href="%s">Help &amp; legal</a>.', 'country-asn-block' ), esc_url( self::url( 'help' ) . '#casnb-upload-limits' ) ) ) . '</p>';
		echo '</details>';
		self::card_close();
	}

	/**
	 * "Test an IP" widget: decision + a table with every installed database.
	 *
	 * @return void
	 */
	private static function test_widget() {
		echo '<p class="description">' . esc_html__( 'Type any IPv4 or IPv6 address. You see what the current rules would do, and a table with the network (ASN) and country that every installed database gives for it, side by side (up to 4 databases), so you can spot an outdated or different database. Nothing is changed.', 'country-asn-block' ) . '</p>';
		echo '<div class="casnb-test" data-casnb-test><input type="text" class="regular-text" dir="ltr" data-casnb-test-ip placeholder="8.8.8.8 or 2001:4860:4860::8888" aria-label="' . esc_attr__( 'IP address', 'country-asn-block' ) . '"> <button type="button" class="button" data-casnb-test-go>' . esc_html__( 'Test', 'country-asn-block' ) . '</button><div class="casnb-test-out" data-casnb-test-out aria-live="polite"></div></div>';
	}

	/**
	 * Several databases: extra sources, mode, installed extras.
	 *
	 * @param array<string,mixed> $s Settings.
	 * @return void
	 */
	private static function multi_db_card( array $s ) {
		self::card_open( __( 'Several databases: when one does not know an address', 'country-asn-block' ) );
		echo '<div class="casnb-plain"><p>' . esc_html__( 'How it works: the plugin always asks the MAIN database (the source chosen above) first. You can keep up to 3 extra databases next to it. They are asked in the order shown below, and only how you choose here:', 'country-asn-block' ) . '</p></div>';
		echo '<input type="hidden" name="extra_sources_present" value="1">';
		echo '<fieldset class="casnb-field"><legend>' . esc_html__( 'Extra databases (checked in this order)', 'country-asn-block' ) . '</legend>';
		$i = 1;
		foreach ( Sources::all() as $key => $def ) {
			if ( 'custom' === $key || ! $def['downloadable'] ) {
				continue;
			}
			$is_main = $key === $s['source'];
			$creds   = Sources::has_credentials( $key );
			echo '<label class="casnb-radio"><input type="checkbox" name="extra_sources[]" value="' . esc_attr( $key ) . '"' . checked( in_array( $key, $s['extra_sources'], true ), true, false ) . disabled( $is_main, true, false ) . '> ' . (int) $i . '. ' . esc_html( $def['label'] ) . ( $is_main ? ' <em>(' . esc_html__( 'this is the main database', 'country-asn-block' ) . ')</em>' : '' ) . ( ! $creds && ! $is_main ? ' <em>(' . esc_html__( 'needs its token or key above', 'country-asn-block' ) . ')</em>' : '' ) . '</label>';
			++$i;
		}
		echo '<p class="description">' . esc_html__( 'Each extra database is downloaded when you save, updated with the main one every day, and needs its own credit if its license asks for one (the credit line then names every database in use). MaxMind as an extra database also follows the 30-day rule.', 'country-asn-block' ) . '</p></fieldset>';
		echo '<fieldset class="casnb-field"><legend>' . esc_html__( 'How the databases work together', 'country-asn-block' ) . '</legend>';
		foreach ( array(
			'fallback' => __( 'Fill gaps (recommended): use the main database; only when it does not know an address\'s network or country, take that from the first extra database that knows it.', 'country-asn-block' ),
			'primary'  => __( 'Main database only: extra databases are used only for the comparison table, never for blocking.', 'country-asn-block' ),
			'strict'   => __( 'Strict: block an address when ANY installed database matches one of your block rules, even if the main database does not. More blocking, also more mistakes (old or wrong data in one database is enough).', 'country-asn-block' ),
		) as $val => $label ) {
			echo '<label class="casnb-radio"><input type="radio" name="db_mode" value="' . esc_attr( $val ) . '"' . checked( $s['db_mode'], $val, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '<p class="description">' . esc_html__( 'If two databases disagree, the order decides in "Fill gaps" (the main database always wins when it knows the answer), and any match decides in "Strict". Server-level rule files are always built from the main database.', 'country-asn-block' ) . '</p></fieldset>';
		$extra = (array) ( Settings::state()['extra'] ?? array() );
		if ( $extra ) {
			echo '<table class="widefat striped casnb-table"><thead><tr><th>' . esc_html__( 'Extra database', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Files', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Installed', 'country-asn-block' ) . '</th></tr></thead><tbody>';
			foreach ( $extra as $set => $roles ) {
				$dates = array();
				foreach ( (array) $roles as $meta ) {
					$dates[] = wp_date( 'Y-m-d', (int) ( $meta['installed_at'] ?? 0 ) );
				}
				echo '<tr><td>' . esc_html( Lookup::set_label( (string) $set ) ) . '</td><td>' . esc_html( implode( ', ', array_keys( (array) $roles ) ) ) . '</td><td>' . esc_html( implode( ', ', array_unique( $dates ) ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		self::card_close();
	}

	/**
	 * Update health: failure with dates, MaxMind removal date in red.
	 *
	 * @return void
	 */
	private static function db_health_box() {
		$h = Database_Manager::health();
		if ( ! $h['failed'] ) {
			if ( $h['last_ok'] ) {
				/* translators: %s: date */
				echo '<p class="casnb-good">' . esc_html( sprintf( __( 'Database updates work. Last successful update or check: %s.', 'country-asn-block' ), wp_date( 'Y-m-d H:i', $h['last_ok'] ) ) ) . '</p>';
			}
			return;
		}
		self::card_open( __( 'The last update failed', 'country-asn-block' ), 'casnb-bad' );
		/* translators: 1: date and time, 2: message */
		echo '<p class="casnb-plain-p">' . esc_html( sprintf( __( 'Failed on %1$s: %2$s', 'country-asn-block' ), wp_date( 'Y-m-d H:i', $h['failed_at'] ), $h['message'] ) ) . '</p>';
		if ( $h['last_ok'] ) {
			/* translators: %s: date */
			echo '<p class="casnb-plain-p">' . esc_html( sprintf( __( 'Last successful update: %s. The plugin tries again automatically every day.', 'country-asn-block' ), wp_date( 'Y-m-d', $h['last_ok'] ) ) ) . '</p>';
		}
		if ( $h['remove_at'] ) {
			/* translators: %s: date */
			echo '<p class="casnb-red">' . esc_html( sprintf( __( 'If no update succeeds before %s, the MaxMind database will be removed on that day (30 days after the last successful update), as the MaxMind GeoLite license requires. Until a new download succeeds, nothing will be blocked. You will also get an e-mail.', 'country-asn-block' ), wp_date( 'Y-m-d', $h['remove_at'] ) ) ) . '</p>';
		}
		self::card_close();
	}

	/**
	 * Where the database files are, and how to replace them by hand.
	 *
	 * @return void
	 */
	private static function db_location_box() {
		$dir = Installer::data_dir();
		self::card_open( __( 'Where the database files are on your server', 'country-asn-block' ) );
		// Owner's question (15:59): is anything to install for MMDB lookups?
		echo '<div class="casnb-plain"><h3>' . esc_html__( 'How the files are read: nothing to install', 'country-asn-block' ) . '</h3><p>' . esc_html__( 'All databases (DB-IP, IPtoASN, IPinfo, MaxMind and your own uploads) use the same MMDB file format and are read by the same reader, which is part of this plugin: MaxMind\'s open-source MMDB reader for PHP, in plain PHP. No PHP extension, no database server and no installation step are needed, and it does not touch MySQL or other database tools. It has its own name inside the plugin, so it cannot clash with another plugin or with the optional "maxminddb" PHP extension. A lookup takes about 0.015 ms. The files are read straight from the folder below; nothing is copied into the WordPress database.', 'country-asn-block' ) . '</p></div>';
		echo '<p class="casnb-plain-p">' . esc_html__( 'The plugin keeps its database files in one private folder. Visitors cannot download them: the folder is outside the public web folder when the server allows it, and otherwise it is protected with .htaccess and index files.', 'country-asn-block' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Folder:', 'country-asn-block' ) . '</strong> <code class="casnb-break" dir="ltr">' . esc_html( '' !== $dir ? $dir : '?' ) . '</code>' . ( Installer::data_dir_is_public() ? ' <span class="casnb-error">' . esc_html__( '(inside the public web folder, protected by .htaccess; on nginx add the rule from the Help tab)', 'country-asn-block' ) . '</span>' : '' ) . '</p>';
		// QA 1.2.2, M-01: who made the folder, and an old folder left in place.
		echo '<p><strong>' . esc_html__( 'Folder status:', 'country-asn-block' ) . '</strong> ' . esc_html( Installer::folder_status() ) . '</p>';
		// QA 1.2.3, V-02.4: a failed copy to a folder of its own.
		$failed = (array) ( Settings::state()['claim_failed'] ?? array() );
		if ( ! empty( $failed['time'] ) ) {
			/* translators: 1: time, 2: reason, 3: time */
			echo '<p class="casnb-error">' . esc_html( sprintf( __( 'The copy to a folder of its own failed at %1$s (%2$s). Next try at %3$s.', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) $failed['time'] ), (string) ( $failed['reason'] ?? '?' ), wp_date( 'Y-m-d H:i', (int) $failed['time'] + HOUR_IN_SECONDS ) ) ) . '</p>';
		}
		// QA 1.2.3, V-02.5: unused copies this site made (1.2.3, parallel requests).
		foreach ( Installer::unused_copies() as $copy ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="casnb-inline-form"><input type="hidden" name="action" value="casnb_delete_copy"><input type="hidden" name="path" value="' . esc_attr( $copy ) . '">';
			wp_nonce_field( 'casnb_delete_copy' );
			/* translators: %s: folder */
			echo '<p>' . esc_html( sprintf( __( 'Unused copy of the data folder made by this site (not in use, not the old folder): %s', 'country-asn-block' ), $copy ) ) . ' <button type="submit" class="button">' . esc_html__( 'Delete this unused copy', 'country-asn-block' ) . '</button></p></form>';
		}
		echo '<p class="description">' . esc_html__( 'The folder also holds a list of network names, daily block counters (numbers only, no IP addresses), a temporary download folder, the protection files (.htaccess, index.php, index.html) and owner.txt, which says which site created the folder. Deleting the plugin deletes the folder only on the site that created it.', 'country-asn-block' ) . '</p>';
		echo '<table class="widefat striped casnb-table"><thead><tr><th>' . esc_html__( 'File', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Contains', 'country-asn-block' ) . '</th><th>' . esc_html__( 'On disk now', 'country-asn-block' ) . '</th></tr></thead><tbody>';
		foreach ( array(
			'asn'      => __( 'Networks (ASN number and name)', 'country-asn-block' ),
			'country'  => __( 'Countries (two-letter ISO code)', 'country-asn-block' ),
			'combined' => __( 'Both in one file (IPinfo Lite, some uploads)', 'country-asn-block' ),
		) as $role => $what ) {
			$path = Lookup::path( $role );
			echo '<tr><td><code dir="ltr">' . esc_html( basename( $path ) ) . '</code></td><td>' . esc_html( $what ) . '</td><td>' . ( is_readable( $path ) ? esc_html( size_format( (int) filesize( $path ) ) . ', ' . wp_date( 'Y-m-d H:i', (int) filemtime( $path ) ) ) : esc_html__( 'not present', 'country-asn-block' ) ) . '</td></tr>';
		}
		foreach ( Lookup::starters() as $role => $st ) {
			$starter = Lookup::starter_path( $role );
			if ( '' === $starter ) {
				continue;
			}
			/* translators: 1: database name, 2: edition, 3: license */
			echo '<tr><td><code dir="ltr">' . esc_html( 'plugin: ' . $st['file'] ) . '</code></td><td>' . esc_html( sprintf( __( 'Starter database included in the plugin: %1$s (%2$s, %3$s)', 'country-asn-block' ), $st['label'], $st['edition'], $st['license'] ) ) . '</td><td>' . esc_html( size_format( (int) filesize( $starter ) ) . ', ' . ( Lookup::using_starter( $role ) ? __( 'in use until a database with this data is downloaded', 'country-asn-block' ) : __( 'not used (a downloaded database is installed)', 'country-asn-block' ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<h3>' . esc_html__( 'Replace the database by hand', 'country-asn-block' ) . '</h3>';
		echo '<ol class="casnb-steps"><li>' . esc_html__( 'Easiest: use "Upload your own MMDB file" below. The plugin checks the file before it replaces the old one.', 'country-asn-block' ) . '</li>';
		echo '<li>' . esc_html__( 'Large file or slow connection: copy it with SFTP or the hosting file manager into the "incoming" folder shown below the upload box, then click "Import".', 'country-asn-block' ) . '</li>';
		echo '<li>' . wp_kses_post( __( 'With SSH: <code>wp casnb import-db /path/to/file.mmdb</code>.', 'country-asn-block' ) ) . '</li>';
		echo '<li>' . esc_html__( 'Expert way: overwrite asn.mmdb / country.mmdb / combined.mmdb in the folder above directly (same name, readable by the web server user). The plugin does not check such a file, so test a few addresses on the Overview tab afterwards. Choose "My own MMDB files" as the source first, otherwise the next automatic update replaces your file.', 'country-asn-block' ) . '</li></ol>';
		self::card_close();
	}

	/**
	 * "At your own risk / only data you may use" note for own databases.
	 *
	 * @return void
	 */
	private static function own_risk_db_note() {
		echo '<div class="casnb-plain casnb-plain-warn"><h3>' . esc_html__( 'Your own database: at your own risk', 'country-asn-block' ) . '</h3><p>' . esc_html__( 'Upload only a database that you are legally allowed to use on this website, under its license, and give the credit its license asks for. You are responsible for the file and for what it blocks. Uploading, replacing or editing database files is done AT YOUR OWN RISK; the plugin is provided "as is", without warranty.', 'country-asn-block' ) . '</p></div>';
	}

	/**
	 * A read-only line of text with a "Copy" button.
	 *
	 * @param string $text  Text.
	 * @param string $label Name read by screen readers (audit P-12).
	 * @return void
	 */
	public static function copy_line( $text, $label = '' ) {
		$label = '' !== $label ? $label : __( 'Text to copy', 'country-asn-block' );
		echo '<div class="casnb-copy"><textarea readonly aria-label="' . esc_attr( $label ) . '" rows="' . (int) max( 1, min( 8, substr_count( $text, "\n" ) + 1 ) ) . '" class="large-text code" dir="ltr" spellcheck="false">' . esc_textarea( $text ) . '</textarea><button type="button" class="button" data-casnb-copy>' . esc_html__( 'Copy', 'country-asn-block' ) . '</button></div>';
	}

	/**
	 * Cloudflare ranges: status, refresh button, nginx snippet.
	 *
	 * @return void
	 */
	private static function cloudflare_card() {
		$st = Cloudflare::status();
		self::card_open( __( 'Cloudflare address ranges', 'country-asn-block' ) );
		/* translators: 1: total ranges, 2: built-in ranges, 3: ranges learned from Cloudflare */
		echo '<p>' . esc_html( sprintf( __( 'The plugin knows %1$d Cloudflare ranges: %2$d built in (checked on 2026-12-09) and %3$d learned from Cloudflare since.', 'country-asn-block' ), count( Cloudflare::ranges() ), count( Cloudflare::BUILTIN ), count( Cloudflare::learned() ) ) ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Refreshing asks Cloudflare for its current list (its public API, api.cloudflare.com) once a day while the Cloudflare header is in use, and on plugin activation. New ranges are ADDED; nothing is ever removed or reset, even when Cloudflare cannot be reached or answers with something unexpected. Ranges that Cloudflare no longer lists are only reported below.', 'country-asn-block' ) . '</p>';
		if ( ! empty( $st['last_try'] ) ) {
			/* translators: 1: date, 2: message */
			echo '<p class="' . ( ! empty( $st['ok'] ) ? 'casnb-good' : 'casnb-error' ) . '">' . esc_html( sprintf( __( 'Last refresh %1$s: %2$s', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) $st['last_try'] ), (string) ( $st['message'] ?? '' ) ) ) . '</p>';
		}
		if ( ! empty( $st['not_listed'] ) ) {
			/* translators: %s: ranges */
			echo '<p class="description">' . esc_html( sprintf( __( 'Kept although Cloudflare does not list them any more: %s', 'country-asn-block' ), implode( ', ', (array) $st['not_listed'] ) ) ) . '</p>';
		}
		self::action_button( 'cf_refresh', __( 'Refresh from Cloudflare now', 'country-asn-block' ), 'button' );
		echo '<details class="casnb-details"><summary>' . esc_html__( 'nginx lines with the current list (for nginx\'s real_ip module)', 'country-asn-block' ) . '</summary>';
		self::copy_line( Cloudflare::nginx_snippet() );
		echo '</details>';
		self::card_close();
	}

	/**
	 * Server check tab.
	 *
	 * @return void
	 */
	private static function tab_check() {
		Server_Check::render();
	}

	/**
	 * Messages tab: messages from the developer (bundled + optional feed).
	 *
	 * @return void
	 */
	private static function tab_messages() {
		$all  = Notices::all();
		$read = Notices::read_ids();
		self::card_open( __( 'Messages from the plugin developer', 'country-asn-block' ) );
		echo '<p class="description">' . esc_html__( 'News, reminders and warnings about this plugin. Messages that come with a plugin update are always shown here. Messages are text only: they never change a setting. If a message asks you to turn protection off or to enter a password somewhere, it is not from us.', 'country-asn-block' ) . '</p>';
		if ( ! $all ) {
			echo '<p>' . esc_html__( 'No messages.', 'country-asn-block' ) . '</p>';
		}
		foreach ( $all as $m ) {
			$new = ! in_array( $m['id'], $read, true );
			echo '<article class="casnb-msg casnb-msg-' . esc_attr( $m['type'] ) . ( $new ? ' casnb-msg-new' : '' ) . '"><h3>' . ( $new ? '<span class="casnb-badge">' . esc_html__( 'New', 'country-asn-block' ) . '</span> ' : '' ) . esc_html( $m['title'] ) . '</h3>';
			echo '<p class="description">' . esc_html( $m['date'] ) . ' · ' . esc_html( 'remote' === $m['source'] ? __( 'from the developer\'s message feed', 'country-asn-block' ) : __( 'came with this plugin version', 'country-asn-block' ) ) . '</p>';
			echo '<p>' . nl2br( esc_html( $m['body'] ) ) . '</p>';
			if ( '' !== $m['link'] ) {
				echo '<p><a href="' . esc_url( $m['link'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'More information', 'country-asn-block' ) . '</a></p>';
			}
			echo '</article>';
		}
		if ( Notices::unread() ) {
			self::action_button( 'messages_read', __( 'Mark all as read', 'country-asn-block' ), 'button' );
		}
		self::card_close();

		self::form_open( 'messages' );
		self::card_open( __( 'Receive messages from the developer', 'country-asn-block' ) );
		self::toggle( 'dev_news', __( 'Check for new messages once a week', 'country-asn-block' ), sprintf( /* translators: %s: URL */ __( 'Off by default. When on, the site downloads a small text file once a week from %s. Nothing about your site is sent.', 'country-asn-block' ), Notices::remote_url() ) );
		self::card_close();
		self::form_close();
		if ( Settings::get( 'dev_news' ) ) {
			self::action_button( 'messages_check', __( 'Check now', 'country-asn-block' ), 'button' );
		}
	}

	// ---------------------------------------------------------------------
	// Tab: IP detection
	// ---------------------------------------------------------------------

	/**
	 * Proxy / IP detection tab.
	 *
	 * @return void
	 */
	private static function tab_proxy() {
		$s    = Settings::all();
		$diag = Client_Ip::diagnostics();
		self::card_open( __( 'What WordPress sees for your visit', 'country-asn-block' ) );
		echo '<table class="widefat striped casnb-narrow"><tbody>';
		foreach ( $diag as $key => $value ) {
			echo '<tr><th scope="row">' . esc_html( 'resolved' === $key ? __( 'Detected visitor IP', 'country-asn-block' ) : $key ) . '</th><td><code>' . esc_html( '' !== $value ? $value : '—' ) . '</code></td></tr>';
		}
		echo '</tbody></table>';
		if ( '' !== $diag['resolved'] && Ip_Utils::is_private_or_local( $diag['resolved'] ) ) {
			echo '<p class="casnb-error">' . esc_html__( 'WordPress sees a private address instead of your real IP. Your site is behind a proxy (nginx, Cloudflare, a load balancer). Add the proxy\'s address under "Trusted proxies" below, or blocking will not work.', 'country-asn-block' ) . '</p>';
		}
		self::card_close();

		echo '<p>';
		self::action_button(
			'proxy_preset',
			__( 'Use Cloudflare settings', 'country-asn-block' ),
			'button',
			array(
				'preset' => 'cloudflare',
				'tab'    => 'proxy',
			)
		);
		self::action_button(
			'proxy_preset',
			__( 'Use nginx-on-this-server settings', 'country-asn-block' ),
			'button',
			array(
				'preset' => 'nginx',
				'tab'    => 'proxy',
			)
		);
		echo ' <a href="' . esc_url( self::url( 'setup' ) ) . '">' . esc_html__( 'Confirm your address in Setup', 'country-asn-block' ) . '</a></p>';
		self::form_open( 'proxy' );
		self::card_open( __( 'Reverse proxy settings', 'country-asn-block' ) );
		echo '<p><label for="casnb-hdr">' . esc_html__( 'Header that carries the visitor IP', 'country-asn-block' ) . '</label><br><select id="casnb-hdr" name="ip_header">';
		foreach ( Client_Ip::header_labels() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $s['ip_header'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p class="description">' . esc_html__( 'Choose the one header your proxy sets. There is no automatic mode on purpose: reading several headers would let visitors fake their address. After a change, confirm your address again in Setup (blocking pauses until then).', 'country-asn-block' ) . '</p>';
		echo '<p><label for="casnb-tp">' . esc_html__( 'Trusted proxies (one IP or CIDR per line)', 'country-asn-block' ) . '</label><br><textarea id="casnb-tp" name="trusted_proxies" dir="ltr" rows="5" class="large-text code">' . esc_textarea( implode( "\n", $s['trusted_proxies'] ) ) . '</textarea></p>';
		echo '<p class="description">' . esc_html__( 'Headers are only believed when the request comes from one of these addresses. nginx on the same server: keep 127.0.0.1 and ::1. Cloudflare: Cloudflare\'s ranges are trusted automatically for the CF-Connecting-IP header; you do not need to list them here. Never trust 0.0.0.0/0.', 'country-asn-block' ) . '</p>';
		self::toggle( 'cf_refresh', __( 'Keep Cloudflare\'s address list fresh even when nginx (not the plugin) reads the Cloudflare header', 'country-asn-block' ), __( 'For servers where nginx has "real_ip_header CF-Connecting-IP;" and the plugin reads X-Real-IP. The plugin then compares your nginx list with Cloudflare\'s list on the Server check tab.', 'country-asn-block' ) );
		self::card_close();
		self::form_close();

		self::cloudflare_card();

		self::card_open( __( 'nginx in front of Apache (Ubuntu)', 'country-asn-block' ), 'casnb-info' );
		echo '<p>' . esc_html__( 'In the nginx server block that proxies to Apache:', 'country-asn-block' ) . '</p>';
		echo '<pre class="casnb-pre" dir="ltr">proxy_set_header X-Real-IP $remote_addr;
proxy_set_header X-Forwarded-For $remote_addr;
proxy_set_header X-Forwarded-Proto $scheme;
proxy_set_header Host $host;</pre>';
		echo '<p class="description">' . esc_html__( 'Overwrite both headers with $remote_addr (do not append). Then a visitor cannot inject a fake address, and Apache must listen on 127.0.0.1 only so nobody can reach it without nginx.', 'country-asn-block' ) . '</p>';
		echo '<p>' . esc_html__( 'Optional, so Apache logs and Apache-level rules also see the real IP: sudo a2enmod remoteip, then in the Apache config:', 'country-asn-block' ) . '</p>';
		echo '<pre class="casnb-pre" dir="ltr">RemoteIPHeader X-Real-IP
RemoteIPInternalProxy 127.0.0.1 ::1</pre>';
		self::card_close();
	}

	// ---------------------------------------------------------------------
	// Tab: Server level
	// ---------------------------------------------------------------------

	/**
	 * Server-level rules tab.
	 *
	 * Security model (security review H1): WordPress only writes a plain CIDR
	 * list. The root script server/casnb-apply.sh validates it and renders its
	 * own root-owned nginx / Apache / firewall files, with test and rollback.
	 *
	 * @return void
	 */
	private static function tab_server() {
		$state = Settings::state();
		$rules = $state['server_rules'] ?? array();
		$list  = Server_Rules::path( 'plain' );
		$dir   = Installer::data_dir();
		$src   = $list ? $list : $dir . 'casnb-blocklist.txt';

		self::card_open( __( 'Is this for you?', 'country-asn-block' ), 'casnb-info' );
		echo '<p>' . esc_html__( 'Most sites do not need this. Site-level blocking (the other tabs) is enough unless bots are overloading your server, or you need blocking that page caches, static files and uploads cannot bypass. Only server-level blocking is absolute: nginx or the firewall stop blocked visitors before WordPress or any cache runs.', 'country-asn-block' ) . '</p>';
		echo '<p>' . esc_html__( 'It works differently from site-level blocking: it always covers the whole site ("Where to block" is ignored), logged-in administrators are NOT let through, and changes apply after the list is regenerated and applied. Your allow list, this server\'s addresses, private networks, recent administrator IPs, always-allowed ASNs and protected countries are left out of the list, and the root script also never blocks the addresses in /etc/casnb/allow.list or this host\'s own addresses. If you travel, add your network to "Always allow these ASNs" and your IPs to /etc/casnb/allow.list first.', 'country-asn-block' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'You need SSH access with sudo once (or a host who runs the steps below for you). WordPress never gets root rights: it only writes a list of IP ranges that a root timer reads, checks and applies.', 'country-asn-block' ) . '</strong></p>';
		self::card_close();

		self::card_open( __( '1. Generate the block list', 'country-asn-block' ) );
		if ( $rules ) {
			echo '<p class="' . ( $rules['ok'] ? 'casnb-good' : 'casnb-error' ) . '">' . esc_html( gmdate( 'Y-m-d H:i', (int) $rules['time'] ) . ' UTC: ' . $rules['message'] ) . '</p>';
		}
		self::action_button( 'generate', __( 'Generate now', 'country-asn-block' ), 'button button-primary' );
		if ( $list ) {
			self::action_button( 'download_rules', __( 'Download the list', 'country-asn-block' ), 'button', array( 'file' => 'plain' ) );
		}
		self::form_open( 'server' );
		self::toggle( 'server_rules_auto', __( 'Re-generate automatically after every database update and every rules change', 'country-asn-block' ) );
		self::toggle( 'server_keep_port80', __( 'Leave port 80 (plain HTTP) open for everybody at firewall level (recommended)', 'country-asn-block' ), __( 'SSL certificate checks (Let\'s Encrypt and others) connect on port 80 from changing addresses in several countries. With this on, the firewall filters HTTPS (TCP and UDP 443) only; nginx still blocks port-80 visitors except the certificate folders. Turn it off only if you use DNS validation for certificates.', 'country-asn-block' ) );
		if ( 'allow' === Settings::get( 'country_mode' ) && Settings::get( 'countries' ) ) {
			echo '<p class="casnb-error">' . esc_html__( 'Allow-only country mode creates very wide address ranges. For safety the root script refuses ranges wider than /8 (IPv4) or /16 (IPv6) unless you add Environment=CASNB_ALLOW_WIDE=1 to its systemd unit.', 'country-asn-block' ) . '</p>';
		}
		echo '<p class="description">' . wp_kses_post( sprintf( /* translators: %s: link */ __( 'Before you install the firewall part, check for other firewalls on the server (ufw, firewalld, CSF, fail2ban, Imunify360, Plesk Firewall): see "Conflicts with other firewalls" on the <a href="%s">Help tab</a> and run the read-only checks on the Server check tab.', 'country-asn-block' ), esc_url( self::url( 'help' ) . '#casnb-conflicts' ) ) ) . '</p>';
		self::form_close();
		echo '<p>' . esc_html__( 'List file (path for the root script):', 'country-asn-block' ) . ' <code class="casnb-break" dir="ltr">' . esc_html( $src ) . '</code></p>';
		// QA 1.2.3, V-01.4: after the data folder moved, the server still reads the old path.
		$old_src = Server_Rules::old_src();
		if ( '' !== $old_src ) {
			echo '<p class="casnb-error"><strong>' . esc_html__( 'The server reads now:', 'country-asn-block' ) . '</strong> <code class="casnb-break" dir="ltr">' . esc_html( $old_src ) . '</code><br><strong>' . esc_html__( 'Set it to:', 'country-asn-block' ) . '</strong> <code class="casnb-break" dir="ltr">' . esc_html( $dir . 'casnb-blocklist.txt' ) . '</code><br>' . esc_html__( 'Until then every new list is also written to the old path, so new protected (always allowed) addresses still reach the firewall and obsolete ones are removed there; otherwise a new administrator IP could be locked out at server level. The commands are in the red notice at the top of this page.', 'country-asn-block' ) . '</p>';
		}
		// QA 1.2.3, V-01.6: what the root timer really applied, and from where.
		$receipt = Server_Rules::last_receipt();
		if ( ! $receipt ) {
			echo '<p class="description">' . esc_html__( 'Last applied by the server: unknown (the root script of version 1.2.4 or later leaves a receipt next to the list; older scripts do not).', 'country-asn-block' ) . '</p>';
		} else {
			/* translators: 1: date and time, 2: path, 3: END line */
			echo '<p>' . esc_html( sprintf( __( 'Last applied by the server: %1$s, from %2$s (%3$s).', 'country-asn-block' ), wp_date( 'Y-m-d H:i', (int) $receipt['time'] ), $receipt['source'], $receipt['end'] ) ) . '</p>';
			$warn = Server_Rules::receipt_warning( $receipt );
			if ( '' !== $warn ) {
				echo '<p class="casnb-error">' . esc_html( $warn ) . '</p>';
			}
		}
		if ( ! defined( 'CASNB_DATA_DIR' ) ) {
			echo '<p class="description">' . wp_kses_post( __( 'Recommended: move the data folder outside the web root with <code>define( \'CASNB_DATA_DIR\', \'/var/lib/casnb-data/example.com/\' );</code> in wp-config.php (create the folder first, owned by www-data).', 'country-asn-block' ) ) . '</p>';
		}
		self::card_close();

		self::card_open( __( '2. One-time server setup (Ubuntu, as root)', 'country-asn-block' ) );
		echo '<p>' . esc_html__( 'Download the server kit files below (or take them from the server/ folder of the GitHub source), copy them to the server, for example with scp into your home folder, and run these commands from that folder.', 'country-asn-block' ) . '</p>';
		echo '<table class="widefat striped casnb-narrow"><tbody>';
		foreach ( array_keys( Server_Kit::files() ) as $kit_file ) {
			echo '<tr><td><code dir="ltr">' . esc_html( $kit_file ) . '</code></td><td>';
			self::action_button( 'download_kit', __( 'Download', 'country-asn-block' ), 'button button-small', array( 'file' => $kit_file ) );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<pre class="casnb-pre" dir="ltr">' . esc_html(
			"# a) the root apply script and its allow list\n"
			. "sudo install -m 0750 -o root -g root casnb-apply.sh /usr/local/sbin/casnb-apply\n"
			. "sudo install -d -m 0755 /etc/casnb /etc/nginx/casnb\n"
			. "sudo install -m 0644 allow.list.example /etc/casnb/allow.list   # add your office / VPN IPs\n\n"
			. "# b) nginx (recommended): empty map first, so nginx always starts\n"
			. "echo 'geo \$casnb_blocked { default 0; }' | sudo tee /etc/nginx/casnb/casnb-geo.conf\n"
			. "sudo cp casnb-http.conf /etc/nginx/conf.d/casnb.conf\n"
			. "sudo cp casnb-enforce.conf /etc/nginx/snippets/casnb-enforce.conf\n"
			. "#    then add   include snippets/casnb-enforce.conf;   to every server { } on ports 80 and 443\n"
			. "sudo nginx -t && sudo systemctl reload nginx\n\n"
			. "# c) systemd: apply now, then every 15 minutes and right after each regeneration\n"
			. "sudo cp casnb-apply.service casnb-apply.timer casnb-apply.path /etc/systemd/system/\n"
			. 'sudo systemctl edit casnb-apply.service    # [Service] Environment=CASNB_SRC=' . $src . "\n"
			. 'sudo systemctl edit casnb-apply.path       # [Path] PathChanged=  (empty line first) then PathChanged=' . $src . "\n"
			. "sudo systemctl daemon-reload\n"
			. "sudo systemctl enable --now casnb-apply.timer casnb-apply.path\n"
			. "sudo systemctl start casnb-apply.service && journalctl -u casnb-apply -n 20\n"
		) . '</pre>';
		echo '<ul class="casnb-facts">';
		echo '<li>' . esc_html__( 'Firewall: CASNB_FW=nft (default, Ubuntu 22.04/24.04, works next to ufw), ipset (iptables + ipset), or none. Use none when a CDN such as Cloudflare is in front: the firewall then only sees CDN addresses.', 'country-asn-block' ) . ' ' . esc_html__( 'Set it in the same place as CASNB_SRC: sudo systemctl edit casnb-apply.service, one line each, for example:', 'country-asn-block' ) . '<pre class="casnb-pre" dir="ltr">' . esc_html( "[Service]\nEnvironment=CASNB_SRC=" . $src . "\nEnvironment=CASNB_FW=none\n# Environment=CASNB_APACHE=yes\n# Environment=CASNB_ALLOW_WIDE=1" ) . '</pre>' . esc_html__( 'If the plugin later asks you to change the path, change only the CASNB_SRC line and keep the others.', 'country-asn-block' ) . '</li>';
		echo '<li>' . esc_html__( 'Only TCP 80/443 and UDP 443 are filtered. SSH and other services are never touched.', 'country-asn-block' ) . '</li>';
		echo '<li>' . esc_html__( 'Apache facing the internet without nginx: set CASNB_APACHE=yes and Include /etc/apache2/casnb/casnb-require.conf in the vhost <Directory> (see server/apache/).', 'country-asn-block' ) . '</li>';
		echo '<li>' . esc_html__( 'nginx in front of Apache: proxy with "proxy_set_header X-Real-IP $remote_addr;" and "proxy_set_header X-Forwarded-For $remote_addr;" (overwrite, never append), and keep Apache listening on 127.0.0.1 only.', 'country-asn-block' ) . '</li>';
		echo '</ul>';
		self::card_close();

		self::card_open( __( 'Check and emergency recovery', 'country-asn-block' ), 'casnb-warn' );
		echo '<pre class="casnb-pre" dir="ltr">' . esc_html(
			"# what is applied\n"
			. "sudo nft list table inet casnb | head      # or: sudo ipset list -t ; sudo iptables -S CASNB\n"
			. "grep -c ' 1;' /etc/nginx/casnb/casnb-geo.conf\n\n"
			. "# remove ALL server-level blocking at once\n"
			. "sudo systemctl disable --now casnb-apply.timer casnb-apply.path\n"
			. "sudo /usr/local/sbin/casnb-apply --remove\n\n"
			. "# site-level blocking off: add to wp-config.php\n"
			. "define( 'CASNB_DISABLE', true );\n"
		) . '</pre>';
		self::card_close();
	}

	// ---------------------------------------------------------------------
	// Tab: Help & legal
	// ---------------------------------------------------------------------

	/**
	 * Help and legal tab.
	 *
	 * @return void
	 */
	private static function tab_help() {
		self::card_open( __( 'How it works', 'country-asn-block' ) );
		echo '<ol>';
		echo '<li>' . esc_html__( 'The plugin downloads a free IP database (MMDB file) to your server and keeps it current.', 'country-asn-block' ) . '</li>';
		echo '<li>' . esc_html__( 'For each visitor it looks up the network (ASN) and country locally, in microseconds. No visitor data is sent anywhere.', 'country-asn-block' ) . '</li>';
		echo '<li>' . esc_html__( 'With extra databases (Database tab) the main database is asked first; in "Fill gaps" mode an unknown network or country comes from the next database, in "Strict" mode any database that matches a block rule blocks. IPv4 and IPv6 work the same way.', 'country-asn-block' ) . '</li>';
		echo '<li>' . esc_html__( 'Rules are checked in this order; the first match decides:', 'country-asn-block' ) . '<ol>';
		foreach ( array(
			__( 'Emergency link, paused blocking and SSL certificate checks: never blocked.', 'country-asn-block' ),
			__( 'Allow list, server addresses, private networks and administrator IPs: allowed.', 'country-asn-block' ),
			__( 'Always-allowed ASNs: allowed.', 'country-asn-block' ),
			__( 'Blocked IP ranges: blocked.', 'country-asn-block' ),
			__( 'Blocked ASNs: blocked.', 'country-asn-block' ),
			__( 'Protected countries: allowed.', 'country-asn-block' ),
			__( 'Country rules (block mode or allow-only mode).', 'country-asn-block' ),
			__( 'IPs not in the database: as configured (allowed by default).', 'country-asn-block' ),
		) as $rule ) {
			echo '<li>' . esc_html( $rule ) . '</li>';
		}
		echo '</ol></li>';
		echo '</ol>';
		self::direction_note();
		echo '<p>' . wp_kses_post( sprintf( /* translators: %s: URL of the manual */ __( 'The full manual in plain English, with screenshots, is on <a href="%s" target="_blank" rel="noopener noreferrer">GitHub (docs/MANUAL.md)</a>.', 'country-asn-block' ), 'https://github.com/currenge/country-asn-block/blob/main/docs/MANUAL.md' ) ) . '</p>';
		self::card_close();

		// Locked out (audit P-07): only here and in the docs, never on the
		// public block page or the emergency page.
		self::card_open( __( 'Locked out of your own site? In this order', 'country-asn-block' ) );
		echo '<ol>';
		foreach ( array(
			__( 'Changed rules less than 10 minutes ago? Wait: unconfirmed changes undo themselves.', 'country-asn-block' ),
			__( 'Open your secret emergency login link and use a backup code or a code e-mailed to your verified address. Your device (or this browser, when visitor addresses cannot be detected) is let through for 24 hours; then log in as usual.', 'country-asn-block' ),
			__( 'No link at hand: reach your login page from another network through a VPN, for example the free one built into the Opera browser (a third-party product, not connected to this plugin), with a location in a country you do not block.', 'country-asn-block' ),
			__( 'Last resort: the one-click emergency link (if you asked for one) with a backup code or an e-mailed code pauses blocking for 60 minutes.', 'country-asn-block' ),
			__( 'With server access: define( \'CASNB_DISABLE\', true ); in wp-config.php, wp casnb disable, or rename the plugin folder.', 'country-asn-block' ),
		) as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol>';
		echo '<p><strong>' . esc_html__( 'Limits of the VPN way:', 'country-asn-block' ) . '</strong></p><ul class="ul-disc">';
		foreach ( array(
			__( 'It works only if the VPN server\'s country and network are not blocked by your own rules.', 'country-asn-block' ),
			__( 'It does not help when the lock-out comes from broken IP detection or from server-level blocking.', 'country-asn-block' ),
			__( 'Opera\'s VPN covers only browsing inside the Opera browser.', 'country-asn-block' ),
		) as $limit ) {
			echo '<li>' . esc_html( $limit ) . '</li>';
		}
		echo '</ul><p>' . esc_html__( 'After logging in through a VPN, the plugin remembers that address as an administrator address for 7 days, and everyone using the same VPN address is let through too. Fix your rules, then remove it under Lock-out safety → Administrator IPs allowed automatically.', 'country-asn-block' ) . '</p>';
		self::card_close();

		Help::render();

		self::card_open( __( 'Upload size limits (for manual MMDB uploads)', 'country-asn-block' ) );
		echo '<div id="casnb-upload-limits"></div>';
		echo '<p>' . esc_html__( 'The built-in uploader sends small pieces (up to 512 KB), so it normally works even with the default limits of PHP and nginx. If it still fails, one of these limits is usually the cause:', 'country-asn-block' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Where', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Setting', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Current value / how to change', 'country-asn-block' ) . '</th></tr></thead><tbody>';
		$rows = array(
			array( 'PHP (php.ini, .user.ini, FPM pool)', 'upload_max_filesize', (string) ini_get( 'upload_max_filesize' ) ),
			array( 'PHP', 'post_max_size', (string) ini_get( 'post_max_size' ) ),
			array( 'PHP', 'memory_limit', (string) ini_get( 'memory_limit' ) ),
			array( 'PHP', 'max_execution_time', (string) ini_get( 'max_execution_time' ) . ' s' ),
			array( 'WordPress', 'wp_max_upload_size()', size_format( wp_max_upload_size() ) ),
			array( 'WordPress (wp-config.php)', 'WP_MEMORY_LIMIT / WP_MAX_MEMORY_LIMIT', "define( 'WP_MAX_MEMORY_LIMIT', '512M' );" ),
			array( 'WordPress multisite', 'Network Admin → Settings → Max upload file size', 'fileupload_maxk' ),
			array( 'nginx', 'client_max_body_size', 'client_max_body_size 64m; (http, server or location)' ),
			array( 'Apache', 'LimitRequestBody', 'LimitRequestBody 0 (unlimited) in the vhost or .htaccess' ),
			array( 'ModSecurity / WAF', 'SecRequestBodyLimit', __( 'Ask your host, or allow admin-ajax.php for administrators', 'country-asn-block' ) ),
			array( 'Cloudflare / CDN', __( 'Plan upload limit (100 MB on Free)', 'country-asn-block' ), __( 'Chunks are small, so this only matters for other uploads', 'country-asn-block' ) ),
			array( __( 'Disk / quota', 'country-asn-block' ), __( 'Free space in wp-content/uploads', 'country-asn-block' ), __( 'The file needs about twice its size while it is installed', 'country-asn-block' ) ),
		);
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( $row[0] ) . '</td><td><code>' . esc_html( $row[1] ) . '</code></td><td><code>' . esc_html( $row[2] ) . '</code></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p>' . esc_html__( 'Alternatives that bypass every web limit: upload the file with SFTP into the "incoming" folder shown on the Database tab and click Import, or run wp casnb import-db /path/file.mmdb.', 'country-asn-block' ) . '</p>';
		self::card_close();

		self::card_open( __( 'Data sources and licenses', 'country-asn-block' ) );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Source', 'country-asn-block' ) . '</th><th>' . esc_html__( 'License', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Credit', 'country-asn-block' ) . '</th></tr></thead><tbody>';
		foreach ( Sources::all() as $def ) {
			echo '<tr><td>' . esc_html( $def['label'] ) . '</td><td>' . ( $def['license_url'] ? '<a href="' . esc_url( $def['license_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $def['license'] ) . '</a>' : esc_html( $def['license'] ) ) . '</td><td>' . ( $def['attribution'] ? wp_kses(
				$def['attribution'],
				array(
					'a' => array(
						'href' => array(),
						'rel'  => array(),
					),
				)
			) : esc_html__( 'Not required', 'country-asn-block' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'No database is included in the plugin. Each site downloads its own copy directly from the provider and accepts the provider\'s terms by doing so.', 'country-asn-block' ) . '</p>';
		self::card_close();

		self::card_open( __( 'Use at your own risk', 'country-asn-block' ), 'casnb-warn' );
		echo '<p><strong>' . esc_html__( 'This plugin is free software, provided "as is", without warranty of any kind, either expressed or implied, including the implied warranties of merchantability and fitness for a particular purpose. You use it at your own risk. The authors and copyright holders are not liable for any damage or loss that results from using it, including loss of data or a failure to work with other software. This follows sections 11 and 12 of the GNU General Public License version 2, which is the binding text. This summary is not legal advice. Please test the plugin on a staging site first and keep current backups.', 'country-asn-block' ) . '</strong></p>';
		echo '<p>' . esc_html__( 'IP databases are never 100% accurate: VPNs, proxies, mobile networks and recently re-assigned addresses can be placed in the wrong country or network. Blocking may stop legitimate visitors, customers, payment callbacks, search engines or monitoring services. You are responsible for your configuration, for complying with the data providers\' licenses and with the laws that apply to your site (for example accessibility, consumer and anti-discrimination rules). The authors are not liable for any damage, loss of traffic or revenue, or lock-out. See LICENSE (GPL-2.0-or-later) and DISCLAIMER.txt in the plugin folder.', 'country-asn-block' ) . '</p>';
		self::card_close();
	}

	// =====================================================================
	// Notices
	// =====================================================================

	/**
	 * Admin notices (shown on our page and on the dashboard).
	 *
	 * @return void
	 */
	public static function notices() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ours   = $screen && 'toplevel_page_' . self::SLUG === $screen->id;

		$s     = Settings::all();
		$state = Settings::state();
		// The data credit first: the license requires it, and blocking cannot be
		// turned on without it (UX review, 2.0.3).
		if ( $ours && '' === $s['attribution_mode'] && '' !== Sources::get( $s['source'] )['attribution'] && Lookup::available() ) {
			$moved = ! empty( Settings::state()['credit_moved'] ) ? __( 'Since version 2.0.2 the block page shows only that access is blocked: no IP address, no reference and no credit. Blocking keeps working.', 'country-asn-block' ) . ' ' : '';
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Choose where to show the data credit.', 'country-asn-block' ) . '</strong> ' . esc_html( $moved ) . wp_kses_post( sprintf( /* translators: %s: link */ __( 'The license of your data source requires a credit. Choose how to give it on the <a href="%s">Setup tab, step 2</a>; blocking cannot be turned on until you do.', 'country-asn-block' ), esc_url( self::url( 'setup' ) ) ) ) . '</p></div>';
		}
		$lock = get_transient( 'casnb_lockout_notice_' . get_current_user_id() );
		if ( $lock ) {
			delete_transient( 'casnb_lockout_notice_' . get_current_user_id() );
			echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Country & ASN Block protected your access:', 'country-asn-block' ) . '</strong></p><ul class="casnb-facts">';
			foreach ( (array) $lock as $line ) {
				echo '<li>' . esc_html( (string) $line ) . '</li>';
			}
			echo '</ul></div>';
		}

		if ( $screen && 'plugins' === $screen->id && ! $s['enabled'] && ! Lookup::available() ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . wp_kses_post( sprintf( /* translators: %s: link */ __( 'Country & ASN Block is installed but not blocking anything yet. <a href="%s">Finish setup (2 minutes)</a>.', 'country-asn-block' ), esc_url( self::url() ) ) ) . '</p></div>';
		}
		if ( $ours && $s['enabled'] && ( ( defined( 'WP_CACHE' ) && WP_CACHE ) || file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ) ) ) {
			echo '<div class="notice notice-warning"><p>' . wp_kses_post( sprintf( /* translators: %s: link */ __( '<strong>A page cache is active.</strong> Cached pages are served before WordPress runs, so site-level blocking does not apply to them. Exclude blocked visitors from the cache, or use <a href="%s">server-level blocking</a> (nginx), which runs before any cache.', 'country-asn-block' ), esc_url( self::url( 'server' ) ) ) ) . '</p></div>';
		}
		if ( $s['enabled'] && ! Lookup::available() ) {
			echo '<div class="notice notice-error"><p>' . wp_kses_post( sprintf( /* translators: %s: link */ __( '<strong>Country & ASN Block:</strong> blocking is on but no IP database is installed, so nothing is blocked. <a href="%s">Download one now</a>.', 'country-asn-block' ), esc_url( self::url( 'database' ) ) ) ) . '</p></div>';
		}
		if ( $ours && ! empty( $state['last_result'] ) && ! $state['last_result']['ok'] ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'The last database update failed:', 'country-asn-block' ) . ' ' . esc_html( $state['last_result']['message'] ) . '</p></div>';
		}
		if ( 'maxmind' === $s['source'] && ! empty( $state['db'] ) ) {
			foreach ( $state['db'] as $meta ) {
				if ( 'maxmind' === ( $meta['source'] ?? '' ) && (int) $meta['build_epoch'] < time() - 30 * DAY_IN_SECONDS ) {
					echo '<div class="notice notice-warning"><p>' . esc_html__( 'Country & ASN Block: your MaxMind GeoLite database is more than 30 days old. The GeoLite license requires using the updated version; turn on automatic updates or update now.', 'country-asn-block' ) . '</p></div>';
					break;
				}
			}
		}
		if ( $ours && Lookup::available() && Installer::data_dir_is_public() && ! defined( 'CASNB_DATA_DIR' ) ) {
			echo '<div class="notice notice-warning"><p>' . wp_kses_post( __( '<strong>Data folder inside the public web folder.</strong> Apache blocks it with .htaccess, but nginx ignores .htaccess and relies only on the random folder name. Move it outside the web root with <code>define( \'CASNB_DATA_DIR\', \'/path/outside/webroot/\' );</code> in wp-config.php, or add the nginx rule from the Server level tab.', 'country-asn-block' ) ) . '</p></div>';
		}
	}

	// =====================================================================
	// Actions (admin-post.php)
	// =====================================================================

	/**
	 * Capability check shared by every action. Each handler then verifies its
	 * own nonce with check_admin_referer() right after calling this.
	 *
	 * @return void
	 */
	public static function require_cap() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'country-asn-block' ), 403 );
		}
	}

	/**
	 * Redirect back to a tab with a message.
	 *
	 * @param string              $tab  Tab.
	 * @param string              $msg  Message.
	 * @param bool                $ok   Success.
	 * @param array<string,mixed> $args Extra query arguments.
	 * @return void
	 */
	public static function back( $tab, $msg, $ok = true, array $args = array() ) {
		if ( '' !== self::$refused_note ) {
			$msg = trim( $msg . ' ' . self::$refused_note );
			$ok  = false;
		}
		set_transient(
			'casnb_flash_' . get_current_user_id(),
			array(
				'msg' => $msg,
				'ok'  => (bool) $ok,
			),
			5 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect( self::url( $tab, array_merge( $args, array( 'casnb_msg' => 1 ) ) ) );
		exit;
	}

	/**
	 * Save a settings tab.
	 *
	 * @return void
	 */
	public static function handle_save() {
		self::require_cap();
		check_admin_referer( 'casnb_save' );
		$tab  = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'overview';
		$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitised by Settings::sanitize().

		// On multisite, reverse-proxy and server settings affect the whole
		// server: only network administrators may change them.
		if ( is_multisite() && in_array( $tab, array( 'proxy', 'server' ), true ) && ! current_user_can( 'manage_network_options' ) ) {
			self::back( $tab, __( 'Only network administrators can change these settings on a multisite network.', 'country-asn-block' ), false );
		}

		$fields  = array(
			'overview' => array( 'enabled' ),
			'rules'    => array( 'enabled', 'scope', 'country_mode', 'countries', 'blocked_asns', 'allowed_asns', 'unknown_action', 'response_code', 'block_title', 'block_message', 'block_contact', 'stats', 'acme_bypass', 'blocked_cidrs', 'log_blocks' ),
			'safety'   => array( 'whitelist', 'whitelist_private', 'bypass_admins', 'admin_ip_days', 'trial_mode', 'protected_countries' ),
			'database' => array( 'source', 'ipinfo_token', 'maxmind_account_id', 'maxmind_license_key', 'auto_sync', 'sync_frequency', 'attribution_mode', 'extra_sources', 'db_mode' ),
			'proxy'    => array( 'ip_header', 'trusted_proxies', 'cf_refresh' ),
			'server'   => array( 'server_rules_auto', 'server_keep_port80' ),
			'messages' => array( 'dev_news' ),
		);
		$changes = array();
		foreach ( $fields[ $tab ] ?? array() as $key ) {
			if ( in_array( $key, array( 'countries', 'protected_countries', 'extra_sources' ), true ) ) {
				if ( isset( $post[ $key . '_present' ] ) ) {
					$changes[ $key ] = isset( $post[ $key ] ) ? (array) $post[ $key ] : array();
				}
				continue;
			}
			if ( in_array( $key, array( 'blocked_asns', 'allowed_asns' ), true ) ) {
				if ( isset( $post[ $key . '_present' ] ) ) {
					$list = isset( $post[ $key ] ) ? (array) $post[ $key ] : array();
					if ( ! empty( $post[ $key . '_add' ] ) ) {
						$list = array_merge( $list, Settings::sanitize_asns( (string) $post[ $key . '_add' ] ) );
					}
					$changes[ $key ] = $list;
				}
				continue;
			}
			if ( in_array( $key, array( 'ipinfo_token', 'maxmind_account_id', 'maxmind_license_key' ), true ) && ( ! isset( $post[ $key ] ) || ( 'maxmind_account_id' !== $key && '' === trim( (string) $post[ $key ] ) ) ) ) {
				continue; // Disabled field (constant in wp-config.php) or left empty: keep the stored secret.
			}
			if ( array_key_exists( $key, $post ) ) {
				$changes[ $key ] = $post[ $key ];
			}
		}

		$old                = Settings::all();
		$old_source         = (string) $old['source'];
		$merged             = Settings::sanitize( array_merge( $old, $changes ) );
		self::$refused_note = self::refused_text( Settings::take_rejected() );
		Settings::update_state( array( 'upgrade_refused' => array() ) );

		// Protected countries the admin removes on purpose are remembered, so the
		// lock-out guard does not quietly put them back (audit evidence t10 D4).
		if ( 'safety' === $tab && isset( $changes['protected_countries'] ) ) {
			$removed                     = array_diff( $old['protected_countries'], $merged['protected_countries'] );
			$merged['protected_opt_out'] = Settings::sanitize_countries( array_merge( array_diff( $old['protected_opt_out'], $merged['protected_countries'] ), $removed ) );
		}
		// Anti-lockout (PLAN §4.5): never save rules that block the person saving them.
		$merged = Protection::guard_current_admin( $merged );

		// Pre-flight (audit 2026-12-09): blocking stays off until IP detection is
		// confirmed, a database exists and the credit choice is made.
		$refused = array();
		if ( $merged['enabled'] && ! $old['enabled'] ) {
			$refused = Admin_Setup::preflight( $merged );
			if ( $refused ) {
				$merged['enabled'] = false;
			}
		}
		// IP detection changed: it must be confirmed again, and blocking pauses.
		if ( Admin_Setup::ip_fingerprint( $merged ) !== Admin_Setup::ip_fingerprint( $old ) && $merged['enabled'] && ! Admin_Setup::ip_verified( $merged ) ) {
			$merged['enabled'] = false;
			$refused['ip']     = __( 'IP detection settings changed: confirm your address again in Setup, step 1.', 'country-asn-block' );
		}
		Settings::update( $merged );
		$trial = Trial::guard( $old );
		if ( null === $trial ) {
			self::back( $tab, Settings::not_saved_message(), false );
		}
		if ( in_array( $tab, array( 'proxy', 'messages' ), true ) ) {
			Cloudflare::sync_schedule();
			Notices::sync_schedule();
		}
		if ( 'messages' === $tab && $merged['dev_news'] && ! $old['dev_news'] ) {
			Notices::refresh_remote( true );
		}

		// Switching between "block the listed countries" and "allow ONLY the
		// listed countries" turns the meaning of the list upside down (audit
		// evidence t15): say so in plain words.
		if ( 'rules' === $tab && $old['country_mode'] !== $merged['country_mode'] && $merged['countries'] ) {
			$n    = count( $merged['countries'] );
			$text = 'allow' === $merged['country_mode']
				/* translators: %d: number of countries */
				? sprintf( _n( 'Mode changed to ALLOW ONLY: visitors from the %d listed country are allowed, every other country is now blocked.', 'Mode changed to ALLOW ONLY: visitors from the %d listed countries are allowed, every other country is now blocked.', $n, 'country-asn-block' ), $n )
				/* translators: %d: number of countries */
				: sprintf( _n( 'Mode changed to BLOCK: the %d listed country is now blocked, every other country is allowed.', 'Mode changed to BLOCK: the %d listed countries are now blocked, every other country is allowed.', $n, 'country-asn-block' ), $n );
			self::back( $tab, $text . ( $trial ? ' ' . __( 'Check your site, then confirm the new rules within 10 minutes.', 'country-asn-block' ) : '' ), false );
		}
		if ( 'rules' === $tab && 'allow' === $merged['country_mode'] && ! $merged['countries'] ) {
			self::back( $tab, __( 'Saved. "Allow ONLY the selected countries" is chosen but no country is selected, so no country rule is active (nothing is blocked by country).', 'country-asn-block' ), false );
		}

		if ( $refused ) {
			self::back( 'setup', __( 'Settings saved, but blocking was not turned on:', 'country-asn-block' ) . ' ' . implode( ' ', $refused ), false );
		}
		if ( $trial && ! $old['enabled'] ) {
			self::back( $tab, __( 'Blocking is on. Check that your site works, then click "Keep the new rules" within 10 minutes; otherwise it is undone automatically.', 'country-asn-block' ) );
		}

		// Extra databases changed: download / remove them now.
		if ( 'database' === $tab && $old['extra_sources'] !== $merged['extra_sources'] ) {
			$res = Database_Manager::sync_extras( false );
			Settings::update_state( array( 'db_consent' => 1 ) );
			if ( Lookup::available() || ! Sources::get( $merged['source'] )['downloadable'] ) {
				self::back( $tab, __( 'Settings saved.', 'country-asn-block' ) . ' ' . implode( ' ', $res['messages'] ), $res['ok'] );
			}
		}
		if ( 'database' === $tab && Sources::get( $merged['source'] )['downloadable'] ) {
			if ( ! Sources::has_credentials( $merged['source'] ) ) {
				self::back( $tab, __( 'Settings saved. Enter the token or license key for this source, then save again to download.', 'country-asn-block' ), false );
			}
			if ( ! Lookup::installed() || $old_source !== $merged['source'] ) {
				$res = Database_Manager::sync( true );
				self::back( $tab, __( 'Settings saved.', 'country-asn-block' ) . ' ' . implode( ' ', $res['messages'] ), $res['ok'] );
			}
		}
		self::back( $tab, __( 'Settings saved.', 'country-asn-block' ) );
	}

	/**
	 * Pause / resume blocking.
	 *
	 * @return void
	 */
	public static function handle_pause() {
		self::require_cap();
		check_admin_referer( 'casnb_pause' );
		$min = isset( $_POST['minutes'] ) ? max( 0, min( 10080, (int) $_POST['minutes'] ) ) : 0;
		Settings::update_state( array( 'paused_until' => $min ? time() + $min * MINUTE_IN_SECONDS : 0 ) );
		self::back(
			'overview',
			$min
				/* translators: %s: date and time */
				? sprintf( __( 'Blocking is paused until %s. Your rules are kept.', 'country-asn-block' ), wp_date( 'Y-m-d H:i', time() + $min * MINUTE_IN_SECONDS ) )
				: __( 'Blocking is running again.', 'country-asn-block' )
		);
	}

	/**
	 * Refresh Cloudflare's ranges now (add-only).
	 *
	 * @return void
	 */
	public static function handle_cf_refresh() {
		self::require_cap();
		check_admin_referer( 'casnb_cf_refresh' );
		$r = Cloudflare::refresh( true );
		self::back( 'proxy', $r['message'], $r['ok'] );
	}

	/**
	 * Update the country list from the ISO data.
	 *
	 * @return void
	 */
	public static function handle_countries_sync() {
		self::require_cap();
		check_admin_referer( 'casnb_countries_sync' );
		$r = Countries::sync();
		self::back( 'list', $r['message'], $r['ok'] );
	}

	/**
	 * Go back to the bundled country list.
	 *
	 * @return void
	 */
	public static function handle_countries_reset() {
		self::require_cap();
		check_admin_referer( 'casnb_countries_reset' );
		Countries::reset();
		self::back( 'list', __( 'The country list that came with the plugin is in use again.', 'country-asn-block' ) );
	}

	/**
	 * Mark messages read.
	 *
	 * @return void
	 */
	public static function handle_messages_read() {
		self::require_cap();
		check_admin_referer( 'casnb_messages_read' );
		Notices::mark_all_read();
		self::back( 'messages', __( 'All messages marked as read.', 'country-asn-block' ) );
	}

	/**
	 * Check the developer's message file now.
	 *
	 * @return void
	 */
	public static function handle_messages_check() {
		self::require_cap();
		check_admin_referer( 'casnb_messages_check' );
		$r = Notices::refresh_remote( true );
		self::back( 'messages', $r['message'], $r['ok'] );
	}

	/**
	 * Remove one server address after the administrator confirmed it.
	 *
	 * @return void
	 */
	public static function handle_server_ip_remove() {
		self::require_cap();
		check_admin_referer( 'casnb_server_ip_remove' );
		$ip  = isset( $_POST['ip'] ) ? sanitize_text_field( wp_unslash( $_POST['ip'] ) ) : '';
		$res = Protection::forget_server_ip( $ip );
		/* translators: %s: IP address */
		self::back( 'safety', true === $res ? sprintf( __( 'Server address %s removed.', 'country-asn-block' ), $ip ) : (string) $res, true === $res );
	}

	/**
	 * Hide the "emergency link was used" notice.
	 *
	 * @return void
	 */
	public static function handle_rescue_ack() {
		self::require_cap();
		check_admin_referer( 'casnb_rescue_ack' );
		Settings::update_state(
			array(
				'rescue_used'    => array(),
				'rescue_retired' => 0,
			)
		);
		self::back( 'safety', __( 'Notice hidden.', 'country-asn-block' ) );
	}

	/**
	 * "Download / update now".
	 *
	 * @return void
	 */
	public static function handle_sync() {
		self::require_cap();
		check_admin_referer( 'casnb_sync' );
		$res = Database_Manager::sync( ! empty( $_POST['force'] ) );
		if ( $res['updated'] && Settings::get( 'server_rules_auto' ) ) {
			Server_Rules::generate();
		}
		$tab = ( isset( $_POST['tab'] ) && in_array( $_POST['tab'], array( 'overview', 'setup' ), true ) ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'database';
		self::back( $tab, implode( ' ', $res['messages'] ), $res['ok'] );
	}

	/**
	 * "Generate now" for server rules.
	 *
	 * @return void
	 */
	public static function handle_generate() {
		self::require_cap();
		check_admin_referer( 'casnb_generate' );
		$res = Server_Rules::generate();
		self::back( 'server', $res['message'], $res['ok'] );
	}

	/**
	 * Add the current admin's IP to the allow list.
	 *
	 * @return void
	 */
	public static function handle_add_my_ip() {
		self::require_cap();
		check_admin_referer( 'casnb_add_my_ip' );
		$ip    = Client_Ip::get();
		$added = Protection::add_to_whitelist( $ip, 'Added from the Overview tab' );
		/* translators: %s: IP */
		self::back( 'overview', $added ? sprintf( __( '%s was added to the allow list.', 'country-asn-block' ), $ip ) : __( 'Your IP is already in the allow list.', 'country-asn-block' ) );
	}

	/**
	 * Remove selected rows from the blocked list.
	 *
	 * @return void
	 */
	public static function handle_remove_items() {
		self::require_cap();
		check_admin_referer( 'casnb_remove_items' );
		$remove = isset( $_POST['remove'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['remove'] ) ) : array();
		$s      = Settings::all();
		$map    = array(
			'country'     => 'countries',
			'asn'         => 'blocked_asns',
			'allowed_asn' => 'allowed_asns',
			'block_ip'    => 'blocked_cidrs',
		);
		foreach ( $remove as $item ) {
			list( $type, $value ) = array_pad( explode( ':', $item, 2 ), 2, '' );
			if ( isset( $map[ $type ] ) ) {
				$key       = $map[ $type ];
				$s[ $key ] = array_values(
					array_filter(
						$s[ $key ],
						static function ( $v ) use ( $value ) {
							return (string) $v !== $value;
						}
					)
				);
			}
		}
		// Anti-lockout: removing an allowed country (allow-only mode) or an
		// always-allowed ASN can block the admin, so guard like every save.
		$old = Settings::all();
		Settings::update( Protection::guard_current_admin( Settings::sanitize( $s ) ) );
		if ( null === Trial::guard( $old ) ) {
			self::back( 'list', Settings::not_saved_message(), false );
		}
		/* translators: %d: count */
		$first = $remove ? strtok( (string) $remove[0], ':' ) : 'asn';
		$view  = 'country' === $first ? 'countries' : ( 'block_ip' === $first ? 'ranges' : 'asn' );
		/* translators: %d: count */
		self::back( 'list', sprintf( _n( '%d item removed.', '%d items removed.', count( $remove ), 'country-asn-block' ), count( $remove ) ), true, array( 'view' => $view ) );
	}

	/**
	 * Export rules as JSON or CSV.
	 *
	 * @return void
	 */
	public static function handle_export() {
		self::require_cap();
		check_admin_referer( 'casnb_export' );
		$format = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : 'json';
		$s      = Settings::all();

		// Simple two-column tables (owner's request, 2026-12-09).
		if ( 'blocked_asns' === $format ) {
			$rows = array();
			foreach ( $s['blocked_asns'] as $asn ) {
				$rows[] = array( $asn, Asn_Index::name( $asn ) );
			}
			Csv::send( 'blocked-asns', array( 'BLOCKED ASN NUMBER', 'BLOCKED ASN NAME' ), $rows );
		}
		if ( 'blocked_countries' === $format || 'allowed_countries' === $format ) {
			$want = 'blocked_countries' === $format ? 'block' : 'allow';
			$rows = array();
			if ( $want === $s['country_mode'] ) {
				foreach ( $s['countries'] as $code ) {
					$rows[] = array( $code, Countries::name( $code ) );
				}
			}
			if ( 'block' === $want ) {
				Csv::send( 'blocked-countries', array( 'BLOCKED COUNTRIES ISO', 'BLOCKED COUNTRIES COUNTRY' ), $rows );
			}
			Csv::send( 'only-allowed-countries', array( 'ONLY ALLOWED COUNTRIES ISO', 'ONLY ALLOWED COUNTRIES COUNTRY' ), $rows );
		}
		if ( 'csv' === $format ) {
			$rows = array();
			foreach ( $s['countries'] as $code ) {
				$rows[] = array( 'allow' === $s['country_mode'] ? 'allowed_country' : 'country', $code, Countries::name( $code ), '' );
			}
			foreach ( $s['protected_countries'] as $code ) {
				$rows[] = array( 'protected_country', $code, Countries::name( $code ), '' );
			}
			foreach ( $s['blocked_asns'] as $asn ) {
				$rows[] = array( 'asn', 'AS' . $asn, Asn_Index::name( $asn ), '' );
			}
			foreach ( $s['allowed_asns'] as $asn ) {
				$rows[] = array( 'allowed_asn', 'AS' . $asn, Asn_Index::name( $asn ), '' );
			}
			foreach ( $s['blocked_cidrs'] as $cidr ) {
				$rows[] = array( 'block_ip', $cidr, '', '' );
			}
			foreach ( $s['whitelist'] as $row ) {
				$rows[] = array( 'allow_ip', $row['cidr'], '', $row['note'] );
			}
			Csv::send( 'country-asn-block-rules', array( 'type', 'value', 'name', 'note' ), $rows );
		}

		$name = 'country-asn-block-rules-' . gmdate( 'Y-m-d-His' ) . '.json';
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		echo wp_json_encode(
			array(
				'plugin'              => 'country-asn-block',
				'version'             => CASNB_VERSION,
				'exported'            => gmdate( 'c' ),
				'country_mode'        => $s['country_mode'],
				'countries'           => $s['countries'],
				'protected_countries' => $s['protected_countries'],
				'blocked_asns'        => $s['blocked_asns'],
				'allowed_asns'        => $s['allowed_asns'],
				'blocked_cidrs'       => $s['blocked_cidrs'],
				'whitelist'           => $s['whitelist'],
			),
			JSON_PRETTY_PRINT
		);
		exit;
	}

	/**
	 * Import rules from JSON, CSV or a plain list.
	 *
	 * @return void
	 */
	public static function handle_import() {
		self::require_cap();
		check_admin_referer( 'casnb_import' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tmp_name is checked with is_uploaded_file().
		$tmp = isset( $_FILES['casnb_file']['tmp_name'] ) ? (string) $_FILES['casnb_file']['tmp_name'] : '';
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) || filesize( $tmp ) > 5 * MB_IN_BYTES ) {
			self::back( 'list', __( 'Please choose a JSON, CSV or text file (up to 5 MB).', 'country-asn-block' ), false );
		}
		$raw = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded temp file.

		$raw = preg_replace( '/^\xEF\xBB\xBF/', '', $raw ); // Excel's byte-order mark.

		$countries = array();
		$protected = array();
		$blocked   = array();
		$allowed   = array();
		$ranges    = array();
		$whitelist = array();
		$mode      = '';
		$json      = json_decode( $raw, true );
		if ( is_array( $json ) ) {
			$countries = (array) ( $json['countries'] ?? array() );
			$protected = (array) ( $json['protected_countries'] ?? array() );
			$blocked   = (array) ( $json['blocked_asns'] ?? array() );
			$allowed   = (array) ( $json['allowed_asns'] ?? array() );
			$ranges    = (array) ( $json['blocked_cidrs'] ?? array() );
			$whitelist = (array) ( $json['whitelist'] ?? array() );
			$mode      = in_array( $json['country_mode'] ?? '', array( 'block', 'allow' ), true ) ? (string) $json['country_mode'] : '';
		} else {
			foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
				$cols = str_getcsv( $line, ',', '"', '\\' );
				if ( count( $cols ) >= 2 ) {
					$type  = strtolower( trim( $cols[0] ) );
					$value = trim( $cols[1] );
					// Header rows of the plugin's own CSV files are skipped.
					if ( in_array( $type, array( 'type', 'blocked asn number', 'blocked countries iso', 'only allowed countries iso' ), true ) ) {
						$mode = 'only allowed countries iso' === $type ? 'allow' : ( 'blocked countries iso' === $type ? 'block' : $mode );
						continue;
					}
					if ( preg_match( '/^[A-Za-z]{2}$/', $type ) && '' === $mode ) {
						$countries[] = $type; // Two-column country file without header.
						continue;
					}
					if ( preg_match( '/^[A-Za-z]{2}$/', $type ) ) {
						$countries[] = $type;
					} elseif ( preg_match( '/^(AS)?\s*\d+$/i', $type ) ) {
						$blocked[] = $type; // BLOCKED ASN NUMBER, BLOCKED ASN NAME.
					} elseif ( 'country' === $type ) {
						$countries[] = $value;
						$mode        = '' === $mode ? 'block' : $mode;
					} elseif ( 'allowed_country' === $type ) {
						$countries[] = $value;
						$mode        = 'allow';
					} elseif ( 'protected_country' === $type ) {
						$protected[] = $value;
					} elseif ( 'block_ip' === $type ) {
						$ranges[] = $value;
					} elseif ( 'asn' === $type ) {
						$blocked[] = $value;
					} elseif ( 'allowed_asn' === $type ) {
						$allowed[] = $value;
					} elseif ( 'allow_ip' === $type ) {
						$whitelist[] = array(
							'cidr' => $value,
							'note' => (string) ( $cols[3] ?? '' ),
						);
					}
					continue;
				}
				$value = trim( (string) $line );
				if ( preg_match( '/^[A-Za-z]{2}$/', $value ) ) {
					$countries[] = $value;
				} elseif ( preg_match( '/^-?(ASN?)?\s*[0-9]/i', $value ) ) {
					$blocked[] = $value; // Checked by the strict parser; "-5" is refused, not read as AS5.
				}
			}
		}

		$s       = Settings::all();
		$replace = isset( $_POST['mode'] ) && 'replace' === $_POST['mode'];
		// The country list means opposite things in the two modes (audit
		// evidence t11): a backup made in "allow only" mode must come back in
		// that mode, and lists of different modes are never merged.
		if ( '' !== $mode && $countries && ! $replace && $s['countries'] && $mode !== $s['country_mode'] ) {
			self::back( 'list', __( 'Not imported: the file lists countries for the other country mode (block vs. allow only). Choose "Replace" to take over the file\'s mode, or change the mode on the Blocking rules tab first.', 'country-asn-block' ), false );
		}
		$new = array(
			'countries'           => $replace ? $countries : array_merge( $s['countries'], $countries ),
			'protected_countries' => array_merge( $s['protected_countries'], $protected ),
			'blocked_asns'        => $replace ? $blocked : array_merge( $s['blocked_asns'], $blocked ),
			'allowed_asns'        => $replace ? $allowed : array_merge( $s['allowed_asns'], $allowed ),
			'blocked_cidrs'       => $replace ? $ranges : array_merge( $s['blocked_cidrs'], $ranges ),
			'whitelist'           => array_merge( $s['whitelist'], $whitelist ),
		);
		if ( '' !== $mode && ( $replace || ! $s['countries'] ) ) {
			$new['country_mode'] = $mode;
		}
		Settings::take_rejected();
		$merged             = Protection::guard_current_admin( Settings::sanitize( array_merge( $s, $new ) ) );
		self::$refused_note = self::refused_text( Settings::take_rejected() );
		Settings::update( $merged );
		if ( null === Trial::guard( $s ) ) {
			self::back( 'list', Settings::not_saved_message(), false );
		}
		self::back(
			'list',
			sprintf(
				/* translators: 1: mode, 2: countries, 3: ASNs */
				__( 'Import complete. Country mode: %1$s, %2$d countries, %3$d blocked ASNs.', 'country-asn-block' ),
				'allow' === $merged['country_mode'] ? __( 'allow only the listed countries', 'country-asn-block' ) : __( 'block the listed countries', 'country-asn-block' ),
				count( $merged['countries'] ),
				count( $merged['blocked_asns'] )
			)
		);
	}

	/**
	 * Download a generated server rule file.
	 *
	 * @return void
	 */
	public static function handle_download_rules() {
		self::require_cap();
		check_admin_referer( 'casnb_download_rules' );
		$key  = isset( $_POST['file'] ) ? sanitize_key( wp_unslash( $_POST['file'] ) ) : '';
		$path = Server_Rules::path( $key );
		if ( '' === $path ) {
			self::back( 'server', __( 'File not found. Generate the rules first.', 'country-asn-block' ), false );
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . basename( $path ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a generated text file.
		exit;
	}

	/**
	 * Download one file of the server kit (plain text, never executed by PHP).
	 *
	 * @return void
	 */
	public static function handle_download_kit() {
		self::require_cap();
		check_admin_referer( 'casnb_download_kit' );
		$key   = isset( $_POST['file'] ) ? sanitize_text_field( wp_unslash( $_POST['file'] ) ) : '';
		$files = Server_Kit::files();
		if ( ! isset( $files[ $key ] ) ) {
			self::back( 'server', __( 'Unknown file.', 'country-asn-block' ), false );
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . basename( $key ) . '"' );
		echo $files[ $key ] . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text file download of a static, bundled file.
		exit;
	}

	/**
	 * Import a file from the incoming folder.
	 *
	 * @return void
	 */
	public static function handle_import_incoming() {
		self::require_cap();
		check_admin_referer( 'casnb_import_incoming' );
		$file = isset( $_POST['file'] ) ? sanitize_file_name( wp_unslash( $_POST['file'] ) ) : '';
		$role = isset( $_POST['role'] ) ? sanitize_key( wp_unslash( $_POST['role'] ) ) : 'auto';
		$res  = Database_Manager::import_incoming( $file, in_array( $role, array( 'auto', 'asn', 'country', 'combined' ), true ) ? $role : 'auto' );
		self::back( 'database', true === $res ? __( 'File imported and installed.', 'country-asn-block' ) : $res, true === $res );
	}

	// =====================================================================
	// AJAX
	// =====================================================================

	/**
	 * Guard for AJAX handlers.
	 *
	 * @return void
	 */
	private static function ajax_require_cap() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'country-asn-block' ) ), 403 );
		}
	}

	/**
	 * Receive one upload chunk.
	 *
	 * @return void
	 */
	public static function ajax_upload_chunk() {
		self::ajax_require_cap();
		check_ajax_referer( 'casnb_ajax', 'nonce' );
		$id    = isset( $_POST['upload_id'] ) ? sanitize_key( wp_unslash( $_POST['upload_id'] ) ) : '';
		$index = isset( $_POST['index'] ) ? absint( $_POST['index'] ) : 0;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated with is_uploaded_file() in append_chunk().
		$tmp = isset( $_FILES['chunk']['tmp_name'] ) ? (string) $_FILES['chunk']['tmp_name'] : '';
		if ( '' === $tmp ) {
			wp_send_json_error( array( 'message' => __( 'Part of the file did not reach the server, probably because of a server or firewall upload limit. Use "Upload with SFTP instead" below.', 'country-asn-block' ) ), 400 );
		}
		$res = Database_Manager::append_chunk( $id, $index, $tmp );
		if ( true !== $res ) {
			wp_send_json_error( array( 'message' => $res ), 400 );
		}
		wp_send_json_success();
	}

	/**
	 * Finish an upload: verify and install.
	 *
	 * @return void
	 */
	public static function ajax_upload_finish() {
		self::ajax_require_cap();
		check_ajax_referer( 'casnb_ajax', 'nonce' );
		$id   = isset( $_POST['upload_id'] ) ? sanitize_key( wp_unslash( $_POST['upload_id'] ) ) : '';
		$role = isset( $_POST['role'] ) ? sanitize_key( wp_unslash( $_POST['role'] ) ) : 'auto';
		$name = isset( $_POST['name'] ) ? sanitize_file_name( wp_unslash( $_POST['name'] ) ) : 'upload.mmdb';
		$res  = Database_Manager::finish_upload( $id, in_array( $role, array( 'auto', 'asn', 'country', 'combined' ), true ) ? $role : 'auto', $name );
		if ( true !== $res ) {
			wp_send_json_error( array( 'message' => $res ), 400 );
		}
		set_transient(
			'casnb_flash_' . get_current_user_id(),
			array(
				'msg' => __( 'Your database file was verified and installed. The source is now "My own MMDB files".', 'country-asn-block' ),
				'ok'  => true,
			),
			5 * MINUTE_IN_SECONDS
		);
		wp_send_json_success( array( 'message' => __( 'Installed.', 'country-asn-block' ) ) );
	}

	/**
	 * Look up an IP (test tool and "find ASN of an IP").
	 *
	 * @return void
	 */
	public static function ajax_lookup() {
		self::ajax_require_cap();
		check_ajax_referer( 'casnb_ajax', 'nonce' );
		$ip = isset( $_POST['ip'] ) ? Ip_Utils::normalize_ip( sanitize_text_field( wp_unslash( $_POST['ip'] ) ) ) : null;
		if ( null === $ip ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid IPv4 or IPv6 address.', 'country-asn-block' ) ), 400 );
		}
		if ( ! Lookup::available() ) {
			wp_send_json_error( array( 'message' => __( 'No database installed yet.', 'country-asn-block' ) ), 400 );
		}
		$info = Lookup::ip( $ip );
		$dec  = Blocker::decide( $ip, Settings::all() );
		wp_send_json_success(
			array(
				'ip'           => $ip,
				'asn'          => $info['asn'],
				'as_name'      => $info['as_name'],
				'network'      => $info['network'],
				'country'      => $info['country'],
				'country_name' => $info['country'] ? Countries::name( $info['country'] ) : '',
				'country_code' => $info['country'] ? strtolower( (string) $info['country'] ) : '',
				'action'       => $dec['action'],
				'reason'       => Blocker::explain( $dec ),
				'used'         => array(
					'asn'     => isset( $info['sources']['asn'] ) ? Lookup::set_label( $info['sources']['asn'] ) : '',
					'country' => isset( $info['sources']['country'] ) ? Lookup::set_label( $info['sources']['country'] ) : '',
				),
				'all'          => self::compare_rows( $ip ),
			)
		);
	}

	/**
	 * Per-database results for the comparison table (max 4 databases).
	 *
	 * @param string $ip IP.
	 * @return array<int,array<string,mixed>>
	 */
	private static function compare_rows( $ip ) {
		$rows = array();
		foreach ( array_slice( Lookup::ip_all( $ip ), 0, 4, true ) as $set => $r ) {
			$meta  = Database_Manager::meta( (string) $set );
			$built = 0;
			foreach ( $meta as $m ) {
				$built = max( $built, (int) ( $m['build_epoch'] ?? 0 ) );
			}
			$rows[] = array(
				'db'      => Lookup::set_label( (string) $set ),
				'built'   => $built ? gmdate( 'Y-m-d', $built ) : '',
				'asn'     => $r['asn'] ? 'AS' . $r['asn'] : '',
				'as_name' => $r['as_name'],
				'network' => $r['network'],
				'country' => $r['country'] ? $r['country'] . ' ' . Countries::name( $r['country'] ) : '',
			);
		}
		return $rows;
	}
}
