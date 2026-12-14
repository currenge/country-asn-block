<?php
/**
 * Test helper for db-read-failure-acceptance.sh only (never shipped): with
 * the header X-Test-Fail-State-Read: N (or the constant CASNB_TEST_FAIL_READS
 * in WP-CLI), the next N database reads of the plugin's state row fail, as a
 * short database outage would make them (QA 2.0.0, B-01).
 *
 * @package Casnb
 */

// phpcs:disable -- test harness.
$casnb_fail = ! empty( $_SERVER['HTTP_X_TEST_FAIL_STATE_READ'] ) ? (int) $_SERVER['HTTP_X_TEST_FAIL_STATE_READ'] : ( defined( 'CASNB_TEST_FAIL_READS' ) ? (int) CASNB_TEST_FAIL_READS : 0 );
if ( $casnb_fail > 0 ) {
	add_filter(
		'query',
		static function ( $q ) use ( $casnb_fail ) {
			static $n = 0;
			if ( $n < $casnb_fail && 0 === stripos( ltrim( $q ), 'SELECT' ) && false !== strpos( $q, "'casnb_state'" ) && false === stripos( $q, 'autoload' ) ) {
				++$n;
				return 'SELECT option_value FROM casnb_qa_no_such_table WHERE 1 = 0';
			}
			return $q;
		}
	);
}
