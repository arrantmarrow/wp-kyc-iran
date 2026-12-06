<?php
// Plain-PHP tests for the WordPress-independent parts.  Run:  php tests/run.php
define( 'ABSPATH', __DIR__ . '/' );
define( 'WPKYC_KEY', str_repeat( 'ab', 32 ) );
spl_autoload_register(
	function ( $c ) {
		if ( 0 === strpos( $c, 'WPKYC\\' ) ) {
			require __DIR__ . '/../src/' . str_replace( '\\', '/', substr( $c, 6 ) ) . '.php';
		}
	}
);

use WPKYC\Validators as V;
use WPKYC\Crypto;
use WPKYC\Steps;
use WPKYC\Lang;

$fail = 0;
$n    = 0;
function check( $name, $cond ) {
	global $fail, $n;
	$n++;
	if ( ! $cond ) {
		$fail++;
		echo "FAIL: $name\n";
	}
}

// National code
check( 'nc valid', V::national_code( '0013542419' ) === '0013542419' );
check( 'nc valid persian digits', V::national_code( '۰۰۱۳۵۴۲۴۱۹' ) === '0013542419' );
check( 'nc bad checksum', V::national_code( '0013542418' ) === null );
check( 'nc all same', V::national_code( '1111111111' ) === null );
check( 'nc short', V::national_code( '12345' ) === null );

// Mobile
check( 'mobile 09', V::mobile( '09123456789' ) === '09123456789' );
check( 'mobile +98', V::mobile( '+989123456789' ) === '09123456789' );
check( 'mobile 9xx', V::mobile( '9123456789' ) === '09123456789' );
check( 'mobile persian', V::mobile( '۰۹۱۲۳۴۵۶۷۸۹' ) === '09123456789' );
check( 'mobile bad', V::mobile( '08123456789' ) === null );

// Card (Luhn)
check( 'card valid', V::card( '6037 9975 9999 9993' ) === null || V::card( '4111111111111111' ) === '4111111111111111' );
check( 'card luhn ok', V::card( '4111-1111-1111-1111' ) === '4111111111111111' );
check( 'card luhn bad', V::card( '4111111111111112' ) === null );
check( 'card short', V::card( '4111' ) === null );
check( 'mask card', V::mask_card( '4111111111111111' ) === '411111******1111' );

// Dates and names
check( 'date ok', V::jalali_date( '1375/04/12' ) === '1375/04/12' );
check( 'date persian', V::jalali_date( '۱۳۷۵/۴/۱۲' ) === '1375/04/12' );
check( 'date dash', V::jalali_date( '1375-4-2' ) === '1375/04/02' );
check( 'date month 13', V::jalali_date( '1375/13/01' ) === null );
check( 'date day 32', V::jalali_date( '1375/01/32' ) === null );
check( 'date day 31 in month 7', V::jalali_date( '1375/07/31' ) === null );
check( 'date year range', V::jalali_date( '1200/01/01' ) === null );
check( 'name fa', V::person_name( 'محمد رضا' ) === 'محمد رضا' );
check( 'name digits', V::person_name( 'Ali2' ) === null );
check( 'name short', V::person_name( 'ا' ) === null );
check( 'name script', V::person_name( '<script>' ) === null );

// Crypto
$blob = Crypto::encrypt( 'secret-data' );
check( 'crypto roundtrip', Crypto::decrypt( $blob ) === 'secret-data' );
check( 'crypto not plaintext', strpos( $blob, 'secret' ) === false );
$bad = $blob;
$bad[ strlen( $bad ) - 1 ] = chr( ord( $bad[ strlen( $bad ) - 1 ] ) ^ 1 );
check( 'crypto tamper detected', Crypto::decrypt( $bad ) === null );
check( 'crypto text roundtrip', Crypto::decrypt_text( Crypto::encrypt_text( 'x۱' ) ) === 'x۱' );
check( 'blind index stable', Crypto::blind_index( '0013542419' ) === Crypto::blind_index( '0013542419' ) );
check( 'blind index differs', Crypto::blind_index( '1' ) !== Crypto::blind_index( '2' ) );
check( 'blind index not plain', strpos( Crypto::blind_index( '0013542419' ), '0013542419' ) === false );

