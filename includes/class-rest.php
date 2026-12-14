<?php
/**
 * REST endpoint for lookups (administrators only).
 *
 * GET /wp-json/casnb/v1/lookup?ip=8.8.8.8
 * Returns the normalised record and what the current rules would do.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST routes.
 */
final class Rest {

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function register() {
		register_rest_route(
			'casnb/v1',
			'/lookup',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'lookup' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'args'                => array(
					'ip' => array(
						'required'          => true,
						'type'              => 'string',
						'validate_callback' => static function ( $value ) {
							return null !== Ip_Utils::normalize_ip( (string) $value );
						},
					),
				),
			)
		);
	}

	/**
	 * Lookup handler.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function lookup( $request ) {
		$ip       = (string) Ip_Utils::normalize_ip( (string) $request->get_param( 'ip' ) );
		$decision = Blocker::decide( $ip, Settings::all() );
		return rest_ensure_response(
			array(
				'lookup'   => Lookup::ip( $ip ),
				'decision' => array(
					'action' => $decision['action'],
					'reason' => $decision['reason'],
					'rule'   => $decision['rule'],
				),
			)
		);
	}
}
