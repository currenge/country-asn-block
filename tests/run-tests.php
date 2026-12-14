<?php
/**
 * Standalone test runner (no PHPUnit, no WordPress needed).
 *
 * Usage:
 *   php tests/run-tests.php [path/to/data-dir-with-mmdb-files]
 *
 * The optional directory may contain real databases:
 *   dbip-asn.mmdb, dbip-country.mmdb, iptoasn-asn.mmdb, iptoasn-country.mmdb
 * When present, the walker / server-rule tests (QA Q5, Q6) run against them.
 *
 * A minimal in-memory stub of the WordPress functions the plugin uses is
 * defined below, so the plugin classes run unchanged.
 *
 * @package Casnb
 */

// phpcs:disable -- test harness, not shipped in the release zip.

define( 'ABSPATH', __DIR__ . '/' );
define( 'CASNB_TESTING', true );
define( 'CASNB_VERSION', 'test' );
define( 'CASNB_DIR', dirname( __DIR__ ) . '/' );
define( 'CASNB_FILE', CASNB_DIR . 'country-asn-block.php' );
define( 'CASNB_OPTION', 'casnb_settings' );
define( 'CASNB_STATE_OPTION', 'casnb_state' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'MB_IN_BYTES', 1048576 );

$GLOBALS['casnb_test_options']    = array();
$GLOBALS['casnb_test_transients'] = array();
$tmp_dir                        = sys_get_temp_dir() . '/casnb-test-' . getmypid() . '/';
@mkdir( $tmp_dir, 0777, true );
define( 'CASNB_DATA_DIR', $tmp_dir );

