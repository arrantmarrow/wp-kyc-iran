<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

final class Audit {

	public static function log( string $action, ?int $target_user = null, ?string $step = null ): void {
		global $wpdb;
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$wpdb->insert(
			Db::t( 'audit' ),
			array(
				'actor_id'    => get_current_user_id(),
				'action'      => $action,
				'target_user' => $target_user,
				'step'        => $step,
				'ip'          => $ip,
				'created_at'  => Db::now(),
			)
		);
	}

	public static function recent( int $limit = 100, ?int $target_user = null ): array {
		global $wpdb;
		$t = Db::t( 'audit' );
		if ( $target_user ) {
			return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE target_user = %d ORDER BY id DESC LIMIT %d", $target_user, $limit ) );
		}
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t ORDER BY id DESC LIMIT %d", $limit ) );
	}
}
