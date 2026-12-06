<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

/**
 * SMS to the user and to the admins when something changes.
 *  - a step goes to the admin queue      -> admin  (template admin_new)
 *  - a step is rejected                  -> user   (template user_rejected)
 *  - the user reaches a higher level     -> user   (user_level) and admin (admin_level)
 * An empty template switches that message off.
 */
final class Notify {

	public static function init(): void {
		add_action( 'wpkyc_step_changed', array( __CLASS__, 'step_changed' ), 10, 4 );
		add_action( 'wpkyc_level_changed', array( __CLASS__, 'level_changed' ), 10, 3 );
	}

	private static function vars( int $user_id, int $level = 0, string $step = '', string $reason = '' ): array {
		$u    = get_userdata( $user_id );
		$name = '';
		foreach ( Settings::levels() as $lv ) {
			if ( (int) $lv['id'] === $level ) {
				$name = (string) $lv['name'];
			}
		}
		return array(
			'name'       => $u ? $u->display_name : '',
			'user'       => $u ? $u->user_login : '',
			'level'      => $level,
			'level_name' => $name,
			'step'       => $step && Steps::exists( $step ) ? Lang::t( 'step.' . $step ) : $step,
			'reason'     => $reason,
		);
	}

	private static function to_admins( string $tpl_key, array $vars ): void {
		$text = Sms::render( Settings::sms_tpl( $tpl_key ), $vars );
		if ( '' === trim( $text ) ) {
			return;
		}
		foreach ( Settings::admin_mobiles() as $m ) {
			Sms::send( $m, $text );
		}
	}

	private static function to_user( int $user_id, string $tpl_key, array $vars ): void {
		$text = Sms::render( Settings::sms_tpl( $tpl_key ), $vars );
		if ( '' === trim( $text ) ) {
			return;
		}
		$mobile = Service::account_mobile( $user_id );
		if ( '' === $mobile ) {
			$row    = Service::rows( $user_id )['mobile_national'] ?? null;
			$mobile = (string) ( Service::data( $row )['mobile'] ?? '' );
		}
		if ( '' !== $mobile ) {
			Sms::send( $mobile, $text );
		}
	}

	public static function step_changed( int $user_id, string $step, string $status, string $source ): void {
		if ( ! Sms::enabled() ) {
			return;
		}
		if ( Steps::NEEDS_REVIEW === $status && 'auto' === $source ) {
			if ( get_transient( 'wpkyc_nr_' . $user_id ) ) {
				return; // one message per user per 10 minutes, not one per step
			}
			set_transient( 'wpkyc_nr_' . $user_id, 1, 10 * MINUTE_IN_SECONDS );
			self::to_admins( 'admin_new', self::vars( $user_id, 0, $step ) );
		} elseif ( Steps::REJECTED === $status ) {
			$st = Service::status( $user_id )['steps'][ $step ] ?? array( 'reason' => '' );
			self::to_user( $user_id, 'user_rejected', self::vars( $user_id, 0, $step, (string) $st['reason'] ) );
		}
	}

	public static function level_changed( int $user_id, int $new, int $old ): void {
		if ( ! Sms::enabled() || $new <= $old ) {
			return;
		}
		$vars = self::vars( $user_id, $new );
		self::to_user( $user_id, 'user_level', $vars );
		self::to_admins( 'admin_level', $vars );
	}
}
