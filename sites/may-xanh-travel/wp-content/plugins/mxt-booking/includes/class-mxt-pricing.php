<?php
/**
 * Tính giá vé (T05) – PHP thuần, KHÔNG gọi hàm WordPress (chạy được trong PHPUnit không cần WP).
 *
 * Quy tắc (PLAN mục 3, mục 8 đã duyệt):
 * - Người lớn ≥ 12 tuổi, trẻ em 2 đến dưới 12, em bé dưới 2 – tuổi tính tại ngày bay (chiều về nếu khứ hồi).
 * - Tổng khách ≤ 9, ít nhất 1 người lớn, em bé ≤ người lớn. Ghế bị trừ = người lớn + trẻ em.
 * - Một chiều, một hạng, giá nền người lớn P:
 *   vé = P × NL + ceil_nghìn(0,75 × P) × TE + ceil_nghìn(0,10 × P) × EB;
 *   thuế phí = 450.000 × (NL + TE + EB).
 * - Khứ hồi = tổng hai chiều (mỗi chiều tính riêng vé và thuế).
 * - Mã giảm giá trừ một số tiền cố định mỗi đơn, tổng không âm. Bảng mã do tầng WordPress truyền vào (`$promos`, đọc từ
 *   mã ưu đãi WooCommerce – includes/promos.php); hằng PROMOS (BAYDI50K = 50.000 ₫) chỉ là dự phòng khi không truyền bảng.
 * Tiền là số nguyên đồng (VND không có phần thập phân); mọi phép tính dùng số nguyên, không float.
 *
 * Thuế phí/khách, % trẻ em, % em bé và số khách tối đa cấu hình được (QC-BACKEND BE-MXT-04): tầng WordPress gọi
 * Mxt_Pricing::configure() với giá trị ở Mây Xanh → Cài đặt website (nhóm "Giá & chính sách"). Chưa cấu hình → các hằng
 * bên dưới (giá trị đã duyệt trong PLAN) là mặc định.
 *
 * Lỗi đầu vào: ném InvalidArgumentException với message là MÃ LỖI (vd `pax_max`) để tầng WordPress
 * đổi thành câu tiếng Việt (mxt_pricing_error_message()).
 *
 * @package Mxt_Booking
 */

declare( strict_types=1 );

// Lớp thuần PHP: nạp trong WordPress hoặc trong test CLI (bootstrap định nghĩa MXT_TESTING); gọi thẳng qua web thì thoát.
defined( 'ABSPATH' ) || defined( 'MXT_TESTING' ) || exit;

/**
 * Bộ tính giá.
 */
final class Mxt_Pricing {

	/** Thuế phí mỗi khách mỗi chiều (đồng). */
	const TAX_PER_PAX = 450000;

	/** Trẻ em trả 75 % giá nền. */
	const CHILD_PERCENT = 75;

	/** Em bé trả 10 % giá nền. */
	const INFANT_PERCENT = 10;

	/** Tối đa khách mỗi đơn (tính cả em bé). */
	const MAX_PAX = 9;

	/** Tuổi tối thiểu của người lớn. */
	const ADULT_MIN_AGE = 12;

	/** Tuổi tối thiểu của trẻ em. */
	const CHILD_MIN_AGE = 2;

	/** Tiền tệ. */
	const CURRENCY = 'VND';

	/**
	 * Quy tắc đang dùng (rỗng = mặc định của hằng). Khóa: tax_per_pax, child_percent, infant_percent, max_pax.
	 *
	 * @var array<string,int>
	 */
	private static array $rules = array();

	/** Dự phòng khi không có bảng mã (WooCommerce tắt, test): mã => số tiền giảm mỗi đơn. Nguồn chính: coupon WooCommerce. */
	const PROMOS = array( 'BAYDI50K' => 50000 );

