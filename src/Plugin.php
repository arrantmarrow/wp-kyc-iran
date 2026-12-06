<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public static function boot(): void {
		if ( get_option( 'wpkyc_db_version' ) !== WPKYC_VERSION ) {
			Db::install();
		}
		Rest::init();
		Shortcode::init();
		Notify::init();
		Gate::init();
		if ( is_admin() ) {
			Admin::init();
		}
		add_action( 'wpkyc_daily', array( __CLASS__, 'daily' ) );
		add_action( 'delete_user', array( Service::class, 'erase_user' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'eraser' ) );
	}

	public static function daily(): void {
		Storage::purge_old( (int) Settings::get( 'retention_days' ) );
	}

	public static function eraser( array $erasers ): array {
		$erasers['wp-kyc-iran'] = array(
			'eraser_friendly_name' => Lang::is_fa() ? 'اطلاعات احراز هویت' : 'KYC data',
			'callback'             => function ( $email ) {
				$u = get_user_by( 'email', $email );
				if ( $u ) {
					Service::erase_user( (int) $u->ID );
				}
				return array( 'items_removed' => (bool) $u, 'items_retained' => false, 'messages' => array(), 'done' => true );
			},
		);
		return $erasers;
	}
}
