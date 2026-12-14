<?php
/**
 * 1.2.0 tests (included by run-tests.php; same check() helper).
 *
 * @package Casnb
 */

// phpcs:disable -- test harness, not shipped in the release zip.

if ( ! function_exists( 'check' ) ) {
	fwrite( STDERR, "This file is part of the unit tests and is loaded by tests/run-tests.php. Run: php tests/run-tests.php [data-dir]\n" );
	exit( 0 );
}

use Casnb\Blocker;
use Casnb\Client_Ip;
use Casnb\Cloudflare;
use Casnb\Countries;
use Casnb\Csv;
use Casnb\Notices;
use Casnb\Server_Check;
use Casnb\Settings;

echo "== 1.2.0 Network input, CSV, Cloudflare, countries, messages, server check\n";
// 1.2.1 (audit P-08.5): strict forms only; the rest is refused and listed, never read as another network.
$pa = Settings::parse_asns( "AS13335 15169,as16509;AS-24940 ASN 8075 AS:123 AS13335AS15169\nas 0 99999999999 abc" );
check( 'ASN input: strict forms kept, the rest listed as not understood', array( 8075, 13335, 15169, 16509 ) === $pa['asns'] && array( 'AS-24940', 'AS:123', 'AS13335AS15169', 'as0', '99999999999', 'abc' ) === $pa['bad'], implode( ' ', $pa['bad'] ) );
check( 'ASN input: arrays too', array( 1, 2, 3 ) === Settings::sanitize_asns( array( 'AS1', '2 3' ) ) );
check( 'CSV: formula cells neutralised', "'=1+1" === Csv::cell( '=1+1' ) && "'-x" === Csv::cell( '-x' ) && "'@a" === Csv::cell( '@a' ) && 'IL' === Csv::cell( 'IL' ) );
$csv = Csv::build( array( 'BLOCKED ASN NUMBER', 'BLOCKED ASN NAME' ), array( array( 13335, 'CLOUDFLARENET, "Inc"' ) ) );
check( 'CSV: BOM, header, quoting', 0 === strpos( $csv, "\xEF\xBB\xBFBLOCKED ASN NUMBER,BLOCKED ASN NAME\r\n" ) && false !== strpos( $csv, '13335,"CLOUDFLARENET, ""Inc"""' ) );

$owner = array( '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '104.16.0.0/13', '104.24.0.0/14', '108.162.192.0/18', '131.0.72.0/22', '141.101.64.0/18', '162.158.0.0/15', '172.64.0.0/13', '173.245.48.0/20', '188.114.96.0/20', '190.93.240.0/20', '197.234.240.0/22', '198.41.128.0/17', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32' );
check( 'Cloudflare: all 22 owner-listed ranges built in', 22 === count( Cloudflare::BUILTIN ) && array() === array_diff( $owner, Cloudflare::BUILTIN ) );
check( 'Cloudflare: validate drops junk and huge ranges', array( '104.16.0.0/13' ) === Cloudflare::validate( array( '104.16.0.0/13', '0.0.0.0/0', '10.0.0.0/8', 'abc', '2001:db8::/8' ) ) );
$m = Cloudflare::merge( array( '203.0.113.0/24' ), array( '104.16.0.0/13', '45.10.20.0/24' ) );
check( 'Cloudflare: merge only adds', array( '203.0.113.0/24', '45.10.20.0/24' ) === $m['ranges'] && array( '45.10.20.0/24' ) === $m['added'] );

