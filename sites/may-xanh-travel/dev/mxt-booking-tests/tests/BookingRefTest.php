<?php
/**
 * Test mã đặt chỗ 6 ký tự (T15): định dạng, không trùng, thử lại khi trùng. Không cần WordPress.
 *
 * @package Mxt_Booking
 */

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;

/**
 * Bộ test Mxt_Booking_Ref.
 */
final class BookingRefTest extends TestCase {

	public function test_1000_codes_match_pattern_and_are_unique(): void {
		$seen = array();
		for ( $i = 0; $i < 1000; $i++ ) {
			$ref = Mxt_Booking_Ref::generate();
			$this->assertSame( 1, preg_match( '/^[A-HJ-NP-Z2-9]{6}$/', $ref ), 'sai định dạng: ' . $ref );
			$seen[ $ref ] = true;
		}
		$this->assertCount( 1000, $seen, 'có mã trùng trong 1.000 lần sinh' );
	}

	public function test_alphabet_excludes_ambiguous_characters(): void {
		$this->assertSame( 32, strlen( Mxt_Booking_Ref::ALPHABET ) );
		foreach ( array( 'I', 'O', '0', '1' ) as $bad ) {
			$this->assertFalse( str_contains( Mxt_Booking_Ref::ALPHABET, $bad ), 'bộ ký tự chứa ' . $bad );
		}
	}

	public function test_assign_retries_when_code_already_used(): void {
		// Nguồn ngẫu nhiên giả: lần 1 và lần 2 cùng ra "AAAAAA", lần 3 ra "BBBBBB".
		$calls = 0;
		$rand  = static function ( int $min, int $max ) use ( &$calls ): int {
			$n = intdiv( $calls++, Mxt_Booking_Ref::LENGTH );
			return $n < 2 ? 0 : 1;
		};
		$used     = array( 'AAAAAA' => true );
		$attempts = 0;
		$ref      = Mxt_Booking_Ref::assign(
			static function ( string $ref ) use ( &$used, &$attempts ): bool {
				++$attempts;
				if ( isset( $used[ $ref ] ) ) {
					return false;
				}
				$used[ $ref ] = true;
				return true;
			},
			$rand
		);
		$this->assertSame( 'BBBBBB', $ref );
		$this->assertSame( 3, $attempts, 'phải thử 3 lần (2 lần trùng)' );
	}

	public function test_assign_gives_up_after_max_attempts(): void {
		$attempts = 0;
		$ref      = Mxt_Booking_Ref::assign(
			static function () use ( &$attempts ): bool {
				++$attempts;
				return false;
			},
			null,
			4
		);
		$this->assertNull( $ref );
		$this->assertSame( 4, $attempts );
	}

	public function test_normalize_and_validate(): void {
		$this->assertSame( 'K7M3PX', Mxt_Booking_Ref::normalize( ' k7m 3px ' ) );
		$this->assertSame( '', Mxt_Booking_Ref::normalize( 'K7M3P0' ), 'chữ số 0 không thuộc bộ ký tự' );
		$this->assertSame( '', Mxt_Booking_Ref::normalize( 'K7M3PXX' ) );
		$this->assertSame( '', Mxt_Booking_Ref::normalize( array( 'K7M3PX' ) ) );
		$this->assertFalse( Mxt_Booking_Ref::is_valid( null ) );
		$this->assertTrue( Mxt_Booking_Ref::is_valid( 'ABCDEF' ) );
	}
}