function wp_cache_delete( $k, $g = '' ) { return true; }
function get_temp_dir() { return sys_get_temp_dir() . '/'; }
function maybe_unserialize( $v ) { return is_string( $v ) && false !== ( $u = @unserialize( $v ) ) ? $u : $v; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['casnb_test_options'] ) ? $GLOBALS['casnb_test_options'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['casnb_test_options'][ $k ] = $v; return true; }
function add_option( $k, $v = '', $d = '', $a = null ) { $GLOBALS['casnb_test_options'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['casnb_test_options'][ $k ] ); return true; }
function get_transient( $k ) { return $GLOBALS['casnb_test_transients'][ $k ] ?? false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['casnb_test_transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['casnb_test_transients'][ $k ] ); return true; }
function do_action() {}
function apply_filters( $tag, $value ) { return $value; }
function add_action() {}
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_unslash( $v ) { return $v; }
function trailingslashit( $s ) { return rtrim( $s, '/\\' ) . '/'; }
function untrailingslashit( $s ) { return rtrim( $s, '/\\' ); }
function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0777, true ); }
function wp_is_writable( $p ) { return is_writable( $p ); }
function wp_delete_file( $f ) { if ( file_exists( $f ) ) { unlink( $f ); } }
function wp_generate_password( $n = 12 ) { return substr( bin2hex( random_bytes( $n ) ), 0, $n ); }
function get_current_user_id() { return 1; }
function home_url() { return 'https://example.test'; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function current_user_can() { return false; }
function is_admin() { return false; }
function __( $s ) { return $s; }
function _n( $a, $b, $n ) { return 1 === $n ? $a : $b; }
function is_email( $e ) { return false !== filter_var( $e, FILTER_VALIDATE_EMAIL ); }
function sanitize_email( $e ) { return (string) $e; }
function esc_url_raw( $u ) { return (string) $u; }
function esc_url( $u ) { return htmlspecialchars( (string) $u, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function wp_kses( $s ) { return (string) $s; }
function get_locale() { return $GLOBALS['casnb_test_locale'] ?? 'en_US'; }
function wp_json_encode( $d ) { return json_encode( $d ); }
function number_format_i18n( $n ) { return number_format( $n ); }
function wp_remote_get() { return array(); }
function add_query_arg( $k, $v, $u ) { return $u . '?' . $k . '=' . $v; }
function wp_login_url() { return 'https://example.test/wp-login.php'; }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_list_pluck( $l, $f ) { return array_map( function ( $r ) use ( $f ) { return $r[ $f ]; }, $l ); }
function get_user_meta() { return $GLOBALS['casnb_test_meta'] ?? array(); }
function update_user_meta( $u, $k, $v ) { $GLOBALS['casnb_test_meta'] = $v; return true; }
function sanitize_file_name( $s ) { return preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $s ); }
function wp_next_scheduled() { return false; }
function wp_schedule_single_event() { $GLOBALS['casnb_test_scheduled'] = ( $GLOBALS['casnb_test_scheduled'] ?? 0 ) + 1; return true; }
function wp_schedule_event() { return true; }
function wp_clear_scheduled_hook() { return 0; }
function is_wp_error( $x ) { return false; }
function wp_safe_remote_get( $url ) { return $GLOBALS['casnb_test_http'][ $url ] ?? array( 'code' => 500, 'body' => '' ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code'] ?? 0; }
function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }
if ( ! function_exists( 'mb_substr' ) ) { function mb_substr( $s, $a, $l = null ) { return substr( $s, $a, $l ); } } // WordPress ships a polyfill in wp-includes/compat.php.

require CASNB_DIR . 'vendor/maxmind-db-reader/src/MaxMind/Db/Reader.php';
foreach ( glob( CASNB_DIR . 'vendor/maxmind-db-reader/src/MaxMind/Db/Reader/*.php' ) as $f ) {
	require_once $f;
}
foreach ( glob( CASNB_DIR . 'includes/class-*.php' ) as $f ) {
	if ( false === strpos( $f, 'class-admin.php' ) && false === strpos( $f, 'class-cli.php' ) ) {
		require_once $f;
	}
}

use Casnb\Blocker;
use Casnb\Client_Ip;
use Casnb\Database_Manager;
use Casnb\Ip_Utils;
use Casnb\Lookup;
use Casnb\Mmdb_Walker;
use Casnb\Server_Rules;
use Casnb\Settings;
use Casnb\Vendor\MaxMind\Db\Reader;

$pass = 0;
$fail = 0;
function check( $name, $cond, $extra = '' ) {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "  ok   $name\n";
	} else {
		++$fail;
		echo "  FAIL $name $extra\n";
	}
}

echo "== Q4 IP utilities\n";
check( 'normalize v4', '1.2.3.4' === Ip_Utils::normalize_ip( ' 1.2.3.4 ' ) );
check( 'normalize mapped v6', '1.2.3.4' === Ip_Utils::normalize_ip( '::ffff:1.2.3.4' ) );
check( 'normalize bracket+port', '2001:db8::1' === Ip_Utils::normalize_ip( '[2001:DB8::1]:443' ) );
check( 'normalize v4 port', '1.2.3.4' === Ip_Utils::normalize_ip( '1.2.3.4:8080' ) );
check( 'reject garbage', null === Ip_Utils::normalize_ip( '1.2.3.999' ) );
check( 'cidr host bits cleared', '10.1.0.0/16' === Ip_Utils::normalize_cidr( '10.1.2.3/16' ) );
check( 'cidr single v6', '2001:db8::1/128' === Ip_Utils::normalize_cidr( '2001:db8::1' ) );
check( 'cidr bad prefix', null === Ip_Utils::normalize_cidr( '1.2.3.4/33' ) );
check( 'match_any', '10.0.0.0/8' === Ip_Utils::match_any( '10.9.9.9', array( '192.168.0.0/16', '10.0.0.0/8' ) ) );
check( 'match_any family', null === Ip_Utils::match_any( '::1', array( '0.0.0.0/0' ) ) );
check( 'private', Ip_Utils::is_private_or_local( '192.168.1.5' ) && Ip_Utils::is_private_or_local( 'fe80::1' ) && ! Ip_Utils::is_private_or_local( '8.8.8.8' ) );

$r = function ( $a, $b ) { return array( inet_pton( $a ), inet_pton( $b ) ); };
$cidrs = Ip_Utils::range_to_cidrs( inet_pton( '10.0.0.1' ), inet_pton( '10.0.0.6' ) );
check( 'range_to_cidrs', array( '10.0.0.1/32', '10.0.0.2/31', '10.0.0.4/31', '10.0.0.6/32' ) === $cidrs, implode( ',', $cidrs ) );
check( 'range_to_cidrs full', array( '0.0.0.0/0' ) === Ip_Utils::range_to_cidrs( inet_pton( '0.0.0.0' ), inet_pton( '255.255.255.255' ) ) );
$m = Ip_Utils::merge_ranges( array( $r( '10.0.0.10', '10.0.0.20' ), $r( '10.0.0.0', '10.0.0.9' ), $r( '10.0.0.15', '10.0.0.30' ), $r( '10.0.1.0', '10.0.1.5' ) ) );
check( 'merge adjacent+overlap', 2 === count( $m ) && inet_ntop( $m[0][1] ) === '10.0.0.30' );
$s = Ip_Utils::subtract_ranges( array( $r( '10.0.0.0', '10.0.0.255' ) ), array( $r( '10.0.0.5', '10.0.0.5' ), $r( '10.0.0.200', '10.0.1.20' ) ) );
check( 'subtract', 2 === count( $s ) && inet_ntop( $s[0][1] ) === '10.0.0.4' && inet_ntop( $s[1][0] ) === '10.0.0.6' && inet_ntop( $s[1][1] ) === '10.0.0.199' );
$s = Ip_Utils::subtract_ranges( array( $r( '10.0.0.0', '10.0.0.255' ) ), array( $r( '9.0.0.0', '11.0.0.0' ) ) );
check( 'subtract all', array() === $s );
$v6 = Ip_Utils::range_to_cidrs( inet_pton( '2001:db8::' ), inet_pton( '2001:db8:0:ffff:ffff:ffff:ffff:ffff' ) );
check( 'v6 range', array( '2001:db8::/48' ) === $v6, implode( ',', $v6 ) );

echo "== Q4 Client IP behind proxies (audit 2026-12-09 #1-#3)\n";
$lo  = array( 'trusted_proxies' => array( '127.0.0.1/32', '::1/128' ) );
$xri = array( 'ip_header' => 'x_real_ip' ) + $lo;
$xff = array( 'ip_header' => 'x_forwarded_for' ) + $lo;
$cf  = array( 'ip_header' => 'cf_connecting_ip', 'trusted_proxies' => Client_Ip::CLOUDFLARE );
check( 'default mode is remote_addr (no auto)', 'remote_addr' === Settings::defaults()['ip_header'] && ! isset( Client_Ip::header_map()['auto'] ) );
check( 'old "auto" value sanitises to remote_addr', 'remote_addr' === Settings::sanitize( array( 'ip_header' => 'auto' ) )['ip_header'] );
check( 'direct visitor, headers ignored', '8.8.8.8' === Client_Ip::get( array( 'REMOTE_ADDR' => '8.8.8.8', 'HTTP_X_REAL_IP' => '1.1.1.1' ), $xri ) );
check( 'spoof ignored from untrusted peer', '8.8.8.8' === Client_Ip::get( array( 'REMOTE_ADDR' => '8.8.8.8', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1' ), $xff ) );
check( 'nginx X-Real-IP', '81.2.69.142' === Client_Ip::get( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => '81.2.69.142' ), $xri ) );
check( 'audit #1: X-Real-IP mode ignores a visitor-supplied X-Forwarded-For', '8.8.8.8' === Client_Ip::get( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => '8.8.8.8', 'HTTP_X_FORWARDED_FOR' => '212.143.1.1' ), $xri ) );
$r = Client_Ip::resolve( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => '10.0.0.5' ), $xri );
check( 'audit #1: private address in header is rejected', '' === $r['ip'] && 'rejected' === $r['status'] );
$r = Client_Ip::resolve( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '8.8.8.8, 240.0.0.1' ), $xff );
check( 'loopback request through the proxy (WP-Cron) is the trusted proxy itself', '127.0.0.1' === Client_Ip::get( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => '127.0.0.1' ), $xri ) );
check( 'reserved address in header is rejected', 'rejected' === $r['status'] );
check( 'XFF right-most untrusted', '81.2.69.142' === Client_Ip::get( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 81.2.69.142' ), $xff ) );
check( 'XFF skips trusted hops', '81.2.69.142' === Client_Ip::get( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '81.2.69.142, 127.0.0.1' ), $xff ) );
check( 'garbage header rejected', 'rejected' === Client_Ip::resolve( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => 'evil' ), $xri )['status'] );
check( 'missing header: connection address used', 'no-header' === Client_Ip::resolve( array( 'REMOTE_ADDR' => '127.0.0.1' ), $xri )['status'] );
check( 'cloudflare header', '81.2.69.142' === Client_Ip::get( array( 'REMOTE_ADDR' => '173.245.48.1', 'HTTP_CF_CONNECTING_IP' => '81.2.69.142' ), $cf ) );
$p = Client_Ip::problems( array( 'REMOTE_ADDR' => '172.64.1.1', 'HTTP_CF_CONNECTING_IP' => '8.8.8.8' ), array( 'ip_header' => 'remote_addr', 'trusted_proxies' => array() ) );
check( 'audit #3: Cloudflare without CF settings is a problem', isset( $p['cloudflare'] ) );
$p = Client_Ip::problems( array( 'REMOTE_ADDR' => '10.0.0.7' ), array( 'ip_header' => 'remote_addr', 'trusted_proxies' => array() ) );
check( 'audit #2: private REMOTE_ADDR (load balancer) is a problem', isset( $p['private'] ) );
check( 'clean setup has no problem', array() === Client_Ip::problems( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => '81.2.69.142' ), $xri ) );

