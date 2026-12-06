<?php
/**
 * Tìm chuyến (T08): đọc bảng `mxt_flight_days`, lọc hãng / khung giờ / giá tối đa, sắp xếp,
 * cờ hết chỗ, tổng tiền xem trước theo số khách bằng Mxt_Pricing.
 *
 * Đầu vào đã được tầng REST kiểm và chuẩn hóa (mxt_rest_search_args()). Chỉ trả dữ liệu chuyến bay
 * công khai (không có dữ liệu đặt chỗ/khách hàng).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Dịch vụ tìm chuyến.
 */
final class Mxt_Search {

	/** Ngưỡng "Chỉ còn N chỗ". */
	const LOW_SEATS = 5;

	/**
	 * Repository.
	 *
	 * @var Mxt_Repository
	 */
	private $repo;

	/**
	 * Dịch vụ ghế (kiểm lười giữ chỗ hết hạn).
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
	 * Tìm chuyến cho một truy vấn đã kiểm.
	 *
	 * @param array $q from, to, date, return_date, adults, children, infants, cabin, airlines[], time_slots[], max_price, sort.
	 * @return array
	 */
	public function search( array $q ) {
		// Kiểm "lười": trả ghế các lượt giữ đã quá hạn giữ chỗ để kết quả đúng ngay cả khi cron chưa chạy.
		$this->seats->release_expired( 50 );

		$airline_ids = array();
		$airlines    = mxt_airlines();
		foreach ( $q['airlines'] as $code ) {
			if ( isset( $airlines[ $code ] ) ) {
				$airline_ids[] = $airlines[ $code ]['id'];
			}
		}

		$out    = $this->leg( $q['from'], $q['to'], $q['date'], $airline_ids, $q );
		$return = '' !== $q['return_date'] ? $this->leg( $q['to'], $q['from'], $q['return_date'], $airline_ids, $q ) : null;
		$cabins = mxt_cabins();

		return array(
			'query'          => array(
				'from'        => $q['from'],
				'to'          => $q['to'],
				'date'        => $q['date'],
				'return_date' => '' !== $q['return_date'] ? $q['return_date'] : null,
				'trip'        => '' !== $q['return_date'] ? 'round_trip' : 'one_way',
				'adults'      => $q['adults'],
				'children'    => $q['children'],
				'infants'     => $q['infants'],
				'cabin'       => $q['cabin'],
				'cabin_label' => $cabins[ $q['cabin'] ],
				'airline'     => $q['airlines'],
				'time_slot'   => $q['time_slots'],
				'max_price'   => $q['max_price'] > 0 ? $q['max_price'] : null,
				'sort'        => $q['sort'],
			),
			'passengers'     => array(
				'adults'       => $q['adults'],
				'children'     => $q['children'],
				'infants'      => $q['infants'],
				'seats_needed' => Mxt_Pricing::seats_needed( $q['adults'], $q['children'] ),
				'label'        => self::passengers_label( $q['adults'], $q['children'], $q['infants'] ),
			),
			'currency'       => Mxt_Pricing::CURRENCY,
			'price_note'     => sprintf( /* translators: 1: thuế phí, 2: % trẻ em, 3: % em bé. */ __( 'Giá đã gồm thuế phí %1$s/khách/chiều. Trẻ em %2$s, em bé %3$s giá vé người lớn.', 'mxt' ), mxt_rule_tax_text(), mxt_rule_percent_text( 'child_percent' ), mxt_rule_percent_text( 'infant_percent' ) ),
			'route'          => $out['route'],
			'count'          => count( $out['results'] ),
			'results'        => $out['results'],
			'return_route'   => null !== $return ? $return['route'] : null,
			'return_count'   => null !== $return ? count( $return['results'] ) : null,
			'return_results' => null !== $return ? $return['results'] : null,
		);
	}

	/**
	 * Một chiều bay.
	 *
	 * @param string $from        Mã đi.
	 * @param string $to          Mã đến.
	 * @param string $date        Ngày.
	 * @param int[]  $airline_ids Lọc hãng.
	 * @param array  $q           Truy vấn.
	 * @return array{route: array, results: array[]}
	 */
	private function leg( $from, $to, $date, array $airline_ids, array $q ) {
		$rows    = $this->repo->find_days( $from, $to, $date, $airline_ids );
		$needed  = Mxt_Pricing::seats_needed( $q['adults'], $q['children'] );
		$cutoff  = $this->cutoff_minutes( $date );
		$results = array();

		foreach ( $rows as $row ) {
			if ( mxt_hm_to_minutes( $row['dep_time'] ) < $cutoff ) {
				continue; // Đã cất cánh hoặc sắp cất cánh: không bán.
			}
			$slot = mxt_time_slot_of( $row['dep_time'] );
			if ( $q['time_slots'] && ! in_array( $slot, $q['time_slots'], true ) ) {
				continue;
			}
			$card = $this->card( $row, $slot, $needed, $q );
			if ( $q['max_price'] > 0 && $card['price'] > $q['max_price'] ) {
				continue;
			}
			$results[] = $card;
		}

		usort(
			$results,
			static function ( $a, $b ) use ( $q ) {
				if ( 'time_asc' === $q['sort'] ) {
					return array( $a['dep_time'], $a['price'], $a['id'] ) <=> array( $b['dep_time'], $b['price'], $b['id'] );
				}
				return array( $a['price'], $a['dep_time'], $a['id'] ) <=> array( $b['price'], $b['dep_time'], $b['id'] );
			}
		);

		// Nhãn "Giá tốt nhất": chuyến còn chỗ có giá thấp nhất ở hạng đang chọn.
		$best = null;
		foreach ( $results as $i => $card ) {
			if ( ! $card['sold_out'] && ( null === $best || $card['price'] < $results[ $best ]['price'] ) ) {
				$best = $i;
			}
		}
		if ( null !== $best ) {
			$results[ $best ]['best_price'] = true;
		}

		$origin      = mxt_airport( $from );
		$destination = mxt_airport( $to );
		return array(
			'route'   => array(
				'from'       => array(
					'code' => $from,
					'city' => $origin['city'],
					'name' => $origin['name'],
				),
				'to'         => array(
					'code' => $to,
					'city' => $destination['city'],
					'name' => $destination['name'],
				),
				'date'       => $date,
				'date_label' => mxt_format_date( $date ),
			),
			'results' => $results,
		);
	}

