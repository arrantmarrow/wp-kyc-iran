<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

/**
 * One-time code sent by SMS to prove the user owns the mobile number.
 * Only a keyed hash of the code is kept (in a transient); it expires after 5 minutes and dies after 5 wrong tries.
 */
final class Otp {

	const TTL       = 300;
	const COOLDOWN  = 60;
	const MAX_TRIES = 5;
	const MAX_SENDS = 5;

	/** Should the form show the code box for this user? */
	public static function needed_for_user( int $user_id ): bool {
		if ( ! Settings::get( 'otp_enabled' ) || ! Sms::enabled() ) {
			return false;
		}
		return ! ( Settings::get( 'otp_skip_account' ) && '' !== Service::account_mobile( $user_id ) );
	}

	public static function required( int $user_id, string $mobile ): bool {
		if ( ! Settings::get( 'otp_enabled' ) || ! Sms::enabled() ) {
			return false;
		}
		return ! ( Settings::get( 'otp_skip_account' ) && Service::account_mobile( $user_id ) === $mobile );
	}

	private static function hash( int $user_id, string $mobile, string $code ): string {
		return Crypto::blind_index( $user_id . '|' . $mobile . '|' . $code );
	}

	/** @return array|\WP_Error */
	public static function send( int $user_id, string $mobile ) {
		$mobile = Validators::mobile( $mobile );
		if ( ! $mobile ) {
			return new \WP_Error( 'invalid', Lang::t( 'err.invalid_mobile' ), array( 'status' => 422 ) );
		}
		if ( get_transient( 'wpkyc_otp_cd_' . $user_id ) ) {
			return new \WP_Error( 'otp_wait', Lang::t( 'err.otp_wait' ), array( 'status' => 429 ) );
		}
		$sends = (int) get_transient( 'wpkyc_otp_n_' . $user_id );
		if ( $sends >= self::MAX_SENDS ) {
			return new \WP_Error( 'rate', Lang::t( 'err.rate' ), array( 'status' => 429 ) );
		}
		$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
		$text = Sms::render( Settings::sms_tpl( 'otp' ), array( 'code' => $code ) );
		if ( ! Sms::send( $mobile, $text ) ) {
			return new \WP_Error( 'otp_fail', Lang::t( 'err.otp_send' ), array( 'status' => 502 ) );
		}
		set_transient( 'wpkyc_otp_' . $user_id, array( 'h' => self::hash( $user_id, $mobile, $code ), 't' => 0 ), self::TTL );
		set_transient( 'wpkyc_otp_cd_' . $user_id, 1, self::COOLDOWN );
		set_transient( 'wpkyc_otp_n_' . $user_id, $sends + 1, HOUR_IN_SECONDS );
		return array( 'cooldown' => self::COOLDOWN, 'ttl' => self::TTL );
	}

	/** Checks and consumes the code. */
	public static function verify( int $user_id, string $mobile, string $code ): bool {
		$key = 'wpkyc_otp_' . $user_id;
		$d   = get_transient( $key );
		if ( ! is_array( $d ) ) {
			return false;
		}
		if ( (int) $d['t'] >= self::MAX_TRIES ) {
			delete_transient( $key );
			return false;
		}
		$code = preg_replace( '/\D/', '', Validators::digits( $code ) );
		if ( 6 === strlen( $code ) && hash_equals( (string) $d['h'], self::hash( $user_id, $mobile, $code ) ) ) {
			delete_transient( $key );
			return true;
		}
		$d['t'] = (int) $d['t'] + 1;
		set_transient( $key, $d, self::TTL );
		return false;
	}
}
