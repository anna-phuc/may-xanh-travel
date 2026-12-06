<?php
/**
 * Mã đặt chỗ 6 ký tự (T15) – PHP thuần, KHÔNG gọi hàm WordPress (chạy được trong PHPUnit).
 *
 * Bộ ký tự 32 chữ/số dễ đọc: bỏ I, O, 0, 1 để khách không nhầm khi đọc qua điện thoại. Sinh bằng `random_int`
 * (CSPRNG). Mã là UNIQUE trong bảng `mxt_bookings`; `assign()` thử lại với mã mới khi mã vừa sinh đã có người dùng.
 *
 * @package Mxt_Booking
 */

declare( strict_types=1 );

// Lớp thuần PHP: nạp trong WordPress hoặc trong test CLI (bootstrap định nghĩa MXT_TESTING); gọi thẳng qua web thì thoát.
defined( 'ABSPATH' ) || defined( 'MXT_TESTING' ) || exit;

/**
 * Bộ sinh mã đặt chỗ.
 */
final class Mxt_Booking_Ref {

	/** Bộ ký tự (32 ký tự, không có I, O, 0, 1). */
	const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

	/** Độ dài mã. */
	const LENGTH = 6;

	/** Số lần thử tối đa khi trùng. */
	const MAX_ATTEMPTS = 10;

	/** Mẫu kiểm mã hợp lệ. */
	const PATTERN = '/^[A-HJ-NP-Z2-9]{6}$/';

	/**
	 * Sinh một mã.
	 *
	 * @param callable|null $rand Hàm (int $min, int $max): int; mặc định random_int (tiêm được cho test).
	 * @return string
	 */
	public static function generate( ?callable $rand = null ): string {
		$rand = $rand ?? 'random_int';
		$max  = strlen( self::ALPHABET ) - 1;
		$ref  = '';
		for ( $i = 0; $i < self::LENGTH; $i++ ) {
			$ref .= self::ALPHABET[ (int) $rand( 0, $max ) ];
		}
		return $ref;
	}

	/**
	 * Mã có đúng định dạng không.
	 *
	 * @param mixed $ref Giá trị (kiểm kiểu ở đây).
	 * @return bool
	 */
	public static function is_valid( $ref ): bool {
		return is_string( $ref ) && 1 === preg_match( self::PATTERN, $ref );
	}

	/**
	 * Chuẩn hóa mã người dùng nhập (bỏ khoảng trắng, in hoa). Sai định dạng → rỗng.
	 *
	 * @param mixed $ref Giá trị.
	 * @return string
	 */
	public static function normalize( $ref ): string {
		if ( ! is_string( $ref ) ) {
			return '';
		}
		$ref = strtoupper( (string) preg_replace( '/\s+/', '', $ref ) );
		return self::is_valid( $ref ) ? $ref : '';
	}

	/**
	 * Sinh và gắn mã, thử lại với mã mới khi bị từ chối (trùng).
	 *
	 * @param callable      $try_assign   Hàm (string $ref): bool – true khi gắn được (mã chưa ai dùng).
	 * @param callable|null $rand         Nguồn ngẫu nhiên (xem generate()).
	 * @param int           $max_attempts Số lần thử tối đa.
	 * @return string|null Mã đã gắn, null nếu hết số lần thử.
	 */
	public static function assign( callable $try_assign, ?callable $rand = null, int $max_attempts = self::MAX_ATTEMPTS ): ?string {
		$limit = max( 1, $max_attempts );
		for ( $i = 0; $i < $limit; $i++ ) {
			$ref = self::generate( $rand );
			if ( $try_assign( $ref ) ) {
				return $ref;
			}
		}
		return null;
	}
}
