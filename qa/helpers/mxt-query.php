<?php
/**
 * Truy vấn CHỈ ĐỌC cho spec quản trị may-xanh-travel (T18). Chạy: bash scripts/wp.sh may-xanh-travel eval-file qa/helpers/mxt-query.php <lệnh> [tham số]
 *
 * Lệnh: count [status] | latest-ref | active-id | status <id> | day | day-col <id> <cột> | csv-cell
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

global $wpdb;
$mxt_q_cmd = isset( $args[0] ) ? (string) $args[0] : '';
$mxt_q_b   = $wpdb->prefix . 'mxt_bookings';
$mxt_q_d   = $wpdb->prefix . 'mxt_flight_days';

switch ( $mxt_q_cmd ) {
	case 'count':
		$mxt_q_st = isset( $args[1] ) ? (string) $args[1] : '';
		echo (int) ( '' !== $mxt_q_st
			? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$mxt_q_b} WHERE status = %s", $mxt_q_st ) ) // phpcs:ignore WordPress.DB
			: $wpdb->get_var( "SELECT COUNT(*) FROM {$mxt_q_b}" ) ); // phpcs:ignore WordPress.DB
		break;
	case 'latest-ref':
		echo esc_html( (string) $wpdb->get_var( "SELECT ref FROM {$mxt_q_b} WHERE ref IS NOT NULL ORDER BY id DESC LIMIT 1" ) ); // phpcs:ignore WordPress.DB
		break;
	case 'active-id':
		echo (int) $wpdb->get_var( "SELECT id FROM {$mxt_q_b} WHERE status IN ('pending','confirmed') ORDER BY id DESC LIMIT 1" ); // phpcs:ignore WordPress.DB
		break;
	case 'status':
		echo esc_html( (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$mxt_q_b} WHERE id = %d OR ref = %s", (int) $args[1], (string) $args[1] ) ) ); // phpcs:ignore WordPress.DB
		break;
	case 'day':
		$mxt_q_row = $wpdb->get_row( $wpdb->prepare( "SELECT id, flight_date, price_eco, seats_eco, flight_no FROM {$mxt_q_d} WHERE origin = 'HAN' AND destination = 'SGN' AND flight_date > %s ORDER BY flight_date, dep_time LIMIT 1", mxt_add_days( mxt_today(), 7 ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		echo wp_json_encode( $mxt_q_row );
		break;
	case 'day-col':
		$mxt_q_col = in_array( $args[2], array( 'price_eco', 'seats_eco' ), true ) ? $args[2] : 'price_eco';
		echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT {$mxt_q_col} FROM {$mxt_q_d} WHERE id = %d", (int) $args[1] ) ); // phpcs:ignore WordPress.DB
		break;
	case 'csv-cell':
		require_once MXT_BOOKING_DIR . 'includes/admin-bookings.php';
		require_once MXT_BOOKING_DIR . 'includes/csv-export.php';
		echo implode( '|', array_map( 'mxt_csv_cell', array( '=SUM(A1)', '+1', '-2', '@x', 'Hà Nội' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đầu ra CLI để so sánh.
		break;
}