echo "== Q4 Settings sanitising\n";
$c = Settings::sanitize( array( 'countries' => array( 'il', 'XX', 'us', 'IL' ), 'blocked_asns' => 'AS15169, as 13335, 0, 99999999999, abc', 'whitelist' => "1.2.3.4 # me\nbad\n2001:db8::/32", 'scope' => 'evil', 'response_code' => '418' ) );
check( 'countries', array( 'IL', 'US' ) === $c['countries'] );
check( 'asns', array( 13335, 15169 ) === $c['blocked_asns'] );
check( 'whitelist', 2 === count( $c['whitelist'] ) && '1.2.3.4/32' === $c['whitelist'][0]['cidr'] && 'me' === $c['whitelist'][0]['note'] );
check( 'enum fallback', 'all' === $c['scope'] && 403 === $c['response_code'] );

require __DIR__ . '/tests-1.2.php';

$data = $argv[1] ?? '';
if ( '' === $data || ! is_dir( $data ) ) {
	echo "\n(no data directory given: skipping database tests)\n";
	echo "\nRESULT: $pass passed, $fail failed\n";
	exit( $fail ? 1 : 0 );
}
$data = rtrim( $data, '/' ) . '/';
// The database tests need all four files (audit t17: a folder with the
// country file only gave 9 misleading failures). Say what is missing.
$need    = array( 'dbip-asn.mmdb', 'dbip-country.mmdb', 'iptoasn-asn.mmdb', 'iptoasn-country.mmdb' );
$missing = array_values( array_filter( $need, static function ( $f ) use ( $data ) { return ! is_readable( $data . $f ); } ) );
if ( $missing ) {
	echo "\n(data directory is missing: " . implode( ', ', $missing ) . ". Fetch all four with tests/fetch-test-data.sh <dir>. Database tests skipped.)\n";
	echo "\nRESULT: $pass passed, $fail failed (database tests skipped)\n";
	exit( $fail ? 1 : 2 );
}

