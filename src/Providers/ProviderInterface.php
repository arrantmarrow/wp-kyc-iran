<?php
namespace WPKYC\Providers;

/**
 * Every method returns:
 *   array( 'status' => 'approved'|'rejected'|'review', 'reason' => string, 'ref' => string )
 * 'review' means "could not decide automatically; send to an admin".
 * Throwing an exception is treated as 'service unavailable' and falls back to 'review'.
 */
interface ProviderInterface {

	public function id(): string;

	public function label(): string;

	/** Does this national code belong to this mobile number? */
	public function verifyMobileNational( string $national_code, string $mobile ): array;

	/** Do father name / birth date match the national code? */
	public function lookupProfile( string $national_code, string $father_name, string $birth_date ): array;

	/** Does this card belong to this national code? */
	public function verifyCardNational( string $national_code, string $card_number ): array;

	/** Does the selfie match the ID card photo? Paths are decrypted temp files. */
	public function matchFace( string $selfie_path, string $id_photo_path ): array;
}