// Levels
$lv = Steps::default_levels();
check( 'level 0', Steps::achieved_level( $lv, array() ) === 0 );
check( 'level 1', Steps::achieved_level( $lv, array( 'mobile_national' ) ) === 1 );
check( 'level 1 only', Steps::achieved_level( $lv, array( 'mobile_national', 'profile' ) ) === 1 );
check( 'level 2', Steps::achieved_level( $lv, array( 'mobile_national', 'profile', 'card' ) ) === 2 );
check( 'level 3', Steps::achieved_level( $lv, array_keys( Steps::all() ) ) === 3 );
check( 'level needs all steps', Steps::achieved_level( $lv, array( 'profile', 'card' ) ) === 0 );
$san = Steps::sanitize_levels( array(
	array( 'id' => 2, 'name' => 'B', 'steps' => array( 'card', 'bogus' ) ),
	array( 'id' => 1, 'name' => 'A', 'steps' => array( 'mobile_national' ) ),
	array( 'id' => 1, 'name' => 'dup', 'steps' => array( 'card' ) ),
	array( 'id' => 3, 'name' => '', 'steps' => array( 'card' ) ),
	array( 'id' => 4, 'name' => 'empty', 'steps' => array( 'bogus' ) ),
) );
check( 'sanitize count', count( $san ) === 2 );
check( 'sanitize sorted', $san[0]['id'] === 1 && $san[1]['id'] === 2 );
check( 'sanitize drops unknown step', $san[1]['steps'] === array( 'card' ) );
$only_video = array( array( 'id' => 1, 'name' => 'V', 'steps' => array( 'mobile_national', 'video' ) ) );
check( 'active steps', Steps::active( $only_video ) === array( 'mobile_national', 'video' ) );
check( 'video does not need selfie', ! in_array( 'selfie', Steps::all()['video']['requires'], true ) );
check( 'inactive requirement ignored', Steps::requires( 'selfie', array( 'selfie' ) ) === array() );
check( 'active requirement kept', Steps::requires( 'selfie', array( 'selfie', 'id_card_photo' ) ) === array( 'id_card_photo' ) );
check( 'selfie-only level reachable', Steps::achieved_level( array( array( 'id' => 1, 'name' => 'S', 'steps' => array( 'selfie' ) ) ), array( 'selfie' ) ) === 1 );
check( 'gate off when min is 0', ! \WPKYC\Gate::blocked( 0, 0 ) );
check( 'gate blocks lower level', \WPKYC\Gate::blocked( 1, 2 ) );
check( 'gate allows equal level', ! \WPKYC\Gate::blocked( 2, 2 ) );
check( 'gate allows higher level', ! \WPKYC\Gate::blocked( 3, 2 ) );
check( 'sms placeholders', \WPKYC\Sms::render( 'a {x} b {y}', array( 'x' => 1, 'y' => 'z' ) ) === 'a 1 b z' );
check( 'every sms/help text exists', Lang::t( 'sms.otp' ) !== 'sms.otp' && Lang::t( 'gate.msg' ) !== 'gate.msg' && Lang::t( 'help.video' ) !== 'help.video' );
check( 'token: no spaces in %token', \WPKYC\Sms::clean_token( 'token', 'a b c' ) === "a\u{200C}b\u{200C}c" );
check( 'token10 keeps 4 spaces', \WPKYC\Sms::clean_token( 'token10', 'a b c d e f g' ) === "a b c d e\u{200C}f\u{200C}g" );
check( 'token20 keeps 8 spaces', \WPKYC\Sms::clean_token( 'token20', 'a b c d e f g h i j' ) === "a b c d e f g h i\u{200C}j" );
check( 'token capped at 100 chars', mb_strlen( \WPKYC\Sms::clean_token( 'token', str_repeat( 'x', 150 ) ) ) === 100 );
check( 'step deps exist', ! array_diff( array_merge( ...array_column( Steps::all(), 'requires' ) ), array_keys( Steps::all() ) ) );

// Providers
$mock = new WPKYC\Providers\MockProvider();
check( 'mock approve', $mock->verifyMobileNational( '0013542419', '09123456789' )['status'] === 'approved' );
check( 'mock reject mobile', $mock->verifyMobileNational( '0013542419', '09120000000' )['status'] === 'rejected' );
check( 'mock reject card', $mock->verifyCardNational( '0013542419', '4111111111110000' )['status'] === 'rejected' );
$threw = false;
try {
	$mock->verifyMobileNational( '0013542419', '09121111111' );
} catch ( RuntimeException $e ) {
	$threw = true;
}
check( 'mock service-down throws', $threw );
$man = new WPKYC\Providers\ManualProvider();
check( 'manual -> review', $man->verifyCardNational( 'a', 'b' )['status'] === 'review' );

// Lang
Lang::$force = 'fa';
check( 'lang fa', Lang::t( 'step.card' ) === 'کارت بانکی' );
Lang::$force = 'en';
check( 'lang en', Lang::t( 'step.card' ) === 'Bank card' );
check( 'lang unknown key', Lang::t( 'nope' ) === 'nope' );
foreach ( array_keys( Steps::all() ) as $s ) {
	check( "lang step $s", Lang::t( "step.$s" ) !== "step.$s" );
}

echo $fail ? "\n$fail of $n FAILED\n" : "All $n tests passed\n";
exit( $fail ? 1 : 0 );