	/**
	 * Phút trong ngày mà chuyến cất cánh trước đó không còn bán (chỉ áp cho hôm nay).
	 *
	 * @param string $date Ngày bay.
	 * @return int
	 */
	private function cutoff_minutes( $date ) {
		if ( mxt_today() !== $date ) {
			return 0;
		}
		$now = current_datetime();
		/**
		 * Số phút tối thiểu trước giờ cất cánh để còn đặt được.
		 *
		 * @param int $minutes Mặc định 60.
		 */
		$lead = (int) apply_filters( 'mxt_booking_cutoff_minutes', 60 );
		return (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' ) + max( 0, $lead );
	}

	/**
	 * Thẻ một chuyến.
	 *
	 * @param array  $row    Dòng flight_days.
	 * @param string $slot   Khung giờ.
	 * @param int    $needed Số ghế cần.
	 * @param array  $q      Truy vấn.
	 * @return array
	 */
	private function card( array $row, $slot, $needed, array $q ) {
		$airline = mxt_airline_by_id( $row['airline_id'] );
		$cabins  = array();
		foreach ( mxt_cabins() as $cabin => $label ) {
			$base = (int) $row[ 'price_' . $cabin ];
			// Hạng chưa có giá (dữ liệu sửa tay sai) thì coi như không bán, không ném lỗi.
			$left  = $base > 0 ? max( 0, (int) $row[ 'seats_' . $cabin ] ) : 0;
			$quote = $base > 0 ? Mxt_Pricing::quote_leg( $base, $q['adults'], $q['children'], $q['infants'] ) : array( 'total' => 0 );

			$cabins[ $cabin ] = array(
				'label'             => $label,
				'base'              => $base,
				'adult_price'       => Mxt_Pricing::adult_display_price( $base ),
				'adult_price_label' => mxt_format_vnd( Mxt_Pricing::adult_display_price( $base ) ),
				'total'             => $quote['total'],
				'total_label'       => mxt_format_vnd( $quote['total'] ),
				'seats_left'        => $left,
				'seat_status'       => self::seat_status( $left, $needed ),
				'seat_label'        => self::seat_label( $left, $needed ),
				'sold_out'          => $left < $needed,
			);
		}
		$chosen = $cabins[ $q['cabin'] ];

		return array(
			'id'             => (int) $row['id'],
			'flight_no'      => (string) $row['flight_no'],
			'airline'        => array(
				'code'  => null !== $airline ? $airline['code'] : '',
				'name'  => null !== $airline ? $airline['name'] : '',
				'color' => null !== $airline ? $airline['color'] : '',
				'logo'  => null !== $airline ? mxt_airline_logo_url( $airline['code'] ) : '',
			),
			'origin'         => (string) $row['origin'],
			'destination'    => (string) $row['destination'],
			'date'           => (string) $row['flight_date'],
			'date_label'     => mxt_format_date( (string) $row['flight_date'] ),
			'dep_time'       => (string) $row['dep_time'],
			'arr_time'       => (string) $row['arr_time'],
			'duration_min'   => (int) $row['duration_min'],
			'duration_label' => mxt_format_duration( (int) $row['duration_min'] ),
			'stops_label'    => __( 'Bay thẳng', 'mxt' ),
			'time_slot'      => $slot,
			'cabin'          => $q['cabin'],
			'price'          => $chosen['adult_price'],
			'price_label'    => $chosen['adult_price_label'],
			'total'          => $chosen['total'],
			'total_label'    => $chosen['total_label'],
			'seats_left'     => $chosen['seats_left'],
			'sold_out'       => $chosen['sold_out'],
			'best_price'     => false,
			'cabins'         => $cabins,
		);
	}

	/**
	 * Một dòng lịch bay còn bán được không (chưa tới giờ chốt trước cất cánh nếu là hôm nay, ngày ≥ hôm nay).
	 *
	 * @param array $row Dòng flight_days.
	 * @return bool
	 */
	public function bookable( array $row ) {
		$date = (string) $row['flight_date'];
		if ( $date < mxt_today() ) {
			return false;
		}
		return mxt_hm_to_minutes( (string) $row['dep_time'] ) >= $this->cutoff_minutes( $date );
	}

	/**
	 * Giá thấp nhất mỗi ngày trong dải 7 ngày quanh một ngày (giá 1 người lớn đã gồm thuế, chỉ chuyến còn đủ ghế).
	 *
	 * @param string $from   Mã đi.
	 * @param string $to     Mã đến.
	 * @param string $center Ngày giữa `Y-m-d`.
	 * @param string $cabin  Hạng.
	 * @param int    $needed Số ghế cần.
	 * @param string $min    Ngày nhỏ nhất được chọn (hôm nay hoặc ngày đi khi tìm chiều về).
	 * @return array[] Mỗi phần tử: date, weekday, label, price, price_label, available, selectable.
	 */
	public function fares( $from, $to, $center, $cabin, $needed, $min ) {
		$start = mxt_add_days( $center, -3 );
		if ( $start < $min ) {
			$start = $min;
		}
		$end   = mxt_add_days( $start, 6 );
		$rows  = $this->repo->find_days_between( $from, $to, $start, $end );
		$best  = array();
		$short = array(
			1 => __( 'T2', 'mxt' ),
			2 => __( 'T3', 'mxt' ),
			3 => __( 'T4', 'mxt' ),
			4 => __( 'T5', 'mxt' ),
			5 => __( 'T6', 'mxt' ),
			6 => __( 'T7', 'mxt' ),
			7 => __( 'CN', 'mxt' ),
		);
		foreach ( $rows as $row ) {
			$base = (int) $row[ 'price_' . $cabin ];
			if ( $base <= 0 || (int) $row[ 'seats_' . $cabin ] < $needed || ! $this->bookable( $row ) ) {
				continue;
			}
			$price = Mxt_Pricing::adult_display_price( $base );
			$date  = (string) $row['flight_date'];
			if ( ! isset( $best[ $date ] ) || $price < $best[ $date ] ) {
				$best[ $date ] = $price;
			}
		}
		$days = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$date   = mxt_add_days( $start, $i );
			$price  = isset( $best[ $date ] ) ? $best[ $date ] : 0;
			$days[] = array(
				'date'        => $date,
				'weekday'     => $short[ mxt_iso_weekday( $date ) ] ?? '',
				'label'       => substr( $date, 8, 2 ) . '/' . substr( $date, 5, 2 ),
				'long'        => mxt_format_date_long( $date ),
				'price'       => $price,
				'price_label' => $price > 0 ? mxt_format_vnd( $price ) : '',
				'available'   => $price > 0,
			);
		}
		return $days;
	}

