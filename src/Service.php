<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

/**
 * Core workflow: submit a step, run the provider, review, compute level.
 */
final class Service {

	public static function rows( int $user_id ): array {
		global $wpdb;
		$list = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Db::t( 'steps' ) . ' WHERE user_id = %d', $user_id ) );
		$out  = array();
		foreach ( (array) $list as $r ) {
			$out[ $r->step ] = $r;
		}
		return $out;
	}

	public static function data( $row ): array {
		if ( ! $row || ! $row->data_enc ) {
			return array();
		}
		$json = Crypto::decrypt_text( $row->data_enc );
		$arr  = $json ? json_decode( $json, true ) : array();
		return is_array( $arr ) ? $arr : array();
	}

	public static function level( int $user_id ): int {
		return (int) get_user_meta( $user_id, 'wpkyc_level', true );
	}

	public static function status( int $user_id ): array {
		$rows   = self::rows( $user_id );
		$steps  = array();
		$active = Settings::active_steps();
		foreach ( Steps::all() as $code => $def ) {
			$row    = $rows[ $code ] ?? null;
			$locked = false;
			foreach ( Steps::requires( $code, $active ) as $req ) {
				$r = $rows[ $req ] ?? null;
				if ( ! $r || Steps::REJECTED === $r->status ) {
					$locked = true;
				}
			}
			$steps[ $code ] = array(
				'status' => $row ? $row->status : 'none',
				'reason' => $row ? (string) $row->reject_reason : '',
				'locked' => $locked,
				'active' => in_array( $code, $active, true ),
			);
		}
		return array(
			'level'  => self::level( $user_id ),
			'levels' => Settings::levels(),
			'mobile' => self::account_mobile( $user_id ),
			'steps'  => $steps,
		);
	}

	/**
	 * Mobile number already known from the WordPress account (registered with a phone number).
	 * Returns '' when the account has none, so the form asks for it.
	 */
	public static function account_mobile( int $user_id ): string {
		$src = (string) Settings::get( 'mobile_source' );
		$u   = get_userdata( $user_id );
		$raw = '';
		if ( $u && 'login' === $src ) {
			$raw = (string) $u->user_login;
		} elseif ( $u && 'meta' === $src ) {
			$key = (string) Settings::get( 'mobile_meta_key' );
			$raw = '' !== $key ? (string) get_user_meta( $user_id, $key, true ) : '';
		}
		/** Let other code supply the number: add_filter( 'wpkyc_user_mobile', fn( $m, $uid ) => get_user_meta( $uid, 'billing_phone', true ), 10, 2 ); */
		$raw = (string) apply_filters( 'wpkyc_user_mobile', $raw, $user_id );
		return (string) Validators::mobile( $raw );
	}

	/** After the admin edits the levels: refresh every user's stored level (no SMS for these changes). */
	public static function recompute_all(): void {
		global $wpdb;
		$ids = $wpdb->get_col( 'SELECT DISTINCT user_id FROM ' . Db::t( 'steps' ) );
		Notify::$mute = true;
		try {
			foreach ( (array) $ids as $id ) {
				self::recompute( (int) $id );
			}
		} finally {
			Notify::$mute = false;
		}
	}

	public static function recompute( int $user_id ): int {
		$approved = array();
		foreach ( self::rows( $user_id ) as $code => $r ) {
			if ( Steps::APPROVED === $r->status ) {
				$approved[] = $code;
			}
		}
		$new = Steps::achieved_level( Settings::levels(), $approved );
		$old = self::level( $user_id );
		if ( $new !== $old ) {
			update_user_meta( $user_id, 'wpkyc_level', $new );
			do_action( 'wpkyc_level_changed', $user_id, $new, $old );
		}
		return $new;
	}

	private static function rate_limited( int $user_id ): bool {
		$max = max( 1, (int) Settings::get( 'attempts_hour' ) );
		$key = 'wpkyc_rl_' . $user_id;
		$n   = (int) get_transient( $key );
		if ( $n >= $max ) {
			return true;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return false;
	}

	/**
	 * @param array $input text fields  (field => value)
	 * @param array $files uploaded files ($_FILES style, field => array)
	 * @return array|\WP_Error array( status, reason )
	 */
	public static function submit( int $user_id, string $step, array $input, array $files ) {
		global $wpdb;
		$defs = Steps::all();
		if ( ! isset( $defs[ $step ] ) ) {
			return new \WP_Error( 'unknown_step', Lang::t( 'err.unknown_step' ), array( 'status' => 404 ) );
		}
		$def  = $defs[ $step ];
		$rows = self::rows( $user_id );

		if ( isset( $rows[ $step ] ) && Steps::APPROVED === $rows[ $step ]->status ) {
			return new \WP_Error( 'already', Lang::t( 'err.already' ), array( 'status' => 409 ) );
		}
		$active = Settings::active_steps();
		if ( ! in_array( $step, $active, true ) ) {
			return new \WP_Error( 'inactive', Lang::t( 'err.inactive' ), array( 'status' => 409 ) );
		}
		foreach ( Steps::requires( $step, $active ) as $req ) {
			if ( empty( $rows[ $req ] ) || Steps::REJECTED === $rows[ $req ]->status ) {
				return new \WP_Error( 'locked', Lang::t( 'err.locked' ), array( 'status' => 409 ) );
			}
		}
		$store     = array();
		$hash      = null;
		$provider_args = array();
		$national  = '';
		if ( 'mobile_national' !== $step && isset( $rows['mobile_national'] ) ) {
			$national = (string) ( self::data( $rows['mobile_national'] )['national_code'] ?? '' );
		}

		if ( 'data' === $def['type'] ) {
			switch ( $step ) {
				case 'mobile_national':
					$nc = Validators::national_code( $input['national_code'] ?? '' );
					// A number already on the account always wins over anything the browser sends.
$mo = self::account_mobile( $user_id ) ?: Validators::mobile( $input['mobile'] ?? '' );
					if ( ! $nc ) {
						return new \WP_Error( 'invalid', Lang::t( 'err.invalid_national' ), array( 'status' => 422 ) );
					}
					if ( ! $mo ) {
						return new \WP_Error( 'invalid', Lang::t( 'err.invalid_mobile' ), array( 'status' => 422 ) );
					}
					if ( Otp::required( $user_id, $mo ) && ! Otp::verify( $user_id, $mo, (string) ( $input['otp'] ?? '' ) ) ) {
							return new \WP_Error( 'otp', Lang::t( 'err.otp' ), array( 'status' => 422 ) );
						}
						$hash = Crypto::blind_index( $nc );
					$dup  = $wpdb->get_var(
						$wpdb->prepare(
							'SELECT user_id FROM ' . Db::t( 'steps' ) . " WHERE national_hash = %s AND user_id <> %d AND status IN ('approved','needs_review','pending') LIMIT 1",
							$hash,
							$user_id
						)
					);
					if ( $dup ) {
						return new \WP_Error( 'duplicate', Lang::t( 'err.duplicate' ), array( 'status' => 409 ) );
					}
					$store         = array( 'national_code' => $nc, 'mobile' => $mo );
					$national      = $nc;
					$provider_args = array( $nc, $mo );
					break;
				case 'profile':
					$fn = Validators::person_name( $input['father_name'] ?? '' );
					$bd = Validators::jalali_date( $input['birth_date'] ?? '' );
					if ( ! $fn ) {
						return new \WP_Error( 'invalid', Lang::t( 'err.invalid_name' ), array( 'status' => 422 ) );
					}
					if ( ! $bd ) {
						return new \WP_Error( 'invalid', Lang::t( 'err.invalid_date' ), array( 'status' => 422 ) );
					}
					$store         = array( 'father_name' => $fn, 'birth_date' => $bd );
					$provider_args = array( $national, $fn, $bd );
					break;
				case 'card':
					$cn = Validators::card( $input['card_number'] ?? '' );
					if ( ! $cn ) {
						return new \WP_Error( 'invalid', Lang::t( 'err.invalid_card' ), array( 'status' => 422 ) );
					}
					// Only the masked number is stored; the full number goes to the provider and is discarded.
					$store         = array( 'card_masked' => Validators::mask_card( $cn ) );
					$provider_args = array( $national, $cn );
					break;
			}
		} else {
			$mimes = array();
			foreach ( $def['files'] as $field => $kind ) {
				$mime = Storage::check( $files[ $field ] ?? array(), $kind );
				if ( is_wp_error( $mime ) ) {
					return $mime;
				}
				$mimes[ $field ] = $mime;
			}
			if ( self::rate_limited( $user_id ) ) {
				return new \WP_Error( 'rate', Lang::t( 'err.rate' ), array( 'status' => 429 ) );
			}
			foreach ( $def['files'] as $field => $kind ) {
				if ( ! Storage::save( $user_id, $step, $field, $files[ $field ]['tmp_name'], $mimes[ $field ] ) ) {
					return new \WP_Error( 'storage', Lang::t( 'err.storage' ), array( 'status' => 500 ) );
				}
			}
		}

		if ( 'data' === $def['type'] && self::rate_limited( $user_id ) ) {
			return new \WP_Error( 'rate', Lang::t( 'err.rate' ), array( 'status' => 429 ) );
		}

		$now = Db::now();
		$row = array(
			'status'        => Steps::PENDING,
			'data_enc'      => $store ? Crypto::encrypt_text( wp_json_encode( $store ) ) : null,
			'national_hash' => $hash,
			'reject_reason' => null,
			'provider'      => null,
			'provider_ref'  => null,
			'reviewed_by'   => null,
			'approved_at'   => null,
			'updated_at'    => $now,
		);
		if ( isset( $rows[ $step ] ) ) {
			$wpdb->update( Db::t( 'steps' ), $row, array( 'id' => (int) $rows[ $step ]->id ) );
		} else {
			$wpdb->insert( Db::t( 'steps' ), $row + array( 'user_id' => $user_id, 'step' => $step, 'created_at' => $now ) );
		}

		$result = self::run_provider( $user_id, $step, $def, $provider_args );
		self::apply_result( $user_id, $step, $result );
		$now_status = self::status( $user_id )['steps'][ $step ]['status'];
		/** Fired after a step's status was set. $source: 'auto' (provider / manual queue) or 'admin'. */
		do_action( 'wpkyc_step_changed', $user_id, $step, $now_status, 'auto' );
		self::recompute( $user_id );

		$st = self::status( $user_id )['steps'][ $step ];
		return array(
			'status'  => $st['status'],
			'reason'  => $st['reason'],
			'message' => ! empty( $result['unavailable'] ) ? Lang::t( 'err.provider' ) : Lang::t( 'ui.sent' ),
		);
	}

	private static function run_provider( int $user_id, string $step, array $def, array $args ): array {
		$review = array( 'status' => 'review', 'reason' => '', 'ref' => '', 'provider' => 'manual' );
		if ( empty( $def['auto'] ) ) {
			return $review;
		}
		$p = Settings::provider();
		try {
			if ( 'matchFace' === $def['auto'] ) {
				$res = self::match_face( $user_id, $p );
			} else {
				$res = $p->{ $def['auto'] }( ...$args );
			}
		} catch ( \Throwable $e ) {
			return $review + array( 'unavailable' => true );
		}
		$res['provider'] = $p->id();
		return $res + array( 'reason' => '', 'ref' => '' );
	}

	private static function match_face( int $user_id, Providers\ProviderInterface $p ): array {
		global $wpdb;
		$self = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Db::t( 'files' ) . " WHERE user_id = %d AND field = 'selfie'", $user_id ) );
		$id   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Db::t( 'files' ) . " WHERE user_id = %d AND field = 'id_front'", $user_id ) );
		if ( ! $self || ! $id ) {
			return array( 'status' => 'review', 'reason' => '', 'ref' => '' );
		}
		$a = Storage::read( $self );
		$b = Storage::read( $id );
		if ( null === $a || null === $b ) {
			return array( 'status' => 'review', 'reason' => '', 'ref' => '' );
		}
		$ta = wp_tempnam( 'kyc' );
		$tb = wp_tempnam( 'kyc' );
		try {
			file_put_contents( $ta, $a );
			file_put_contents( $tb, $b );
			return $p->matchFace( $ta, $tb );
		} finally {
			wp_delete_file( $ta );
			wp_delete_file( $tb );
		}
	}

	private static function apply_result( int $user_id, string $step, array $res ): void {
		global $wpdb;
		$map = array(
			'approved' => Steps::APPROVED,
			'rejected' => Steps::REJECTED,
		);
		$status = $map[ $res['status'] ] ?? Steps::NEEDS_REVIEW;
		$wpdb->update(
			Db::t( 'steps' ),
			array(
				'status'        => $status,
				'reject_reason' => Steps::REJECTED === $status ? mb_substr( (string) $res['reason'], 0, 500 ) : null,
				'provider'      => $res['provider'] ?? null,
				'provider_ref'  => $res['ref'] ?? null,
				'approved_at'   => Steps::APPROVED === $status ? Db::now() : null,
				'updated_at'    => Db::now(),
			),
			array( 'user_id' => $user_id, 'step' => $step )
		);
	}

	/** Admin decision. */
	public static function review( int $admin_id, int $user_id, string $step, bool $approve, string $reason = '' ) {
		global $wpdb;
		$rows = self::rows( $user_id );
		if ( empty( $rows[ $step ] ) ) {
			return new \WP_Error( 'unknown_step', Lang::t( 'err.unknown_step' ) );
		}
		$wpdb->update(
			Db::t( 'steps' ),
			array(
				'status'        => $approve ? Steps::APPROVED : Steps::REJECTED,
				'reject_reason' => $approve ? null : mb_substr( $reason, 0, 500 ),
				'reviewed_by'   => $admin_id,
				'provider'      => 'admin',
				'approved_at'   => $approve ? Db::now() : null,
				'updated_at'    => Db::now(),
			),
			array( 'id' => (int) $rows[ $step ]->id )
		);
		Audit::log( $approve ? 'approve' : 'reject', $user_id, $step );
		do_action( 'wpkyc_step_changed', $user_id, $step, $approve ? Steps::APPROVED : Steps::REJECTED, 'admin' );
		self::recompute( $user_id );
		return true;
	}

	/** Remove every KYC record and file of a user. */
	public static function erase_user( int $user_id ): void {
		global $wpdb;
		Storage::delete_user( $user_id );
		$wpdb->delete( Db::t( 'steps' ), array( 'user_id' => $user_id ) );
		delete_user_meta( $user_id, 'wpkyc_level' );
	}
}
