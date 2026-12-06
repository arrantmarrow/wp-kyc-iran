<?php
namespace WPKYC;

/**
 * Step registry and level calculation (pure PHP).
 */
final class Steps {

	const PENDING      = 'pending';
	const NEEDS_REVIEW = 'needs_review';
	const APPROVED     = 'approved';
	const REJECTED     = 'rejected';

	/**
	 * type: data|file. requires: steps that must be approved or in review.
	 * auto: provider method used for automatic verification (optional).
	 * files: field => kind (image|video).
	 */
	public static function all(): array {
		return array(
			'mobile_national' => array(
				'type'     => 'data',
				'requires' => array(),
				'fields'   => array( 'national_code' => 'text', 'mobile' => 'tel' ),
				'auto'     => 'verifyMobileNational',
			),
			'profile'         => array(
				'type'     => 'data',
				'requires' => array( 'mobile_national' ),
				'fields'   => array( 'father_name' => 'text', 'birth_date' => 'text' ),
				'auto'     => 'lookupProfile',
			),
			'card'            => array(
				'type'     => 'data',
				'requires' => array( 'mobile_national' ),
				'fields'   => array( 'card_number' => 'text' ),
				'auto'     => 'verifyCardNational',
			),
			'id_card_photo'   => array(
				'type'     => 'file',
				'requires' => array( 'mobile_national' ),
				'files'    => array( 'id_front' => 'image', 'id_back' => 'image' ),
			),
			'selfie'          => array(
				'type'     => 'file',
				'requires' => array( 'id_card_photo' ),
				'files'    => array( 'selfie' => 'image' ),
				'auto'     => 'matchFace',
			),
			'video'           => array(
				'type'     => 'file',
				'requires' => array( 'mobile_national' ),
				'files'    => array( 'video' => 'video' ),
			),
		);
	}

	/**
	 * Steps used by at least one level. Steps outside every level are hidden from users and cannot be submitted.
	 */
	public static function active( array $levels ): array {
		$out = array();
		foreach ( $levels as $lv ) {
			foreach ( (array) ( $lv['steps'] ?? array() ) as $s ) {
				if ( self::exists( (string) $s ) ) {
					$out[ $s ] = true;
				}
			}
		}
		return array_keys( $out );
	}

	/** Requirements of a step, ignoring steps that no level uses. */
	public static function requires( string $step, array $active ): array {
		$def = self::all()[ $step ] ?? null;
		return $def ? array_values( array_intersect( $def['requires'], $active ) ) : array();
	}

	public static function exists( string $step ): bool {
		return isset( self::all()[ $step ] );
	}

	public static function default_levels(): array {
		return array(
			array( 'id' => 1, 'name' => 'سطح ۱', 'steps' => array( 'mobile_national' ) ),
			array( 'id' => 2, 'name' => 'سطح ۲', 'steps' => array( 'mobile_national', 'profile', 'card' ) ),
			array( 'id' => 3, 'name' => 'سطح ۳', 'steps' => array( 'mobile_national', 'profile', 'card', 'id_card_photo', 'selfie', 'video' ) ),
		);
	}

	/**
	 * Highest level id whose every step is approved. 0 when none.
	 *
	 * @param array $levels   list of [id, name, steps[]].
	 * @param array $approved list of approved step codes.
	 */
	public static function achieved_level( array $levels, array $approved ): int {
		$best = 0;
		foreach ( $levels as $lv ) {
			$need = isset( $lv['steps'] ) ? (array) $lv['steps'] : array();
			if ( $need && ! array_diff( $need, $approved ) ) {
				$best = max( $best, (int) $lv['id'] );
			}
		}
		return $best;
	}

	/** Drop unknown step codes and normalise a level list coming from the admin form. */
	public static function sanitize_levels( array $levels ): array {
		$out = array();
		$seen = array();
		foreach ( $levels as $lv ) {
			$id = isset( $lv['id'] ) ? (int) $lv['id'] : 0;
			$name = isset( $lv['name'] ) ? trim( (string) $lv['name'] ) : '';
			$steps = array_values( array_filter( (array) ( $lv['steps'] ?? array() ), array( __CLASS__, 'exists' ) ) );
			if ( $id < 1 || $name === '' || ! $steps || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$out[] = array( 'id' => $id, 'name' => $name, 'steps' => $steps );
		}
		usort( $out, function ( $a, $b ) {
			return $a['id'] <=> $b['id'];
		} );
		return $out;
	}
}