echo "== Q6 Real databases: install + lookups\n";
foreach ( array( 'iptoasn' => array( 'iptoasn-asn.mmdb', 'iptoasn-country.mmdb' ), 'dbip' => array( 'dbip-asn.mmdb', 'dbip-country.mmdb' ) ) as $src => $files ) {
	foreach ( $files as $i => $file ) {
		if ( ! is_readable( $data . $file ) ) {
			continue;
		}
		$tmp = CASNB_DATA_DIR . 'tmp-test-' . $i;
		copy( $data . $file, $tmp );
		$res = Database_Manager::install_file( $tmp, 'auto', $src, $file );
		check( "$src install $file", true === $res, is_string( $res ) ? $res : '' );
	}
	Settings::flush_cache();
	$g = Lookup::ip( '8.8.8.8' );
	check( "$src 8.8.8.8 => AS15169 US", 15169 === $g['asn'] && 'US' === $g['country'], json_encode( $g ) );
	$c = Lookup::ip( '2606:4700:4700::1111' );
	check( "$src v6 cloudflare AS13335", 13335 === $c['asn'], json_encode( $c ) );
}

// gzip path of the installer (the DB-IP official files are .mmdb.gz).
$gz = CASNB_DATA_DIR . 'tmp-gz';
file_put_contents( $gz, gzencode( file_get_contents( $data . 'dbip-asn.mmdb' ), 1 ) );
check( 'install from .gz', true === Database_Manager::install_file( $gz, 'asn', 'dbip', 'gz test' ) );
// tar.gz (MaxMind format).
$tar_src = CASNB_DATA_DIR . 'tarwork/GeoLite2-ASN_20261208/';
@mkdir( $tar_src, 0777, true );
copy( $data . 'dbip-asn.mmdb', $tar_src . 'GeoLite2-ASN.mmdb' );
file_put_contents( $tar_src . 'LICENSE.txt', 'x' );
exec( 'cd ' . escapeshellarg( CASNB_DATA_DIR . 'tarwork' ) . ' && tar czf ../tmp-tgz GeoLite2-ASN_20261208' );
check( 'install from .tar.gz', true === Database_Manager::install_file( CASNB_DATA_DIR . 'tmp-tgz', 'asn', 'maxmind', 'tgz test' ) );
check( 'reject html error page', true !== Database_Manager::install_file( (function () { $f = CASNB_DATA_DIR . 'tmp-html'; file_put_contents( $f, str_repeat( '<html>error</html>', 200 ) ); return $f; })(), 'asn', 'dbip', 'html' ) );
check( 'asn still installed after a failed install', 15169 === Lookup::ip( '8.8.8.8' )['asn'] );