	/**
	 * Trạng thái ghế: sold_out (0) | not_enough (< số ghế cần) | low (≤ 5) | available.
	 *
	 * @param int $left   Ghế còn.
	 * @param int $needed Ghế cần.
	 * @return string
	 */
	public static function seat_status( $left, $needed ) {
		if ( $left <= 0 ) {
			return 'sold_out';
		}
		if ( $left < $needed ) {
			return 'not_enough';
		}
		return $left <= self::LOW_SEATS ? 'low' : 'available';
	}

	/**
	 * Nhãn ghế tiếng Việt.
	 *
	 * @param int $left   Ghế còn.
	 * @param int $needed Ghế cần.
	 * @return string
	 */
	public static function seat_label( $left, $needed ) {
		switch ( self::seat_status( $left, $needed ) ) {
			case 'sold_out':
				return __( 'Hết chỗ', 'mxt' );
			case 'not_enough':
				/* translators: %d: số ghế còn. */
				return sprintf( __( 'Chỉ còn %d chỗ, không đủ cho đoàn', 'mxt' ), $left );
			case 'low':
				/* translators: %d: số ghế còn. */
				return sprintf( __( 'Chỉ còn %d chỗ', 'mxt' ), $left );
			default:
				/* translators: %d: số ghế còn. */
				return sprintf( __( 'Còn %d chỗ', 'mxt' ), $left );
		}
	}

	/**
	 * Nhãn số khách: "2 người lớn, 1 trẻ em, 1 em bé".
	 *
	 * @param int $adults   Người lớn.
	 * @param int $children Trẻ em.
	 * @param int $infants  Em bé.
	 * @return string
	 */
	public static function passengers_label( $adults, $children, $infants ) {
		/* translators: %d: số người lớn. */
		$parts = array( sprintf( __( '%d người lớn', 'mxt' ), $adults ) );
		if ( $children > 0 ) {
			/* translators: %d: số trẻ em. */
			$parts[] = sprintf( __( '%d trẻ em', 'mxt' ), $children );
		}
		if ( $infants > 0 ) {
			/* translators: %d: số em bé. */
			$parts[] = sprintf( __( '%d em bé', 'mxt' ), $infants );
		}
		return implode( ', ', $parts );
	}
}
