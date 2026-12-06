<?php
/**
 * Bộ sinh lịch bay theo ngày (T07): từ chuyến bay mẫu `mxt_flight` (lịch tuần) → dòng `mxt_flight_days`.
 *
 * - Idempotent: chỉ thêm ngày còn thiếu của từng mẫu (đọc ngày đã có trước, UNIQUE flight_id+flight_date
 *   chặn trùng); KHÔNG xóa dòng cũ, KHÔNG ghi đè giá/ghế đã sửa hay đã bán.
 * - Giá theo ngày xác định (không rand()): giá nền × hệ số thứ trong tuần × hệ số khung giờ ×
 *   (1 + lệch ±4 % lấy từ crc32(số hiệu|ngày)), làm tròn lên 10.000 ₫, kẹp trong dải giá của mẫu.
 *   Phổ thông đặc biệt / Thương gia giữ tỉ lệ với giá nền của mẫu (làm tròn lên nghìn).
 * - Kéo dài lịch: cron hằng ngày `mxt_extend_schedule` luôn giữ đủ MXT_SCHEDULE_DAYS ngày tới.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/** Số ngày lịch bay mặc định (hôm nay + 59). */
const MXT_SCHEDULE_DAYS = 60;

/**
 * Sinh lịch bay.
 */
final class Mxt_Schedule_Generator {

	/** Hệ số theo thứ (1 = thứ Hai … 7 = Chủ nhật). */
	const WEEKDAY_FACTORS = array(
		1 => 0.96,
		2 => 0.90,
		3 => 0.92,
		4 => 0.98,
		5 => 1.10,
		6 => 1.05,
		7 => 1.12,
	);

	/** Hệ số theo khung giờ cất cánh. */
	const SLOT_FACTORS = array(
		'early'     => 0.92,
		'morning'   => 1.04,
		'afternoon' => 1.00,
		'evening'   => 1.07,
	);

	/**
	 * Repository.
	 *
	 * @var Mxt_Repository
	 */
	private $repo;

	/**
	 * Khởi tạo.
	 *
	 * @param Mxt_Repository $repo Repository.
	 */
	public function __construct( Mxt_Repository $repo ) {
		$this->repo = $repo;
	}

