<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypted file storage. Files are encrypted with libsodium and given random
 * names, so even if the directory is exposed by a server mistake nothing is readable.
 * Prefer a directory outside the web root: define WPKYC_STORAGE_DIR in wp-config.php.
 */
final class Storage {

	const MAX = array(
		'image' => 8 * 1024 * 1024,
		'video' => 25 * 1024 * 1024,
	);

	const MIMES = array(
		'image' => array( 'image/jpeg' => 'jpg', 'image/png' => 'png' ),
		'video' => array( 'video/mp4' => 'mp4', 'video/webm' => 'webm' ),
	);

	public static function dir(): string {
		if ( defined( 'WPKYC_STORAGE_DIR' ) && WPKYC_STORAGE_DIR ) {
			$dir = rtrim( WPKYC_STORAGE_DIR, '/\\' );
		} else {
			$up  = wp_upload_dir( null, false );
			$dir = $up['basedir'] . '/wpkyc-private';
		}
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! is_file( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
			file_put_contents( $dir . '/index.php', "<?php // silence\n" );
		}
		return $dir;
	}

	/** Validate an uploaded file array. Returns detected mime or WP_Error. */
	public static function check( array $file, string $kind ) {
		if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new \WP_Error( 'file_missing', Lang::t( 'err.file_missing' ) );
		}
		if ( (int) $file['size'] > self::MAX[ $kind ] ) {
			return new \WP_Error( 'file_type', Lang::t( 'err.file_type' ) );
		}
		$mime = '';
		if ( function_exists( 'finfo_open' ) ) {
			$f    = finfo_open( FILEINFO_MIME_TYPE );
			$mime = (string) finfo_file( $f, $file['tmp_name'] );
			finfo_close( $f );
		}
		if ( ! isset( self::MIMES[ $kind ][ $mime ] ) ) {
			return new \WP_Error( 'file_type', Lang::t( 'err.file_type' ) );
		}
		return $mime;
	}

	/** Encrypt and store; replaces an older file for the same user/step/field. */
	public static function save( int $user_id, string $step, string $field, string $tmp, string $mime ): int {
		global $wpdb;
		self::delete_field( $user_id, $step, $field );

		$plain = file_get_contents( $tmp );
		if ( false === $plain ) {
			return 0;
		}
		$name = bin2hex( random_bytes( 16 ) ) . '.bin';
		if ( false === file_put_contents( self::dir() . '/' . $name, Crypto::encrypt( $plain ) ) ) {
			return 0; // disk full or folder not writable: nothing was stored
		}

		$wpdb->insert(
			Db::t( 'files' ),
			array(
				'user_id'    => $user_id,
				'step'       => $step,
				'field'      => $field,
				'path'       => $name,
				'mime'       => $mime,
				'size'       => strlen( $plain ),
				'sha256'     => hash( 'sha256', $plain ),
				'created_at' => Db::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function get( int $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Db::t( 'files' ) . ' WHERE id = %d', $id ) );
	}

	public static function for_user( int $user_id ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Db::t( 'files' ) . ' WHERE user_id = %d ORDER BY id', $user_id ) );
	}

	public static function read( $row ): ?string {
		$p = self::dir() . '/' . basename( $row->path );
		if ( ! is_file( $p ) ) {
			return null;
		}
		return Crypto::decrypt( (string) file_get_contents( $p ) );
	}

	private static function remove_row( $row ): void {
		global $wpdb;
		$p = self::dir() . '/' . basename( $row->path );
		if ( is_file( $p ) ) {
			wp_delete_file( $p );
		}
		$wpdb->delete( Db::t( 'files' ), array( 'id' => (int) $row->id ) );
	}

	public static function delete_field( int $user_id, string $step, string $field ): void {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Db::t( 'files' ) . ' WHERE user_id = %d AND step = %s AND field = %s', $user_id, $step, $field ) );
		foreach ( (array) $rows as $r ) {
			self::remove_row( $r );
		}
	}

	public static function delete_user( int $user_id ): void {
		foreach ( self::for_user( $user_id ) as $r ) {
			self::remove_row( $r );
		}
	}

	/** Delete files of steps approved more than $days ago. Returns number of files removed. */
	public static function purge_old( int $days ): int {
		global $wpdb;
		if ( $days < 1 ) {
			return 0;
		}
		$cut  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT f.* FROM ' . Db::t( 'files' ) . ' f JOIN ' . Db::t( 'steps' ) . " s ON s.user_id = f.user_id AND s.step = f.step WHERE s.status = 'approved' AND s.approved_at < %s",
				$cut
			)
		);
		foreach ( (array) $rows as $r ) {
			self::remove_row( $r );
		}
		return count( (array) $rows );
	}
}