Settings::update( array( 'ip_header' => 'cf_connecting_ip' ) );
$GLOBALS['casnb_test_http'] = array( Cloudflare::API_URL => array( 'code' => 200, 'body' => '<html>captive portal</html>' ) );
$before = Cloudflare::ranges();
$r      = Cloudflare::refresh( true );
Cloudflare::flush();
check( 'Cloudflare: a bad answer changes nothing (never resets)', ! $r['ok'] && $before === Cloudflare::ranges() );
$GLOBALS['casnb_test_http'] = array( Cloudflare::API_URL => array( 'code' => 200, 'body' => json_encode( array( 'success' => true, 'result' => array( 'ipv4_cidrs' => array_slice( Cloudflare::BUILTIN, 0, 15 ), 'ipv6_cidrs' => array( '2400:cb00::/32' ) ) ) ) ) );
$r = Cloudflare::refresh( true );
Cloudflare::flush();
check( 'Cloudflare: an answer missing 6 ranges removes none', $r['ok'] && 0 === count( array_diff( Cloudflare::BUILTIN, Cloudflare::ranges() ) ) );
$GLOBALS['casnb_test_http'] = array( Cloudflare::API_URL => array( 'code' => 200, 'body' => json_encode( array( 'success' => true, 'result' => array( 'ipv4_cidrs' => array_merge( Cloudflare::BUILTIN, array( '1.1.1.0/24' ) ), 'ipv6_cidrs' => array() ) ) ) ) );
Cloudflare::refresh( true );
Cloudflare::flush();
check( 'Cloudflare: a new range is learned and trusted for CF-Connecting-IP', in_array( '1.1.1.0/24', Cloudflare::ranges(), true ) && '81.2.69.142' === Client_Ip::get( array( 'REMOTE_ADDR' => '1.1.1.9', 'HTTP_CF_CONNECTING_IP' => '81.2.69.142' ), array( 'ip_header' => 'cf_connecting_ip', 'trusted_proxies' => array() ) ) );
$GLOBALS['casnb_test_http'] = array();
Cloudflare::refresh( true );
Cloudflare::flush();
check( 'Cloudflare: an outage keeps learned ranges', in_array( '1.1.1.0/24', Cloudflare::ranges(), true ) );
Settings::update( array( 'ip_header' => 'remote_addr' ) );
delete_option( Cloudflare::OPTION );
Cloudflare::flush();

$bundled = Countries::bundled();
check( 'countries: bundled JSON is ISO alpha-2 with alpha-3 (' . count( $bundled ) . ')', 250 === count( $bundled ) && 'ISR' === $bundled['IL']['alpha3'] && 'Israel' === $bundled['IL']['name'] && isset( $bundled['XK'] ) );
$iso = Countries::parse_iso_json( array( '3166-1' => array( array( 'alpha_2' => 'IL', 'alpha_3' => 'ISR', 'name' => 'Israel' ), array( 'alpha_2' => 'x', 'alpha_3' => 'Y', 'name' => 'bad' ), array( 'alpha_2' => 'TW', 'alpha_3' => 'TWN', 'name' => 'Taiwan, Province of China', 'common_name' => 'Taiwan' ) ) ) );
check( 'countries: ISO parser keeps valid rows, prefers common names', array( 'IL', 'TW' ) === array_keys( $iso ) && 'Taiwan' === $iso['TW']['name'] );
$GLOBALS['casnb_test_http'] = array( Countries::SYNC_URL => array( 'code' => 200, 'body' => '{"3166-1":[]}' ) );
$r = Countries::sync();
check( 'countries: a broken download keeps the current list', ! $r['ok'] && 250 === count( Countries::records() ) );

$n = Notices::clean( array( 'messages' => array( array( 'id' => 'a b<1>', 'title' => '<script>x</script>Hi', 'body' => '<b>t</b>', 'link' => 'http://evil', 'type' => 'important' ), array( 'title' => 'no id' ) ) ), 'remote' );
check( 'messages: text only, https links only, id cleaned', 1 === count( $n ) && 'ab1' === $n[0]['id'] && 'xHi' === $n[0]['title'] && '' === $n[0]['link'] && 'important' === $n[0]['type'] );

