<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

final class Db {

	public static function t( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'wpkyc_' . $name;
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		dbDelta( 'CREATE TABLE ' . self::t( 'steps' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			step varchar(32) NOT NULL,
			status varchar(16) NOT NULL DEFAULT 'pending',
			data_enc longtext NULL,
			national_hash char(64) NULL,
			reject_reason text NULL,
			provider varchar(32) NULL,
			provider_ref varchar(64) NULL,
			reviewed_by bigint(20) unsigned NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			approved_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY user_step (user_id,step),
			KEY national_hash (national_hash),
			KEY status (status)
		) $c;" );

		dbDelta( 'CREATE TABLE ' . self::t( 'files' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			step varchar(32) NOT NULL,
			field varchar(32) NOT NULL,
			path varchar(255) NOT NULL,
			mime varchar(64) NOT NULL,
			size bigint(20) unsigned NOT NULL,
			sha256 char(64) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_step (user_id,step)
		) $c;" );

		dbDelta( 'CREATE TABLE ' . self::t( 'audit' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			actor_id bigint(20) unsigned NOT NULL,
			action varchar(32) NOT NULL,
			target_user bigint(20) unsigned NULL,
			step varchar(32) NULL,
			ip varchar(45) NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY target_user (target_user)
		) $c;" );

		add_option( 'wpkyc_levels', Steps::default_levels() );
		add_option( 'wpkyc_settings', Settings::defaults() );

		$role = get_role( 'administrator' );
		if ( $role ) {
			$role->add_cap( 'manage_kyc' );
		}
		if ( ! wp_next_scheduled( 'wpkyc_daily' ) ) {
			wp_schedule_event( time() + 3600, 'daily', 'wpkyc_daily' );
		}
		update_option( 'wpkyc_db_version', WPKYC_VERSION );
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'wpkyc_daily' );
	}

	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
