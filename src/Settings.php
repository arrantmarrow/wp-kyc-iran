<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public static function defaults(): array {
		return array(
			'provider'       => 'manual',
			'retention_days' => 90,
			'attempts_hour'  => 5,
			'keys'           => array(),
		);
	}

	public static function all(): array {
		return array_merge( self::defaults(), (array) get_option( 'wpkyc_settings', array() ) );
	}

	public static function get( string $key ) {
		$a = self::all();
		return $a[ $key ] ?? null;
	}

	public static function levels(): array {
		$lv = get_option( 'wpkyc_levels' );
		return is_array( $lv ) && $lv ? $lv : Steps::default_levels();
	}

	/** @return array<string,\WPKYC\Providers\ProviderInterface> */
	public static function providers(): array {
		$list = array(
			'manual' => new Providers\ManualProvider(),
			'mock'   => new Providers\MockProvider(),
		);
		/**
		 * Register extra providers: add_filter( 'wpkyc_providers', fn( $p ) => $p + [ 'jibit' => new MyJibit() ] );
		 */
		return apply_filters( 'wpkyc_providers', $list );
	}

	public static function provider(): Providers\ProviderInterface {
		$all = self::providers();
		$id  = (string) self::get( 'provider' );
		return $all[ $id ] ?? $all['manual'];
	}
}