$ans = "junk\n=== CASNB CHECK 1 BEGIN ===\nos=Ubuntu 24.04.3 LTS\nbin.nginx=/usr/sbin/nginx\nbin.nft=/usr/sbin/nft\nsvc.nginx=active\nsvc.apache2=active\nsvc.ufw=active\nsvc.csf=inactive\niptables.mode=iptables v1.8.10 (nf_tables)\nnginx.conf=proxy_set_header X-Real-IP \$remote_addr;\nnginx.conf=real_ip_header CF-Connecting-IP;\nnginx.conf=set_real_ip_from 103.21.244.0/22;\nnginx.conf=root /var/www/example/public;\nsite.docroot=/var/www/example/public\nweb.user=www-data\n=== CASNB CHECK 1 END ===\n";
$f   = Server_Check::parse( $ans );
check( 'server check: answer parsed', 'Ubuntu 24.04.3 LTS' === $f['os'][0] && 4 === count( $f['nginx.conf'] ) );
check( 'server check: no markers, no facts', array() === Server_Check::parse( 'os=x' ) );
$adv    = Server_Check::analyse( $f );
$titles = implode( ' | ', array_column( $adv, 'title' ) );
check( 'server check: nginx+Apache, Cloudflare gap, ufw, nft advice', false !== strpos( $titles, 'nginx in front of Apache' ) && false !== strpos( $titles, 'Cloudflare is handled by nginx' ) && false !== strpos( $titles, 'ufw' ) && false !== strpos( $titles, '"nft"' ), $titles );
$cfa = array_values(
	array_filter(
		$adv,
		function ( $a ) {
			return 0 === strpos( $a['title'], 'Cloudflare' );
		}
	)
);
check( 'server check: missing Cloudflare ranges named', 'warn' === $cfa[0]['level'] && false !== strpos( $cfa[0]['text'], '104.16.0.0/13' ) );
@mkdir( '/tmp/casnbtest/example/public', 0777, true );
$_SERVER['DOCUMENT_ROOT'] = '/tmp/casnbtest/example/public';
$f['site.docroot'] = array( '/etc' ); // A pasted path must be ignored.
$p = Server_Check::paths( $f );
check( 'server check: report goes one level above the web root; pasted paths ignored', '/tmp/casnbtest/example/casnb-reports' === $p['dir'] && 'yes' === $p['safe'] );
$f2                 = $f;
$f2['nginx.conf'][] = 'root /tmp/casnbtest/example;';
$p2                 = Server_Check::paths( $f2 );
check( 'server check: a parent that is itself public is refused', '/var/lib/casnb-reports' === $p2['dir'] && 'no' === $p2['safe'] );
check( 'server check: the text to paste is the readable script, no encoding (QA 1.2.1)', 0 === strpos( Server_Check::one_liner( 'step1' ), "sudo bash <<'CASNB_SCRIPT_END'" ) && false !== strpos( Server_Check::one_liner( 'step1' ), trim( Server_Check::script( 'step1' ) ) ) && false === strpos( Server_Check::one_liner( 'step1' ), 'base64' ) );

check( 'certificate checks recognised, tricks refused', Blocker::is_certificate_check( '/.well-known/acme-challenge/abcDEF_12-3' ) && Blocker::is_certificate_check( '/.well-known/pki-validation/ABC.txt' ) && ! Blocker::is_certificate_check( '/.well-known/acme-challenge/../wp-login.php' ) && ! Blocker::is_certificate_check( '/.well-known/acme-challenge/%2e%2e/x' ) && ! Blocker::is_certificate_check( '/wp-login.php?x=/.well-known/acme-challenge/a' ) );
check( 'blocked ranges: no /0, no private, nothing wider than /8', array( '93.184.216.0/24' ) === Settings::sanitize_block_cidrs( "93.184.216.0/24 # x\n0.0.0.0/0\n10.0.0.0/8\n1.0.0.0/4" ) );

// Trial undo restores only the blocking settings (audit evidence t12).
Settings::update(
	array(
		'enabled'        => true,
		'trial_mode'     => true,
		'countries'      => array( 'CN' ),
		'sync_frequency' => 'daily',
		'server_rules_auto' => true,
	)
);
$old = Settings::all();
Settings::update( array( 'countries' => array( 'CN', 'US' ) ) );
\Casnb\Trial::maybe_start( $old, Settings::all() );
Settings::update( array( 'sync_frequency' => 'weekly' ) );
$GLOBALS['casnb_test_scheduled'] = 0;
\Casnb\Trial::undo();
$s = Settings::all();
check( 'trial undo: rules back, unrelated settings kept, server list rebuild scheduled', array( 'CN' ) === $s['countries'] && 'weekly' === $s['sync_frequency'] && 1 === $GLOBALS['casnb_test_scheduled'] );
Settings::update(
	array(
		'enabled'           => false,
		'countries'         => array(),
		'server_rules_auto' => false,
		'sync_frequency'    => 'daily',
	)
);
Settings::update_state( array( 'trial' => array(), 'trial_reverted' => 0 ) );

