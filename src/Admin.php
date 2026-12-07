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
		add_action( 'admin_post_wpkyc_help', array( __CLASS__, 'handle_help' ) );
		add_action( 'admin_post_wpkyc_sms', array( __CLASS__, 'handle_sms' ) );
		add_action( 'admin_post_wpkyc_ui', array( __CLASS__, 'handle_ui' ) );
		add_action( 'admin_post_wpkyc_file', array( __CLASS__, 'handle_file' ) );
		add_action( 'admin_post_wpkyc_erase', array( __CLASS__, 'handle_erase' ) );
	}

	public static function menu(): void {
		add_menu_page( self::x( 'احراز هویت', 'KYC' ), self::x( 'احراز هویت', 'KYC' ), self::CAP, 'wpkyc', array( __CLASS__, 'page_list' ), 'dashicons-id', 58 );
		add_submenu_page( 'wpkyc', self::x( 'درخواست‌ها', 'Requests' ), self::x( 'درخواست‌ها', 'Requests' ), self::CAP, 'wpkyc', array( __CLASS__, 'page_list' ) );
		add_submenu_page( 'wpkyc', self::x( 'سطوح', 'Levels' ), self::x( 'سطوح', 'Levels' ), self::CAP, 'wpkyc-levels', array( __CLASS__, 'page_levels' ) );
		add_submenu_page( 'wpkyc', self::x( 'متن مراحل', 'Step texts' ), self::x( 'متن مراحل', 'Step texts' ), self::CAP, 'wpkyc-help', array( __CLASS__, 'page_help' ) );
		add_submenu_page( 'wpkyc', self::x( 'ظاهر', 'Appearance' ), self::x( 'ظاهر', 'Appearance' ), self::CAP, 'wpkyc-ui', array( __CLASS__, 'page_ui' ) );
		add_submenu_page( 'wpkyc', self::x( 'تنظیمات', 'Settings' ), self::x( 'تنظیمات', 'Settings' ), self::CAP, 'wpkyc-settings', array( __CLASS__, 'page_settings' ) );
		add_submenu_page( 'wpkyc', self::x( 'پیامک', 'SMS' ), self::x( 'پیامک', 'SMS' ), self::CAP, 'wpkyc-sms', array( __CLASS__, 'page_sms' ) );
		add_submenu_page( 'wpkyc', self::x( 'گزارش دسترسی', 'Access log' ), self::x( 'گزارش دسترسی', 'Access log' ), self::CAP, 'wpkyc-audit', array( __CLASS__, 'page_audit' ) );
	}

	private static function guard( string $nonce_action ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( self::x( 'دسترسی ندارید.', 'Forbidden' ), 403 );
		}
		check_admin_referer( $nonce_action );
	}

	/** "card,selfie" -> "کارت بانکی، عکس سلفی…" */
	private static function step_names( string $csv ): string {
		$names = array();
		foreach ( array_filter( explode( ',', $csv ) ) as $code ) {
			$names[] = Steps::exists( $code ) ? Lang::t( 'step.' . $code ) : $code;
		}
		return implode( self::x( '، ', ', ' ), $names );
	}

	private static function field_name( string $k ): string {
		$t = Lang::t( 'field.' . $k );
		return 'field.' . $k === $t ? $k : $t;
	}

	private static function dir(): string {
		return Lang::is_fa() ? ' dir="rtl"' : '';
	}

	private static function x( string $fa, string $en ): string {
		return Lang::is_fa() ? $fa : $en;
	}

	private static function filter_label( string $f ): string {
		$m = array(
			'needs_review' => self::x( 'در انتظار بررسی', 'needs_review' ),
			'approved'     => self::x( 'تأیید شده', 'approved' ),
			'rejected'     => self::x( 'رد شده', 'rejected' ),
			'all'          => self::x( 'همه', 'all' ),
		);
		return $m[ $f ] ?? $f;
	}

	private static function action_label( string $a ): string {
		$m = array(
			'view_user'  => self::x( 'مشاهده‌ی کاربر', 'view_user' ),
			'view_file'  => self::x( 'مشاهده‌ی فایل', 'view_file' ),
			'approve'    => self::x( 'تأیید', 'approve' ),
			'reject'     => self::x( 'رد', 'reject' ),
			'erase_user' => self::x( 'حذف اطلاعات کاربر', 'erase_user' ),
		);
		return $m[ $a ] ?? $a;
	}

	private static function back( string $page, array $args = array() ): void {
		wp_safe_redirect( add_query_arg( $args + array( 'page' => $page ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ---------- pages ---------- */

	public static function page_list(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( self::x( 'دسترسی ندارید.', 'Forbidden' ), 403 );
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

		echo '<div class="wrap"' . self::dir() . '><h1>' . self::x( 'احراز هویت', 'KYC' ) . ' — ' . self::x( 'درخواست‌ها', 'Requests' ) . '</h1><p>';
		foreach ( $allowed as $f ) {
			printf( '<a class="button%s" href="%s">%s</a> ', $f === $filter ? ' button-primary' : '', esc_url( add_query_arg( array( 'page' => 'wpkyc', 'status' => $f ), admin_url( 'admin.php' ) ) ), esc_html( self::filter_label( $f ) ) );
		}
		echo '</p><table class="widefat striped"><thead><tr><th>' . self::x( 'کاربر', 'User' ) . '</th><th>' . self::x( 'سطح', 'Level' ) . '</th><th>' . self::x( 'مراحل', 'Steps' ) . '</th><th>' . self::x( 'آخرین تغییر (UTC)', 'Updated (UTC)' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( (array) $rows as $r ) {
			$u = get_userdata( (int) $r->user_id );
			printf(
				'<tr><td>%s</td><td>%d</td><td>%s</td><td>%s</td><td><a class="button" href="%s">' . self::x( 'بررسی', 'Review' ) . '</a></td></tr>',
				esc_html( $u ? $u->user_login : '#' . $r->user_id ),
				(int) Service::level( (int) $r->user_id ),
				esc_html( self::step_names( (string) $r->steps ) ),
				esc_html( (string) $r->last ),
				esc_url( add_query_arg( array( 'page' => 'wpkyc', 'user' => (int) $r->user_id ), admin_url( 'admin.php' ) ) )
			);
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="5">' . self::x( 'موردی نیست.', 'Nothing here.' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function page_user( int $uid ): void {
		$u = get_userdata( $uid );
		if ( ! $u ) {
			wp_die( self::x( 'کاربر پیدا نشد.', 'User not found' ) );
		}
		Audit::log( 'view_user', $uid );
		$rows  = Service::rows( $uid );
		$files = Storage::for_user( $uid );

		echo '<div class="wrap"' . self::dir() . '><h1>' . esc_html( self::x( 'احراز هویت', 'KYC' ) ) . ' — ' . esc_html( $u->user_login ) . ' (' . self::x( 'سطح', 'level' ) . ' ' . (int) Service::level( $uid ) . ')</h1>';
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=wpkyc' ) ) . '">' . self::x( 'بازگشت', 'Back' ) . '</a></p>';

		foreach ( Steps::all() as $code => $def ) {
			$r = $rows[ $code ] ?? null;
			echo '<div class="card" style="max-width:900px;margin-bottom:12px"><h2>' . esc_html( Lang::t( 'step.' . $code ) ) . ' — ' . esc_html( Lang::t( 'status.' . ( $r ? $r->status : 'none' ) ) ) . '</h2>';
			if ( $r ) {
				$data = Service::data( $r );
				if ( 'card' === $code ) {
					unset( $data['card_hash'] );
				}
				if ( $data ) {
					echo '<table class="widefat striped" style="max-width:520px">';
					foreach ( $data as $k => $v ) {
						echo '<tr><th>' . esc_html( self::field_name( (string) $k ) ) . '</th><td dir="ltr">' . esc_html( (string) $v ) . '</td></tr>';
					}
					echo '</table>';
				}
				echo '<p>' . self::x( 'سرویس‌دهنده', 'Provider' ) . ': ' . esc_html( (string) $r->provider ) . ' ' . esc_html( (string) $r->provider_ref ) . ( $r->reject_reason ? ' — ' . self::x( 'دلیل', 'reason' ) . ': ' . esc_html( $r->reject_reason ) : '' ) . '</p>';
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
				echo '<input type="text" name="reason" placeholder="' . self::x( 'دلیل رد', 'Reject reason' ) . '" class="regular-text"> ';
				echo '<button class="button button-primary" name="decision" value="approve">' . self::x( 'تأیید', 'Approve' ) . '</button> <button class="button" name="decision" value="reject">' . self::x( 'رد', 'Reject' ) . '</button></form>';
			} else {
				echo '<p>' . self::x( 'ارسال نشده.', 'Not submitted.' ) . '</p>';
			}
			echo '</div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'' . esc_js( self::x( 'همه‌ی اطلاعات احراز هویت این کاربر پاک شود؟', 'Delete all KYC data of this user?' ) ) . '\')">';
		wp_nonce_field( 'wpkyc_erase' );
		echo '<input type="hidden" name="action" value="wpkyc_erase"><input type="hidden" name="user" value="' . (int) $uid . '"><button class="button button-link-delete">' . self::x( 'حذف همه‌ی اطلاعات احراز هویت این کاربر', 'Delete all KYC data of this user' ) . '</button></form></div>';
	}

	public static function page_levels(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( self::x( 'دسترسی ندارید.', 'Forbidden' ), 403 );
		}
		$levels = Settings::levels();
		echo '<div class="wrap"' . self::dir() . '><h1>' . self::x( 'احراز هویت', 'KYC' ) . ' — ' . self::x( 'سطوح', 'Levels' ) . '</h1><p>' . self::x( 'برای هر سطح، مراحلی را که باید <b>تأیید شده</b> باشند انتخاب کنید. کاربر بالاترین سطحی را می‌گیرد که همه‌ی مراحلش تأیید شده باشد. برای حذف یک سطح، نامش را خالی بگذارید. مرحله‌ای که در هیچ سطحی نباشد به کاربران نشان داده نمی‌شود، پس عکس سلفی و ویدیوی سلفی را جدا یا با هم انتخاب کنید.', 'Each level lists the steps a user must have <b>approved</b>. The user gets the highest level whose steps are all approved. Leave the name empty to delete a level. A step that is in no level is hidden from users, so pick selfie photo and selfie video separately or together.' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wpkyc_levels' );
		echo '<input type="hidden" name="action" value="wpkyc_levels"><table class="widefat striped"><thead><tr><th>' . self::x( 'شماره', 'ID' ) . '</th><th>' . self::x( 'نام', 'Name' ) . '</th><th>' . self::x( 'مراحل', 'Steps' ) . '</th></tr></thead><tbody>';
		$next     = $levels ? max( array_map( function ( $l ) {
				return (int) $l['id'];
			}, $levels ) ) + 1 : 1;
		$levels[] = array( 'id' => $next, 'name' => '', 'steps' => array() );
		foreach ( $levels as $i => $lv ) {
			echo '<tr><td><input type="number" min="1" name="levels[' . (int) $i . '][id]" value="' . (int) $lv['id'] . '" style="width:70px"></td>';
			echo '<td><input type="text" name="levels[' . (int) $i . '][name]" value="' . esc_attr( $lv['name'] ) . '"></td><td>';
			foreach ( Steps::all() as $code => $def ) {
				printf( '<label style="margin-inline-end:12px"><input type="checkbox" name="levels[%d][steps][]" value="%s"%s> %s</label>', (int) $i, esc_attr( $code ), checked( in_array( $code, $lv['steps'], true ), true, false ), esc_html( Lang::t( 'step.' . $code ) ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p><button class="button button-primary">' . self::x( 'ذخیره‌ی سطوح', 'Save levels' ) . '</button></p></form></div>';
	}

	public static function page_settings(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( self::x( 'دسترسی ندارید.', 'Forbidden' ), 403 );
		}
		$s = Settings::all();
		echo '<div class="wrap"' . self::dir() . '><h1>' . self::x( 'احراز هویت', 'KYC' ) . ' — ' . self::x( 'تنظیمات', 'Settings' ) . '</h1><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wpkyc_settings' );
		echo '<input type="hidden" name="action" value="wpkyc_settings"><table class="form-table">';
		echo '<tr><th>' . self::x( 'سرویس‌دهنده', 'Provider' ) . '</th><td><select name="provider">';
		foreach ( Settings::providers() as $id => $p ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $id ), selected( $s['provider'], $id, false ), esc_html( $p->label() ) );
		}
		echo '</select><p class="description">' . self::x( '«فقط بررسی دستی» همه‌ی مراحل را به صف ادمین می‌فرستد. «آزمایشی» فقط برای تست است و هرگز در سایت واقعی استفاده نشود.', 'Manual sends every step to the admin queue. Mock is for testing only - never use it on a live site.' ) . '</p></td></tr>';
		echo '<tr><th>' . self::x( 'نگهداری مدارک (روز پس از تأیید)', 'Keep documents (days after approval)' ) . '</th><td><input type="number" min="0" name="retention_days" value="' . (int) $s['retention_days'] . '"><p class="description">' . self::x( '۰ یعنی همیشه نگه داشته شود.', '0 = keep forever.' ) . '</p></td></tr>';
		echo '<tr><th>' . self::x( 'حداکثر ارسال هر کاربر در هر ساعت', 'Max submissions per user per hour' ) . '</th><td><input type="number" min="1" name="attempts_hour" value="' . (int) $s['attempts_hour'] . '"></td></tr>';
		echo '<tr><th>' . self::x( 'حداقل سطح برای پرداخت', 'Minimum level for checkout' ) . '</th><td><select name="checkout_min_level"><option value="0">' . esc_html( self::x( 'غیرفعال (بدون شرط)', 'Off (no requirement)' ) ) . '</option>';
		foreach ( Settings::levels() as $lv ) {
			printf( '<option value="%d"%s>%s</option>', (int) $lv['id'], selected( (int) $s['checkout_min_level'], (int) $lv['id'], false ), esc_html( sprintf( self::x( 'سطح %1$d — %2$s', 'Level %1$d — %2$s' ), (int) $lv['id'], $lv['name'] ) ) );
		}
		echo '</select><p class="description">' . self::x( 'کاربری که به این سطح نرسیده باشد در ووکامرس به صفحه‌ی پرداخت راه نمی‌یابد و به صفحه‌ی احراز هویت فرستاده می‌شود.', 'Users below this level cannot reach WooCommerce payment and are sent to the KYC page.' ) . '</p></td></tr>';
		echo '<tr><th>' . self::x( 'صفحه‌ی احراز هویت', 'KYC page' ) . '</th><td>';
		wp_dropdown_pages( array( 'name' => 'kyc_page_id', 'selected' => (int) $s['kyc_page_id'], 'show_option_none' => self::x( '— انتخاب کنید —', '— choose —' ), 'option_none_value' => 0 ) );
		echo '<p class="description">' . self::x( 'برگه‌ای که شورت‌کد [kyc_form] در آن است.', 'The page that contains the [kyc_form] shortcode.' ) . '</p></td></tr>';
		$ms = (string) $s['mobile_source'];
		echo '<tr><th>' . self::x( 'شماره موبایل', 'Mobile number' ) . '</th><td><select name="mobile_source">';
		foreach ( array(
			'ask'   => self::x( 'از کاربر پرسیده شود', 'Ask the user' ),
			'login' => self::x( 'نام کاربری حساب (ثبت‌نام با موبایل)', 'Account username (sign-up by phone)' ),
			'meta'  => self::x( 'یک فیلد از اطلاعات کاربر', 'A user meta field' ),
		) as $k => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $ms, $k, false ), esc_html( $label ) );
		}
		echo '</select> <input type="text" name="mobile_meta_key" value="' . esc_attr( (string) $s['mobile_meta_key'] ) . '" placeholder="billing_phone" class="regular-text" dir="ltr"><p class="description">' . self::x( 'اگر کاربر با شماره موبایل ثبت‌نام کرده، همان شماره در احراز هویت ثابت می‌شود و دوباره پرسیده نمی‌شود. اگر شماره‌ی حساب معتبر نباشد، از کاربر پرسیده می‌شود.', 'If users sign up with a phone number, that number is used as-is and never asked again. If the account has no valid number, the user is asked.' ) . '</p></td></tr>';
		echo '<tr><th>' . self::x( 'زبان', 'Language' ) . '</th><td><select name="language"><option value="fa"' . selected( Lang::is_fa(), true, false ) . '>فارسی</option><option value="en"' . selected( Lang::is_fa(), false, false ) . '>English</option></select><p class="description">' . self::x( 'زبان فرم کاربران و صفحه‌های مدیریت.', 'Language of the user form and the admin pages.' ) . '</p></td></tr>';
		echo '</table><p><button class="button button-primary">' . self::x( 'ذخیره', 'Save' ) . '</button></p></form>';
		echo '<p>' . self::x( 'پوشه‌ی ذخیره‌ی مدارک', 'Storage folder' ) . ': <code>' . esc_html( Storage::dir() ) . '</code></p></div>';
	}

	public static function page_sms(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( self::x( 'دسترسی ندارید.', 'Forbidden' ), 403 );
		}
		$s = Settings::all();
		echo '<div class="wrap"' . self::dir() . '><h1>' . esc_html( self::x( 'احراز هویت', 'KYC' ) ) . ' — ' . esc_html( self::x( 'پیامک', 'SMS' ) ) . '</h1>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wpkyc_sms' );
		echo '<input type="hidden" name="action" value="wpkyc_sms"><table class="form-table">';
		echo '<tr><th>' . esc_html( self::x( 'سرویس پیامک', 'SMS service' ) ) . '</th><td><select name="sms_driver">';
		foreach ( array(
			'none'      => self::x( 'غیرفعال', 'Off' ),
			'kavenegar' => self::x( 'کاوه‌نگار', 'Kavenegar' ),
			'log'       => self::x( 'آزمایشی (فقط ثبت در سایت، ارسال نمی‌شود)', 'Test (logged here only, nothing is sent)' ),
		) as $k => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( (string) $s['sms_driver'], $k, false ), esc_html( $label ) );
		}
		echo '</select><p class="description">' . esc_html( self::x( 'درگاه دیگری دارید؟ با فیلتر wpkyc_sms_send وصلش کنید (README).', 'Another gateway? Connect it with the wpkyc_sms_send filter (README).' ) ) . '</p></td></tr>';
		$const = defined( 'WPKYC_SMS_KEY' );
		echo '<tr><th>' . esc_html( self::x( 'کلید API', 'API key' ) ) . '</th><td>';
		if ( $const ) {
			echo '<code>WPKYC_SMS_KEY</code> ' . esc_html( self::x( '(از wp-config.php خوانده می‌شود)', '(read from wp-config.php)' ) );
		} else {
			echo '<input type="password" name="sms_api_key" value="" autocomplete="new-password" class="regular-text" dir="ltr" placeholder="' . esc_attr( '' !== (string) $s['sms_api_key'] ? self::x( 'ذخیره شده — برای تغییر، مقدار جدید بنویسید', 'Saved — type a new value to change' ) : '' ) . '">';
		}
		echo '<p class="description">' . esc_html( self::x( 'بهتر است کلید را در wp-config.php با define( \'WPKYC_SMS_KEY\', \'...\' ) بگذارید.', 'Better: put the key in wp-config.php with define( \'WPKYC_SMS_KEY\', \'...\' ).' ) ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html( self::x( 'شماره‌ی خط ارسال‌کننده', 'Sender line' ) ) . '</th><td><input type="text" name="sms_sender" value="' . esc_attr( (string) $s['sms_sender'] ) . '" class="regular-text" dir="ltr"></td></tr>';
		echo '<tr><th>' . esc_html( self::x( 'شماره‌ی موبایل ادمین‌ها', 'Admin mobile numbers' ) ) . '</th><td><input type="text" name="sms_admin_mobiles" value="' . esc_attr( (string) $s['sms_admin_mobiles'] ) . '" class="large-text" dir="ltr" placeholder="09120000000, 09130000000"><p class="description">' . esc_html( self::x( 'با ویرگول جدا کنید. اعلان‌های ادمین به این شماره‌ها می‌رود.', 'Comma separated. Admin notifications go to these numbers.' ) ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html( self::x( 'کد تأیید موبایل (OTP)', 'Mobile code (OTP)' ) ) . '</th><td><label><input type="checkbox" name="otp_enabled" value="1"' . checked( ! empty( $s['otp_enabled'] ), true, false ) . '> ' . esc_html( self::x( 'برای تأیید موبایل، کد پیامکی لازم باشد', 'Require an SMS code to verify the mobile' ) ) . '</label><br><label><input type="checkbox" name="otp_skip_account" value="1"' . checked( ! empty( $s['otp_skip_account'] ), true, false ) . '> ' . esc_html( self::x( 'اگر شماره از حساب کاربری آمده، کد لازم نباشد', 'No code when the number comes from the account' ) ) . '</label><p class="description">' . esc_html( self::x( 'فقط وقتی کار می‌کند که سرویس پیامک فعال باشد.', 'Works only while an SMS service is on.' ) ) . '</p></td></tr>';
		echo '</table><h2>' . esc_html( self::x( 'متن پیامک‌ها', 'SMS texts' ) ) . '</h2><p>' . esc_html( self::x( 'جاهای خالی: {code} {name} {user} {level} {level_name} {step} {reason}. متن خالی یعنی آن پیامک فرستاده نشود.', 'Placeholders: {code} {name} {user} {level} {level_name} {step} {reason}. An empty text means that SMS is not sent.' ) ) . '</p><table class="form-table">';
		$labels = array(
			'otp'           => self::x( 'کد تأیید (به کاربر)', 'Code (to the user)' ),
			'user_level'    => self::x( 'ارتقای سطح (به کاربر)', 'Level reached (to the user)' ),
			'user_rejected' => self::x( 'رد شدن مرحله (به کاربر)', 'Step rejected (to the user)' ),
			'admin_new'     => self::x( 'درخواست جدید (به ادمین)', 'New request (to admins)' ),
			'admin_level'   => self::x( 'ارتقای سطح کاربر (به ادمین)', 'User reached a level (to admins)' ),
		);
		foreach ( $labels as $k => $label ) {
			printf( '<tr><th><label for="wpkyc-tpl-%1$s">%2$s</label></th><td><textarea id="wpkyc-tpl-%1$s" name="sms_tpl[%1$s]" rows="2" maxlength="300" class="large-text">%3$s</textarea>', esc_attr( $k ), esc_html( $label ), esc_textarea( Settings::sms_tpl( $k ) ) );
			$kn = Sms::template( $k );
			echo '<details style="margin-top:8px"' . ( '' !== $kn['template'] ? ' open' : '' ) . '><summary>' . esc_html( self::x( 'قالب کاوه‌نگار (verify/lookup)', 'Kavenegar template (verify/lookup)' ) ) . '</summary>';
			echo '<p><input type="text" name="sms_kn[' . esc_attr( $k ) . '][template]" value="' . esc_attr( $kn['template'] ) . '" class="regular-text" dir="ltr" placeholder="' . esc_attr( self::x( 'نام قالب', 'template name' ) ) . '"></p>';
			$hints = array( 'token' => '%token', 'token2' => '%token2', 'token3' => '%token3', 'token10' => '%token10', 'token20' => '%token20' );
			foreach ( $hints as $tk => $ph ) {
				echo '<p style="display:flex;gap:8px;align-items:center;margin:4px 0"><code style="min-width:70px">' . esc_html( $ph ) . '</code><input type="text" name="sms_kn[' . esc_attr( $k ) . '][' . esc_attr( $tk ) . ']" value="' . esc_attr( $kn[ $tk ] ) . '" class="regular-text" dir="rtl" placeholder="' . esc_attr( self::x( 'مثلاً {code} یا {name}', 'e.g. {code} or {name}' ) ) . '"></p>';
			}
			echo '</details></td></tr>';
		}
		echo '</table><p class="description">' . esc_html( self::x( 'اگر نام قالب کاوه‌نگار را بنویسید، با سرویس کاوه‌نگار آن پیام با قالب (verify/lookup) و توکن‌های بالا فرستاده می‌شود و متن آزاد بی‌اثر است. %token اجباری است و در %token و %token2 و %token3 فاصله مجاز نیست (به نیم‌فاصله تبدیل می‌شود).', 'If you enter a Kavenegar template name, with the Kavenegar service the message is sent through that template (verify/lookup) with the tokens above, and the free text is ignored. %token is required; %token, %token2 and %token3 may not contain spaces (they become half-spaces).' ) ) . '</p><p><button class="button button-primary">' . esc_html( self::x( 'ذخیره', 'Save' ) ) . '</button></p></form>';
		if ( 'log' === Settings::get( 'sms_driver' ) ) {
			echo '<h2>' . esc_html( self::x( 'پیامک‌های ثبت‌شده (آزمایشی)', 'Logged SMS (test)' ) ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html( self::x( 'زمان (UTC)', 'Time (UTC)' ) ) . '</th><th>' . esc_html( self::x( 'شماره', 'Number' ) ) . '</th><th>' . esc_html( self::x( 'متن', 'Text' ) ) . '</th></tr></thead><tbody>';
			foreach ( Sms::recent() as $m ) {
				printf( '<tr><td>%s</td><td dir="ltr">%s</td><td>%s</td></tr>', esc_html( $m['time'] ), esc_html( $m['mobile'] ), nl2br( esc_html( $m['text'] ) ) );
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	public static function page_help(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( self::x( 'دسترسی ندارید.', 'Forbidden' ), 403 );
		}
		echo '<div class="wrap"' . self::dir() . '><h1>' . esc_html( self::x( 'احراز هویت', 'KYC' ) ) . ' — ' . esc_html( self::x( 'متن مراحل', 'Step texts' ) ) . '</h1><p>' . esc_html( self::x( 'برای هر مرحله توضیحی بنویسید که زیر عنوان آن مرحله به کاربر نشان داده شود. خالی بگذارید تا چیزی نشان داده نشود.', 'Write the instructions shown to the user under each step title. Leave empty to show nothing.' ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wpkyc_help' );
		echo '<input type="hidden" name="action" value="wpkyc_help"><table class="form-table">';
		foreach ( Steps::all() as $code => $def ) {
			printf(
				'<tr><th><label for="wpkyc-help-%1$s">%2$s</label></th><td><textarea id="wpkyc-help-%1$s" name="step_help[%1$s]" rows="3" maxlength="600" class="large-text">%3$s</textarea></td></tr>',
				esc_attr( $code ),
				esc_html( Lang::t( 'step.' . $code ) ),
				esc_textarea( Settings::step_help( $code ) )
			);
		}
		echo '</table><p><button class="button button-primary">' . esc_html( self::x( 'ذخیره‌ی متن‌ها', 'Save texts' ) ) . '</button></p></form></div>';
	}

	public static function page_ui(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( self::x( 'دسترسی ندارید.', 'Forbidden' ), 403 );
		}
		$u = Settings::ui();
		echo '<div class="wrap"' . self::dir() . '><h1>' . self::x( 'احراز هویت', 'KYC' ) . ' — ' . self::x( 'ظاهر', 'Appearance' ) . '</h1><p>' . self::x( 'رنگ، فونت و شکل فرم', 'Colors, font and shape of the' ) . ' <code>[kyc_form]</code></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wpkyc_ui' );
		echo '<input type="hidden" name="action" value="wpkyc_ui"><table class="form-table">';
		$colors = array( 'primary' => self::x( 'رنگ اصلی (دکمه‌ها)', 'Main color (buttons)' ), 'bg' => self::x( 'پس‌زمینه‌ی کارت', 'Card background' ), 'text' => self::x( 'رنگ متن', 'Text color' ), 'border' => self::x( 'رنگ حاشیه', 'Border color' ) );
		foreach ( $colors as $k => $label ) {
			printf( '<tr><th>%s</th><td><input type="color" name="ui[%s]" value="%s"></td></tr>', esc_html( $label ), esc_attr( $k ), esc_attr( $u[ $k ] ) );
		}
		printf( '<tr><th>' . self::x( 'گردی گوشه‌ها (پیکسل)', 'Corner roundness (px)' ) . '</th><td><input type="number" min="0" max="30" name="ui[radius]" value="%d"></td></tr>', (int) $u['radius'] );
		printf( '<tr><th>' . self::x( 'عرض فرم (پیکسل)', 'Form width (px)' ) . '</th><td><input type="number" min="320" max="1200" name="ui[width]" value="%d"></td></tr>', (int) $u['width'] );
		echo '<tr><th>' . self::x( 'فونت', 'Font' ) . '</th><td><select name="ui[font]">';
		foreach ( Settings::font_choices() as $id => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $id ), selected( $u['font'], $id, false ), esc_html( $label ) );
		}
		printf( '</select> <input type="text" name="ui[font_custom]" value="%s" placeholder="Vazirmatn, Tahoma, sans-serif" class="regular-text" dir="ltr"><p class="description">' . self::x( 'برای گزینه‌ی «فونت دلخواه»، فهرست font-family را بنویسید. فونت باید پیش‌تر توسط قالب سایت بارگذاری شده باشد.', 'Custom option: write a font-family list. The font must already be loaded by your theme.' ) . '</p></td></tr>', esc_attr( $u['font_custom'] ) );
		echo '</table><p><button class="button button-primary">' . self::x( 'ذخیره‌ی ظاهر', 'Save appearance' ) . '</button> <button class="button" name="reset" value="1">' . self::x( 'بازگشت به پیش‌فرض', 'Reset to default' ) . '</button></p></form>';
		echo '<h2>' . self::x( 'پیش‌نمایش', 'Preview' ) . '</h2>' . Shortcode::preview();
		wp_enqueue_style( 'wpkyc', WPKYC_URL . 'assets/kyc.css', array(), WPKYC_VERSION );
		echo '</div>';
	}

	public static function page_audit(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( self::x( 'دسترسی ندارید.', 'Forbidden' ), 403 );
		}
		echo '<div class="wrap"' . self::dir() . '><h1>' . self::x( 'احراز هویت', 'KYC' ) . ' — ' . self::x( 'گزارش دسترسی', 'Access log' ) . '</h1><table class="widefat striped"><thead><tr><th>' . self::x( 'زمان (UTC)', 'Time (UTC)' ) . '</th><th>' . self::x( 'ادمین', 'Admin' ) . '</th><th>' . self::x( 'اقدام', 'Action' ) . '</th><th>' . self::x( 'کاربر', 'User' ) . '</th><th>' . self::x( 'مرحله', 'Step' ) . '</th><th>' . self::x( 'آی‌پی', 'IP' ) . '</th></tr></thead><tbody>';
		foreach ( Audit::recent( 200 ) as $a ) {
			$actor  = get_userdata( (int) $a->actor_id );
			$target = $a->target_user ? get_userdata( (int) $a->target_user ) : null;
			printf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( $a->created_at ), esc_html( $actor ? $actor->user_login : '#' . $a->actor_id ), esc_html( self::action_label( (string) $a->action ) ), esc_html( $target ? $target->user_login : '' ), esc_html( self::step_names( (string) $a->step ) ), esc_html( (string) $a->ip ) );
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
			Service::recompute_all();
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
					'attempts_hour'  => max( 1, (int) ( $_POST['attempts_hour'] ?? 20 ) ),
						'language'       => 'en' === ( $_POST['language'] ?? 'fa' ) ? 'en' : 'fa',
						'checkout_min_level' => max( 0, (int) ( $_POST['checkout_min_level'] ?? 0 ) ),
						'kyc_page_id'    => max( 0, (int) ( $_POST['kyc_page_id'] ?? 0 ) ),
						'mobile_source'  => in_array( $_POST['mobile_source'] ?? 'ask', array( 'ask', 'login', 'meta' ), true ) ? $_POST['mobile_source'] : 'ask',
						'mobile_meta_key' => preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) wp_unslash( $_POST['mobile_meta_key'] ?? '' ) ),
				)
			)
		);
		self::back( 'wpkyc-settings' );
	}

	public static function handle_sms(): void {
		self::guard( 'wpkyc_sms' );
		$drv = (string) ( $_POST['sms_driver'] ?? 'none' );
		$new = array(
			'sms_driver'        => in_array( $drv, array( 'none', 'kavenegar', 'log' ), true ) ? $drv : 'none',
			'sms_sender'        => preg_replace( '/[^0-9A-Za-z+_\-]/', '', (string) wp_unslash( $_POST['sms_sender'] ?? '' ) ),
			'sms_admin_mobiles' => sanitize_text_field( wp_unslash( $_POST['sms_admin_mobiles'] ?? '' ) ),
			'otp_enabled'       => empty( $_POST['otp_enabled'] ) ? 0 : 1,
			'otp_skip_account'  => empty( $_POST['otp_skip_account'] ) ? 0 : 1,
		);
		$key = trim( (string) wp_unslash( $_POST['sms_api_key'] ?? '' ) );
		if ( '' !== $key ) { // blank keeps the stored key
			$clean = preg_replace( '/[^0-9A-Za-z+\/=_\-]/', '', $key );
			$new['sms_api_key'] = 'enc:' . Crypto::encrypt_text( $clean ); // never kept as plain text in the database
		}
		$in  = isset( $_POST['sms_tpl'] ) ? (array) wp_unslash( $_POST['sms_tpl'] ) : array();
		$tpl = array();
		foreach ( array( 'otp', 'user_level', 'user_rejected', 'admin_new', 'admin_level' ) as $k ) {
			$tpl[ $k ] = mb_substr( sanitize_textarea_field( (string) ( $in[ $k ] ?? '' ) ), 0, 300 );
		}
		$new['sms_tpl'] = $tpl;
		$kin = isset( $_POST['sms_kn'] ) ? (array) wp_unslash( $_POST['sms_kn'] ) : array();
		$kn  = array();
		foreach ( array( 'otp', 'user_level', 'user_rejected', 'admin_new', 'admin_level' ) as $k ) {
			$row = isset( $kin[ $k ] ) && is_array( $kin[ $k ] ) ? $kin[ $k ] : array();
			$kn[ $k ] = array( 'template' => preg_replace( '/[^0-9A-Za-z_\-]/', '', (string) ( $row['template'] ?? '' ) ) );
			foreach ( Sms::TOKENS as $tk ) {
				$kn[ $k ][ $tk ] = mb_substr( sanitize_text_field( (string) ( $row[ $tk ] ?? '' ) ), 0, 120 );
			}
		}
		$new['sms_kn'] = $kn;
		update_option( 'wpkyc_settings', array_merge( Settings::all(), $new ) );
		self::back( 'wpkyc-sms' );
	}

	public static function handle_help(): void {
		self::guard( 'wpkyc_help' );
		$in  = isset( $_POST['step_help'] ) ? (array) wp_unslash( $_POST['step_help'] ) : array();
		$out = array();
		foreach ( array_keys( Steps::all() ) as $code ) {
			$out[ $code ] = mb_substr( sanitize_textarea_field( (string) ( $in[ $code ] ?? '' ) ), 0, 600 );
		}
		update_option( 'wpkyc_settings', array_merge( Settings::all(), array( 'step_help' => $out ) ) );
		self::back( 'wpkyc-help' );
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
			wp_die( self::x( 'دسترسی ندارید.', 'Forbidden' ), 403 );
		}
		check_admin_referer( 'wpkyc_file_' . $id );
		$row = Storage::get( $id );
		if ( ! $row ) {
			wp_die( self::x( 'پیدا نشد.', 'Not found' ), 404 );
		}
		$bytes = Storage::read( $row );
		if ( null === $bytes ) {
			wp_die( self::x( 'فایل قابل خواندن نیست.', 'File unreadable' ), 404 );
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