echo "== Q4 Decision order (PLAN §3.2)\n";
$base = Settings::sanitize( array( 'enabled' => true, 'countries' => array( 'US' ), 'blocked_asns' => array( 13335 ), 'whitelist' => "9.9.9.9\n", 'whitelist_private' => true ) );
$d    = Blocker::decide( '8.8.8.8', $base );
check( 'US blocked by country', 'block' === $d['action'] && 'blocked-country' === $d['rule'], $d['reason'] );
$d = Blocker::decide( '1.1.1.1', $base );
check( 'Cloudflare blocked by ASN', 'block' === $d['action'] && 'blocked-asn' === $d['rule'], $d['reason'] );
$d = Blocker::decide( '9.9.9.9', $base );
check( 'allow list wins', 'allow' === $d['action'] && 'allowlist' === $d['rule'] );
$d = Blocker::decide( '192.168.1.1', $base );
check( 'private allowed', 'allow' === $d['action'] );
$d = Blocker::decide( '8.8.8.8', array_merge( $base, array( 'allowed_asns' => array( 15169 ) ) ) );
check( 'always-allow ASN beats country', 'allow' === $d['action'] && 'allowed-asn' === $d['rule'] );
$d = Blocker::decide( '8.8.8.8', array_merge( $base, array( 'protected_countries' => array( 'US' ) ) ) );
check( 'protected country beats country rule', 'allow' === $d['action'] && 'protected-country' === $d['rule'] );
$d = Blocker::decide( '1.1.1.1', array_merge( $base, array( 'protected_countries' => array( 'US', 'AU' ) ) ) );
check( 'protected country does NOT beat ASN rule', 'block' === $d['action'] && 'blocked-asn' === $d['rule'] );
$d = Blocker::decide( '212.143.1.1', array_merge( $base, array( 'country_mode' => 'allow', 'countries' => array( 'IL' ) ) ) );
check( 'allow-only mode: IL allowed', 'allow' === $d['action'], $d['reason'] );
$d = Blocker::decide( '8.8.8.8', array_merge( $base, array( 'country_mode' => 'allow', 'countries' => array( 'IL' ) ) ) );
check( 'allow-only mode: US blocked', 'block' === $d['action'] && 'not-allowed-country' === $d['rule'] );

// Admin login IPs are allowed (for admin_ip_days); countries are NOT protected silently (audit #5).
Settings::update_state( array( 'admin_seen' => array( array( 'ip' => '212.143.1.1', 'country' => 'IL', 'time' => time() ) ) ) );
$d = Blocker::decide( '212.150.0.1', array_merge( $base, array( 'countries' => array( 'IL' ) ) ) );
check( 'audit #5: an admin login does not silently protect a whole country', 'block' === $d['action'] && 'blocked-country' === $d['rule'], $d['reason'] );
$d = Blocker::decide( '212.143.1.1', array_merge( $base, array( 'blocked_asns' => array( 1680 ) ) ) );
check( 'admin IP allowed even when its ASN is blocked', 'allow' === $d['action'] && 'allowlist' === $d['rule'], $d['reason'] );
Settings::update_state( array( 'admin_seen' => array( array( 'ip' => '212.143.1.1', 'country' => 'IL', 'time' => time() - 8 * DAY_IN_SECONDS ) ) ) );
$d = Blocker::decide( '212.143.1.1', array_merge( $base, array( 'countries' => array( 'IL' ) ) ) );
check( 'admin IP expires after admin_ip_days (7)', 'block' === $d['action'], $d['reason'] );
$d = Blocker::decide( '240.0.0.1', array_merge( $base, array( 'country_mode' => 'allow', 'countries' => array( 'IL' ) ) ) );
check( 'bug: allow-only blocks an IP that is not in the database (consistent)', 'block' === $d['action'] && 'not-allowed-country' === $d['rule'], $d['reason'] );
$d = Blocker::decide( '240.0.0.1', array_merge( $base, array( 'unknown_action' => 'allow' ) ) );
check( 'block mode: unknown follows the setting', 'allow' === $d['action'] && 'unknown' === $d['rule'] );
Settings::update_state( array( 'admin_seen' => array() ) );

