<?php
/**
 * Bảng "Đặt chỗ" trong trang quản trị Mây Xanh (T18) – WP_List_Table đọc bảng `mxt_bookings`.
 *
 * Lọc theo trạng thái (views), tìm theo mã / email / tên, sắp xếp, phân trang 20 dòng. Dữ liệu phụ (chuyến bay,
 * phương thức thanh toán) nạp theo lô một lần cho cả trang (không truy vấn trong vòng lặp).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Danh sách đặt chỗ.
 */
class Mxt_Bookings_Table extends WP_List_Table {

	/** Số dòng mỗi trang. */
	const PER_PAGE = 20;

	/**
	 * Chuyến-ngày theo id (nạp theo lô).
	 *
	 * @var array<int,array>
	 */
	private $days = array();

	/**
	 * Trạng thái đang lọc.
	 *
	 * @var string
	 */
	private $status = '';

	/**
	 * Khởi tạo.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'mxt_booking',
				'plural'   => 'mxt_bookings',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Cột.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'ref'        => __( 'Mã', 'mxt' ),
			'status'     => __( 'Trạng thái', 'mxt' ),
			'trip'       => __( 'Hành trình', 'mxt' ),
			'pax'        => __( 'Khách', 'mxt' ),
			'contact'    => __( 'Người liên hệ', 'mxt' ),
			'total'      => __( 'Tổng tiền', 'mxt' ),
			'payment'    => __( 'Thanh toán', 'mxt' ),
			'created_at' => __( 'Ngày tạo', 'mxt' ),
		);
	}

	/**
	 * Cột sắp xếp được.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'ref'        => array( 'id', true ),
			'total'      => array( 'grand_total', false ),
			'created_at' => array( 'created_at', true ),
		);
	}

	/**
	 * Cột chính (chứa row actions).
	 *
	 * @return string
	 */
	protected function get_default_primary_column_name() {
		return 'ref';
	}

	/**
	 * Các view theo trạng thái kèm số lượng.
	 *
	 * @return array
	 */
	protected function get_views() {
		$counts = mxt_repository()->count_bookings_by_status();
		$all    = array_sum( $counts );
		$base   = admin_url( 'admin.php?page=mxt-bookings' );
		$views  = array();
		$items  = array( '' => array( __( 'Tất cả', 'mxt' ), $all ) );
		foreach ( $counts as $status => $n ) {
			$items[ $status ] = array( mxt_booking_status_label( $status ), $n );
		}
		foreach ( $items as $status => $item ) {
			$url                                       = '' === $status ? $base : add_query_arg( 'status', $status, $base );
			$current                                   = $status === $this->status ? ' class="current" aria-current="page"' : '';
			$views[ '' === $status ? 'all' : $status ] = '<a href="' . esc_url( $url ) . '"' . $current . '>' . esc_html( $item[0] ) . ' <span class="count">(' . esc_html( number_format_i18n( $item[1] ) ) . ')</span></a>';
		}
		return $views;
	}

	/**
	 * Nạp dữ liệu trang hiện tại.
	 *
	 * @return void
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- chỉ đọc bộ lọc hiển thị; trang đã kiểm manage_options.
		$status       = mxt_input_string( $_GET, 'status', 12 );
		$this->status = in_array( $status, array( 'pending', 'confirmed', 'cancelled' ), true ) ? $status : '';
		$search       = mxt_input_string( $_GET, 's', 100 );
		$orderby      = mxt_input_string( $_GET, 'orderby', 20 );
		$order        = strtoupper( mxt_input_string( $_GET, 'order', 4 ) );
		// phpcs:enable
		$repo     = mxt_repository();
		$total    = $repo->count_bookings( $this->status, $search );
		$page     = $this->get_pagenum();
		$rows     = $repo->list_bookings( $this->status, $search, $orderby, $order, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
		$day_ids  = array();
		$order_id = array();
		foreach ( $rows as $row ) {
			$day_ids[] = (int) $row['out_day_id'];
			$day_ids[] = (int) $row['ret_day_id'];
			if ( ! empty( $row['order_id'] ) ) {
				$order_id[] = (int) $row['order_id'];
			}
		}
		$this->days = $repo->find_days_by_ids( $day_ids );
		if ( $order_id ) {
			update_meta_cache( 'post', $order_id );
		}
		$this->items           = $rows;
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'ref' );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
				'total_pages' => (int) ceil( $total / self::PER_PAGE ),
			)
		);
	}

	/**
	 * Khi không có dòng nào.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'Không có đặt chỗ nào khớp bộ lọc.', 'mxt' );
	}

	/**
	 * Cột mã + thao tác dòng.
	 *
	 * @param array $item Dòng.
	 * @return string
	 */
	protected function column_ref( $item ) {
		$ref     = '' !== (string) $item['ref'] ? (string) $item['ref'] : '#' . (int) $item['id'];
		$view    = add_query_arg( 'view', (int) $item['id'], admin_url( 'admin.php?page=mxt-bookings' ) );
		$actions = array( 'view' => '<a href="' . esc_url( $view ) . '">' . esc_html__( 'Chi tiết', 'mxt' ) . '</a>' );
		if ( mxt_admin_booking_can( $item, 'confirm' ) ) {
			$actions['confirm'] = '<a href="' . esc_url( mxt_admin_booking_action_url( (int) $item['id'], 'confirm' ) ) . '" data-mxt-confirm="' . esc_attr__( 'Xác nhận đã nhận đủ tiền chuyển khoản cho đặt chỗ này? Khách sẽ nhận email xác nhận và vé PDF.', 'mxt' ) . '">' . esc_html__( 'Xác nhận thanh toán', 'mxt' ) . '</a>';
		}
		if ( mxt_admin_booking_can( $item, 'cancel' ) ) {
			$actions['cancel'] = '<a class="submitdelete" href="' . esc_url( mxt_admin_booking_action_url( (int) $item['id'], 'cancel' ) ) . '" data-mxt-confirm="' . esc_attr__( 'Huỷ đặt chỗ này và trả ghế? Thao tác không hoàn tác được.', 'mxt' ) . '">' . esc_html__( 'Huỷ', 'mxt' ) . '</a>';
		}
		return '<strong><a class="row-title mxt-adm-ref" href="' . esc_url( $view ) . '">' . esc_html( $ref ) . '</a></strong>' . $this->row_actions( $actions );
	}

