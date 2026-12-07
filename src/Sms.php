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
		if ( defined( 'WPKYC_SMS_KEY' ) ) {
		return (string) WPKYC_SMS_KEY;
	}
	$v = (string) Settings::get( 'sms_api_key' );
	if ( 0 === strpos( $v, 'enc:' ) ) { // stored encrypted
		return (string) Crypto::decrypt_text( substr( $v, 4 ) );
	}
	return $v;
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

	public const TOKENS = array( 'token', 'token2', 'token3', 'token10', 'token20' );

	/** Kavenegar template settings of a message type (template name + what each %token holds). */
	public static function template( string $type ): array {
		$saved = Settings::all()['sms_kn'] ?? array();
		$t     = isset( $saved[ $type ] ) && is_array( $saved[ $type ] ) ? $saved[ $type ] : array();
		return $t + array_fill_keys( array_merge( array( 'template' ), self::TOKENS ), '' );
	}

	/**
	 * Send one of the plugin's messages ('otp', 'user_level', ...).
	 * Kavenegar with a template name set -> verify/lookup (%token, %token2, ...); otherwise the plain text template.
	 */
	public static function send_msg( string $mobile, string $type, array $vars ): bool {
		$mobile = Validators::mobile( $mobile );
		if ( ! $mobile ) {
			return false;
		}
		$kn = self::template( $type );
		if ( 'kavenegar' === self::driver() && '' !== $kn['template'] ) {
			return self::lookup( $mobile, $kn, $vars );
		}
		return self::send( $mobile, self::render( Settings::sms_tpl( $type ), $vars ) );
	}

	/** Kavenegar rules: %token/%token2/%token3 hold no spaces, %token10 up to 4, %token20 up to 8; 100 characters each. */
	public static function clean_token( string $key, string $value ): string {
		$value = trim( preg_replace( '/\s+/u', ' ', $value ) );
		$value = mb_substr( $value, 0, 100 );
		$max   = array( 'token10' => 4, 'token20' => 8 );
		$keep  = $max[ $key ] ?? 0;
		$n     = 0;
		return preg_replace_callback(
			'/ /u',
			function () use ( &$n, $keep ) {
				return ++$n <= $keep ? ' ' : "\u{200C}";
			},
			$value
		);
	}

	private static function lookup( string $mobile, array $kn, array $vars ): bool {
		$key = self::api_key();
		if ( '' === $key ) {
			return false;
		}
		$body = array( 'receptor' => $mobile, 'template' => $kn['template'] );
		foreach ( self::TOKENS as $t ) {
			$v = self::clean_token( $t, self::render( (string) $kn[ $t ], $vars ) );
			if ( '' !== $v ) {
				$body[ $t ] = $v;
			}
		}
		if ( empty( $body['token'] ) ) {
			return false; // %token is required by Kavenegar
		}
		$res = wp_remote_post( 'https://api.kavenegar.com/v1/' . rawurlencode( $key ) . '/verify/lookup.json', array( 'timeout' => 10, 'body' => $body ) );
		if ( is_wp_error( $res ) ) {
			return false;
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		return 200 === (int) wp_remote_retrieve_response_code( $res ) && 200 === (int) ( $json['return']['status'] ?? 0 );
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