// Pause.
Settings::update_state( array( 'paused_until' => time() + 60 ) );
check( 'pause: active', Blocker::paused() );
Settings::update_state( array( 'paused_until' => time() - 1 ) );
check( 'pause: expired', ! Blocker::paused() );

// Emergency link: GET only shows a page (scanner-safe), token check.
$link  = \Casnb\Rescue::generate();
$token = substr( $link, strpos( $link, '=' ) + 1 );
check( 'emergency link: token valid until used', \Casnb\Rescue::token_valid( $token ) && ! \Casnb\Rescue::token_valid( 'x' . $token ) );

// Security review 2026-12-09 regressions.
check( 'review #1: certificate path with a query string is a normal request', ! Blocker::is_certificate_check( '/.well-known/acme-challenge/x?rest_route=/wp/v2/users' ) );
$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/USERS';
check( 'review #7: REST user listing matched in any case', Blocker::is_login_request() );
$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/%75sers';
check( 'review #7: REST user listing matched when %-encoded', Blocker::is_login_request() );
$_SERVER['REQUEST_URI'] = '/?author=1';
$_GET['author']         = '1';
check( 'review #7: author enumeration counts as login scope', Blocker::is_login_request() );
unset( $_GET['author'], $_SERVER['REQUEST_URI'] );
$n = Notices::clean( array( 'messages' => array( array( 'id' => 'x', 'title' => 'T', 'link' => 'https://evil.example/' ), array( 'id' => 'y', 'title' => 'T', 'link' => 'https://github.com/currenge/country-asn-block' ) ) ), 'remote' );
check( 'review #6: message links only to github.com / wordpress.org', '' === $n[0]['link'] && '' !== $n[1]['link'] );
check( 'review #5: Cloudflare refresh refuses ranges wider than /12', array() === Cloudflare::validate( array( '104.0.0.0/8' ) ) );

// Error-log line (owner's request 13:00): clear reason, ASN / country, no injected fields.
$line = Blocker::log_line(
	array(
		'action' => 'block',
		'rule'   => 'blocked-asn',
		'args'   => array( 'asn' => 4134 ),
		'info'   => array( 'ip' => '1.0.1.1', 'asn' => 4134, 'as_name' => "EVIL\", referer: http://x\nuser-agent: y", 'country' => 'CN', 'found' => true, 'network' => '' ),
	)
);
check( 'log line: plugin name, IP, reason, country and ASN on one line', 0 === strpos( $line, 'Country & ASN Block: blocked 1.0.1.1 - reason: blocked network (ASN rule) - country CN (China) - network AS4134 (' ) && false === strpos( $line, "\n" ), $line );
check( 'log line: a crafted network name cannot add referer / user-agent fields', false === strpos( $line, 'referer:' ) && false === strpos( $line, 'user-agent:' ) && false === strpos( $line, '"' ) && false === strpos( $line, ',' ), $line );

// Date added (owner's request 13:12).
$m = \Casnb\Added::merge( array( 'asn:1' => 100 ), array( 'blocked_asns' => array( 1, 2 ), 'countries' => array( 'CN' ) ), null, 500 );
check( 'date added: kept for old entries, now for new ones', array( 'country:CN' => 500, 'asn:1' => 100, 'asn:2' => 500 ) == $m );
$m = \Casnb\Added::merge( array(), array( 'blocked_asns' => array( 1, 2 ) ), array( 'blocked_asns' => array( 1 ) ), 500 );
check( 'date added: entries from before dates were kept are "unknown" (0)', 0 === $m['asn:1'] && 500 === $m['asn:2'] );
$m = \Casnb\Added::merge( array( 'asn:1' => 100, 'asn:9' => 50 ), array( 'blocked_asns' => array( 1 ) ), null, 500 );
check( 'date added: removed entries are forgotten', array( 'asn:1' => 100 ) === $m );