	/**
	 * Cột trạng thái.
	 *
	 * @param array $item Dòng.
	 * @return string
	 */
	protected function column_status( $item ) {
		$status = (string) $item['status'];
		$note   = 'cancelled' === $status && '' !== (string) $item['note'] ? '<br><small>' . esc_html( mxt_booking_cancel_reason( (string) $item['note'] ) ) . '</small>' : '';
		return '<span class="mxt-adm-badge is-' . esc_attr( $status ) . '">' . esc_html( mxt_booking_status_label( $status ) ) . '</span>' . $note;
	}

	/**
	 * Cột hành trình.
	 *
	 * @param array $item Dòng.
	 * @return string
	 */
	protected function column_trip( $item ) {
		$out = isset( $this->days[ (int) $item['out_day_id'] ] ) ? $this->days[ (int) $item['out_day_id'] ] : null;
		if ( ! $out ) {
			return '—';
		}
		$ret  = ! empty( $item['ret_day_id'] ) && isset( $this->days[ (int) $item['ret_day_id'] ] ) ? $this->days[ (int) $item['ret_day_id'] ] : null;
		$html = esc_html( $out['origin'] . ( $ret ? ' ⇄ ' : ' → ' ) . $out['destination'] ) . '<br><small>' . esc_html( mxt_format_date( $out['flight_date'] ) . ' ' . $out['flight_no'] . ' ' . $out['dep_time'] );
		if ( $ret ) {
			$html .= esc_html( ' · ' . mxt_format_date( $ret['flight_date'] ) . ' ' . $ret['flight_no'] . ' ' . $ret['dep_time'] );
		}
		return $html . '</small>';
	}

	/**
	 * Cột số khách.
	 *
	 * @param array $item Dòng.
	 * @return string
	 */
	protected function column_pax( $item ) {
		return esc_html( mxt_booking_pax_label( $item ) );
	}

	/**
	 * Cột người liên hệ.
	 *
	 * @param array $item Dòng.
	 * @return string
	 */
	protected function column_contact( $item ) {
		return esc_html( (string) $item['contact_name'] ) . '<br><small>' . esc_html( (string) $item['contact_email'] ) . ' · ' . esc_html( (string) $item['contact_phone'] ) . '</small>';
	}

	/**
	 * Cột tổng tiền.
	 *
	 * @param array $item Dòng.
	 * @return string
	 */
	protected function column_total( $item ) {
		return '<span class="mxt-adm-num">' . esc_html( mxt_format_vnd( (int) $item['grand_total'] ) ) . '</span>';
	}

	/**
	 * Cột phương thức thanh toán (meta đơn đã nạp theo lô).
	 *
	 * @param array $item Dòng.
	 * @return string
	 */
	protected function column_payment( $item ) {
		if ( empty( $item['order_id'] ) ) {
			return '—';
		}
		$title = (string) get_post_meta( (int) $item['order_id'], '_payment_method_title', true );
		$link  = admin_url( 'post.php?post=' . (int) $item['order_id'] . '&action=edit' );
		return esc_html( '' !== $title ? $title : '—' ) . '<br><small><a href="' . esc_url( $link ) . '">' . esc_html( sprintf( /* translators: %d: mã đơn. */ __( 'Đơn #%d', 'mxt' ), (int) $item['order_id'] ) ) . '</a></small>';
	}

	/**
	 * Cột ngày tạo (giờ Việt Nam).
	 *
	 * @param array $item Dòng.
	 * @return string
	 */
	protected function column_created_at( $item ) {
		return esc_html( mxt_format_utc_local( (string) $item['created_at'] ) );
	}

	/**
	 * Cột mặc định.
	 *
	 * @param array  $item        Dòng.
	 * @param string $column_name Cột.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return isset( $item[ $column_name ] ) ? esc_html( (string) $item[ $column_name ] ) : '';
	}
}
