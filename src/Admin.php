<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

final class Admin {

	const CAP = 'manage_kyc';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wpkyc_review', array( __CLASS__, 'handle_review' ) );
		add_action( 'admin_post_wpkyc_levels', array( __CLASS__, 'handle_levels' ) );
		add_action( 'admin_post_wpkyc_settings', array( __CLASS__, 'handle_settings' ) );
		add_action( 'admin_post_wpkyc_ui', array( __CLASS__, 'handle_ui' ) );
		add_action( 'admin_post_wpkyc_file', array( __CLASS__, 'handle_file' ) );
		add_action( 'admin_post_wpkyc_erase', array( __CLASS__, 'handle_erase' ) );
	}

	public static function menu(): void {
		add_menu_page( 'KYC', 'KYC', self::CAP, 'wpkyc', array( __CLASS__, 'page_list' ), 'dashicons-id', 58 );
		add_submenu_page( 'wpkyc', 'Requests', 'Requests', self::CAP, 'wpkyc', array( __CLASS__, 'page_list' ) );
		add_submenu_page( 'wpkyc', 'Levels', 'Levels', self::CAP, 'wpkyc-levels', array( __CLASS__, 'page_levels' ) );
		add_submenu_page( 'wpkyc', 'Appearance', 'Appearance', self::CAP, 'wpkyc-ui', array( __CLASS__, 'page_ui' ) );
		add_submenu_page( 'wpkyc', 'Settings', 'Settings', self::CAP, 'wpkyc-settings', array( __CLASS__, 'page_settings' ) );
		add_submenu_page( 'wpkyc', 'Access log', 'Access log', self::CAP, 'wpkyc-audit', array( __CLASS__, 'page_audit' ) );
	}

	private static function guard( string $nonce_action ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( $nonce_action );
	}

	private static function back( string $page, array $args = array() ): void {
		wp_safe_redirect( add_query_arg( $args + array( 'page' => $page ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ---------- pages ---------- */

	public static function page_list(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Forbidden', 403 );
		}
		if ( isset( $_GET['user'] ) ) {
			self::page_user( (int) $_GET['user'] );
			return;
		}
		global $wpdb;
		$t      = Db::t( 'steps' );
		$filter = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : 'needs_review';
		$allowed = array( 'needs_review', 'approved', 'rejected', 'all' );
		if ( ! in_array( $filter, $allowed, true ) ) {
			$filter = 'needs_review';
		}
		$where = 'all' === $filter ? '1=1' : $wpdb->prepare( 'status = %s', $filter );
		$rows  = $wpdb->get_results( "SELECT user_id, GROUP_CONCAT(step) steps, MAX(updated_at) last FROM $t WHERE $where GROUP BY user_id ORDER BY last DESC LIMIT 200" );

		echo '<div class="wrap"><h1>KYC — Requests</h1><p>';
		foreach ( $allowed as $f ) {
			printf( '<a class="button%s" href="%s">%s</a> ', $f === $filter ? ' button-primary' : '', esc_url( add_query_arg( array( 'page' => 'wpkyc', 'status' => $f ), admin_url( 'admin.php' ) ) ), esc_html( $f ) );
		}
		echo '</p><table class="widefat striped"><thead><tr><th>User</th><th>Level</th><th>Steps</th><th>Updated (UTC)</th><th></th></tr></thead><tbody>';
		foreach ( (array) $rows as $r ) {
			$u = get_userdata( (int) $r->user_id );
			printf(
				'<tr><td>%s</td><td>%d</td><td>%s</td><td>%s</td><td><a class="button" href="%s">Review</a></td></tr>',
				esc_html( $u ? $u->user_login : '#' . $r->user_id ),
				(int) Service::level( (int) $r->user_id ),
				esc_html( (string) $r->steps ),
				esc_html( (string) $r->last ),
				esc_url( add_query_arg( array( 'page' => 'wpkyc', 'user' => (int) $r->user_id ), admin_url( 'admin.php' ) ) )
			);
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="5">Nothing here.</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function page_user( int $uid ): void {
		$u = get_userdata( $uid );
		if ( ! $u ) {
			wp_die( 'User not found' );
		}
		Audit::log( 'view_user', $uid );
		$rows  = Service::rows( $uid );
		$files = Storage::for_user( $uid );

		echo '<div class="wrap"><h1>KYC — ' . esc_html( $u->user_login ) . ' (level ' . (int) Service::level( $uid ) . ')</h1>';
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=wpkyc' ) ) . '">&larr; Back</a></p>';

		foreach ( Steps::all() as $code => $def ) {
			$r = $rows[ $code ] ?? null;
			echo '<div class="card" style="max-width:900px;margin-bottom:12px"><h2>' . esc_html( $code ) . ' — ' . esc_html( $r ? $r->status : 'none' ) . '</h2>';
			if ( $r ) {
				$data = Service::data( $r );
				if ( 'card' === $code ) {
					unset( $data['card_hash'] );
				}
				if ( $data ) {
					echo '<table class="widefat striped" style="max-width:520px">';
					foreach ( $data as $k => $v ) {
						echo '<tr><th>' . esc_html( $k ) . '</th><td dir="ltr">' . esc_html( (string) $v ) . '</td></tr>';
					}
					echo '</table>';
				}
				echo '<p>Provider: ' . esc_html( (string) $r->provider ) . ' ' . esc_html( (string) $r->provider_ref ) . ( $r->reject_reason ? ' — reason: ' . esc_html( $r->reject_reason ) : '' ) . '</p>';
				foreach ( $files as $f ) {
					if ( $f->step === $code ) {
						$url = wp_nonce_url( admin_url( 'admin-post.php?action=wpkyc_file&id=' . (int) $f->id ), 'wpkyc_file_' . (int) $f->id );
						if ( 0 === strpos( $f->mime, 'image/' ) ) {
							echo '<p>' . esc_html( $f->field ) . '<br><img src="' . esc_url( $url ) . '" style="max-width:360px;border:1px solid #ccd"></p>';
						} else {
							echo '<p>' . esc_html( $f->field ) . '<br><video src="' . esc_url( $url ) . '" controls style="max-width:360px"></video></p>';
						}
					}
				}
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'wpkyc_review' );
				echo '<input type="hidden" name="action" value="wpkyc_review"><input type="hidden" name="user" value="' . (int) $uid . '"><input type="hidden" name="step" value="' . esc_attr( $code ) . '">';
				echo '<input type="text" name="reason" placeholder="Reject reason" class="regular-text"> ';
				echo '<button class="button button-primary" name="decision" value="approve">Approve</button> <button class="button" name="decision" value="reject">Reject</button></form>';
			} else {
				echo '<p>Not submitted.</p>';
			}
			echo '</div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'Delete all KYC data of this user?\')">';
		wp_nonce_field( 'wpkyc_erase' );
		echo '<input type="hidden" name="action" value="wpkyc_erase"><input type="hidden" name="user" value="' . (int) $uid . '"><button class="button button-link-delete">Delete all KYC data of this user</button></form></div>';
	}

	public static function page_levels(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Forbidden', 403 );
		}
		$levels = Settings::levels();
		echo '<div class="wrap"><h1>KYC — Levels</h1><p>Each level lists the steps a user must have <b>approved</b>. The user gets the highest level whose steps are all approved. Leave the name empty to delete a level.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wpkyc_levels' );
		echo '<input type="hidden" name="action" value="wpkyc_levels"><table class="widefat striped"><thead><tr><th>ID</th><th>Name</th><th>Steps</th></tr></thead><tbody>';
		$levels[] = array( 'id' => count( $levels ) + 1, 'name' => '', 'steps' => array() );
		foreach ( $levels as $i => $lv ) {
			echo '<tr><td><input type="number" min="1" name="levels[' . (int) $i . '][id]" value="' . (int) $lv['id'] . '" style="width:70px"></td>';
			echo '<td><input type="text" name="levels[' . (int) $i . '][name]" value="' . esc_attr( $lv['name'] ) . '"></td><td>';
			foreach ( Steps::all() as $code => $def ) {
				printf( '<label style="margin-inline-end:12px"><input type="checkbox" name="levels[%d][steps][]" value="%s"%s> %s</label>', (int) $i, esc_attr( $code ), checked( in_array( $code, $lv['steps'], true ), true, false ), esc_html( $code ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p><button class="button button-primary">Save levels</button></p></form></div>';
	}

	public static function page_settings(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Forbidden', 403 );
		}
		$s = Settings::all();
		echo '<div class="wrap"><h1>KYC — Settings</h1><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wpkyc_settings' );
		echo '<input type="hidden" name="action" value="wpkyc_settings"><table class="form-table">';
		echo '<tr><th>Provider</th><td><select name="provider">';
		foreach ( Settings::providers() as $id => $p ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $id ), selected( $s['provider'], $id, false ), esc_html( $p->label() ) );
		}
		echo '</select><p class="description">"Manual" sends every step to the admin queue. "Mock" is for testing only — never use it on a live site.</p></td></tr>';
		echo '<tr><th>Keep documents (days after approval)</th><td><input type="number" min="0" name="retention_days" value="' . (int) $s['retention_days'] . '"><p class="description">0 = keep forever.</p></td></tr>';
		echo '<tr><th>Max submissions per user per hour</th><td><input type="number" min="1" name="attempts_hour" value="' . (int) $s['attempts_hour'] . '"></td></tr>';
		echo '</table><p><button class="button button-primary">Save</button></p></form>';
		echo '<p>Storage folder: <code>' . esc_html( Storage::dir() ) . '</code></p></div>';
	}

	public static function page_ui(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Forbidden', 403 );
		}
		$u = Settings::ui();
		echo '<div class="wrap"><h1>KYC — Appearance</h1><p>Colors, font and shape of the <code>[kyc_form]</code> shown to users.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wpkyc_ui' );
		echo '<input type="hidden" name="action" value="wpkyc_ui"><table class="form-table">';
		$colors = array( 'primary' => 'Main color (buttons)', 'bg' => 'Card background', 'text' => 'Text color', 'border' => 'Border color' );
		foreach ( $colors as $k => $label ) {
			printf( '<tr><th>%s</th><td><input type="color" name="ui[%s]" value="%s"></td></tr>', esc_html( $label ), esc_attr( $k ), esc_attr( $u[ $k ] ) );
		}
		printf( '<tr><th>Corner roundness (px)</th><td><input type="number" min="0" max="30" name="ui[radius]" value="%d"></td></tr>', (int) $u['radius'] );
		printf( '<tr><th>Form width (px)</th><td><input type="number" min="320" max="1200" name="ui[width]" value="%d"></td></tr>', (int) $u['width'] );
		echo '<tr><th>Font</th><td><select name="ui[font]">';
		foreach ( Settings::font_choices() as $id => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $id ), selected( $u['font'], $id, false ), esc_html( $label ) );
		}
		printf( '</select> <input type="text" name="ui[font_custom]" value="%s" placeholder="Vazirmatn, Tahoma, sans-serif" class="regular-text" dir="ltr"><p class="description">Custom option: write a font-family list. The font must already be loaded by your theme.</p></td></tr>', esc_attr( $u['font_custom'] ) );
		echo '</table><p><button class="button button-primary">Save appearance</button> <button class="button" name="reset" value="1">Reset to default</button></p></form>';
		echo '<h2>Preview</h2><div class="wpkyc" style="' . esc_attr( Settings::ui_style() ) . '"><section class="wpkyc-step wpkyc-needs_review"><h3>' . esc_html( Lang::t( 'step.card' ) ) . ' <span class="wpkyc-pill">' . esc_html( Lang::t( 'status.needs_review' ) ) . '</span></h3><form class="wpkyc-form" onsubmit="return false"><label>' . esc_html( Lang::t( 'field.card_number' ) ) . '<input type="text" dir="ltr"></label><button>' . esc_html( Lang::t( 'ui.submit' ) ) . '</button></form></section></div>';
		wp_enqueue_style( 'wpkyc', WPKYC_URL . 'assets/kyc.css', array(), WPKYC_VERSION );
		echo '</div>';
	}

	public static function page_audit(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Forbidden', 403 );
		}
		echo '<div class="wrap"><h1>KYC — Access log</h1><table class="widefat striped"><thead><tr><th>Time (UTC)</th><th>Admin</th><th>Action</th><th>User</th><th>Step</th><th>IP</th></tr></thead><tbody>';
		foreach ( Audit::recent( 200 ) as $a ) {
			$actor  = get_userdata( (int) $a->actor_id );
			$target = $a->target_user ? get_userdata( (int) $a->target_user ) : null;
			printf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( $a->created_at ), esc_html( $actor ? $actor->user_login : '#' . $a->actor_id ), esc_html( $a->action ), esc_html( $target ? $target->user_login : '' ), esc_html( (string) $a->step ), esc_html( (string) $a->ip ) );
		}
		echo '</tbody></table></div>';
	}

	/* ---------- handlers ---------- */

	public static function handle_review(): void {
		self::guard( 'wpkyc_review' );
		$uid  = (int) ( $_POST['user'] ?? 0 );
		$step = sanitize_key( $_POST['step'] ?? '' );
		$ok   = ( $_POST['decision'] ?? '' ) === 'approve';
		$why  = sanitize_text_field( wp_unslash( $_POST['reason'] ?? '' ) );
		if ( Steps::exists( $step ) && $uid ) {
			Service::review( get_current_user_id(), $uid, $step, $ok, $why );
		}
		self::back( 'wpkyc', array( 'user' => $uid ) );
	}

	public static function handle_levels(): void {
		self::guard( 'wpkyc_levels' );
		$in = isset( $_POST['levels'] ) ? (array) wp_unslash( $_POST['levels'] ) : array();
		foreach ( $in as $k => $row ) {
			if ( is_array( $row ) && isset( $row['name'] ) ) {
				$in[ $k ]['name'] = sanitize_text_field( (string) $row['name'] );
			}
		}
		$lv = Steps::sanitize_levels( $in );
		if ( $lv ) {
			update_option( 'wpkyc_levels', $lv );
		}
		self::back( 'wpkyc-levels' );
	}

	public static function handle_settings(): void {
		self::guard( 'wpkyc_settings' );
		$ids = array_keys( Settings::providers() );
		$p   = sanitize_key( $_POST['provider'] ?? 'manual' );
		update_option(
			'wpkyc_settings',
			array_merge(
				Settings::all(),
				array(
					'provider'       => in_array( $p, $ids, true ) ? $p : 'manual',
					'retention_days' => max( 0, (int) ( $_POST['retention_days'] ?? 90 ) ),
					'attempts_hour'  => max( 1, (int) ( $_POST['attempts_hour'] ?? 5 ) ),
				)
			)
		);
		self::back( 'wpkyc-settings' );
	}

	public static function handle_ui(): void {
		self::guard( 'wpkyc_ui' );
		$in = ! empty( $_POST['reset'] ) ? array() : (array) wp_unslash( $_POST['ui'] ?? array() );
		update_option( 'wpkyc_settings', array_merge( Settings::all(), array( 'ui' => Settings::sanitize_ui( $in ) ) ) );
		self::back( 'wpkyc-ui' );
	}

	public static function handle_file(): void {
		$id = (int) ( $_GET['id'] ?? 0 );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( 'wpkyc_file_' . $id );
		$row = Storage::get( $id );
		if ( ! $row ) {
			wp_die( 'Not found', 404 );
		}
		$bytes = Storage::read( $row );
		if ( null === $bytes ) {
			wp_die( 'File unreadable', 404 );
		}
		Audit::log( 'view_file', (int) $row->user_id, $row->step );
		nocache_headers();
		header( 'Content-Type: ' . $row->mime );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: inline; filename="kyc-' . (int) $row->id . '"' );
		header( 'Content-Length: ' . strlen( $bytes ) );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	public static function handle_erase(): void {
		self::guard( 'wpkyc_erase' );
		$uid = (int) ( $_POST['user'] ?? 0 );
		if ( $uid ) {
			Service::erase_user( $uid );
			Audit::log( 'erase_user', $uid );
		}
		self::back( 'wpkyc' );
	}
}
