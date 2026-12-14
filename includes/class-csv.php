<?php
/**
 * CSV downloads.
 *
 * All CSV files of the plugin go through this class:
 *  - UTF-8 with a byte-order mark, so Excel shows non-English names correctly;
 *  - comma separated, every cell in double quotes when needed (RFC 4180);
 *  - cells that start with = + - @ or a tab/CR get a leading apostrophe, so a
 *    spreadsheet never runs them as a formula ("CSV injection"). Network names
 *    come from an external database, so this matters.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSV helper.
 */
final class Csv {

	/**
	 * Make one cell safe for spreadsheets. Pure function (tested).
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}
		return $value;
	}

	/**
	 * Build CSV text. Pure function (tested).
	 *
	 * @param string[]                $header Header row.
	 * @param array<int,array<mixed>> $rows   Rows.
	 * @return string
	 */
	public static function build( array $header, array $rows ) {
		$lines = array();
		foreach ( array_merge( array( $header ), $rows ) as $row ) {
			$cells = array();
			foreach ( $row as $value ) {
				$v = self::cell( $value );
				if ( preg_match( '/[",\r\n]/', $v ) ) {
					$v = '"' . str_replace( '"', '""', $v ) . '"';
				}
				$cells[] = $v;
			}
			$lines[] = implode( ',', $cells );
		}
		return "\xEF\xBB\xBF" . implode( "\r\n", $lines ) . "\r\n";
	}

	/**
	 * Send a CSV download and stop.
	 *
	 * @param string                  $file_base File name without date and extension.
	 * @param string[]                $header    Header row.
	 * @param array<int,array<mixed>> $rows      Rows.
	 * @return void
	 */
	public static function send( $file_base, array $header, array $rows ) {
		$name = sanitize_file_name( $file_base . '-' . gmdate( 'Y-m-d-His' ) . '.csv' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo self::build( $header, $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download, every cell made safe in cell().
		exit;
	}
}
