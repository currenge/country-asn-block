<?php
/**
 * Test helper for race-acceptance.sh only (never shipped): a request with the
 * header X-Test-Slow-State pauses one second inside its FIRST write of the
 * plugin's state, after the value to write was decided. This holds open the
 * gap between "read the state" and "write the state" that N-01 came from.
 * With X-Test-Private-Temp the request gets a temp folder of its own, as on
 * servers whose requests do not share one (several web servers): then no
 * lock is shared, and only the second layer (find_own_copy) can help.
 *
 * @package Casnb
 */

// phpcs:disable -- test harness.
if ( ! empty( $_SERVER['HTTP_X_TEST_PRIVATE_TEMP'] ) && ! defined( 'WP_TEMP_DIR' ) ) {
	$casnb_t = sys_get_temp_dir() . '/casnb-private-' . getmypid() . '-' . mt_rand();
	mkdir( $casnb_t );
	define( 'WP_TEMP_DIR', $casnb_t . '/' );
}
if ( ! empty( $_SERVER['HTTP_X_TEST_SLOW_STATE'] ) ) {
	add_filter(
		'pre_update_option_casnb_state',
		static function ( $value ) {
			static $done = false;
			if ( ! $done ) {
				$done = true;
				usleep( 1000000 );
			}
			return $value;
		}
	);
}