echo "== Q5 Walker correctness\n";
foreach ( array( 'asn', 'country' ) as $role ) {
	$path   = Lookup::path( $role );
	$t0     = microtime( true );
	$walker = new Mmdb_Walker( $path );
	$target = 'asn' === $role ? array( 13335 => 1, 15169 => 1 ) : array( 'IL' => 1, 'NZ' => 1 );
	$found  = $walker->collect(
		function ( $rec ) use ( $role, $target ) {
			$n = Lookup::normalize_record( $rec );
			return isset( $target[ 'asn' === $role ? (int) $n['asn'] : $n['country'] ] );
		}
	);
	$secs   = microtime( true ) - $t0;
	check( "$role walk produced ranges (" . count( $found['v4'] ) . ' v4, ' . count( $found['v6'] ) . ' v6, ' . round( $secs, 2 ) . 's)', count( $found['v4'] ) > 0 && count( $found['v6'] ) > 0 );
	$reader = new Reader( $path );
	$bad    = 0;
	$tested = 0;
	foreach ( array( 'v4', 'v6' ) as $fam ) {
		foreach ( $found[ $fam ] as $i => $range ) {
			if ( $i % 7 ) {
				continue;
			}
			foreach ( array( $range[0], $range[1] ) as $edge ) {
				$n = Lookup::normalize_record( (array) $reader->get( inet_ntop( $edge ) ) );
				$k = 'asn' === $role ? (int) $n['asn'] : $n['country'];
				++$tested;
				if ( ! isset( $target[ $k ] ) ) {
					++$bad;
				}
			}
			// The address right after a range must not match (ranges are maximal).
			$after = Ip_Utils::increment( $range[1] );
			$n     = Lookup::normalize_record( (array) $reader->get( inet_ntop( $after ) ) );
			$k     = 'asn' === $role ? (int) $n['asn'] : $n['country'];
			++$tested;
			if ( isset( $target[ $k ] ) ) {
				++$bad;
			}
		}
	}
	check( "$role every sampled range edge matches the reader ($tested probes)", 0 === $bad, "$bad mismatches" );
	// Random addresses: membership in ranges must equal the reader's answer.
	mt_srand( 42 );
	$mism = 0;
	for ( $i = 0; $i < 3000; $i++ ) {
		$ip  = long2ip( mt_rand( 16777216, 3758096383 ) );
		$bin = inet_pton( $ip );
		$in  = false;
		foreach ( $found['v4'] as $range ) {
			if ( strcmp( $bin, $range[0] ) >= 0 && strcmp( $bin, $range[1] ) <= 0 ) {
				$in = true;
				break;
			}
		}
		$n = Lookup::normalize_record( (array) $reader->get( $ip ) );
		$k = 'asn' === $role ? (int) $n['asn'] : $n['country'];
		if ( $in !== isset( $target[ $k ] ) ) {
			++$mism;
		}
	}
	check( "$role 3000 random IPv4 agree with the reader", 0 === $mism, "$mism mismatches" );
}

echo "== Q5 Server rules end to end\n";
$_SERVER['SERVER_ADDR'] = '8.8.4.4';
Settings::update(
	Settings::sanitize(
		array(
			'countries'    => array( 'IL' ),
			'blocked_asns' => array( 15169 ),
			'whitelist'    => "212.143.1.1\n",
		)
	)
);
$res = Server_Rules::generate();
check( 'generate ok: ' . $res['message'], $res['ok'] );
$plain = file_get_contents( Server_Rules::path( 'plain' ) );
$list  = array_values( array_filter( explode( "\n", $plain ), function ( $l ) { return '' !== $l && '#' !== $l[0]; } ) );
check( 'allow-listed admin IP is not in the server list', null === Ip_Utils::match_any( '212.143.1.1', $list ) );
check( 'server IP (8.8.4.4) is not in the server list', null === Ip_Utils::match_any( '8.8.4.4', $list ) );
check( 'Google 8.8.8.8 IS in the server list', null !== Ip_Utils::match_any( '8.8.8.8', $list ) );
check( 'private ranges are not in the list', null === Ip_Utils::match_any( '10.1.1.1', $list ) );
check( 'list ends with the END trailer', 1 === preg_match( '/^# END \d+ \d+$/m', $plain ) );