	/**
	 * Khoảng hợp lệ của từng quy tắc: khóa => [mặc định, nhỏ nhất, lớn nhất].
	 *
	 * @return array<string, array{0:int, 1:int, 2:int}>
	 */
	public static function rule_ranges(): array {
		return array(
			'tax_per_pax'    => array( self::TAX_PER_PAX, 0, 5000000 ),
			'child_percent'  => array( self::CHILD_PERCENT, 0, 100 ),
			'infant_percent' => array( self::INFANT_PERCENT, 0, 100 ),
			'max_pax'        => array( self::MAX_PAX, 1, 9 ),
		);
	}

	/**
	 * Đặt quy tắc giá. Khóa lạ hoặc giá trị không phải số nguyên trong khoảng hợp lệ bị bỏ qua (giữ mặc định).
	 *
	 * @param array<string,mixed> $rules Khóa => giá trị.
	 * @return void
	 */
	public static function configure( array $rules ): void {
		$clean = array();
		foreach ( self::rule_ranges() as $key => $range ) {
			if ( isset( $rules[ $key ] ) && is_int( $rules[ $key ] ) && $rules[ $key ] >= $range[1] && $rules[ $key ] <= $range[2] ) {
				$clean[ $key ] = $rules[ $key ];
			}
		}
		self::$rules = $clean;
	}

	/**
	 * Trả quy tắc về mặc định (dùng trong test).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$rules = array();
	}

	/**
	 * Giá trị một quy tắc đang dùng.
	 *
	 * @param string $key tax_per_pax | child_percent | infant_percent | max_pax.
	 * @return int
	 */
	public static function rule( string $key ): int {
		if ( isset( self::$rules[ $key ] ) ) {
			return self::$rules[ $key ];
		}
		$ranges = self::rule_ranges();
		return isset( $ranges[ $key ] ) ? $ranges[ $key ][0] : 0;
	}

	/**
	 * Làm tròn LÊN bội số 1.000 đồng.
	 *
	 * @param int $amount Số tiền (≥ 0).
	 * @return int
	 */
	public static function ceil_thousand( int $amount ): int {
		if ( $amount <= 0 ) {
			return 0;
		}
		return intdiv( $amount + 999, 1000 ) * 1000;
	}

	/**
	 * Giá một trẻ em = ceil_nghìn(child_percent × P) (mặc định 75 %), tính bằng số nguyên.
	 *
	 * @param int $base Giá nền người lớn.
	 * @return int
	 */
	public static function child_fare( int $base ): int {
		return self::percent_ceil_thousand( $base, self::rule( 'child_percent' ) );
	}

	/**
	 * Giá một em bé = ceil_nghìn(infant_percent × P) (mặc định 10 %).
	 *
	 * @param int $base Giá nền người lớn.
	 * @return int
	 */
	public static function infant_fare( int $base ): int {
		return self::percent_ceil_thousand( $base, self::rule( 'infant_percent' ) );
	}

	/**
	 * Làm tròn lên nghìn: ceil_nghìn(P × pct / 100) không qua float: ceil(P × pct / 100000) × 1000.
	 *
	 * @param int $base Giá nền.
	 * @param int $pct  Phần trăm.
	 * @return int
	 */
	private static function percent_ceil_thousand( int $base, int $pct ): int {
		if ( $base <= 0 ) {
			return 0;
		}
		return intdiv( $base * $pct + 99999, 100000 ) * 1000;
	}

	/**
	 * Kiểm số khách. Trả danh sách mã lỗi (rỗng = hợp lệ).
	 *
	 * Mã: `pax_negative`, `adults_min`, `pax_max`, `infants_exceed_adults`.
	 *
	 * @param int $adults   Người lớn.
	 * @param int $children Trẻ em.
	 * @param int $infants  Em bé.
	 * @return string[]
	 */
	public static function validate_passengers( int $adults, int $children, int $infants ): array {
		if ( $adults < 0 || $children < 0 || $infants < 0 ) {
			return array( 'pax_negative' );
		}
		$errors = array();
		if ( $adults < 1 ) {
			$errors[] = 'adults_min';
		}
		if ( $adults + $children + $infants > self::rule( 'max_pax' ) ) {
			$errors[] = 'pax_max';
		}
		if ( $infants > $adults ) {
			$errors[] = 'infants_exceed_adults';
		}
		return $errors;
	}

