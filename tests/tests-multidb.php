<?php
/**
 * Several databases + IPv6 (owner's request 13:18). Needs the real data folder.
 *
 * @package Casnb
 */

// phpcs:disable -- test harness.

if ( ! function_exists( 'check' ) ) {
	fwrite( STDERR, "This file is part of the unit tests and is loaded by tests/run-tests.php. Run: php tests/run-tests.php [data-dir]\n" );
	exit( 0 );
}

use Casnb\Blocker;
use Casnb\Database_Manager;
use Casnb\Lookup;
use Casnb\Settings;

echo "== Several databases and IPv6\n";
// Main = DB-IP, extra = IPtoASN (installed as an extra set).
Settings::update( array( 'source' => 'dbip', 'extra_sources' => array( 'iptoasn' ), 'db_mode' => 'fallback' ) );
foreach ( array( 'dbip-asn.mmdb' => array( 'asn', '' ), 'dbip-country.mmdb' => array( 'country', '' ), 'iptoasn-asn.mmdb' => array( 'asn', 'iptoasn' ), 'iptoasn-country.mmdb' => array( 'country', 'iptoasn' ) ) as $file => $r ) {
	$tmp = CASNB_DATA_DIR . 'tmp-m-' . $file;
	copy( $data . $file, $tmp );
	$ok = Database_Manager::install_file( $tmp, $r[0], '' === $r[1] ? 'dbip' : 'iptoasn', $file, '', $r[1] );
	check( 'install ' . $file . ( '' === $r[1] ? ' as main' : ' as extra' ), true === $ok, (string) $ok );
}
Lookup::reset();
check( 'two database sets found, main first', array( '', 'iptoasn' ) === Lookup::sets() );

// IPv6 in every database.
foreach ( array(
	'2001:4860:4860::8888' => 15169,
	'2606:4700:4700::1111' => 13335,
	'2a03:2880:f12f:83:face:b00c:0:25de' => 32934,
) as $ip6 => $asn ) {
	$all = Lookup::ip_all( $ip6 );
	foreach ( $all as $set => $r ) {
		check( 'IPv6 ' . $ip6 . ' in ' . ( '' === $set ? 'DB-IP' : $set ) . ': AS' . $r['asn'] . ' ' . $r['country'], $asn === $r['asn'] && '' !== $r['country'] );
	}
}
check( 'IPv4-mapped IPv6 (::ffff:8.8.8.8) is looked up as IPv4', 15169 === Lookup::ip( '::ffff:8.8.8.8' )['asn'] );

// Fallback: simulate a main database without country data (only ASN file).
$keep = Lookup::path( 'country' ) . '.bak';
rename( Lookup::path( 'country' ), $keep );
Lookup::reset();
$r = Lookup::ip( '8.8.8.8' );
check( 'fallback: country taken from the extra database when the main one has none', 'US' === $r['country'] && 'iptoasn' === $r['sources']['country'] && '' === $r['sources']['asn'] );
Settings::update( array( 'db_mode' => 'primary' ) );
check( 'main-only mode: no fallback', '' === Lookup::ip( '8.8.8.8' )['country'] );
rename( $keep, Lookup::path( 'country' ) );
Lookup::reset();

// Strict: a rule that only the extra database matches.
$cc_main  = Lookup::ip_in( '1.1.1.1', '' )['country'];
$cc_extra = Lookup::ip_in( '1.1.1.1', 'iptoasn' )['country'];
echo "  info 1.1.1.1 main=$cc_main extra=$cc_extra\n";
if ( $cc_main !== $cc_extra && '' !== $cc_extra ) {
	$base = array_merge( Settings::all(), array( 'enabled' => true, 'countries' => array( $cc_extra ), 'country_mode' => 'block', 'whitelist' => array(), 'auto_whitelist_server' => false, 'protected_countries' => array() ) );
	$d1   = Blocker::decide( '1.1.1.1', array_merge( $base, array( 'db_mode' => 'fallback' ) ) );
	$d2   = Blocker::decide( '1.1.1.1', array_merge( $base, array( 'db_mode' => 'strict' ) ) );
	check( 'strict: blocked because the extra database matches, fallback: allowed', 'allow' === $d1['action'] && 'block' === $d2['action'] && 'iptoasn' === $d2['args']['db'] );
}
Settings::update( array( 'db_mode' => 'fallback', 'extra_sources' => array() ) );
Database_Manager::sync_extras( false );
Lookup::reset();
check( 'unselecting an extra database removes its files', array( '' ) === Lookup::sets() && ! file_exists( Lookup::path( 'asn', 'iptoasn' ) ) );