	/**
	 * Đọc các chuyến bay mẫu đã đăng và hợp lệ.
	 *
	 * @param int $only Chỉ một chuyến mẫu (ID; 0 = tất cả).
	 * @return array{valid: array[], invalid: string[]}
	 */
	public function templates( $only = 0 ) {
		$posts = get_posts(
			array(
				'post_type'      => 'mxt_flight',
				'post__in'       => $only > 0 ? array( (int) $only ) : array(),
				'post_status'    => 'publish',
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- danh mục chuyến bay mẫu (82 bản ghi), chạy trong cron/CLI.
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		$valid   = array();
		$invalid = array();
		foreach ( $posts as $post ) {
			$meta = array();
			foreach ( array_keys( mxt_flight_meta_fields() ) as $key ) {
				$meta[ substr( $key, 4 ) ] = get_post_meta( $post->ID, $key, true );
			}
			$terms   = get_the_terms( $post, 'mxt_airline' );
			$airline = ( is_array( $terms ) && $terms ) ? (int) $terms[0]->term_id : 0;
			$days    = array_map( 'intval', array_filter( explode( ',', (string) $meta['weekdays'] ) ) );

			$ok = $airline > 0
				&& null !== mxt_airport( (string) $meta['origin'] )
				&& null !== mxt_airport( (string) $meta['destination'] )
				&& $meta['origin'] !== $meta['destination']
				&& mxt_is_hm( (string) $meta['dep_time'] )
				&& (int) $meta['duration_min'] > 0
				&& (int) $meta['base_eco'] > 0
				&& array() !== $days;
			if ( ! $ok ) {
				$invalid[] = $post->post_title;
				continue;
			}
			$valid[] = array(
				'flight_id'    => (int) $post->ID,
				'flight_no'    => $post->post_title,
				'airline_id'   => $airline,
				'origin'       => (string) $meta['origin'],
				'destination'  => (string) $meta['destination'],
				'dep_time'     => (string) $meta['dep_time'],
				'duration_min' => (int) $meta['duration_min'],
				'weekdays'     => $days,
				'base_eco'     => (int) $meta['base_eco'],
				'base_prem'    => (int) $meta['base_prem'],
				'base_biz'     => (int) $meta['base_biz'],
				'seats_eco'    => (int) $meta['seats_eco'],
				'seats_prem'   => (int) $meta['seats_prem'],
				'seats_biz'    => (int) $meta['seats_biz'],
				'price_min'    => (int) $meta['price_min'],
				'price_max'    => (int) $meta['price_max'],
			);
		}
		return array(
			'valid'   => $valid,
			'invalid' => $invalid,
		);
	}

	/**
	 * Làm tròn lên bội số.
	 *
	 * @param float $amount Số tiền.
	 * @param int   $step   Bước (1000, 10000).
	 * @return int
	 */
	private static function ceil_to( $amount, $step ) {
		return (int) ( ceil( $amount / $step ) * $step );
	}

	/**
	 * Giá ba hạng của một mẫu trong một ngày (xác định, chạy lại ra cùng số).
	 *
	 * @param array  $tpl  Mẫu (từ templates()).
	 * @param string $date Ngày `Y-m-d`.
	 * @return array{eco: int, prem: int, biz: int}
	 */
	public static function prices_for( array $tpl, $date ) {
		$weekday = mxt_iso_weekday( $date );
		$factor  = ( self::WEEKDAY_FACTORS[ $weekday ] ?? 1.0 ) * ( self::SLOT_FACTORS[ mxt_time_slot_of( $tpl['dep_time'] ) ] ?? 1.0 );
		$jitter  = ( crc32( $tpl['flight_no'] . '|' . $date ) % 9 ) - 4; // -4 … +4 (%).
		$eco     = self::ceil_to( $tpl['base_eco'] * $factor * ( 1 + $jitter / 100 ), 10000 );

		if ( $tpl['price_min'] > 0 ) {
			$eco = max( $eco, (int) $tpl['price_min'] );
		}
		if ( $tpl['price_max'] > 0 ) {
			$eco = min( $eco, (int) $tpl['price_max'] );
		}
		$ratio_prem = $tpl['base_prem'] > 0 ? $tpl['base_prem'] / $tpl['base_eco'] : 1.4;
		$ratio_biz  = $tpl['base_biz'] > 0 ? $tpl['base_biz'] / $tpl['base_eco'] : 2.6;

		return array(
			'eco'  => $eco,
			'prem' => self::ceil_to( $eco * $ratio_prem, 1000 ),
			'biz'  => self::ceil_to( $eco * $ratio_biz, 1000 ),
		);
	}

	/**
	 * Sinh các ngày còn thiếu trong khoảng [start, start + days − 1].
	 *
	 * @param string $start Ngày đầu `Y-m-d` (mặc định hôm nay theo múi giờ site).
	 * @param int    $days  Số ngày (1–366).
	 * @param int    $only  Chỉ sinh cho một chuyến mẫu (ID; 0 = mọi chuyến mẫu).
	 * @return array{templates: int, invalid: string[], expected: int, existing: int, inserted: int, failed: int, from: string, to: string}
	 */
	public function generate( $start = '', $days = MXT_SCHEDULE_DAYS, $only = 0 ) {
		$start = mxt_is_ymd( $start ) ? $start : mxt_today();
		$days  = min( 366, max( 1, (int) $days ) );
		$end   = mxt_add_days( $start, $days - 1 );
		$tpls  = $this->templates( (int) $only );

		$dates = array();
		for ( $i = 0; $i < $days; $i++ ) {
			$date           = mxt_add_days( $start, $i );
			$dates[ $date ] = mxt_iso_weekday( $date );
		}

		$stats = array(
			'templates' => count( $tpls['valid'] ),
			'invalid'   => $tpls['invalid'],
			'expected'  => 0,
			'existing'  => 0,
			'inserted'  => 0,
			'failed'    => 0,
			'from'      => $start,
			'to'        => $end,
		);

		global $wpdb;
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- gom ghi hàng loạt (SQLite: BEGIN).
		foreach ( $tpls['valid'] as $tpl ) {
			$have = array_flip( $this->repo->existing_dates( $tpl['flight_id'], $start, $end ) );
			foreach ( $dates as $date => $weekday ) {
				if ( ! in_array( $weekday, $tpl['weekdays'], true ) ) {
					continue;
				}
				++$stats['expected'];
				if ( isset( $have[ $date ] ) ) {
					++$stats['existing'];
					continue;
				}
				$prices = self::prices_for( $tpl, $date );
				$id     = $this->repo->insert_day(
					array(
						'flight_id'    => $tpl['flight_id'],
						'flight_no'    => $tpl['flight_no'],
						'airline_id'   => $tpl['airline_id'],
						'origin'       => $tpl['origin'],
						'destination'  => $tpl['destination'],
						'flight_date'  => $date,
						'dep_time'     => $tpl['dep_time'],
						'arr_time'     => mxt_arrival_time( $tpl['dep_time'], $tpl['duration_min'] ),
						'duration_min' => $tpl['duration_min'],
						'price_eco'    => $prices['eco'],
						'price_prem'   => $prices['prem'],
						'price_biz'    => $prices['biz'],
						'seats_eco'    => $tpl['seats_eco'],
						'seats_prem'   => $tpl['seats_prem'],
						'seats_biz'    => $tpl['seats_biz'],
					)
				);
				if ( $id > 0 ) {
					++$stats['inserted'];
				} else {
					++$stats['failed'];
				}
			}
		}
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- kết thúc gom ghi.

		if ( $stats['inserted'] > 0 ) {
			/**
			 * Đã thêm dòng lịch bay mới (xóa cache "đường bay phổ biến"…).
			 *
			 * @param array $stats Thống kê lần sinh.
			 */
			do_action( 'mxt_schedule_generated', $stats );
		}
		return $stats;
	}
}

/**
 * Kéo dài lịch: giữ đủ MXT_SCHEDULE_DAYS ngày tới (cron hằng ngày; chỉ thêm ngày thiếu).
 *
 * @return void
 */
function mxt_extend_schedule() {
	( new Mxt_Schedule_Generator( mxt_repository() ) )->generate( mxt_today(), MXT_SCHEDULE_DAYS );
}
add_action( 'mxt_extend_schedule', 'mxt_extend_schedule' );

/**
 * Đặt lịch cron hằng ngày nếu chưa có.
 *
 * @return void
 */
function mxt_schedule_extend_cron() {
	if ( ! wp_next_scheduled( 'mxt_extend_schedule' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mxt_extend_schedule' );
	}
}
add_action( 'init', 'mxt_schedule_extend_cron' );

/**
 * Thêm hoặc sửa một chuyến bay mẫu đã đăng → sinh ngay các ngày bay còn thiếu trong MXT_SCHEDULE_DAYS ngày tới cho mẫu đó
 * (QC-BACKEND BE-MXT-06). Idempotent: ngày đã có giữ nguyên giá/ghế. Chạy sau khi meta đã lưu (wp_after_insert_post).
 * Kết quả lưu tạm để màn sửa chuyến mẫu báo cho quản trị.
 *
 * @param int     $post_id Bài.
 * @param WP_Post $post    Bài.
 * @return void
 */
function mxt_schedule_on_template_save( $post_id, $post ) {
	if ( ! $post instanceof WP_Post || 'mxt_flight' !== $post->post_type || 'publish' !== $post->post_status || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	$stats = ( new Mxt_Schedule_Generator( mxt_repository() ) )->generate( mxt_today(), MXT_SCHEDULE_DAYS, (int) $post_id );
	$user  = get_current_user_id();
	if ( $user ) {
		set_transient( 'mxt_sched_notice_' . $user, array( 'post' => (int) $post_id ) + $stats, 5 * MINUTE_IN_SECONDS );
	}
}
add_action( 'wp_after_insert_post', 'mxt_schedule_on_template_save', 20, 2 );

/**
 * Câu báo kết quả một lần sinh lịch.
 *
 * @param array $stats Kết quả Mxt_Schedule_Generator::generate().
 * @return array{0: string, 1: string} [loại notice, câu].
 */
function mxt_schedule_result_message( array $stats ) {
	if ( ! empty( $stats['invalid'] ) && 0 === (int) $stats['templates'] ) {
		/* translators: %s: số hiệu chuyến. */
		return array( 'warning', sprintf( __( 'Chưa sinh lịch cho %s: chuyến mẫu thiếu hãng bay, sân bay (hoặc sân bay đã tắt), giờ cất cánh, thời gian bay, giá Phổ thông hoặc ngày bay trong tuần.', 'mxt' ), implode( ', ', array_map( 'strval', (array) $stats['invalid'] ) ) ) );
	}
	return array(
		'success',
		sprintf(
			/* translators: 1: số ngày bay mới, 2: số ngày đã có, 3: số chuyến mẫu, 4: từ ngày, 5: đến ngày. */
			__( 'Lịch bay: thêm %1$d chuyến-ngày mới, %2$d chuyến-ngày đã có giữ nguyên (%3$d chuyến mẫu, %4$s – %5$s).', 'mxt' ),
			(int) $stats['inserted'],
			(int) $stats['existing'],
			(int) $stats['templates'],
			mxt_format_date( (string) $stats['from'] ),
			mxt_format_date( (string) $stats['to'] )
		),
	);
}

/**
 * Báo kết quả sinh lịch trên màn sửa chuyến mẫu (sau khi lưu).
 *
 * @return void
 */
function mxt_schedule_save_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'mxt_flight' !== $screen->post_type ) {
		return;
	}
	$key   = 'mxt_sched_notice_' . get_current_user_id();
	$stats = get_transient( $key );
	if ( ! is_array( $stats ) ) {
		return;
	}
	delete_transient( $key );
	list( $type, $text ) = mxt_schedule_result_message( $stats );
	printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $text ) );
}
add_action( 'admin_notices', 'mxt_schedule_save_notice' );

/**
 * Nút "Sinh lịch ngay" (Mây Xanh → Lịch bay): sinh mọi ngày còn thiếu trong MXT_SCHEDULE_DAYS ngày tới.
 *
 * @return void
 */
function mxt_schedule_generate_now() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Bạn không có quyền truy cập trang này.', 'mxt' ), esc_html__( 'Không có quyền', 'mxt' ), array( 'response' => 403 ) );
	}
	check_admin_referer( 'mxt_generate_schedule' );
	$stats = ( new Mxt_Schedule_Generator( mxt_repository() ) )->generate( mxt_today(), MXT_SCHEDULE_DAYS );
	set_transient( 'mxt_sched_notice_' . get_current_user_id(), $stats, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=mxt-flight-days&mxt_generated=1' ) );
	exit;
}
add_action( 'admin_post_mxt_generate_schedule', 'mxt_schedule_generate_now' );
