<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

final class Rest {

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route(
			'wpkyc/v1',
			'/status',
			array(
				'methods'             => 'GET',
				'permission_callback' => 'is_user_logged_in',
				'callback'            => function () {
					return rest_ensure_response( Service::status( get_current_user_id() ) );
				},
			)
		);
		register_rest_route(
			'wpkyc/v1',
			'/otp/send',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'is_user_logged_in',
				'callback'            => array( __CLASS__, 'otp_send' ),
			)
		);
		register_rest_route(
			'wpkyc/v1',
			'/step/(?P<step>[a-z_]+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'is_user_logged_in',
				'callback'            => array( __CLASS__, 'submit' ),
			)
		);
	}

	public static function otp_send( \WP_REST_Request $req ) {
		$uid    = get_current_user_id();
		// A number already on the account always wins over what the browser sends.
		$mobile = Service::account_mobile( $uid ) ?: (string) Validators::mobile( (string) $req->get_param( 'mobile' ) );
		$res    = Otp::send( $uid, $mobile );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( $res + array( 'message' => Lang::t( 'ui.code_sent' ) ) );
	}

	public static function submit( \WP_REST_Request $req ) {
		$input = array();
		foreach ( (array) $req->get_body_params() as $k => $v ) {
			if ( is_scalar( $v ) ) {
				$input[ sanitize_key( $k ) ] = sanitize_text_field( (string) $v );
			}
		}
		$res = Service::submit( get_current_user_id(), (string) $req['step'], $input, (array) $req->get_file_params() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( $res + array( 'level' => Service::level( get_current_user_id() ) ) );
	}
}
