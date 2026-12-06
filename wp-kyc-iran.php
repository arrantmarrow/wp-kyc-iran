<?php
/**
 * Plugin Name:       WP KYC Iran
 * Description:       احراز هویت چندسطحی (کد ملی و موبایل، کارت بانکی، عکس کارت ملی، سلفی، ویدیو) با سرویس‌دهنده‌ی قابل تعویض و بررسی مدیر. · Multi-level identity verification (national code + mobile, bank card, ID card photo, selfie, video) with pluggable providers and admin review.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       wp-kyc-iran
 */

defined( 'ABSPATH' ) || exit;

define( 'WPKYC_VERSION', '0.1.0' );
define( 'WPKYC_FILE', __FILE__ );
define( 'WPKYC_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPKYC_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	function ( $class ) {
		if ( strpos( $class, 'WPKYC\\' ) !== 0 ) {
			return;
		}
		$path = WPKYC_DIR . 'src/' . str_replace( '\\', '/', substr( $class, 6 ) ) . '.php';
		if ( is_file( $path ) ) {
			require $path;
		}
	}
);

register_activation_hook( __FILE__, array( 'WPKYC\\Db', 'install' ) );
register_deactivation_hook( __FILE__, array( 'WPKYC\\Db', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'WPKYC\\Plugin', 'boot' ) );

/** Public helper for other plugins/themes: current KYC level (0 = none). */
function wpkyc_user_level( $user_id ) {
	return \WPKYC\Service::level( (int) $user_id );
}