	/**
	 * Số ghế bị trừ (em bé ngồi cùng người lớn, không chiếm ghế).
	 *
	 * @param int $adults   Người lớn.
	 * @param int $children Trẻ em.
	 * @return int
	 */
	public static function seats_needed( int $adults, int $children ): int {
		return max( 0, $adults ) + max( 0, $children );
	}

	/**
	 * Báo giá một chiều.
	 *
	 * @param int $base     Giá nền người lớn của hạng (đồng, > 0).
	 * @param int $adults   Người lớn.
	 * @param int $children Trẻ em.
	 * @param int $infants  Em bé.
	 * @return array{base:int, adult_unit:int, child_unit:int, infant_unit:int, adult_total:int, child_total:int, infant_total:int, fare:int, pax:int, tax_unit:int, tax:int, total:int}
	 * @throws InvalidArgumentException Mã lỗi khi số khách/giá sai.
	 */
	public static function quote_leg( int $base, int $adults, int $children, int $infants ): array {
		$errors = self::validate_passengers( $adults, $children, $infants );
		if ( $errors ) {
			throw new InvalidArgumentException( $errors[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- mã lỗi nội bộ (a-z_), không in ra trình duyệt; tầng WP đổi thành câu tiếng Việt.
		}
		if ( $base <= 0 ) {
			throw new InvalidArgumentException( 'base_invalid' );
		}
		$child_unit  = self::child_fare( $base );
		$infant_unit = self::infant_fare( $base );
		$adult_total = $base * $adults;
		$child_total = $child_unit * $children;
		$inf_total   = $infant_unit * $infants;
		$pax         = $adults + $children + $infants;
		$fare        = $adult_total + $child_total + $inf_total;
		$tax         = self::rule( 'tax_per_pax' ) * $pax;

		return array(
			'base'         => $base,
			'adult_unit'   => $base,
			'child_unit'   => $child_unit,
			'infant_unit'  => $infant_unit,
			'adult_total'  => $adult_total,
			'child_total'  => $child_total,
			'infant_total' => $inf_total,
			'fare'         => $fare,
			'pax'          => $pax,
			'tax_unit'     => self::rule( 'tax_per_pax' ),
			'tax'          => $tax,
			'total'        => $fare + $tax,
		);
	}

	/**
	 * Giá hiển thị cho 1 người lớn một chiều (giá nền + thuế phí), dùng cho thẻ kết quả.
	 *
	 * @param int $base Giá nền.
	 * @return int
	 */
	public static function adult_display_price( int $base ): int {
		return max( 0, $base ) + self::rule( 'tax_per_pax' );
	}

	/**
	 * Báo giá cả đơn (1 hoặc 2 chiều) kèm mã giảm giá.
	 *
	 * @param int[]                  $bases    Giá nền từng chiều (1 phần tử = một chiều, 2 = khứ hồi).
	 * @param int                    $adults   Người lớn.
	 * @param int                    $children Trẻ em.
	 * @param int                    $infants  Em bé.
	 * @param string                 $promo    Mã giảm giá (rỗng = không dùng). Mã sai → không giảm, `promo_valid` false.
	 * @param array<string,int>|null $promos Bảng mã => số tiền giảm (null = PROMOS dự phòng; WordPress truyền bảng từ coupon).
	 * @return array{legs: array<int, array>, fare_total:int, tax_total:int, subtotal:int, promo:string, promo_valid:bool, discount_total:int, grand_total:int, currency:string}
	 * @throws InvalidArgumentException Mã lỗi (`legs_invalid`, lỗi số khách, `base_invalid`).
	 */
	public static function quote( array $bases, int $adults, int $children, int $infants, string $promo = '', ?array $promos = null ): array {
		$bases = array_values( $bases );
		if ( count( $bases ) < 1 || count( $bases ) > 2 ) {
			throw new InvalidArgumentException( 'legs_invalid' );
		}
		$legs = array();
		$fare = 0;
		$tax  = 0;
		foreach ( $bases as $base ) {
			if ( ! is_int( $base ) ) {
				throw new InvalidArgumentException( 'base_invalid' );
			}
			$leg    = self::quote_leg( $base, $adults, $children, $infants );
			$legs[] = $leg;
			$fare  += $leg['fare'];
			$tax   += $leg['tax'];
		}
		$subtotal = $fare + $tax;
		$code     = self::normalize_code( $promo );
		$amount   = '' === $code ? 0 : self::discount_for( $code, $promos );
		$discount = min( $amount, $subtotal );

		return array(
			'legs'           => $legs,
			'fare_total'     => $fare,
			'tax_total'      => $tax,
			'subtotal'       => $subtotal,
			'promo'          => $amount > 0 ? $code : '',
			'promo_valid'    => $amount > 0,
			'discount_total' => $discount,
			'grand_total'    => max( 0, $subtotal - $discount ),
			'currency'       => self::CURRENCY,
		);
	}

	/**
	 * Chuẩn hóa mã giảm giá: bỏ khoảng trắng, chữ in hoa, chỉ A–Z0–9, tối đa 20 ký tự.
	 *
	 * @param string $code Mã người dùng nhập.
	 * @return string
	 */
	public static function normalize_code( string $code ): string {
		$code = strtoupper( (string) preg_replace( '/\s+/', '', $code ) );
		if ( 1 !== preg_match( '/^[A-Z0-9]{1,20}$/', $code ) ) {
			return '';
		}
		return $code;
	}

	/**
	 * Số tiền giảm của một mã (0 nếu không có).
	 *
	 * @param string                 $code   Mã đã chuẩn hóa.
	 * @param array<string,int>|null $promos Bảng mã (null = PROMOS).
	 * @return int
	 */
	public static function discount_for( string $code, ?array $promos = null ): int {
		$promos = null === $promos ? self::PROMOS : $promos;
		$code   = self::normalize_code( $code );
		if ( '' === $code || ! isset( $promos[ $code ] ) || ! is_int( $promos[ $code ] ) ) {
			return 0;
		}
		return max( 0, $promos[ $code ] );
	}

	/**
	 * Đọc ngày `Y-m-d` nghiêm ngặt (ngày có thật).
	 *
	 * @param string $ymd Ngày.
	 * @return DateTimeImmutable|null
	 */
	private static function parse_date( string $ymd ): ?DateTimeImmutable {
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) ) {
			return null;
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd, new DateTimeZone( 'UTC' ) );
		if ( false === $date || $date->format( 'Y-m-d' ) !== $ymd ) {
			return null;
		}
		return $date;
	}

