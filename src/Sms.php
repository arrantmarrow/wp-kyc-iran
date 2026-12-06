<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

/**
 * SMS sending. Built-in drivers: "log" (testing, nothing leaves the server) and "kavenegar".
 * Any other gateway: add_filter( 'wpkyc_sms_send', function ( $handled, $mobile, $text ) { ...; return true|false; }, 10, 3 );
 */
final class Sms {

	public static function driver(): string {
		return (string) Settings::get( 'sms_driver' );
	}

	public static function enabled(): bool {
		return in_array( self::driver(), array( 'log', 'kavenegar' ), true ) || has_filter( 'wpkyc_sms_send' );
	}

	/** The wp-config constant wins over the stored value, so the key can stay out of the database. */
	public static function api_key(): string {
		return defined( 'WPKYC_SMS_KEY' ) ? (string) WPKYC_SMS_KEY : (string) Settings::get( 'sms_api_key' );
	}

	public static function send( string $mobile, string $text ): bool {
		$mobile = Validators::mobile( $mobile );
		$text   = trim( $text );
		if ( ! $mobile || '' === $text ) {
			return false;
		}
		$handled = apply_filters( 'wpkyc_sms_send', null, $mobile, $text );
		if ( null !== $handled ) {
			return (bool) $handled;
		}
		switch ( self::driver() ) {
			case 'log':
				self::remember( $mobile, $text );
				return true;
			case 'kavenegar':
				return self::kavenegar( $mobile, $text );
		}
		return false;
	}

	private static function kavenegar( string $mobile, string $text ): bool {
		$key = self::api_key();
		if ( '' === $key ) {
			return false;
		}
		$body = array( 'receptor' => $mobile, 'message' => $text );
		$from = (string) Settings::get( 'sms_sender' );
		if ( '' !== $from ) {
			$body['sender'] = $from;
		}
		$res = wp_remote_post( 'https://api.kavenegar.com/v1/' . rawurlencode( $key ) . '/sms/send.json', array( 'timeout' => 10, 'body' => $body ) );
		if ( is_wp_error( $res ) ) {
			return false;
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		return 200 === (int) wp_remote_retrieve_response_code( $res ) && 200 === (int) ( $json['return']['status'] ?? 0 );
	}

	/** "log" driver keeps the last messages here (testing only). */
	private static function remember( string $mobile, string $text ): void {
		$log   = (array) get_option( 'wpkyc_sms_log', array() );
		$log[] = array( 'time' => gmdate( 'Y-m-d H:i:s' ), 'mobile' => $mobile, 'text' => $text );
		update_option( 'wpkyc_sms_log', array_slice( $log, -30 ), false );
	}

	public static function recent(): array {
		return array_reverse( (array) get_option( 'wpkyc_sms_log', array() ) );
	}

	/** Fill {placeholders}. */
	public static function render( string $tpl, array $vars ): string {
		$map = array();
		foreach ( $vars as $k => $v ) {
			$map[ '{' . $k . '}' ] = (string) $v;
		}
		return strtr( $tpl, $map );
	}
}
