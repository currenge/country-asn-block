<?php
/**
 * "View details" on the Plugins screen before the plugin is listed on
 * WordPress.org (QA report 2026-12-09).
 *
 * WordPress adds its own "View details" link only for plugins it knows from
 * the WordPress.org directory. Until then this class adds the same kind of
 * link; it opens a window with the plugin's own readme.txt (description,
 * installation, FAQ, changelog). As soon as WordPress shows its own link
 * (the plugin is in the directory), this link is no longer added.
 *
 * Deliberately NOT done: filtering "plugins_api" or the update transients.
 * The directory guidelines (no self-updaters, guideline 8) and Plugin Check
 * treat those hooks as an updater pattern.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Local "View details" window.
 */
final class Plugin_Details {

	/** PHP versions the release was tested on (144 tests each). */
	const TESTED_PHP = '8.3.6, 8.4.28, 8.5.13, 8.6.0';

	/** Highest PHP branch tested. */
	const TESTED_PHP_UP_TO = '8.6';

	/** AJAX action that renders the window. */
	const ACTION = 'casnb_details';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 3 );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'render' ) );
		add_action( 'load-plugins.php', 'add_thickbox' );
	}

	/**
	 * Add "View details" when WordPress does not add its own.
	 *
	 * @param string[]            $meta Row links.
	 * @param string              $file Plugin file.
	 * @param array<string,mixed> $data Plugin data.
	 * @return string[]
	 */
	public static function row_meta( $meta, $file, $data ) {
		if ( plugin_basename( CASNB_FILE ) !== $file || ! current_user_can( 'activate_plugins' ) ) {
			return $meta;
		}
		// WordPress sets "slug" (and its own link) for plugins it knows from
		// WordPress.org; then its window is the right one.
		if ( ! empty( $data['slug'] ) && current_user_can( 'install_plugins' ) ) {
			return $meta;
		}
		$url    = add_query_arg(
			array(
				'action'    => self::ACTION,
				'_wpnonce'  => wp_create_nonce( self::ACTION ),
				'TB_iframe' => 'true',
				'width'     => 772,
				'height'    => 600,
			),
			admin_url( 'admin-ajax.php' )
		);
		$meta[] = sprintf(
			'<a href="%1$s" class="thickbox open-plugin-details-modal" aria-label="%2$s" data-title="%3$s">%4$s</a>',
			esc_url( $url ),
			/* translators: %s: plugin name */
			esc_attr( sprintf( __( 'More information about %s', 'country-asn-block' ), 'Country & ASN Block' ) ),
			esc_attr( 'Country & ASN Block' ),
			esc_html__( 'View details', 'country-asn-block' )
		);
		return $meta;
	}

	/**
	 * Read readme.txt: header fields and sections.
	 *
	 * @param string|null $file Path (tests pass their own).
	 * @return array{fields:array<string,string>,sections:array<string,string>}
	 */
	public static function parse_readme( $file = null ) {
		$file   = $file ?? CASNB_DIR . 'readme.txt';
		$text   = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file of this plugin.
		$text   = str_replace( "\r\n", "\n", $text );
		$fields = array();
		$parts  = preg_split( '/^==(?!=)\s*(.+?)\s*(?<!=)==\s*$/m', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		$head   = (string) array_shift( $parts );
		foreach ( explode( "\n", $head ) as $line ) {
			if ( preg_match( '/^([A-Za-z ]+):\s*(.+)$/', trim( $line ), $m ) ) {
				$fields[ strtolower( trim( $m[1] ) ) ] = trim( $m[2] );
			}
		}
		$sections = array();
		$total    = count( $parts );
		for ( $i = 0; $i + 1 < $total; $i += 2 ) {
			$sections[ trim( $parts[ $i ] ) ] = trim( $parts[ $i + 1 ] );
		}
		return array(
			'fields'   => $fields,
			'sections' => $sections,
		);
	}

	/**
	 * Very small readme markup → HTML (headings, lists, bold, code, links).
	 * The result goes through wp_kses_post().
	 *
	 * @param string $text Section text.
	 * @return string
	 */
	public static function to_html( $text ) {
		$out        = '';
		$list       = '';
		$para       = array();
		$flush_para = static function () use ( &$para, &$out ) {
			if ( $para ) {
				$out .= '<p>' . implode( ' ', $para ) . '</p>';
				$para = array();
			}
		};
		$flush_list = static function () use ( &$list, &$out ) {
			if ( '' !== $list ) {
				$out .= '</' . $list . '>';
				$list = '';
			}
		};
		foreach ( explode( "\n", (string) $text ) as $line ) {
			$line = rtrim( $line );
			if ( '' === trim( $line ) ) {
				$flush_para();
				$flush_list();
				continue;
			}
			if ( preg_match( '/^=\s*(.+?)\s*=$/', $line, $m ) ) {
				$flush_para();
				$flush_list();
				$out .= '<h4>' . self::inline( $m[1] ) . '</h4>';
				continue;
			}
			if ( preg_match( '/^\s*(\*|-|\d+\.)\s+(.*)$/', $line, $m ) ) {
				$flush_para();
				$want = ctype_digit( rtrim( $m[1], '.' ) ) ? 'ol' : 'ul';
				if ( $want !== $list ) {
					$flush_list();
					$out .= '<' . $want . '>';
					$list = $want;
				}
				$out .= '<li>' . self::inline( $m[2] ) . '</li>';
				continue;
			}
			if ( '' !== $list && preg_match( '/^\s{2,}\S/', $line ) ) {
				$out = preg_replace( '#</li>$#', ' ' . self::inline( trim( $line ) ) . '</li>', $out );
				continue;
			}
			$flush_list();
			$para[] = self::inline( trim( $line ) );
		}
		$flush_para();
		$flush_list();
		return wp_kses_post( $out );
	}

	/**
	 * Inline markup: escaping first, then `code`, **bold**, [text](https://…).
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function inline( $s ) {
		$s = esc_html( $s );
		$s = preg_replace( '/`([^`]+)`/', '<code>$1</code>', $s );
		$s = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s );
		return preg_replace_callback(
			'/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/',
			static function ( $m ) {
				return '<a href="' . esc_url( html_entity_decode( $m[2] ) ) . '" target="_blank" rel="noopener noreferrer">' . $m[1] . '</a>';
			},
			$s
		);
	}

	/**
	 * Screenshot captions, each with a link to the picture in the GitHub
	 * repository (pictures are not part of the plugin package; nothing is
	 * loaded from outside until the person clicks).
	 *
	 * @param string $text Screenshots section.
	 * @return string
	 */
	public static function screenshots_html( $text ) {
		$out = '<p>' . esc_html__( 'The pictures are in the GitHub repository and, once the plugin is listed, on its WordPress.org page.', 'country-asn-block' ) . '</p><ol>';
		foreach ( explode( "\n", (string) $text ) as $line ) {
			if ( preg_match( '/^\s*(\d+)\.\s+(.+)$/', $line, $m ) ) {
				$url  = 'https://github.com/currenge/country-asn-block/blob/main/.wordpress-org/screenshot-' . (int) $m[1] . '.png';
				$out .= '<li>' . esc_html( $m[2] ) . ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View', 'country-asn-block' ) . '</a></li>';
			}
		}
		return $out . '</ol>';
	}

	/**
	 * The window (inside the Thickbox iframe).
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'country-asn-block' ), 403 );
		}
		check_ajax_referer( self::ACTION );
		$r    = self::parse_readme();
		$f    = $r['fields'];
		$tabs = array(
			'Description'                => __( 'Description', 'country-asn-block' ),
			'Installation'               => __( 'Installation', 'country-asn-block' ),
			'Frequently Asked Questions' => __( 'FAQ', 'country-asn-block' ),
			'Changelog'                  => __( 'Changelog', 'country-asn-block' ),
			'Screenshots'                => __( 'Screenshots', 'country-asn-block' ),
		);
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		$rows = array(
			__( 'Version:', 'country-asn-block' )          => CASNB_VERSION,
			__( 'Requires WordPress:', 'country-asn-block' ) => $f['requires at least'] ?? '',
			__( 'Tested up to:', 'country-asn-block' )     => $f['tested up to'] ?? '',
			__( 'Requires PHP:', 'country-asn-block' )     => $f['requires php'] ?? '',
			__( 'Tested up to PHP:', 'country-asn-block' ) => self::TESTED_PHP_UP_TO,
			__( 'Tested with PHP:', 'country-asn-block' )  => self::TESTED_PHP,
			__( 'License:', 'country-asn-block' )          => $f['license'] ?? '',
		);
		echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="utf-8"><title>Country &amp; ASN Block</title><style>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core function, escaped.
			. 'body{margin:0;font:14px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#1d2327;background:#fff}'
			. 'header{background:linear-gradient(135deg,#1d4ed8,#0d9488);color:#fff;padding:24px 24px 18px}header h2{margin:0;font-size:22px}header p{margin:6px 0 0;opacity:.92}'
			. 'nav{display:flex;flex-wrap:wrap;gap:0;border-bottom:1px solid #dcdcde;padding:0 16px;background:#f6f7f7}nav a{padding:10px 12px;color:#2271b1;text-decoration:none;font-weight:600}nav a:target,nav a:hover{color:#1d2327}'
			. '.wrap{display:flex;gap:24px;padding:16px 24px}.main{flex:1;min-width:0}aside{width:220px;flex:none}aside dl{margin:0}aside dt{font-weight:600;margin-top:8px}aside dd{margin:0}'
			. 'section{display:none}section:target{display:block}section.first{display:block}section:target~section.first{display:none}h3{margin-top:0}h4{margin:18px 0 6px}code{background:#f0f0f1;padding:1px 4px}'
			. '@media(max-width:640px){.wrap{flex-direction:column}aside{width:auto}}</style></head><body>';
		echo '<header><h2>Country &amp; ASN Block</h2><p>' . esc_html__( 'Block visitors by country or network (ASN), with emergency login and a local IP database.', 'country-asn-block' ) . '</p></header>';
		echo '<nav>';
		foreach ( $tabs as $key => $label ) {
			if ( isset( $r['sections'][ $key ] ) ) {
				echo '<a href="#s-' . esc_attr( sanitize_title( $key ) ) . '">' . esc_html( $label ) . '</a>';
			}
		}
		echo '</nav><div class="wrap"><div class="main">';
		// Sections that come later in the page win the :target, the first is
		// the default view; the CSS above shows one at a time without script.
		$keys = array_values( array_filter( array_keys( $tabs ), static fn( $k ) => isset( $r['sections'][ $k ] ) ) );
		foreach ( array_merge( array_slice( $keys, 1 ), array_slice( $keys, 0, 1 ) ) as $key ) {
			$first = $key === $keys[0] ? ' class="first"' : '';
			$body  = 'Screenshots' === $key ? self::screenshots_html( $r['sections'][ $key ] ) : self::to_html( $r['sections'][ $key ] );
			echo '<section id="s-' . esc_attr( sanitize_title( $key ) ) . '"' . $first . '><h3>' . esc_html( $tabs[ $key ] ) . '</h3>' . $body . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $first is a constant string; to_html() runs wp_kses_post().
		}
		echo '</div><aside><dl>';
		foreach ( $rows as $label => $value ) {
			if ( '' !== (string) $value ) {
				echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
			}
		}
		echo '<dt>' . esc_html__( 'Links:', 'country-asn-block' ) . '</dt><dd><a href="https://github.com/currenge/country-asn-block" target="_blank" rel="noopener noreferrer">GitHub</a><br><a href="https://github.com/currenge/country-asn-block/blob/main/docs/MANUAL.md" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Manual', 'country-asn-block' ) . '</a></dd>';
		echo '<dt>' . esc_html__( 'Shown from:', 'country-asn-block' ) . '</dt><dd>' . esc_html__( 'this plugin\'s readme.txt (WordPress shows its own window once the plugin is listed on WordPress.org)', 'country-asn-block' ) . '</dd>';
		echo '</dl></aside></div></body></html>';
		exit;
	}
}
