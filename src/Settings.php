<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public static function defaults(): array {
		return array(
			'provider'       => 'manual',
			'retention_days' => 90,
				'language'       => 'fa',
				'mobile_source'  => 'ask',
				'mobile_meta_key' => '',
				'otp_enabled'     => 1,
				'otp_skip_account' => 0,
				'sms_driver'      => 'none',
				'sms_api_key'     => '',
				'sms_sender'      => '',
				'sms_admin_mobiles' => '',
				'checkout_min_level' => 0,
				'kyc_page_id'     => 0,
			'attempts_hour'  => 20,
			'keys'           => array(),
			'ui'             => self::ui_defaults(),
		);
	}

	public static function ui_defaults(): array {
		return array(
			'primary'     => '#1f6feb',
			'bg'          => '#ffffff',
			'text'        => '#1a1a1a',
			'border'      => '#d8dde3',
			'radius'      => 10,
			'width'       => 640,
			'font'        => 'inherit',
			'font_custom' => '',
		);
	}

	public static function font_choices(): array {
		return array(
			'inherit' => Lang::is_fa() ? 'فونت قالب سایت (پیش‌فرض)' : 'Theme font (default)',
			'system'  => Lang::is_fa() ? 'فونت سیستم (Segoe UI / Tahoma)' : 'System UI (Segoe UI / Tahoma)',
			'serif'   => Lang::is_fa() ? 'سریف' : 'Serif',
			'mono'    => Lang::is_fa() ? 'تک‌فاصله' : 'Monospace',
			'custom'  => Lang::is_fa() ? 'فونت دلخواه' : 'Custom CSS font-family',
		);
	}

	public static function ui(): array {
		return array_merge( self::ui_defaults(), (array) ( self::all()['ui'] ?? array() ) );
	}

	/** Sanitize the UI form input into safe values. */
	public static function sanitize_ui( array $in ): array {
		$d   = self::ui_defaults();
		$out = array();
		foreach ( array( 'primary', 'bg', 'text', 'border' ) as $k ) {
			$c         = isset( $in[ $k ] ) ? sanitize_hex_color( (string) $in[ $k ] ) : '';
			$out[ $k ] = $c ? $c : $d[ $k ];
		}
		$out['radius'] = min( 30, max( 0, (int) ( $in['radius'] ?? $d['radius'] ) ) );
		$out['width']  = min( 1200, max( 320, (int) ( $in['width'] ?? $d['width'] ) ) );
		$font          = (string) ( $in['font'] ?? 'inherit' );
		$out['font']   = isset( self::font_choices()[ $font ] ) ? $font : 'inherit';
		// Allow only characters valid in a font-family list (no ; { } : url etc.)
		$custom             = preg_replace( '/[^\p{L}\p{N} ,\'"\-]/u', '', (string) ( $in['font_custom'] ?? '' ) );
		$out['font_custom'] = mb_substr( $custom, 0, 120 );
		return $out;
	}

	/** Inline CSS variables for the front-end wrapper. */
	public static function ui_style(): string {
		$u     = self::ui();
		$stack = array(
			'inherit' => 'inherit',
			'system'  => "'Segoe UI',Tahoma,Arial,sans-serif",
			'serif'   => "Georgia,'Times New Roman',serif",
			'mono'    => "Consolas,'Courier New',monospace",
		);
		$font = 'custom' === $u['font'] && $u['font_custom'] ? $u['font_custom'] : ( $stack[ $u['font'] ] ?? 'inherit' );
		return sprintf(
			'--wpkyc-primary:%s;--wpkyc-bg:%s;--wpkyc-text:%s;--wpkyc-border:%s;--wpkyc-radius:%dpx;max-width:%dpx;font-family:%s;',
			$u['primary'], $u['bg'], $u['text'], $u['border'], (int) $u['radius'], (int) $u['width'], $font
		);
	}

	public static function all(): array {
		return array_merge( self::defaults(), (array) get_option( 'wpkyc_settings', array() ) );
	}

	public static function get( string $key ) {
		$a = self::all();
		return $a[ $key ] ?? null;
	}

	/**
	 * Text shown under a step title. Until the admin saves the texts, built-in defaults are used;
	 * after that an empty box means "no text".
	 */
	public static function step_help( string $step ): string {
		$saved = self::all()['step_help'] ?? null;
		if ( is_array( $saved ) ) {
			return (string) ( $saved[ $step ] ?? '' );
		}
		return Lang::t( 'help.' . $step );
	}

	/** SMS text. Built-in default until the admin saves the texts; after that an empty box means "do not send". */
	public static function sms_tpl( string $key ): string {
		$saved = self::all()['sms_tpl'] ?? null;
		if ( is_array( $saved ) && array_key_exists( $key, $saved ) ) {
			return (string) $saved[ $key ];
		}
		return Lang::t( 'sms.' . $key );
	}

	/** @return string[] valid admin mobile numbers */
	public static function admin_mobiles(): array {
		$out = array();
		foreach ( preg_split( '/[\s,،;]+/u', (string) self::get( 'sms_admin_mobiles' ), -1, PREG_SPLIT_NO_EMPTY ) as $m ) {
			$n = Validators::mobile( $m );
			if ( $n ) {
				$out[ $n ] = $n;
			}
		}
		return array_values( $out );
	}

	public static function active_steps(): array {
		return Steps::active( self::levels() );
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
