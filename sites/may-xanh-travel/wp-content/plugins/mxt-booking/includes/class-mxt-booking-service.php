<?php
/**
 * Dịch vụ đặt chỗ (T11): đọc lựa chọn chuyến từ id dòng lịch bay (không tin giá từ client), kiểm còn bán/còn ghế,
 * báo giá bằng Mxt_Pricing; tạo đặt chỗ `pending` + giữ ghế 15 phút qua Mxt_Seat_Service.
 *
 * Thứ tự tạo: giữ ghế từng chiều (booking 0) → lỗi thì trả ghế đã giữ, KHÔNG tạo bản ghi → ghi `mxt_bookings`
 * → gắn hold vào booking. Ghi booking lỗi thì trả lại toàn bộ ghế.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Đặt chỗ.
 */
final class Mxt_Booking_Service {

	/** Khoảng cách tối thiểu (phút) giữa giờ hạ cánh chiều đi và giờ cất cánh chiều về cùng ngày. */
	const MIN_GAP_MINUTES = 120;

	/**
	 * Repository.
	 *
	 * @var Mxt_Repository
	 */
	private $repo;

	/**
	 * Dịch vụ ghế.
	 *
	 * @var Mxt_Seat_Service
	 */
	private $seats;

	/**
	 * Khởi tạo.
	 *
	 * @param Mxt_Repository   $repo  Repository.
	 * @param Mxt_Seat_Service $seats Dịch vụ ghế.
	 */
	public function __construct( Mxt_Repository $repo, Mxt_Seat_Service $seats ) {
		$this->repo  = $repo;
		$this->seats = $seats;
	}

	/**
	 * Câu lỗi tiếng Việt cho mã lỗi lựa chọn.
	 *
	 * @param string $code Mã.
	 * @return string
	 */
	public static function message( $code ) {
		$messages = array(
			'sel_invalid'  => __( 'Lựa chọn chuyến bay không hợp lệ. Vui lòng tìm và chọn lại chuyến.', 'mxt' ),
			/* translators: %d: số khách tối đa. */
			'pax_invalid'  => sprintf( __( 'Số hành khách không hợp lệ (tối đa %d khách, ít nhất 1 người lớn, em bé không nhiều hơn người lớn).', 'mxt' ), Mxt_Pricing::rule( 'max_pax' ) ),
			'not_found'    => __( 'Không tìm thấy chuyến bay đã chọn. Vui lòng tìm lại.', 'mxt' ),
			'departed'     => __( 'Chuyến bay đã chọn không còn mở bán (đã hoặc sắp cất cánh). Vui lòng chọn chuyến khác.', 'mxt' ),
			'route'        => __( 'Chiều về phải là chiều ngược lại của chiều đi và bay sau chiều đi.', 'mxt' ),
			'gap'          => __( 'Chuyến về cùng ngày phải cất cánh sau giờ hạ cánh chiều đi ít nhất 2 giờ.', 'mxt' ),
			'sold_out'     => mxt_error_message( 'sold_out' ),
			'storage'      => mxt_error_message( 'storage_error' ),
			'base_invalid' => mxt_error_message( 'base_invalid' ),
		);
		return isset( $messages[ $code ] ) ? $messages[ $code ] : mxt_error_message( '' );
	}

	/**
	 * Đọc + kiểm lựa chọn `<id>.<hạng>[,<id>.<hạng>]` và số khách; báo giá từ DB.
	 *
	 * @param mixed $sel      Chuỗi lựa chọn (kiểm kiểu ở đây).
	 * @param mixed $adults   Người lớn (chuỗi số).
	 * @param mixed $children Trẻ em.
	 * @param mixed $infants  Em bé.
	 * @return array{ok: bool, code: string, legs: array, pax: array, quote: array|null, ref_date: string, sel: string}
	 */
	public function resolve( $sel, $adults, $children, $infants ) {
		$fail = static function ( $code, $extra = array() ) {
			return array_merge(
				array(
					'ok'       => false,
					'code'     => $code,
					'legs'     => array(),
					'pax'      => array(),
					'quote'    => null,
					'ref_date' => '',
					'sel'      => '',
				),
				$extra
			);
		};
		if ( ! is_string( $sel ) || 1 !== preg_match( '/^\d{1,10}\.(eco|prem|biz)(,\d{1,10}\.(eco|prem|biz))?$/', $sel ) ) {
			return $fail( 'sel_invalid' );
		}
		$pax = array();
		foreach ( array(
			'adults'   => $adults,
			'children' => $children,
			'infants'  => $infants,
		) as $key => $value ) {
			if ( is_int( $value ) ) {
				$value = (string) $value;
			}
			if ( ! is_string( $value ) || 1 !== preg_match( '/^\d{1,2}$/', $value ) ) {
				return $fail( 'pax_invalid' );
			}
			$pax[ $key ] = (int) $value;
		}
		if ( Mxt_Pricing::validate_passengers( $pax['adults'], $pax['children'], $pax['infants'] ) ) {
			return $fail( 'pax_invalid' );
		}
		$needed = Mxt_Pricing::seats_needed( $pax['adults'], $pax['children'] );
		$search = new Mxt_Search( $this->repo, $this->seats );
		$legs   = array();
		foreach ( explode( ',', $sel ) as $i => $part ) {
			list( $id, $cabin ) = explode( '.', $part );
			$day                = $this->repo->find_day( (int) $id );
			if ( null === $day ) {
				return $fail( 'not_found', array( 'pax' => $pax ) );
			}
			if ( ! $search->bookable( $day ) ) {
				return $fail( 'departed', array( 'pax' => $pax ) );
			}
			$base = (int) $day[ 'price_' . $cabin ];
			if ( $base <= 0 ) {
				return $fail( 'base_invalid', array( 'pax' => $pax ) );
			}
			$legs[] = array(
				'day'   => $day,
				'cabin' => $cabin,
				'base'  => $base,
				'left'  => (int) $day[ 'seats_' . $cabin ],
				'type'  => 0 === $i ? 'out' : 'ret',
			);
		}
		if ( 2 === count( $legs ) ) {
			$out = $legs[0]['day'];
			$ret = $legs[1]['day'];
			if ( $ret['origin'] !== $out['destination'] || $ret['destination'] !== $out['origin'] || $ret['flight_date'] < $out['flight_date'] ) {
				return $fail( 'route', array( 'pax' => $pax ) );
			}
			if ( $ret['flight_date'] === $out['flight_date'] ) {
				$arrive = mxt_hm_to_minutes( $out['dep_time'] ) + (int) $out['duration_min'];
				if ( mxt_hm_to_minutes( $ret['dep_time'] ) < $arrive + self::MIN_GAP_MINUTES ) {
					return $fail( 'gap', array( 'pax' => $pax ) );
				}
			}
		}
		$quote  = Mxt_Pricing::quote( array_column( $legs, 'base' ), $pax['adults'], $pax['children'], $pax['infants'] );
		$result = array(
			'ok'       => true,
			'code'     => '',
			'legs'     => $legs,
			'pax'      => $pax,
			'quote'    => $quote,
			'ref_date' => (string) end( $legs )['day']['flight_date'],
			'sel'      => $sel,
			'needed'   => $needed,
		);
		foreach ( $legs as $leg ) {
			if ( $leg['left'] < $needed ) {
				$result['ok']   = false;
				$result['code'] = 'sold_out';
			}
		}
		return $result;
	}

