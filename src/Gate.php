<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce: users below the required level cannot reach the payment step.
 * The level is set in KYC > Settings ("minimum level for checkout"). 0 = off.
 */
final class Gate {

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'redirect' ), 5 );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'store_api' ), 10, 2 );
	}

	/** Pure rule: block when a level is required and the user has less. */
	public static function blocked( int $user_level, int $min ): bool {
		return $min > 0 && $user_level < $min;
	}

	public static function min_level(): int {
		return max( 0, (int) Settings::get( 'checkout_min_level' ) );
	}

	private static function message( int $min ): string {
		return sprintf( Lang::t( 'gate.msg' ), $min );
	}

	private static function kyc_url(): string {
		$id  = (int) Settings::get( 'kyc_page_id' );
		$url = $id ? get_permalink( $id ) : '';
		return $url ? $url : home_url( '/' );
	}

	private static function user_blocked(): bool {
		$min = self::min_level();
		return $min > 0 && ( ! is_user_logged_in() || self::blocked( Service::level( get_current_user_id() ), $min ) );
	}

	/** Before the checkout / pay-for-order page is even shown. */
	public static function redirect(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			return;
		}
		if ( ! self::user_blocked() ) {
			return;
		}
		$min = self::min_level();
		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( self::message( $min ), 'error' );
		}
		$target = is_user_logged_in() ? self::kyc_url() : wp_login_url( self::kyc_url() );
		wp_safe_redirect( $target );
		exit;
	}

	/** Classic checkout: second line of defence for the form submit. */
	public static function validate( $data, $errors ): void {
		if ( self::user_blocked() && $errors instanceof \WP_Error ) {
			$errors->add( 'wpkyc_level', self::message( self::min_level() ) );
		}
	}

	/** Block-based checkout (Store API). */
	public static function store_api( $order, $request ): void {
		if ( self::user_blocked() && class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'wpkyc_level', esc_html( self::message( self::min_level() ) ), 403 );
		}
	}
}
