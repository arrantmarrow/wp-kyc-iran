<?php
namespace WPKYC;

/**
 * Built-in Persian/English strings (no .mo files needed).
 */
final class Lang {

	public static $force = null;

	private static function strings(): array {
		return array(
			'step.mobile_national' => array( 'موبایل و کد ملی', 'Mobile & national code' ),
			'step.profile'         => array( 'نام پدر و تاریخ تولد', 'Father name & birth date' ),
			'step.card'            => array( 'کارت بانکی', 'Bank card' ),
			'step.id_card_photo'   => array( 'عکس کارت ملی', 'National ID card photo' ),
			'step.selfie'          => array( 'عکس سلفی همراه با کارت ملی', 'Selfie photo with your ID card' ),
			'step.video'           => array( 'ویدیوی سلفی همراه با کارت ملی', 'Selfie video with your ID card' ),

			'help.mobile_national' => array( 'کد ملی و شماره موبایل باید متعلق به خودتان باشد.', 'The national code and mobile number must belong to you.' ),
			'help.profile'         => array( 'نام پدر و تاریخ تولد را مطابق شناسنامه وارد کنید.', 'Enter your father name and birth date as on your birth certificate.' ),
			'help.card'            => array( 'کارت بانکی باید به نام خودتان باشد.', 'The bank card must be in your own name.' ),
			'help.id_card_photo'   => array( 'از روی و پشت کارت ملی عکس واضح و بدون انعکاس نور بگیرید.', 'Take clear photos of both sides of your ID card, without glare.' ),
			'help.selfie'          => array( 'کارت ملی را در کنار صورت خود گرفته و از خودتان عکس بگیرید.', 'Hold your ID card next to your face and take a photo of yourself.' ),
			'help.video'           => array( 'کارت ملی را در کنار صورت خود گرفته و یک ویدیوی کوتاه از خودتان ضبط کنید.', 'Hold your ID card next to your face and record a short video of yourself.' ),

			'status.none'          => array( 'ارسال نشده', 'Not submitted' ),
			'status.pending'       => array( 'در انتظار', 'Pending' ),
			'status.needs_review'  => array( 'در انتظار بررسی ادمین', 'Waiting for admin review' ),
			'status.approved'      => array( 'تأیید شده', 'Approved' ),
			'status.rejected'      => array( 'رد شده', 'Rejected' ),

			'field.national_code'  => array( 'کد ملی', 'National code' ),
			'field.mobile'         => array( 'شماره موبایل', 'Mobile number' ),
			'field.father_name'    => array( 'نام پدر', 'Father name' ),
			'field.birth_date'     => array( 'تاریخ تولد (مثال: 1375/04/12)', 'Birth date, Jalali (e.g. 1375/04/12)' ),
			'field.card_number'    => array( 'شماره کارت بانکی', 'Bank card number' ),
			'field.id_front'       => array( 'روی کارت ملی', 'ID card front' ),
			'field.id_back'        => array( 'پشت کارت ملی', 'ID card back' ),
			'field.selfie'         => array( 'عکس سلفی همراه با کارت ملی', 'Selfie photo with your ID card' ),
			'field.video'          => array( 'ویدیوی سلفی همراه با کارت ملی (حداکثر ۲۵ مگابایت)', 'Selfie video with your ID card (max 25 MB)' ),
			'field.card_masked'    => array( 'شماره کارت (پوشیده)', 'Card number (masked)' ),
			'field.mobile_account' => array( 'شماره موبایل حساب شما', 'Mobile number of your account' ),

			'ui.login_required'    => array( 'برای احراز هویت ابتدا وارد حساب خود شوید.', 'Please log in to verify your identity.' ),
			'ui.level'             => array( 'سطح فعلی شما', 'Your current level' ),
			'ui.submit'            => array( 'ارسال', 'Submit' ),
			'ui.resubmit'          => array( 'ارسال دوباره', 'Submit again' ),
			'ui.reason'            => array( 'دلیل', 'Reason' ),
			'ui.locked'            => array( 'ابتدا مرحله‌ی قبل را کامل کنید.', 'Complete the previous step first.' ),
			'ui.sent'              => array( 'ارسال شد.', 'Submitted.' ),

			'err.invalid_national' => array( 'کد ملی معتبر نیست.', 'Invalid national code.' ),
			'err.invalid_mobile'   => array( 'شماره موبایل معتبر نیست.', 'Invalid mobile number.' ),
			'err.invalid_card'     => array( 'شماره کارت معتبر نیست.', 'Invalid card number.' ),
			'err.invalid_date'     => array( 'تاریخ تولد معتبر نیست.', 'Invalid birth date.' ),
			'err.invalid_name'     => array( 'نام پدر معتبر نیست.', 'Invalid father name.' ),
			'err.duplicate'        => array( 'این کد ملی قبلاً برای حساب دیگری ثبت شده است.', 'This national code is already registered to another account.' ),
			'err.locked'           => array( 'ابتدا مرحله‌ی قبل را کامل کنید.', 'Complete the previous step first.' ),
			'err.already'          => array( 'این مرحله قبلاً تأیید شده است.', 'This step is already approved.' ),
			'err.rate'             => array( 'تعداد تلاش بیش از حد مجاز است. بعداً دوباره امتحان کنید.', 'Too many attempts. Try again later.' ),
			'err.file_missing'     => array( 'فایل ارسال نشده است.', 'A file is missing.' ),
			'err.file_type'        => array( 'نوع یا حجم فایل مجاز نیست.', 'File type or size is not allowed.' ),
			'err.inactive'        => array( 'این مرحله فعال نیست.', 'This step is not enabled.' ),
			'err.unknown_step'     => array( 'مرحله‌ی نامعتبر.', 'Unknown step.' ),
			'err.provider'         => array( 'سرویس احراز هویت در دسترس نیست. درخواست شما برای بررسی ادمین ثبت شد.', 'The verification service is unavailable. Your request was queued for admin review.' ),
		);
	}

	public static function is_fa(): bool {
		if ( null !== self::$force ) {
			return 'fa' === self::$force;
		}
		// Persian is the default. Chosen in KYC > Settings; filter 'wpkyc_language' can override ('fa' or 'en').
		$lang = function_exists( 'get_option' ) ? (string) ( Settings::all()['language'] ?? 'fa' ) : 'fa';
		$lang = function_exists( 'apply_filters' ) ? apply_filters( 'wpkyc_language', $lang ) : $lang;
		return 'en' !== $lang;
	}

	public static function t( string $key ): string {
		$all = self::strings();
		if ( ! isset( $all[ $key ] ) ) {
			return $key;
		}
		return $all[ $key ][ self::is_fa() ? 0 : 1 ];
	}
}
