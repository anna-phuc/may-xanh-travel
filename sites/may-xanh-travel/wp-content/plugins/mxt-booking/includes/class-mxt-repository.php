<?php
/**
 * Repository $wpdb cho bảng tùy chỉnh (T03, T06).
 *
 * - Truy vấn lịch bay theo ngày (`mxt_flight_days`) cho tìm chuyến và bộ sinh lịch.
 * - Cài đặt Mxt_Seat_Repository (trừ/cộng ghế nguyên tử, bản ghi giữ chỗ) cho Mxt_Seat_Service.
 *
 * Mọi câu SQL qua $wpdb->prepare, cú pháp chung MySQL/SQLite: trừ ghế bằng
 * `UPDATE … SET seats = seats - n WHERE id = … AND seats >= n` rồi kiểm số dòng bị ảnh hưởng;
 * chuyển trạng thái giữ chỗ bằng `UPDATE … WHERE id = … AND status = <cũ>` (compare-and-set).
 * Tên bảng/cột lấy từ danh sách trắng trong code, không từ input.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- bảng tùy chỉnh của plugin; không có API core tương đương.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- chỉ nội suy tên bảng/cột từ danh sách trắng.

/**
 * Truy cập bảng mxt_* qua $wpdb.
 */
class Mxt_Repository implements Mxt_Seat_Repository {

	/**
	 * Cột ghế theo hạng (danh sách trắng).
	 */
	const SEAT_COLUMNS = array(
		'eco'  => 'seats_eco',
		'prem' => 'seats_prem',
		'biz'  => 'seats_biz',
	);

	/**
	 * Bảng lịch bay theo ngày.
	 *
	 * @return string
	 */
	private function days_table() {
		return Mxt_DB::table( 'flight_days' );
	}

	/**
	 * Bảng giữ chỗ.
	 *
	 * @return string
	 */
	private function holds_table() {
		return Mxt_DB::table( 'holds' );
	}

	/**
	 * Ép kiểu một dòng flight_days (SQLite/MySQL trả chuỗi).
	 *
	 * @param array $row Dòng thô.
	 * @return array
	 */
	private function cast_day( array $row ) {
		foreach ( array( 'id', 'flight_id', 'airline_id', 'duration_min', 'price_eco', 'price_prem', 'price_biz', 'seats_eco', 'seats_prem', 'seats_biz' ) as $key ) {
			if ( isset( $row[ $key ] ) ) {
				$row[ $key ] = (int) $row[ $key ];
			}
		}
		return $row;
	}

	// Lịch bay theo ngày.

