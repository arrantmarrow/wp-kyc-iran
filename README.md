# WP KYC Iran

افزونه‌ی احراز هویت چندسطحی برای وردپرس (کد ملی، موبایل، کارت بانکی، مدارک و ویدیو)  
Multi-level identity verification plugin for WordPress, built for Iranian sites.

> **Status: 0.1.0 (early).** Works with the built-in *Manual* and *Mock* providers.
> Real providers (Jibit, Zibal, Finnotech, …) are not included yet — see "Writing a provider".

## ویژگی‌ها · Features
- Steps: mobile + national code · father name + birth date · bank card · ID card photo · selfie · video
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