// 2.0.0 (QA 1.2.5, N-01 / Y-01.5): a second copy of the data folder is never made.
echo "== 2.0.0 Own copy found before a new folder is made; state writes\n";
$fo   = new ReflectionMethod( 'Casnb\Installer', 'find_own_copy' );
$fo->setAccessible( true );
$base = sys_get_temp_dir() . '/casnb-own-' . bin2hex( random_bytes( 4 ) );
mkdir( $base );
$key  = \Casnb\Installer::site_key();
$mk   = function ( $name, $line, $age ) use ( $base ) {
	$d = $base . '/' . $name;
	mkdir( $d );
	file_put_contents( $d . '/owner.txt', "Country & ASN Block data folder.\n" . $line . "\n" );
	touch( $d . '/owner.txt', time() - $age );
	return $d . '/';
};
$old    = $mk( 'country-asn-block-data-OLDoldOLDold', 'adopted-by: ' . $key . ' https://example.test', 500 );
$cf     = 'copied-from: ' . $old;
$target = $mk( 'country-asn-block-data-TARGETtarget', 'created-by: ' . $key . " https://example.test\n" . $cf, 10 );
rename( $target, $base . '/somewhere-else' );
symlink( $base . '/somewhere-else', $base . '/country-asn-block-data-LINKlinkLINK' );
check( 'own copy: a symbolic link named like a copy is never chosen', '' === $fo->invoke( null, $old ) );
$mk( 'country-asn-block-data-OTHERsiteXYZ', 'created-by: ' . str_repeat( 'a', 32 ) . " https://staging.example.test\n" . $cf, 10 );
check( 'own copy: a folder another site created (for example staging) is never chosen', '' === $fo->invoke( null, $old ) );
check( 'own copy: the old folder itself (adopted-by) is never chosen', '' === $fo->invoke( null, $old ) );
$mk( 'country-asn-block-data-wrongname', 'created-by: ' . $key . " https://example.test\n" . $cf, 10 );
$mk( 'country-asn-block-data-INUSEfolder1', 'created-by: ' . $key . ' https://example.test', 2 );
check( 'own copy: a folder this site made for another reason (no copied-from, for example the folder in use) is never chosen', '' === $fo->invoke( null, $old ) );
$mk( 'country-asn-block-data-ELSEWHEREcp1', 'created-by: ' . $key . " https://example.test\ncopied-from: /srv/another-old-folder/", 2 );
check( 'own copy: a copy of ANOTHER old folder is never chosen', '' === $fo->invoke( null, $old ) );
check( 'own copy: a folder whose name the plugin never makes is not chosen', '' === $fo->invoke( null, $old ) );
$older = $mk( 'country-asn-block-data-OWNolderOWN1', 'created-by: ' . $key . " https://example.test\n" . $cf, 300 );
$newer = $mk( 'country-asn-block-data-OWNnewerOWN2', 'created-by: ' . $key . " https://example.test\n" . $cf, 20 );
check( 'own copy: of two copies of this old folder, the newest is chosen', $newer === $fo->invoke( null, $old ), (string) $fo->invoke( null, $old ) );
$upl = $mk( 'country-asn-block-AbCdEf123456', 'created-by: ' . $key . " https://example.test\n" . $cf, 5 );
check( 'own copy: a folder with the uploads name pattern is found too', $upl === $fo->invoke( null, $old ), (string) $fo->invoke( null, $old ) );
foreach ( array_unique( array_map( 'realpath', glob( $base . '/*/owner.txt' ) ) ) as $f ) { unlink( $f ); } // The link and its target are the same file.
unlink( $base . '/country-asn-block-data-LINKlinkLINK' );
foreach ( glob( $base . '/*' ) as $d ) { rmdir( $d ); }
rmdir( $base );

$l1 = \Casnb\Installer::file_lock( 'unittest', 0 );
$l2 = \Casnb\Installer::file_lock( 'unittest', 30 );
check( 'locks: a second request waits, then gets "busy", while the first holds the lock', is_resource( $l1 ) && false === $l2 );
\Casnb\Installer::file_unlock( $l1 );
$l3 = \Casnb\Installer::file_lock( 'unittest', 0 );
check( 'locks: free again after release', is_resource( $l3 ) );
\Casnb\Installer::file_unlock( $l3 );
@unlink( sys_get_temp_dir() . '/casnb-unittest-' . $key . '.lock' );

$GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ] = array( 'a' => 1, 'data_dir' => '/new/' );
Settings::update_state( array( 'b' => 2 ) );
$st = $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ];
check( 'state: a write keeps what is stored (the new data folder) and adds the change', '/new/' === $st['data_dir'] && 2 === $st['b'] && 1 === $st['a'] );
$wo = new ReflectionMethod( 'Casnb\Installer', 'write_owner' );
$wo->setAccessible( true );
$od = sys_get_temp_dir() . '/casnb-owner-' . bin2hex( random_bytes( 4 ) ) . '/';
mkdir( $od );
$ow                = \Casnb\Installer::read_owner( $od );
$ow['copied_from'] = '/srv/old folder/x/';
$wo->invoke( null, $od, $ow, 'created' );
$rb = \Casnb\Installer::read_owner( $od );
check( 'owner file: created-by and copied-from (a path with a space) are written and read back', $key === $rb['created'] && '/srv/old folder/x/' === $rb['copied_from'], $rb['copied_from'] );
$wo->invoke( null, $od, $rb, 'adopted' );
check( 'owner file: adding a user keeps the copied-from line', '/srv/old folder/x/' === \Casnb\Installer::read_owner( $od )['copied_from'] );
unlink( $od . 'owner.txt' );
rmdir( $od );


// 2.0.1 (QA 2.0.0, B-01): a failed database read while the state is saved
// must never erase the state.
echo "== 2.0.1 A failed database read never erases the state\n";
class Casnb_Test_Wpdb {
	public $options    = 'wp_options';
	public $last_error = '';
	public $script     = array(); // What each next get_var() does: 'ok', 'missing', 'silent', 'error', 'count0', 'count1'.
	public $queries    = 0;
	public function prepare( $q, ...$a ) {
		return $q;
	}
	public function get_var( $q ) {
		++$this->queries;
		$this->last_error = '';
		$step             = array_shift( $this->script ) ?? 'ok';
		switch ( $step ) {
			case 'error':
				$this->last_error = 'Lost connection to the database server during query';
				return null;
			case 'silent':
			case 'missing':
				return null;
			case 'count0':
				return '0';
			case 'count1':
				return '1';
			case 'damaged':
				return 'not a serialized array';
			default:
				return serialize( $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ] ?? array() );
		}
	}
}
$keep_wpdb       = $GLOBALS['wpdb'] ?? null;
$GLOBALS['wpdb'] = new Casnb_Test_Wpdb();
$full            = array(
	'data_dir'       => '/var/www/country-asn-block-data-ABCDEFabcdef/',
	'door_allow'     => array( '203.0.113.7' => 1 ),
	'door_passes'    => array( 'x' => 1 ),
	'server_ips'     => array( '198.51.100.1' ),
	'data_dir_left'  => array( 'path' => '/var/www/old/', 'server_src_old' => '/var/www/old/casnb-blocklist.txt' ),
	'trial_undo'     => array( 'until' => time() + 600, 'countries' => array( 'CN', 'RU' ) ),
	'version'        => '2.0.0',
	'admin_seen'     => 1,
	'door_used'      => 0,
	'last_cron'      => 1,
	'server_ips_checked' => 1,
);
$log = tempnam( sys_get_temp_dir(), 'casnb-log' );
$old_log = ini_set( 'error_log', $log );

$GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ] = $full;
$GLOBALS['wpdb']->script = array( 'error' );
check( 'state read: a database error gives "unknown" (null), not an empty state', null === Settings::stored_state() );
$GLOBALS['wpdb']->script = array( 'error' );
$r = Settings::update_state( array( 'qa_probe' => 1 ) );
check( 'B-01: after a failed read, update_state() saves nothing and says so (false)', false === $r );
check( 'B-01: all 11 fields that were there before are still there (QA probe: 11 became 1)', $full === $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ], (string) count( $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ] ) );
check( 'B-01: the data folder, the emergency door, the trial undo and the old server path are kept', '/var/www/country-asn-block-data-ABCDEFabcdef/' === $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ]['data_dir'] && isset( $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ]['door_allow'], $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ]['trial_undo'], $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ]['data_dir_left'] ) );
$GLOBALS['wpdb']->script = array( 'silent', 'count1' );
check( 'state read: no value and no error message, but the row exists: "unknown" too', null === Settings::stored_state() );
$GLOBALS['wpdb']->script = array( 'silent', 'error' );
check( 'state read: the count fails as well: "unknown"', null === Settings::stored_state() );
$GLOBALS['wpdb']->script = array( 'silent', 'count1' );
Settings::update_state( array( 'qa_probe' => 2 ) );
check( 'B-01: a silent failed read does not erase the state either', $full === $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ] );
$lines = array_filter( explode( "\n", (string) file_get_contents( $log ) ) );
check( 'B-01: one line in the PHP error log per request, without personal data', 1 === count( $lines ) && false !== strpos( implode( '', $lines ), 'Country & ASN Block: the state was not saved, the database read failed' ) && false === strpos( implode( '', $lines ), '203.0.113.7' ), (string) count( $lines ) );

$GLOBALS['wpdb']->script = array();
$r = Settings::update_state( array( 'qa_probe' => 3 ) );
$st = $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ];
check( 'normal read: the change is saved and every other field is kept', true === $r && 3 === $st['qa_probe'] && count( $st ) === count( $full ) + 1 && $full['data_dir'] === $st['data_dir'] );

unset( $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ] );
$GLOBALS['wpdb']->script = array( 'missing', 'count0' );
check( 'new site: no state row (read worked, count 0): an empty state, not "unknown"', array() === Settings::stored_state() );
$GLOBALS['wpdb']->script = array( 'missing', 'count0' );
Settings::update_state( array( 'version' => '2.0.1' ) );
check( 'new site: the first write starts the state', array( 'version' => '2.0.1' ) === ( $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ] ?? null ) );
$GLOBALS['wpdb']->script = array( 'damaged' );
check( 'damaged stored value (not an array): treated as empty, so a write can repair it', array() === Settings::stored_state() );

// The second reader: inside the copy lock, a failed read keeps the old folder and copies nothing.
$cd  = new ReflectionMethod( 'Casnb\Installer', 'claim_dir' );
$cd->setAccessible( true );
$leg = sys_get_temp_dir() . '/casnb-legacy-' . bin2hex( random_bytes( 4 ) ) . '/';
mkdir( $leg );
file_put_contents( $leg . 'owner.txt', "Country & ASN Block data folder.\n" );
$GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ] = array( 'data_dir' => $leg );
$before = glob( dirname( $leg ) . '/country-asn-block-*' );
$GLOBALS['wpdb']->script = array( 'error' );
$got = $cd->invoke( null, $leg );
check( 'copy lock: when the state cannot be read, the old folder is kept and nothing is copied', $leg === $got && $before === glob( dirname( $leg ) . '/country-asn-block-*' ), (string) $got );
@unlink( $leg . 'owner.txt' );
@rmdir( $leg );

ini_set( 'error_log', (string) $old_log );
@unlink( $log );
$GLOBALS['wpdb'] = $keep_wpdb;
unset( $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ] );

// 2.0.2 (QA 2.0.1, B-02): one-time records whose save fails are refused, never half done.
echo "== 2.0.2 A failed save of a one-time record refuses the action\n";
$GLOBALS['wpdb'] = new Casnb_Test_Wpdb();
$GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ] = array( 'version' => '2.0.2' );
$before_rules = Settings::all();
$old_rules    = array_merge( $before_rules, array( 'enabled' => true, 'trial_mode' => true, 'countries' => array( 'CN' ), 'country_mode' => 'block' ) );
Settings::update( $old_rules );
$old_rules = Settings::all();
Settings::update( array_merge( $old_rules, array( 'countries' => array( 'CN', 'IL' ) ) ) );
$GLOBALS['wpdb']->script = array( 'error' );
$g = \Casnb\Trial::guard( $old_rules );
check( 'B-02 trial: when the trial record cannot be saved, guard() reports it (null)', null === $g, var_export( $g, true ) );
check( 'B-02 trial: ...and the old rule is back (CN only), so no rule stays without its 10-minute undo', array( 'CN' ) === Settings::get( 'countries' ), implode( ',', (array) Settings::get( 'countries' ) ) );
check( 'B-02 trial: ...and no trial record was written', empty( $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ]['trial'] ) );
Settings::update( array_merge( $old_rules, array( 'countries' => array( 'CN', 'IL' ) ) ) );
$GLOBALS['wpdb']->script = array();
$g = \Casnb\Trial::guard( $old_rules );
check( 'B-02 trial (control, no failure): the trial starts and the new rule stays', true === $g && array( 'CN', 'IL' ) === Settings::get( 'countries' ) && ! empty( $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ]['trial']['until'] ) );
Settings::update( $before_rules );