	/**
	 * Một dòng lịch bay theo id.
	 *
	 * @param int $id Id dòng.
	 * @return array|null
	 */
	public function find_day( $id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->days_table()} WHERE id = %d", (int) $id ),
			ARRAY_A
		);
		return $row ? $this->cast_day( $row ) : null;
	}

	/**
	 * Các chuyến của một tuyến trong một ngày, sắp theo giờ cất cánh.
	 *
	 * @param string $origin      Mã sân bay đi (đã kiểm).
	 * @param string $destination Mã sân bay đến (đã kiểm).
	 * @param string $date        Ngày `Y-m-d` (đã kiểm).
	 * @param int[]  $airline_ids Lọc theo hãng (rỗng = mọi hãng).
	 * @return array[]
	 */
	public function find_days( $origin, $destination, $date, array $airline_ids = array() ) {
		global $wpdb;
		$sql  = "SELECT * FROM {$this->days_table()} WHERE origin = %s AND destination = %s AND flight_date = %s";
		$args = array( (string) $origin, (string) $destination, (string) $date );

		$airline_ids = array_values( array_unique( array_filter( array_map( 'intval', $airline_ids ) ) ) );
		if ( $airline_ids ) {
			$sql .= ' AND airline_id IN (' . implode( ', ', array_fill( 0, count( $airline_ids ), '%d' ) ) . ')';
			$args = array_merge( $args, $airline_ids );
		}
		$sql .= ' ORDER BY dep_time ASC, id ASC';

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql chỉ gồm placeholder.
		return array_map( array( $this, 'cast_day' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Những ngày đã có dòng của một chuyến mẫu trong khoảng [from, to].
	 *
	 * @param int    $flight_id Id bài mxt_flight.
	 * @param string $from      Ngày đầu `Y-m-d`.
	 * @param string $to        Ngày cuối `Y-m-d`.
	 * @return string[] Danh sách ngày.
	 */
	public function existing_dates( $flight_id, $from, $to ) {
		global $wpdb;
		$dates = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT flight_date FROM {$this->days_table()} WHERE flight_id = %d AND flight_date >= %s AND flight_date <= %s",
				(int) $flight_id,
				(string) $from,
				(string) $to
			)
		);
		return array_map( 'strval', is_array( $dates ) ? $dates : array() );
	}

	/**
	 * Thêm một dòng lịch bay. Không ghi đè (UNIQUE flight_id + flight_date chặn trùng).
	 *
	 * @param array $row Cột => giá trị (đã tính sẵn).
	 * @return int Id mới, 0 nếu lỗi.
	 */
	public function insert_day( array $row ) {
		global $wpdb;
		$data   = array(
			'flight_id'    => (int) $row['flight_id'],
			'flight_no'    => (string) $row['flight_no'],
			'airline_id'   => (int) $row['airline_id'],
			'origin'       => (string) $row['origin'],
			'destination'  => (string) $row['destination'],
			'flight_date'  => (string) $row['flight_date'],
			'dep_time'     => (string) $row['dep_time'],
			'arr_time'     => (string) $row['arr_time'],
			'duration_min' => (int) $row['duration_min'],
			'price_eco'    => (int) $row['price_eco'],
			'price_prem'   => (int) $row['price_prem'],
			'price_biz'    => (int) $row['price_biz'],
			'seats_eco'    => (int) $row['seats_eco'],
			'seats_prem'   => (int) $row['seats_prem'],
			'seats_biz'    => (int) $row['seats_biz'],
			'updated_at'   => mxt_now_utc(),
		);
		$format = array( '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s' );
		$ok     = $wpdb->insert( $this->days_table(), $data, $format );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Đếm số dòng lịch bay (toàn bảng hoặc trong khoảng ngày).
	 *
	 * @param string $from Ngày đầu (rỗng = không giới hạn).
	 * @param string $to   Ngày cuối (rỗng = không giới hạn).
	 * @return int
	 */
	public function count_days( $from = '', $to = '' ) {
		global $wpdb;
		if ( '' === $from || '' === $to ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->days_table()}" );
		}
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->days_table()} WHERE flight_date >= %s AND flight_date <= %s",
				(string) $from,
				(string) $to
			)
		);
	}

	// Mxt_Seat_Repository.

	/**
	 * {@inheritDoc}
	 *
	 * @param int    $flight_day_id Id dòng lịch bay.
	 * @param string $cabin         eco|prem|biz.
	 * @return int|null
	 */
	public function get_seats( int $flight_day_id, string $cabin ): ?int {
		global $wpdb;
		if ( ! isset( self::SEAT_COLUMNS[ $cabin ] ) ) {
			return null;
		}
		$col   = self::SEAT_COLUMNS[ $cabin ];
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT {$col} FROM {$this->days_table()} WHERE id = %d", $flight_day_id ) );
		return null === $value ? null : (int) $value;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int    $flight_day_id Id dòng lịch bay.
	 * @param string $cabin         eco|prem|biz.
	 * @param int    $seats         Số ghế (> 0).
	 * @return bool
	 */
	public function decrement_seats( int $flight_day_id, string $cabin, int $seats ): bool {
		global $wpdb;
		if ( ! isset( self::SEAT_COLUMNS[ $cabin ] ) || $seats <= 0 ) {
			return false;
		}
		$col = self::SEAT_COLUMNS[ $cabin ];
		$res = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->days_table()} SET {$col} = {$col} - %d, updated_at = %s WHERE id = %d AND {$col} >= %d",
				$seats,
				mxt_now_utc(),
				$flight_day_id,
				$seats
			)
		);
		return 1 === (int) $res;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int    $flight_day_id Id dòng lịch bay.
	 * @param string $cabin         eco|prem|biz.
	 * @param int    $seats         Số ghế (> 0).
	 * @return bool
	 */
	public function increment_seats( int $flight_day_id, string $cabin, int $seats ): bool {
		global $wpdb;
		if ( ! isset( self::SEAT_COLUMNS[ $cabin ] ) || $seats <= 0 ) {
			return false;
		}
		$col = self::SEAT_COLUMNS[ $cabin ];
		$res = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->days_table()} SET {$col} = {$col} + %d, updated_at = %s WHERE id = %d",
				$seats,
				mxt_now_utc(),
				$flight_day_id
			)
		);
		return 1 === (int) $res;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $hold booking_id, flight_day_id, cabin, seats, status, expires_at, created_at.
	 * @return int
	 */
	public function insert_hold( array $hold ): int {
		global $wpdb;
		$ok = $wpdb->insert(
			$this->holds_table(),
			array(
				'booking_id'    => (int) $hold['booking_id'],
				'flight_day_id' => (int) $hold['flight_day_id'],
				'cabin'         => (string) $hold['cabin'],
				'seats'         => (int) $hold['seats'],
				'status'        => (string) $hold['status'],
				'expires_at'    => (string) $hold['expires_at'],
				'created_at'    => (string) $hold['created_at'],
				'updated_at'    => (string) $hold['created_at'],
			),
			array( '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $hold_id Id giữ chỗ.
	 * @return array|null
	 */
	public function get_hold( int $hold_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->holds_table()} WHERE id = %d", $hold_id ),
			ARRAY_A
		);
		if ( ! $row ) {
			return null;
		}
		foreach ( array( 'id', 'booking_id', 'flight_day_id', 'seats' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		return $row;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int    $hold_id Id giữ chỗ.
	 * @param string $from    Trạng thái hiện tại bắt buộc.
	 * @param string $to      Trạng thái mới.
	 * @param string $now     Thời điểm UTC `Y-m-d H:i:s`.
	 * @return bool
	 */
	public function transition_hold( int $hold_id, string $from, string $to, string $now ): bool {
		global $wpdb;
		$res = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->holds_table()} SET status = %s, updated_at = %s WHERE id = %d AND status = %s",
				$to,
				$now,
				$hold_id,
				$from
			)
		);
		return 1 === (int) $res;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $now   Thời điểm UTC `Y-m-d H:i:s`.
	 * @param int    $limit Số tối đa.
	 * @return int[]
	 */
	public function expired_active_hold_ids( string $now, int $limit ): array {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$this->holds_table()} WHERE status = %s AND expires_at <= %s ORDER BY id ASC LIMIT %d",
				'active',
				$now,
				max( 1, $limit )
			)
		);
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	// Dải ngày (T10) và đặt chỗ (T11).

	/**
	 * Các chuyến của một tuyến trong khoảng ngày [from, to] (dải 7 ngày có giá thấp nhất).
	 *
	 * @param string $origin      Mã đi (đã kiểm).
	 * @param string $destination Mã đến (đã kiểm).
	 * @param string $from        Ngày đầu `Y-m-d`.
	 * @param string $to          Ngày cuối `Y-m-d`.
	 * @return array[]
	 */
	public function find_days_between( $origin, $destination, $from, $to ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->days_table()} WHERE origin = %s AND destination = %s AND flight_date >= %s AND flight_date <= %s ORDER BY flight_date ASC, dep_time ASC",
				(string) $origin,
				(string) $destination,
				(string) $from,
				(string) $to
			),
			ARRAY_A
		);
		return array_map( array( $this, 'cast_day' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Bảng đặt chỗ.
	 *
	 * @return string
	 */
	private function bookings_table() {
		return Mxt_DB::table( 'bookings' );
	}

	/**
	 * Ghi một đặt chỗ mới (trạng thái `pending`, mã `ref` cấp ở T15).
	 *
	 * @param array $b Dữ liệu đã kiểm (khóa theo cột).
	 * @return int Id mới, 0 nếu lỗi.
	 */
	public function insert_booking( array $b ) {
		global $wpdb;
		$data   = array(
			'status'          => 'pending',
			'out_day_id'      => (int) $b['out_day_id'],
			'cabin'           => (string) $b['cabin'],
			'adults'          => (int) $b['adults'],
			'children'        => (int) $b['children'],
			'infants'         => (int) $b['infants'],
			'contact_name'    => (string) $b['contact_name'],
			'contact_phone'   => (string) $b['contact_phone'],
			'contact_email'   => (string) $b['contact_email'],
			'passengers'      => (string) $b['passengers'],
			'fare_total'      => (int) $b['fare_total'],
			'tax_total'       => (int) $b['tax_total'],
			'discount_total'  => 0,
			'grand_total'     => (int) $b['grand_total'],
			'currency'        => 'VND',
			'note'            => (string) $b['note'],
			'ip_hash'         => isset( $b['ip_hash'] ) ? substr( preg_replace( '/[^a-f0-9]/', '', (string) $b['ip_hash'] ), 0, 24 ) : '',
			'hold_expires_at' => (string) $b['hold_expires_at'],
			'created_at'      => (string) $b['created_at'],
			'updated_at'      => (string) $b['created_at'],
		);
		$format = array( '%s', '%d', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' );
		if ( ! empty( $b['ret_day_id'] ) ) {
			$data['ret_day_id'] = (int) $b['ret_day_id'];
			$format[]           = '%d';
		}
		$ok = $wpdb->insert( $this->bookings_table(), $data, $format );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Một đặt chỗ theo id (dữ liệu cá nhân: chỉ gọi khi đã kiểm quyền/chữ ký ở tầng trên).
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public function find_booking( $id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->bookings_table()} WHERE id = %d", (int) $id ),
			ARRAY_A
		);
		if ( ! $row ) {
			return null;
		}
		foreach ( array( 'id', 'out_day_id', 'ret_day_id', 'adults', 'children', 'infants', 'fare_total', 'tax_total', 'discount_total', 'grand_total' ) as $key ) {
			$row[ $key ] = null === $row[ $key ] ? null : (int) $row[ $key ];
		}
		return $row;
	}

	/**
	 * Gắn lượt giữ chỗ (đang chưa thuộc đặt chỗ nào) vào một đặt chỗ.
	 *
	 * @param int $hold_id    Id giữ chỗ.
	 * @param int $booking_id Id đặt chỗ.
	 * @return bool
	 */
	public function assign_hold_booking( $hold_id, $booking_id ) {
		global $wpdb;
		$res = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->holds_table()} SET booking_id = %d WHERE id = %d AND booking_id = 0",
				(int) $booking_id,
				(int) $hold_id
			)
		);
		return 1 === (int) $res;
	}

	/**
	 * Các lượt giữ chỗ của một đặt chỗ.
	 *
	 * @param int $booking_id Id đặt chỗ.
	 * @return array[]
	 */
	public function holds_for_booking( $booking_id ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$this->holds_table()} WHERE booking_id = %d ORDER BY id ASC", (int) $booking_id ),
			ARRAY_A
		);
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			foreach ( array( 'id', 'booking_id', 'flight_day_id', 'seats' ) as $key ) {
				$row[ $key ] = (int) $row[ $key ];
			}
			$out[] = $row;
		}
		return $out;
	}

	// Hoàn tất đặt chỗ (T13–T15).

	/**
	 * Cột đặt chỗ được phép cập nhật qua update_booking() (danh sách trắng) => định dạng.
	 */
	const BOOKING_UPDATABLE = array(
		'status'          => '%s',
		'order_id'        => '%d',
		'contact_name'    => '%s',
		'contact_phone'   => '%s',
		'contact_email'   => '%s',
		'fare_total'      => '%d',
		'tax_total'       => '%d',
		'discount_total'  => '%d',
		'grand_total'     => '%d',
		'note'            => '%s',
		'hold_expires_at' => '%s',
		'paid_at'         => '%s',
	);

	/**
	 * Cập nhật một đặt chỗ. Có `$from_status` thì chỉ cập nhật khi trạng thái hiện tại khớp (compare-and-set),
	 * nhờ vậy chuyển trạng thái (xác nhận, huỷ) chỉ thắng đúng một lần dù có nhiều tiến trình.
	 *
	 * @param int         $id          Id đặt chỗ.
	 * @param array       $fields      Cột => giá trị (chỉ cột trong BOOKING_UPDATABLE).
	 * @param string|null $from_status Trạng thái bắt buộc hiện tại (null = không kiểm).
	 * @return bool true nếu đúng 1 dòng được cập nhật.
	 */
	public function update_booking( $id, array $fields, $from_status = null ) {
		global $wpdb;
		$data   = array();
		$format = array();
		foreach ( $fields as $col => $value ) {
			if ( isset( self::BOOKING_UPDATABLE[ $col ] ) ) {
				$data[ $col ] = '%d' === self::BOOKING_UPDATABLE[ $col ] ? (int) $value : (string) $value;
				$format[]     = self::BOOKING_UPDATABLE[ $col ];
			}
		}
		if ( ! $data ) {
			return false;
		}
		$data['updated_at'] = mxt_now_utc();
		$format[]           = '%s';
		$where              = array( 'id' => (int) $id );
		$where_format       = array( '%d' );
		if ( null !== $from_status ) {
			$where['status'] = (string) $from_status;
			$where_format[]  = '%s';
		}
		return 1 === (int) $wpdb->update( $this->bookings_table(), $data, $where, $format, $where_format );
	}

	/**
	 * Mã đặt chỗ đã được dùng chưa.
	 *
	 * @param string $ref Mã 6 ký tự.
	 * @return bool
	 */
	public function ref_exists( $ref ) {
		global $wpdb;
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$this->bookings_table()} WHERE ref = %s LIMIT 1", (string) $ref ) );
	}

	/**
	 * Gắn mã cho đặt chỗ chưa có mã. Trả false khi mã đã có người dùng (kiểm trước + ràng buộc UNIQUE của bảng
	 * chặn trường hợp hai tiến trình chọn trùng cùng lúc) để tầng trên thử mã khác.
	 *
	 * @param int    $id  Id đặt chỗ.
	 * @param string $ref Mã.
	 * @return bool
	 */
	public function set_ref_if_unique( $id, $ref ) {
		global $wpdb;
		if ( $this->ref_exists( $ref ) ) {
			return false;
		}
		// Vi phạm UNIQUE (hiếm, khi chạy đua) chỉ cần trả false để thử mã khác, không ghi lỗi DB vào log.
		$suppress = $wpdb->suppress_errors( true );
		$res      = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->bookings_table()} SET ref = %s, updated_at = %s WHERE id = %d AND ref IS NULL",
				(string) $ref,
				mxt_now_utc(),
				(int) $id
			)
		);
		$wpdb->suppress_errors( $suppress );
		return 1 === (int) $res;
	}

	/**
	 * Đặt chỗ theo mã (mã đã chuẩn hóa in hoa).
	 *
	 * @param string $ref Mã.
	 * @return array|null
	 */
	public function find_booking_by_ref( $ref ) {
		global $wpdb;
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$this->bookings_table()} WHERE ref = %s LIMIT 1", (string) $ref ) );
		return null === $id ? null : $this->find_booking( (int) $id );
	}

	/**
	 * Đổi hạn các lượt giữ chỗ còn `active` của một đặt chỗ (chờ chuyển khoản) và hạn trên bản ghi đặt chỗ.
	 *
	 * @param int    $booking_id Id đặt chỗ.
	 * @param string $expires    Hạn mới UTC `Y-m-d H:i:s`.
	 * @return int Số lượt giữ chỗ đã đổi hạn.
	 */
	public function extend_active_holds( $booking_id, $expires ) {
		global $wpdb;
		$res = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->holds_table()} SET expires_at = %s, updated_at = %s WHERE booking_id = %d AND status = %s",
				(string) $expires,
				mxt_now_utc(),
				(int) $booking_id,
				'active'
			)
		);
		return (int) $res;
	}

	/**
	 * Id các đặt chỗ `pending` đã quá hạn giữ chỗ (cron dọn).
	 *
	 * @param string $now   Thời điểm UTC `Y-m-d H:i:s`.
	 * @param int    $limit Số tối đa.
	 * @return int[]
	 */
	public function expired_pending_booking_ids( $now, $limit ) {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$this->bookings_table()} WHERE status = %s AND hold_expires_at IS NOT NULL AND hold_expires_at <= %s ORDER BY id ASC LIMIT %d",
				'pending',
				(string) $now,
				max( 1, (int) $limit )
			)
		);
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Đếm đặt chỗ `pending` còn hạn giữ chỗ theo email hoặc IP băm (SEC-MXT-02).
	 *
	 * @param string $field         `contact_email` | `ip_hash`.
	 * @param string $value         Giá trị (rỗng → 0).
	 * @param string $now           Thời điểm UTC `Y-m-d H:i:s`.
	 * @param bool   $transfer_only Chỉ đếm đặt chỗ đang chờ chuyển khoản (note = `await_transfer`).
	 * @param int    $exclude_id    Bỏ qua đặt chỗ này (0 = không bỏ).
	 * @return int
	 */
	public function count_pending_by( $field, $value, $now, $transfer_only = false, $exclude_id = 0 ) {
		global $wpdb;
		if ( ! in_array( $field, array( 'contact_email', 'ip_hash' ), true ) || '' === (string) $value ) {
			return 0;
		}
		$column = 'contact_email' === $field ? 'LOWER(contact_email)' : 'ip_hash';
		$value  = 'contact_email' === $field ? strtolower( (string) $value ) : (string) $value;
		$sql    = "SELECT COUNT(*) FROM {$this->bookings_table()} WHERE status = %s AND {$column} = %s AND hold_expires_at IS NOT NULL AND hold_expires_at > %s AND id <> %d";
		$args   = array( 'pending', $value, (string) $now, (int) $exclude_id );
		if ( $transfer_only ) {
			$sql   .= ' AND note = %s';
			$args[] = 'await_transfer';
		}
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql chỉ ghép tên bảng/cột trong danh sách trắng, giá trị qua placeholder.
	}

	/**
	 * Ghế đang giữ (`active`, còn hạn) trên một chuyến-ngày + hạng, tách riêng phần giữ cho chuyển khoản (SEC-MXT-02).
	 *
	 * @param int    $flight_day_id Id chuyến-ngày.
	 * @param string $cabin         eco|prem|biz.
	 * @param string $now           Thời điểm UTC.
	 * @param int    $exclude_booking Bỏ qua lượt giữ của đặt chỗ này.
	 * @return array{active: int, confirmed: int, transfer: int} active = mọi lượt đang giữ (kể cả quá hạn chưa dọn – ghế vẫn đang trừ).
	 */
	public function held_seats_summary( $flight_day_id, $cabin, $now, $exclude_booking = 0 ) {
		global $wpdb;
		$holds = $this->holds_table();
		$book  = $this->bookings_table();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					SUM(CASE WHEN h.status = %s THEN h.seats ELSE 0 END) AS active_seats,
					SUM(CASE WHEN h.status = %s THEN h.seats ELSE 0 END) AS confirmed_seats,
					SUM(CASE WHEN h.status = %s AND h.expires_at > %s AND b.status = %s AND b.note = %s AND h.booking_id <> %d THEN h.seats ELSE 0 END) AS transfer_seats
				FROM {$holds} h LEFT JOIN {$book} b ON b.id = h.booking_id
				WHERE h.flight_day_id = %d AND h.cabin = %s",
				'active',
				'confirmed',
				'active',
				(string) $now,
				'pending',
				'await_transfer',
				(int) $exclude_booking,
				(int) $flight_day_id,
				(string) $cabin
			),
			ARRAY_A
		);
		return array(
			'active'    => is_array( $row ) ? (int) $row['active_seats'] : 0,
			'confirmed' => is_array( $row ) ? (int) $row['confirmed_seats'] : 0,
			'transfer'  => is_array( $row ) ? (int) $row['transfer_seats'] : 0,
		);
	}

	// Trang quản trị (T18) – chỉ gọi sau khi đã kiểm manage_options.

	/**
	 * Điều kiện WHERE cho danh sách đặt chỗ.
	 *
	 * @param string $status pending|confirmed|cancelled|'' (tất cả).
	 * @param string $search Mã / email / tên (rỗng = không lọc).
	 * @return array{0: string, 1: array} SQL (bắt đầu bằng " WHERE 1=1") và tham số.
	 */
	private function bookings_where( $status, $search ) {
		global $wpdb;
		$sql  = ' WHERE 1=1';
		$args = array();
		if ( in_array( $status, array( 'pending', 'confirmed', 'cancelled' ), true ) ) {
			$sql   .= ' AND status = %s';
			$args[] = $status;
		}
		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$sql   .= ' AND (ref LIKE %s OR contact_email LIKE %s OR contact_name LIKE %s)';
			$args[] = $like;
			$args[] = $like;
			$args[] = $like;
		}
		return array( $sql, $args );
	}

	/**
	 * Danh sách đặt chỗ cho trang quản trị.
	 *
	 * @param string $status  Trạng thái lọc.
	 * @param string $search  Từ khóa.
	 * @param string $orderby id|created_at|grand_total.
	 * @param string $order   ASC|DESC.
	 * @param int    $limit   Số dòng.
	 * @param int    $offset  Bỏ qua.
	 * @return array[]
	 */
	public function list_bookings( $status, $search, $orderby, $order, $limit, $offset ) {
		global $wpdb;
		$orderby       = in_array( $orderby, array( 'id', 'created_at', 'grand_total' ), true ) ? $orderby : 'id';
		$order         = 'ASC' === $order ? 'ASC' : 'DESC';
		list( $w, $a ) = $this->bookings_where( (string) $status, (string) $search );
		$a[]           = max( 1, (int) $limit );
		$a[]           = max( 0, (int) $offset );
		$rows          = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $w mang placeholder của bộ lọc, $a đủ tham số tương ứng.
			$wpdb->prepare( "SELECT * FROM {$this->bookings_table()}{$w} ORDER BY {$orderby} {$order}, id DESC LIMIT %d OFFSET %d", $a ),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Đếm đặt chỗ theo bộ lọc.
	 *
	 * @param string $status Trạng thái.
	 * @param string $search Từ khóa.
	 * @return int
	 */
	public function count_bookings( $status, $search ) {
		global $wpdb;
		list( $w, $a ) = $this->bookings_where( (string) $status, (string) $search );
		$sql           = "SELECT COUNT(*) FROM {$this->bookings_table()}{$w}";
		return (int) ( $a ? $wpdb->get_var( $wpdb->prepare( $sql, $a ) ) : $wpdb->get_var( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql chỉ gồm tên bảng + placeholder; không có tham số thì không có giá trị người dùng.
	}

	/**
	 * Số đặt chỗ theo từng trạng thái (một truy vấn).
	 *
	 * @return array<string,int>
	 */
	public function count_bookings_by_status() {
		global $wpdb;
		$out  = array(
			'pending'   => 0,
			'confirmed' => 0,
			'cancelled' => 0,
		);
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$this->bookings_table()} GROUP BY status", ARRAY_A );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( isset( $out[ $row['status'] ] ) ) {
				$out[ $row['status'] ] = (int) $row['n'];
			}
		}
		return $out;
	}

	/**
	 * Nhiều dòng lịch bay theo id (một truy vấn) – tránh truy vấn trong vòng lặp ở bảng quản trị.
	 *
	 * @param int[] $ids Id.
	 * @return array<int,array> id => dòng.
	 */
	public function find_days_by_ids( array $ids ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$place = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->days_table()} WHERE id IN ({$place})", $ids ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $place là chuỗi %d sinh theo số id.
		$out   = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$row               = $this->cast_day( $row );
			$out[ $row['id'] ] = $row;
		}
		return $out;
	}

	/**
	 * Lịch bay theo ngày cho trang quản trị (lọc tuyến / ngày).
	 *
	 * @param string $origin      Mã đi ('' = mọi).
	 * @param string $destination Mã đến ('' = mọi).
	 * @param string $date        Ngày `Y-m-d` ('' = mọi).
	 * @param int    $limit       Số dòng.
	 * @param int    $offset      Bỏ qua.
	 * @return array{rows: array[], total: int}
	 */
	public function admin_days( $origin, $destination, $date, $limit, $offset ) {
		global $wpdb;
		$sql  = ' WHERE 1=1';
		$args = array();
		foreach ( array(
			'origin'      => $origin,
			'destination' => $destination,
			'flight_date' => $date,
		) as $col => $value ) {
			if ( '' !== (string) $value ) {
				$sql   .= " AND {$col} = %s";
				$args[] = (string) $value;
			}
		}
		$count_sql = "SELECT COUNT(*) FROM {$this->days_table()}{$sql}";
		$total     = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- cột lấy từ danh sách trắng, giá trị qua placeholder %s.
		$args[]    = max( 1, (int) $limit );
		$args[]    = max( 0, (int) $offset );
		$rows      = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $sql mang placeholder %s của bộ lọc, $args đủ tham số.
			$wpdb->prepare( "SELECT * FROM {$this->days_table()}{$sql} ORDER BY flight_date ASC, origin ASC, destination ASC, dep_time ASC LIMIT %d OFFSET %d", $args ),
			ARRAY_A
		);
		return array(
			'rows'  => array_map( array( $this, 'cast_day' ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * Sửa giá và số ghế còn lại của một chuyến-ngày (đã kiểm ở tầng trên: số nguyên, ghế ≥ 0, giá > 0).
	 *
	 * @param int   $id     Id dòng.
	 * @param array $fields price_eco|price_prem|price_biz|seats_eco|seats_prem|seats_biz => int.
	 * @return bool
	 */
	public function update_day_fares( $id, array $fields ) {
		global $wpdb;
		$allowed = array( 'price_eco', 'price_prem', 'price_biz', 'seats_eco', 'seats_prem', 'seats_biz' );
		$data    = array();
		foreach ( $fields as $col => $value ) {
			if ( in_array( $col, $allowed, true ) ) {
				$data[ $col ] = max( 0, (int) $value );
			}
		}
		if ( ! $data ) {
			return false;
		}
		$format             = array_fill( 0, count( $data ), '%d' );
		$data['updated_at'] = mxt_now_utc();
		$format[]           = '%s';
		return false !== $wpdb->update( $this->days_table(), $data, array( 'id' => (int) $id ), $format, array( '%d' ) );
	}

	/**
	 * Mọi đặt chỗ (xuất CSV), mới nhất trước.
	 *
	 * @param string $status Trạng thái lọc ('' = tất cả).
	 * @return array[]
	 */
	public function export_bookings( $status ) {
		return $this->list_bookings( (string) $status, '', 'id', 'DESC', 100000, 0 );
	}
}
