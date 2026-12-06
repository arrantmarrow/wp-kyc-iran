<?php
namespace WPKYC\Providers;

/**
 * No automatic checks: every step goes to the admin review queue.
 */
final class ManualProvider implements ProviderInterface {

	public function id(): string {
		return 'manual';
	}

	public function label(): string {
		return \WPKYC\Lang::is_fa() ? 'فقط بررسی دستی' : 'Manual review only';
	}

	private function review(): array {
		return array( 'status' => 'review', 'reason' => '', 'ref' => '' );
	}

	public function verifyMobileNational( string $national_code, string $mobile ): array {
		return $this->review();
	}

	public function lookupProfile( string $national_code, string $father_name, string $birth_date ): array {
		return $this->review();
	}

	public function verifyCardNational( string $national_code, string $card_number ): array {
		return $this->review();
	}

	public function matchFace( string $selfie_path, string $id_photo_path ): array {
		return $this->review();
	}
}