$_SERVER['REMOTE_ADDR'] = '1.2.4.60';
$GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ] = array( 'version' => '2.0.2', 'door_allow' => array() );
$GLOBALS['wpdb']->script = array( 'error' );
$gr = \Casnb\Door::grant( 'code' );
check( 'B-02 door: when the pass cannot be stored, grant() says fail (so the code is NOT used up)', 'fail' === $gr['type'], $gr['type'] );
check( 'B-02 door: ...and nobody was let through', empty( $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ]['door_allow'] ) );
$GLOBALS['wpdb']->script = array();
$gr = \Casnb\Door::grant( 'code' );
check( 'B-02 door (control, no failure): the address is let through', 'ip' === $gr['type'] && ! empty( $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ]['door_allow'] ), $gr['type'] );
$cidr = (string) $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ]['door_allow'][0]['cidr'];
$GLOBALS['wpdb']->script = array( 'error' );
check( 'B-02 door: removing a pass that cannot be saved reports failure (false)', false === \Casnb\Door::revoke( $cidr ) );
check( 'B-02 door: ...and the pass is still listed (nothing half done)', 1 === count( $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ]['door_allow'] ) );
$GLOBALS['wpdb']->script = array( 'error' );
check( 'B-02 door: removing every pass (new link or codes) reports failure', false === \Casnb\Door::revoke_all() && \Casnb\Door::revoke_all_failed() );
$GLOBALS['wpdb']->script = array();
check( 'B-02 door (control): removing works when the database answers', true === \Casnb\Door::revoke( $cidr ) && array() === $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ]['door_allow'] );
check( 'B-02 message: one plain sentence for the administrator', 'The change was not saved: the database could not be read. Nothing was changed. Please try again.' === Settings::not_saved_message() );
unset( $_SERVER['REMOTE_ADDR'] );
$GLOBALS['wpdb'] = $keep_wpdb;
unset( $GLOBALS['casnb_test_options'][ CASNB_STATE_OPTION ] );

// 2.0.2: a flag picture for every country (owner 18:06), the same on every system.
echo "== 2.0.2 Flags for every country\n";
$css     = (string) file_get_contents( dirname( __DIR__ ) . '/assets/flags/flags.css' );
$missing = array();
foreach ( array_keys( \Casnb\Countries::all() ) as $cc ) {
	$h = \Casnb\Countries::flag_html( $cc );
	if ( '' === $h || false === strpos( $css, '.casnb-fi-' . strtolower( $cc ) . '{' ) ) {
		$missing[] = $cc;
	}
}
check( 'flags: every one of the ' . count( \Casnb\Countries::all() ) . ' countries has a flag picture and a CSS rule', array() === $missing, implode( ',', $missing ) );
$img = getimagesize( dirname( __DIR__ ) . '/assets/flags/flags.png' );
check( 'flags: one image file for all of them (640 x 480, drawn twice as sharp as shown)', is_array( $img ) && 640 === $img[0] && 480 === $img[1] );
check( 'flags: unknown or malformed codes give no picture', '' === \Casnb\Countries::flag_html( 'ZZ' ) && '' === \Casnb\Countries::flag_html( '"><x' ) );
check( 'flags: Israel', false !== strpos( \Casnb\Countries::flag_html( 'il' ), 'class="casnb-fi casnb-fi-il"' ) );
check( 'flags: the license of the flags is in the plugin', is_file( dirname( __DIR__ ) . '/assets/flags/LICENSE.txt' ) );