// Allow-only mode at server level: Israel stays reachable.
Settings::update( Settings::sanitize( array( 'country_mode' => 'allow', 'countries' => array( 'IL' ), 'blocked_asns' => array(), 'whitelist' => '' ) ) );
$t0  = microtime( true );
$res = Server_Rules::generate();
check( 'allow-only generate ok: ' . $res['message'] . ' peak ' . round( memory_get_peak_usage() / 1048576 ) . 'MB', $res['ok'] );
$list = array_values( array_filter( explode( "\n", file_get_contents( Server_Rules::path( 'plain' ) ) ), function ( $l ) { return '' !== $l && '#' !== $l[0]; } ) );
check( 'allow-only: Israeli IP not listed', null === Ip_Utils::match_any( '212.143.1.1', $list ) );
check( 'allow-only: US IP listed', null !== Ip_Utils::match_any( '8.8.8.8', $list ) );

echo "== Audit 2026-12-09: trial, reference, block page, sanity, stats\n";
$before = Settings::all();
$after  = array_merge( $before, array( 'enabled' => true, 'trial_mode' => true, 'countries' => array( 'FR' ) ) );
check( 'trial starts on a rule change while enabled', \Casnb\Trial::maybe_start( $before, $after ) && \Casnb\Trial::active() );
Settings::update( $after );
$st = Settings::state(); $st['trial']['until'] = time() - 1; update_option( CASNB_STATE_OPTION, $st );
\Casnb\Trial::maybe_revert();
Settings::flush_cache();
check( 'unconfirmed trial reverts to the previous rules', Settings::all()['countries'] === $before['countries'] && ! \Casnb\Trial::active() );
$dec = Blocker::decide( '8.8.8.8', array_merge( $base, array( 'countries' => array( 'US' ) ) ) );
$ref = Blocker::reference( $dec );
$dr  = Blocker::decode_reference( $ref );
check( 'reference encodes rule, country, ASN and an IP tag: ' . $ref, $dr && 'blocked-country' === $dr['rule'] && 'US' === $dr['country'] && '15169' === $dr['asn'] && Blocker::ip_tag( '8.8.8.8' ) === $dr['tag'] );
$GLOBALS['casnb_test_locale'] = 'he_IL';
$html = Blocker::render_page( $dec, array_merge( Settings::all(), array( 'block_contact' => 'owner@example.com', 'attribution_mode' => 'footer', 'source' => 'dbip' ) ) );
check( 'block page: Hebrew, RTL, contact link', false !== strpos( $html, 'dir="rtl"' ) && false !== strpos( $html, 'lang="he-IL"' ) && false !== strpos( $html, 'הגישה נחסמה' ) && false !== strpos( $html, 'mailto:owner@example.com' ) );
check( 'block page (2.0.2, owner): no IP address, no reference, no credit', false === strpos( $html, '8.8.8.8' ) && false === strpos( $html, $ref ) && false === strpos( $html, 'CAB-' ) && false === strpos( $html, 'db-ip.com' ) && false === strpos( $html, 'subject=' ) );
check( 'credit choice: "block_page" is not accepted any more (asks again)', '' === Settings::sanitize( array_merge( Settings::defaults(), array( 'attribution_mode' => 'block_page' ) ) )['attribution_mode'] );
$GLOBALS['casnb_test_locale'] = 'en_US';
$html = Blocker::render_page( $dec, array_merge( Settings::all(), array( 'attribution_mode' => 'elsewhere' ) ) );
check( 'no public credit unless chosen (guideline 10)', false === strpos( $html, 'db-ip.com' ) && false !== strpos( $html, 'dir="ltr"' ) );
$st = Settings::state(); $st['db']['asn']['size'] = 2000000; $st['db']['asn']['source'] = 'custom'; update_option( CASNB_STATE_OPTION, $st );
$r = Database_Manager::sanity_check( $data . 'iptoasn-asn.mmdb', 'asn', 'custom' );
check( 'sanity: a file 5x larger than the current one is refused', is_string( $r ) && false !== strpos( $r, '50 %' ), (string) $r );
$r = Database_Manager::sanity_check( $data . 'iptoasn-asn.mmdb', 'asn', 'iptoasn' );
check( 'sanity: same file from another source passes', true === $r, (string) $r );
Settings::update_state( array( 'admin_seen' => array( array( 'ip' => '8.8.8.8', 'country' => 'IL', 'time' => time() ) ) ) );
$r = Database_Manager::sanity_check( $data . 'dbip-country.mmdb', 'country', 'dbip' );
check( 'sanity: a file that moves an admin to another country is refused', is_string( $r ) && false !== strpos( $r, 'administrator' ), (string) $r );
Settings::update_state( array( 'admin_seen' => array() ) );
\Casnb\Stats::cleanup( true );
\Casnb\Stats::record( $dec );
\Casnb\Stats::record( $dec );
$sum = \Casnb\Stats::summary( 7 );
check( 'stats count per country / ASN, no IP stored', 2 === $sum['total'] && 2 === $sum['countries']['US'] && 15169 === $sum['asns'][0]['asn'] && false === strpos( (string) file_get_contents( CASNB_DATA_DIR . 'stats-' . gmdate( 'Ymd' ) . '.json' ), '8.8.8.8' ) );
$found = \Casnb\Asn_Index::search( 'google' );
check( 'ASN name index built and searchable (' . count( $found ) . ' hits)', count( $found ) > 0 && 15169 === \Casnb\Asn_Index::search( 'AS15169' )[0]['asn'] );