	/**
	 * Tạo đặt chỗ `pending` + giữ ghế. Gọi sau khi dữ liệu hành khách đã được kiểm.
	 *
	 * @param array $resolved   Kết quả resolve() (ok = true).
	 * @param array $contact    name, phone, email (đã chuẩn hóa).
	 * @param array $passengers Danh sách {type, name, dob, gender}.
	 * @return array{ok: bool, code: string, booking_id?: int, created_at?: string, expires_at?: string}
	 */
	public function create( array $resolved, array $contact, array $passengers ) {
		$held = array();
		foreach ( $resolved['legs'] as $leg ) {
			$res = $this->seats->hold( (int) $leg['day']['id'], $leg['cabin'], (int) $resolved['needed'], 0 );
			if ( ! $res['ok'] ) {
				foreach ( $held as $hold ) {
					$this->seats->release( $hold['hold_id'] );
				}
				return array(
					'ok'   => false,
					'code' => 'sold_out' === $res['code'] ? 'sold_out' : 'storage',
				);
			}
			$held[] = $res;
		}
		$expires = min( array_column( $held, 'expires_at' ) );
		$now     = mxt_now_utc();
		$quote   = $resolved['quote'];
		$id      = $this->repo->insert_booking(
			array(
				'out_day_id'      => (int) $resolved['legs'][0]['day']['id'],
				'ret_day_id'      => isset( $resolved['legs'][1] ) ? (int) $resolved['legs'][1]['day']['id'] : 0,
				'cabin'           => $resolved['legs'][0]['cabin'],
				'adults'          => $resolved['pax']['adults'],
				'children'        => $resolved['pax']['children'],
				'infants'         => $resolved['pax']['infants'],
				'contact_name'    => $contact['name'],
				'contact_phone'   => $contact['phone'],
				'contact_email'   => $contact['email'],
				'passengers'      => (string) wp_json_encode( array_values( $passengers ), JSON_UNESCAPED_UNICODE ),
				'fare_total'      => $quote['fare_total'],
				'tax_total'       => $quote['tax_total'],
				'grand_total'     => $quote['grand_total'],
				'note'            => '',
				'ip_hash'         => function_exists( 'mxt_ip_hash' ) ? mxt_ip_hash() : '',
				'hold_expires_at' => $expires,
				'created_at'      => $now,
			)
		);
		if ( $id <= 0 ) {
			foreach ( $held as $hold ) {
				$this->seats->release( $hold['hold_id'] );
			}
			return array(
				'ok'   => false,
				'code' => 'storage',
			);
		}
		foreach ( $held as $hold ) {
			$this->repo->assign_hold_booking( $hold['hold_id'], $id );
		}
		// Mã đặt chỗ 6 ký tự cấp ngay khi tạo bản ghi (T15; UNIQUE, thử lại khi trùng).
		mxt_booking_assign_ref( $id );
		/**
		 * Sau khi tạo đặt chỗ `pending` + giữ ghế (T13 nối giỏ WooCommerce, T18 báo admin).
		 *
		 * @param int   $id       Id đặt chỗ.
		 * @param array $resolved Lựa chọn + báo giá.
		 */
		do_action( 'mxt_booking_created', $id, $resolved );
		return array(
			'ref'        => mxt_booking_assign_ref( $id ),
			'ok'         => true,
			'code'       => '',
			'booking_id' => $id,
			'created_at' => $now,
			'expires_at' => $expires,
		);
	}
}

/**
 * Dịch vụ đặt chỗ dùng chung trong request.
 *
 * @return Mxt_Booking_Service
 */
function mxt_booking_service() {
	static $service = null;
	if ( null === $service ) {
		$service = new Mxt_Booking_Service( mxt_repository(), mxt_seat_service() );
	}
	return $service;
}
