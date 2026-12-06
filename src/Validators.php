<?php
namespace WPKYC;

/**
 * Pure input validators (no WordPress dependency).
 */
final class Validators {

	/** Convert Persian/Arabic-Indic digits to ASCII digits. */
	public static function digits( $s ): string {
		$s = (string) $s;
		$map = array(
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
			'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
			'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
		);
		return strtr( $s, $map );
	}

	/** Iranian national code (10 digits + checksum). Returns normalized code or null. */
	public static function national_code( $code ): ?string {
		$code = preg_replace( '/\D/', '', self::digits( $code ) );
		if ( strlen( $code ) !== 10 || preg_match( '/^(\d)\1{9}$/', $code ) ) {
			return null;
		}
		$sum = 0;
		for ( $i = 0; $i < 9; $i++ ) {
			$sum += (int) $code[ $i ] * ( 10 - $i );
		}
		$r = $sum % 11;
		$c = (int) $code[9];
		$ok = ( $r < 2 && $c === $r ) || ( $r >= 2 && $c === 11 - $r );
		return $ok ? $code : null;
	}

	/** Iranian mobile; accepts 09xx, 9xx, +989xx, 00989xx. Returns 09xxxxxxxxx or null. */
	public static function mobile( $m ): ?string {
		$m = preg_replace( '/[\s\-()]/', '', self::digits( $m ) );
		$m = preg_replace( '/^(\+98|0098|98)/', '0', $m );
		if ( preg_match( '/^9\d{9}$/', $m ) ) {
			$m = '0' . $m;
		}
		return preg_match( '/^09\d{9}$/', $m ) ? $m : null;
	}

	/** Bank card number: 16 digits + Luhn. Returns digits or null. */
	public static function card( $n ): ?string {
		$n = preg_replace( '/\D/', '', self::digits( $n ) );
		if ( strlen( $n ) !== 16 ) {
			return null;
		}
		$sum = 0;
		for ( $i = 0; $i < 16; $i++ ) {
			$d = (int) $n[ $i ];
			if ( $i % 2 === 0 ) {
				$d *= 2;
				if ( $d > 9 ) {
					$d -= 9;
				}
			}
			$sum += $d;
		}
		return $sum % 10 === 0 ? $n : null;
	}

	public static function mask_card( string $n ): string {
		return strlen( $n ) === 16 ? substr( $n, 0, 6 ) . '******' . substr( $n, -4 ) : '';
	}

	/** Jalali date YYYY/MM/DD (1300–1420). Returns normalized string or null. */
	public static function jalali_date( $d ): ?string {
		$d = self::digits( trim( (string) $d ) );
		if ( ! preg_match( '#^(\d{4})[/\-](\d{1,2})[/\-](\d{1,2})$#', $d, $m ) ) {
			return null;
		}
		$y = (int) $m[1];
		$mo = (int) $m[2];
		$da = (int) $m[3];
		if ( $y < 1300 || $y > 1420 || $mo < 1 || $mo > 12 || $da < 1 ) {
			return null;
		}
		$max = $mo <= 6 ? 31 : ( $mo <= 11 ? 30 : 30 );
		if ( $da > $max ) {
			return null;
		}
		return sprintf( '%04d/%02d/%02d', $y, $mo, $da );
	}

	/** Person name: letters (Persian/Latin) and spaces, 2–40 chars. */
	public static function person_name( $n ): ?string {
		$n = trim( preg_replace( '/\s+/u', ' ', (string) $n ) );
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $n, 'UTF-8' ) : strlen( $n );
		if ( $len < 2 || $len > 40 ) {
			return null;
		}
		return preg_match( '/^[\p{L}\x{200c} ]+$/u', $n ) ? $n : null;
	}
}