// 1.2.1 P-08.8: strict network-number parser and allow-list width.
$pa = Settings::parse_asns( 'AS24940, -4, AS0x10' );
check( 'P-08 "AS24940, -4, AS0x10": only 24940 kept, two not understood', array( 24940 ) === $pa['asns'] && array( '-4', 'AS0x10' ) === $pa['bad'], implode( ',', $pa['bad'] ) );
foreach ( array( '-4', 'AS0x10', '0', '4294967296', 'AS-13335', '13335abc' ) as $in ) {
	$pa = Settings::parse_asns( $in );
	check( 'P-08 refused: ' . $in, array() === $pa['asns'] && array( $in ) === $pa['bad'] );
}
foreach ( array( 'as13335', 'ASN 13335', 'AS13335', '13335', 'asn13335' ) as $in ) {
	check( 'P-08 accepted: ' . $in, array( 13335 ) === Settings::parse_asns( $in )['asns'] && array() === Settings::parse_asns( $in )['bad'] );
}
check( 'P-08 empty string: nothing, nothing refused', array( 'asns' => array(), 'bad' => array() ) === Settings::parse_asns( '' ) );
check( 'P-08 upper bound 4294967295 accepted', array( 4294967295 ) === Settings::parse_asns( 'AS4294967295' )['asns'] );
check( 'P-08 lists with new lines, pipes, semicolons', array( 1, 2, 3, 4 ) === Settings::parse_asns( "1\n2|3;AS 4" )['asns'] );
Settings::take_rejected();
$wl = Settings::sanitize_whitelist( "0.0.0.0/0\n::/0\n1.0.0.0/7\n2001::/15\n10.0.0.0/8 # office\n203.0.113.7" );
$rj = Settings::take_rejected();
check( 'P-08 allow list: 0.0.0.0/0, ::/0 and too-wide ranges refused and listed', array( '10.0.0.0/8', '203.0.113.7/32' ) === array_column( $wl, 'cidr' ) && array( '0.0.0.0/0', '::/0', '0.0.0.0/7', '2000::/15' ) === $rj['whitelist'], implode( ',', $rj['whitelist'] ?? array() ) );
$many = array();
for ( $i = 1; $i <= 130; $i++ ) {
	$many[] = $i . '.0.0.0/8';
}
$wl = Settings::sanitize_whitelist( implode( "\n", $many ) );
check( 'P-08 cumulative: ranges that together pass half of IPv4 are refused', 128 === count( $wl ) && 2 === count( Settings::take_rejected()['whitelist'] ?? array() ) );
$cv = Settings::allow_coverage( array( array( 'cidr' => '0.0.0.0/0' ) ) );
check( 'P-08 coverage of a stored 0.0.0.0/0 is everything', 1.0 === $cv['v4'] && 0.0 === $cv['v6'] );

require __DIR__ . '/tests-multidb.php';

echo "\nRESULT: $pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