	/**
	 * Tuổi tròn (số năm đã qua) tại một ngày.
	 *
	 * @param string $dob Ngày sinh `Y-m-d`.
	 * @param string $on  Ngày tính tuổi `Y-m-d` (ngày bay).
	 * @return int|null null nếu ngày sai hoặc ngày sinh sau ngày bay.
	 */
	public static function age_on( string $dob, string $on ): ?int {
		$birth = self::parse_date( $dob );
		$ref   = self::parse_date( $on );
		if ( null === $birth || null === $ref || $birth > $ref ) {
			return null;
		}
		return $birth->diff( $ref )->y;
	}

	/**
	 * Loại khách theo ngày sinh tại ngày bay: adult|child|infant.
	 *
	 * @param string $dob Ngày sinh.
	 * @param string $on  Ngày bay.
	 * @return string|null null nếu ngày không hợp lệ.
	 */
	public static function passenger_type( string $dob, string $on ): ?string {
		$age = self::age_on( $dob, $on );
		if ( null === $age ) {
			return null;
		}
		if ( $age >= self::ADULT_MIN_AGE ) {
			return 'adult';
		}
		return $age >= self::CHILD_MIN_AGE ? 'child' : 'infant';
	}

	/**
	 * Ngày sinh có khớp loại khách đã khai không.
	 *
	 * @param string $type adult|child|infant.
	 * @param string $dob  Ngày sinh.
	 * @param string $on   Ngày bay (chiều về nếu khứ hồi).
	 * @return bool
	 */
	public static function age_matches( string $type, string $dob, string $on ): bool {
		return self::passenger_type( $dob, $on ) === $type;
	}
}
