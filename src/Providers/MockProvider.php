<?php
namespace WPKYC\Providers;

/**
 * Free test provider, no network. Rules (deterministic, for demos and tests):
 *  - mobile ending in 0000      -> rejected (mobile/national mismatch)
 *  - card ending in 0000        -> rejected
 *  - father name "رد" or "reject" -> rejected
 *  - mobile ending in 1111      -> service unavailable (exception -> admin review)
 *  - everything else            -> approved
 * matchFace always asks for admin review.
 */
final class MockProvider implements ProviderInterface {

	public function id(): string {
		return 'mock';
	}

	public function label(): string {
		return \WPKYC\Lang::is_fa() ? 'آزمایشی (فقط برای تست)' : 'Mock (testing only)';
	}

	private function ok(): array {
		return array( 'status' => 'approved', 'reason' => '', 'ref' => 'mock-' . substr( md5( (string) microtime( true ) ), 0, 8 ) );
	}

	private function no( string $why ): array {
		return array( 'status' => 'rejected', 'reason' => $why, 'ref' => 'mock' );
	}

	public function verifyMobileNational( string $national_code, string $mobile ): array {
		if ( substr( $mobile, -4 ) === '1111' ) {
			throw new \RuntimeException( 'mock: service down' );
		}
		return substr( $mobile, -4 ) === '0000' ? $this->no( \WPKYC\Lang::is_fa() ? 'شماره موبایل متعلق به این کد ملی نیست.' : 'Mobile does not belong to this national code.' ) : $this->ok();
	}

	public function lookupProfile( string $national_code, string $father_name, string $birth_date ): array {
		return in_array( $father_name, array( 'رد', 'reject' ), true ) ? $this->no( \WPKYC\Lang::is_fa() ? 'مشخصات با هم مطابقت ندارد.' : 'Profile does not match.' ) : $this->ok();
	}

	public function verifyCardNational( string $national_code, string $card_number ): array {
		return substr( $card_number, -4 ) === '0000' ? $this->no( \WPKYC\Lang::is_fa() ? 'کارت متعلق به این کد ملی نیست.' : 'Card does not belong to this national code.' ) : $this->ok();
	}

	public function matchFace( string $selfie_path, string $id_photo_path ): array {
		return array( 'status' => 'review', 'reason' => '', 'ref' => 'mock' );
	}
}
