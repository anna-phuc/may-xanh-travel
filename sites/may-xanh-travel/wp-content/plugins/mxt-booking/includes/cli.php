<?php
/**
 * Lệnh WP-CLI `wp mxt …` (T07). Chỉ nạp khi chạy WP-CLI.
 *
 * Lệnh:
 *
 *   wp mxt seed-flights <file.json>        Tạo chuyến bay mẫu từ dữ liệu tuyến (idempotent theo số hiệu).
 *   wp mxt generate-schedule [--days=60]   Sinh lịch bay theo ngày từ hôm nay (idempotent).
 *   wp mxt schedule-stats                  Thống kê lịch bay (số dòng, ngày đầu/cuối, giá min/max theo tuyến).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Quản lý dữ liệu chuyến bay giả lập của Mây Xanh Travel.
 */
class Mxt_CLI_Command extends WP_CLI_Command {

	/**
	 * Tạo chuyến bay mẫu (mxt_flight) từ file JSON tuyến bay. Bỏ qua số hiệu đã có (không ghi đè).
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Đường dẫn file JSON (vd seed/data/routes.json).
	 *
	 * ## EXAMPLES
	 *
	 *     wp mxt seed-flights sites/may-xanh-travel/seed/data/routes.json
	 *
	 * @subcommand seed-flights
	 *
	 * @param array $args       Tham số vị trí.
	 * @param array $assoc_args Tham số tên.
	 * @return void
	 */
	public function seed_flights( $args, $assoc_args ) {
		$file = (string) $args[0];
		if ( ! is_readable( $file ) ) {
			WP_CLI::error( 'Không đọc được file dữ liệu tuyến.' );
		}
		$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file cục bộ.
		if ( ! is_array( $data ) || ! isset( $data['directions'] ) || ! is_array( $data['directions'] ) ) {
			WP_CLI::error( 'File dữ liệu tuyến không đúng định dạng.' );
		}
		$defaults = isset( $data['defaults'] ) && is_array( $data['defaults'] ) ? $data['defaults'] : array();
		$airlines = mxt_airlines();

		$existing = array();
		foreach ( get_posts(
			array(
				'post_type'      => 'mxt_flight',
				'post_status'    => 'any',
				'posts_per_page' => 1000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- chỉ lấy id, lệnh WP-CLI.
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		) as $id ) {
			$existing[ (string) get_post_meta( $id, 'mxt_seed_key', true ) ] = (int) $id;
		}

		$created = 0;
		$skipped = 0;
		foreach ( $data['directions'] as $dir ) {
			foreach ( (array) ( $dir['flights'] ?? array() ) as $flight ) {
				$no = isset( $flight['no'] ) ? (string) $flight['no'] : '';
				if ( 1 !== preg_match( '/^[A-Z]{2}\d{3}$/', $no ) ) {
					WP_CLI::warning( 'Bỏ qua chuyến thiếu/sai số hiệu.' );
					continue;
				}
				if ( isset( $existing[ $no ] ) ) {
					++$skipped;
					continue;
				}
				$code = (string) ( $flight['airline'] ?? '' );
				if ( ! isset( $airlines[ $code ] ) ) {
					WP_CLI::error( sprintf( 'Chưa có hãng mã %s – chạy bước tạo hãng trong seed.sh trước.', $code ) );
				}
				$eco  = (int) $flight['base_eco'];
				$prem = isset( $flight['base_prem'] ) ? (int) $flight['base_prem'] : Mxt_Pricing::ceil_thousand( (int) round( $eco * (float) ( $defaults['prem_ratio'] ?? 1.4 ) ) );
				$biz  = isset( $flight['base_biz'] ) ? (int) $flight['base_biz'] : Mxt_Pricing::ceil_thousand( (int) round( $eco * (float) ( $defaults['biz_ratio'] ?? 2.6 ) ) );
				$meta = array(
					'mxt_seed_key'     => $no,
					'mxt_origin'       => (string) $dir['origin'],
					'mxt_destination'  => (string) $dir['destination'],
					'mxt_dep_time'     => (string) $flight['dep'],
					'mxt_duration_min' => (int) $dir['duration_min'],
					'mxt_weekdays'     => (string) ( $flight['weekdays'] ?? '1,2,3,4,5,6,7' ),
					'mxt_base_eco'     => $eco,
					'mxt_base_prem'    => $prem,
					'mxt_base_biz'     => $biz,
					'mxt_seats_eco'    => (int) ( $flight['seats_eco'] ?? $defaults['seats_eco'] ?? 120 ),
					'mxt_seats_prem'   => (int) ( $flight['seats_prem'] ?? $defaults['seats_prem'] ?? 24 ),
					'mxt_seats_biz'    => (int) ( $flight['seats_biz'] ?? $defaults['seats_biz'] ?? 12 ),
					'mxt_price_min'    => (int) ( $dir['price_min'] ?? 0 ),
					'mxt_price_max'    => (int) ( $dir['price_max'] ?? 0 ),
				);
				$id   = wp_insert_post(
					array(
						'post_type'      => 'mxt_flight',
						'post_status'    => 'publish',
						'post_title'     => $no,
						'post_author'    => 0,
						'comment_status' => 'closed',
						'ping_status'    => 'closed',
						'meta_input'     => $meta,
					),
					true
				);
				if ( is_wp_error( $id ) ) {
					WP_CLI::error( $id->get_error_message() );
				}
				wp_set_object_terms( $id, array( $airlines[ $code ]['id'] ), 'mxt_airline' );
				$existing[ $no ] = (int) $id;
				++$created;
			}
		}
		WP_CLI::success( sprintf( 'Chuyến bay mẫu: tạo mới %d, đã có %d, tổng %d.', $created, $skipped, count( $existing ) ) );
	}

	/**
	 * Sinh lịch bay theo ngày từ chuyến bay mẫu. Chạy lại không nhân đôi, không ghi đè giá/ghế.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<days>]
	 * : Số ngày tính từ hôm nay (1–366).
	 * ---
	 * default: 60
	 * ---
	 *
	 * [--start=<date>]
	 * : Ngày bắt đầu Y-m-d (mặc định hôm nay theo múi giờ site).
	 *
	 * ## EXAMPLES
	 *
	 *     wp mxt generate-schedule --days=60
	 *
	 * @subcommand generate-schedule
	 *
	 * @param array $args       Tham số vị trí.
	 * @param array $assoc_args Tham số tên.
	 * @return void
	 */
	public function generate_schedule( $args, $assoc_args ) {
		$days  = (int) WP_CLI\Utils\get_flag_value( $assoc_args, 'days', MXT_SCHEDULE_DAYS );
		$start = (string) WP_CLI\Utils\get_flag_value( $assoc_args, 'start', '' );
		if ( '' !== $start && ! mxt_is_ymd( $start ) ) {
			WP_CLI::error( 'Ngày bắt đầu phải có dạng Y-m-d.' );
		}
		if ( $days < 1 || $days > 366 ) {
			WP_CLI::error( 'Số ngày phải từ 1 đến 366.' );
		}
		$stats = ( new Mxt_Schedule_Generator( mxt_repository() ) )->generate( $start, $days );
		foreach ( $stats['invalid'] as $title ) {
			WP_CLI::warning( sprintf( 'Bỏ qua mẫu thiếu dữ liệu: %s', $title ) );
		}
		WP_CLI::log( sprintf( 'Khoảng ngày: %s → %s (%d ngày), mẫu hợp lệ: %d', $stats['from'], $stats['to'], $days, $stats['templates'] ) );
		WP_CLI::log( sprintf( 'Dòng cần có: %d, đã có: %d, thêm mới: %d, lỗi: %d', $stats['expected'], $stats['existing'], $stats['inserted'], $stats['failed'] ) );
		if ( $stats['failed'] > 0 ) {
			WP_CLI::error( 'Có dòng không ghi được.' );
		}
		WP_CLI::success( sprintf( 'Lịch bay: tổng %d dòng trong khoảng.', mxt_repository()->count_days( $stats['from'], $stats['to'] ) ) );
	}

	/**
	 * Thống kê lịch bay: số dòng, ngày đầu/cuối, số chuyến/ngày và giá Phổ thông min/max theo chiều bay.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table|csv|json.
	 * ---
	 * default: table
	 * ---
	 *
	 * @subcommand schedule-stats
	 *
	 * @param array $args       Tham số vị trí.
	 * @param array $assoc_args Tham số tên.
	 * @return void
	 */
	public function schedule_stats( $args, $assoc_args ) {
		global $wpdb;
		$table = Mxt_DB::table( 'flight_days' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- bảng của plugin, không có input.
		$total   = $wpdb->get_row( "SELECT COUNT(*) AS n, MIN(flight_date) AS first_date, MAX(flight_date) AS last_date FROM {$table}", ARRAY_A );
		$rows    = $wpdb->get_results(
			"SELECT origin, destination, COUNT(*) AS n, COUNT(DISTINCT flight_date) AS days, MIN(price_eco) AS min_eco, MAX(price_eco) AS max_eco, MIN(seats_eco) AS min_seats_eco FROM {$table} GROUP BY origin, destination ORDER BY origin, destination",
			ARRAY_A
		);
		$per_day = $wpdb->get_row( "SELECT MIN(c) AS min_per_day, MAX(c) AS max_per_day FROM (SELECT COUNT(*) AS c FROM {$table} GROUP BY origin, destination, flight_date) t", ARRAY_A );
		// phpcs:enable
		WP_CLI::log( sprintf( 'Tổng dòng: %d, ngày đầu: %s, ngày cuối: %s, hôm nay: %s', (int) $total['n'], (string) $total['first_date'], (string) $total['last_date'], mxt_today() ) );
		WP_CLI::log( sprintf( 'Số chuyến mỗi chiều mỗi ngày: %d – %d', (int) $per_day['min_per_day'], (int) $per_day['max_per_day'] ) );
		WP_CLI\Utils\format_items( WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' ), $rows, array( 'origin', 'destination', 'n', 'days', 'min_eco', 'max_eco', 'min_seats_eco' ) );
	}
}

WP_CLI::add_command( 'mxt', 'Mxt_CLI_Command' );
