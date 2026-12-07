# WP KYC Iran

افزونه‌ی احراز هویت چندسطحی برای وردپرس (کد ملی، موبایل، کارت بانکی، مدارک و ویدیو)، ساخته‌شده برای سایت‌های ایرانی.
[English version below](#english)

> **وضعیت: نسخه‌ی ۰٫۱٫۰ (اولیه).** با سرویس‌دهنده‌های داخلی «بررسی دستی» و «آزمایشی» کار می‌کند.
> سرویس‌دهنده‌های واقعی (جیبیت، زیبال، فینوتک و …) هنوز اضافه نشده‌اند؛ بخش «نوشتن سرویس‌دهنده» را ببینید.

## ویژگی‌ها
- مراحل: موبایل و کد ملی، نام پدر و تاریخ تولد، کارت بانکی، عکس کارت ملی، **عکس سلفی** و **ویدیوی سلفی** (این دو جدا هستند؛ مدیر هر کدام را بخواهد یا هر دو را در سطح می‌گذارد)
- مرحله‌ای که در هیچ سطحی نباشد به کاربر نشان داده نمی‌شود
- برای هر مرحله، مدیر در صفحه‌ی *متن مراحل* توضیحی می‌نویسد که زیر عنوان آن مرحله به کاربر نشان داده می‌شود (مثلاً «کارت ملی را در کنار صورت خود گرفته و از خودتان عکس بگیرید»)
- اگر کاربر با شماره موبایل ثبت‌نام کرده باشد، همان شماره در احراز هویت ثابت می‌شود و دوباره پرسیده نمی‌شود (*تنظیمات ← شماره موبایل*: نام کاربری حساب یا یک فیلد اطلاعات کاربر؛ یا با فیلتر `wpkyc_user_mobile`)
- **سطح‌ها** را مدیر تعریف می‌کند (هر سطح یعنی مجموعه‌ای از مراحل تأییدشده)
- بررسی خودکار از طریق **سرویس‌دهنده**؛ اگر سرویس در دسترس نباشد، درخواست به صف بررسی مدیر می‌رود
- صفحه‌های مدیریت: فهرست درخواست‌ها، بررسی هر کاربر (تأیید یا رد با ذکر دلیل)، سطوح، ظاهر، تنظیمات و گزارش دسترسی
- رابط فارسی (راست‌به‌چپ) و انگلیسی؛ زبان پیش‌فرض فارسی است و از *احراز هویت ← تنظیمات ← زبان* عوض می‌شود. فایل `.mo` لازم نیست
- شورت‌کدها: `[kyc_form]` (فرم کامل) و `[kyc_status]` (نشان سطح)
- برای توسعه‌دهندگان: تابع `wpkyc_user_level( $user_id )` و اکشن `wpkyc_level_changed`

- **صفحه‌ی مرحله‌به‌مرحله:** کاربر سطح‌ها را روی یک نوار می‌بیند و فقط مراحل سطح بعدی‌اش باز است؛ در هر سطح هم یک مرحله باز می‌شود
- **امنیت و محدودیت‌ها:** کلید API پیامک رمزنگاری‌شده ذخیره می‌شود، حجم فایل پیش از ارسال در مرورگر بررسی می‌شود (تصویر ۸ و ویدیو ۲۵ مگابایت) و سقف پیش‌فرض تلاش در ساعت ۲۰ است.
- **کد پیامکی (OTP)** برای تأیید موبایل، و **پیامک** به کاربر و ادمین هنگام درخواست جدید، رد شدن یک مرحله و رسیدن به سطح تازه (متن‌ها قابل ویرایش‌اند). سرویس‌های داخلی: کاوه‌نگار (هم ارسال متن و هم قالب `verify/lookup` با توکن‌های `%token`، `%token2`، `%token3`، `%token10`، `%token20`) و حالت آزمایشی؛ برای درگاه دیگر فیلتر `wpkyc_sms_send`
- **شرط سطح در پرداخت ووکامرس:** ادمین حداقل سطح را تعیین می‌کند؛ کاربر پایین‌تر از آن به صفحه‌ی پرداخت راه نمی‌یابد (*تنظیمات ← حداقل سطح برای پرداخت*)

## نصب
1. پوشه‌ی `wp-kyc-iran` را در `wp-content/plugins/` بگذارید و افزونه را فعال کنید.
2. **به‌شدت توصیه می‌شود** یک کلید محرمانه به `wp-config.php` اضافه کنید (کلید در پایگاه داده ذخیره نمی‌شود):
   ```php
   define( 'WPKYC_KEY', 'a-long-random-secret-at-least-32-chars' );
   // اختیاری: نگهداری مدارک خارج از پوشه‌ی عمومی سایت
   define( 'WPKYC_STORAGE_DIR', '/var/private/wpkyc' );
   ```
   بدون `WPKYC_KEY` کلید از saltهای وردپرس ساخته می‌شود. **اگر کلید گم یا عوض شود، مدارک ذخیره‌شده دیگر باز نمی‌شوند.**
3. یک برگه با `[kyc_form]` بسازید.
4. در *احراز هویت ← تنظیمات* سرویس‌دهنده (پیش‌فرض: بررسی دستی)، مدت نگهداری مدارک و زبان را انتخاب کنید.
5. در *احراز هویت ← سطوح* سطح‌ها را تعریف کنید.

نیازمندی‌ها: PHP 7.4 به بالا با `fileinfo` و `mbstring` (libsodium توصیه می‌شود؛ وردپرس نسخه‌ی کندتری هم دارد) و وردپرس 6.0 به بالا.

## امنیت و حریم خصوصی
- مدارک **رمزنگاری** می‌شوند (libsodium) و با نام تصادفی ذخیره می‌شوند؛ پوشه‌ی آن‌ها قانون رد دسترسی هم دارد. اگر می‌توانید پوشه را خارج از ریشه‌ی وب بگذارید (`WPKYC_STORAGE_DIR`).
- کد ملی و اطلاعات پروفایل **رمزنگاری‌شده** ذخیره می‌شوند؛ کد ملی تکراری با یک هش کلیددار تشخیص داده می‌شود.
- فقط شماره‌ی **پوشیده‌ی** کارت (`603799******1234`) نگه داشته می‌شود. شماره‌ی کامل فقط به سرویس‌دهنده می‌رود و دور ریخته می‌شود.
- هر بار که مدیر یک کاربر یا یک مدرک را باز کند، در **گزارش دسترسی** ثبت می‌شود.
- مدارک N روز پس از تأیید خودکار پاک می‌شوند (پیش‌فرض ۹۰ روز). دکمه‌ی «حذف همه‌ی اطلاعات این کاربر» هم هست؛ حذف کاربر و ابزار پاک‌سازی داده‌های شخصی وردپرس هم همه‌چیز را پاک می‌کنند.
- بررسی فایل‌های آپلودی: تشخیص واقعی نوع فایل (jpg/png و mp4/webm) و محدودیت حجم (۸ مگابایت تصویر، ۲۵ مگابایت ویدیو).
- محدودیت تعداد ارسال برای هر کاربر، nonce برای REST و بررسی دسترسی `manage_kyc` (به مدیران داده می‌شود).
- سرویس‌دهنده‌ی *آزمایشی* را هرگز در سایت واقعی استفاده نکنید.

رعایت قوانین حریم خصوصی کشور و کسب‌وکارتان با خود شماست. فقط اطلاعاتی را که لازم دارید جمع کنید.

## سرویس‌دهنده‌ها
«بررسی دستی» (همه‌چیز به مدیر می‌رود) و «آزمایشی» (قاعده‌های ثابت برای تست؛ `src/Providers/MockProvider.php`) همراه افزونه هستند.

### نوشتن سرویس‌دهنده
رابط `WPKYC\Providers\ProviderInterface` را پیاده کنید و ثبتش کنید:

```php
add_filter( 'wpkyc_providers', function ( $list ) {
    $list['myprovider'] = new My_Provider();   // کلیدهای API را در تنظیمات خودتان نگه دارید، نه در کد
    return $list;
} );
```
هر متد `['status' => 'approved'|'rejected'|'review', 'reason' => '', 'ref' => '']` برمی‌گرداند.
پرتاب استثنا یعنی «سرویس از کار افتاده» و مرحله به بررسی مدیر می‌رود.

برای انگلیسی کردن فرم و صفحه‌ها بدون تنظیمات: `add_filter( 'wpkyc_language', fn() => 'en' );`

## تست
```
php tests/run.php
```

## مجوز
GPL-3.0-or-later. فایل `LICENSE` را ببینید.

---

<a id="english"></a>
# WP KYC Iran (English)

Multi-level identity verification plugin for WordPress, built for Iranian sites.
The UI is Persian by default; switch to English under *KYC → Settings → Language*.
Multi-level identity verification plugin for WordPress, built for Iranian sites.

> **Status: 0.1.0 (early).** Works with the built-in *Manual* and *Mock* providers.
> Real providers (Jibit, Zibal, Finnotech, …) are not included yet — see "Writing a provider".

## ویژگی‌ها · Features
- Steps: mobile + national code · father name + birth date · bank card · ID card photo · selfie photo · selfie video (selfie photo and selfie video are separate; put either or both in a level)
- Steps not used by any level are hidden
- If the user signed up with a phone number, that number is used as-is and not asked again (*Settings → Mobile number*, or the `wpkyc_user_mobile` filter)
- Admin-defined **levels** (each level = a set of steps that must be approved)
- Automatic check through a **provider**, with automatic fallback to the admin review queue
- Admin screens: request list, per-user review (approve/reject with reason), levels, settings, access log
- Persian (RTL) and English UI built in; no `.mo` files needed
- Shortcodes: `[kyc_form]` (full form) and `[kyc_status]` (level badge)
- Developer API: `wpkyc_user_level( $user_id )` and the `wpkyc_level_changed` action

## نصب · Install
1. Copy the `wp-kyc-iran` folder to `wp-content/plugins/` and activate it.
2. **Strongly recommended** — add a secret key to `wp-config.php` (the key is *not* stored in the database):
   ```php
   define( 'WPKYC_KEY', 'a-long-random-secret-at-least-32-chars' );
   // Optional: keep documents outside the web root
   define( 'WPKYC_STORAGE_DIR', '/var/private/wpkyc' );
   ```
   Without `WPKYC_KEY` the plugin derives a key from the WordPress salts. **If you lose or change the key, stored documents cannot be decrypted.**
3. Create a page with `[kyc_form]`.
4. *KYC → Settings*: choose the provider (default: Manual) and the retention period.
5. *KYC → Levels*: define your levels.

Requirements: PHP 7.4+ with `fileinfo` and `mbstring` (libsodium is recommended; WordPress ships a slower fallback); WordPress 6.0+.

## امنیت و حریم خصوصی · Security & privacy
- Documents are **encrypted** (libsodium) and stored under random names; the folder also has a deny rule. Put it outside the web root if you can (`WPKYC_STORAGE_DIR`).
- National code and profile data are stored **encrypted**; duplicate national codes are detected with a keyed hash.
- Only the **masked** card number (`603799******1234`) is kept. The full number is sent to the provider and discarded.
- Every time an admin opens a user or a document, it is written to the **access log**.
- Documents are deleted automatically N days after approval (default 90); there is a "delete all data of this user" button; WordPress's personal-data eraser and user deletion also remove everything.
- Upload checks: real MIME sniffing (jpg/png, mp4/webm), size limits (8 MB image, 25 MB video).
- Per-user submission rate limit, REST nonce, capability check `manage_kyc` (given to administrators).
- Never use the *Mock* provider on a live site.

You are responsible for complying with the privacy laws that apply to you. Collect only what you need.

## Providers
`Manual` (everything goes to admins) and `Mock` (deterministic test rules, see `src/Providers/MockProvider.php`) are included.

### Writing a provider
Implement `WPKYC\Providers\ProviderInterface` and register it:

```php
add_filter( 'wpkyc_providers', function ( $list ) {
    $list['myprovider'] = new My_Provider();   // keep your API keys in your own settings, not in code
    return $list;
} );
```
Each method returns `['status' => 'approved'|'rejected'|'review', 'reason' => '', 'ref' => '']`.
Throwing an exception means "service down" and the step goes to admin review.

## تست · Tests
```
php tests/run.php
```
Covers validators (national code, mobile, card Luhn, Jalali date), crypto, level logic and providers.

## مجوز · License
GPL-3.0-or-later. See `LICENSE`.
