<?php
/**
 * Xuất database của site (SQLite qua plugin SQLite Database Integration) thành file .sql tương thích MySQL/MariaDB.
 * Chạy bằng: bash scripts/wp.sh <slug> eval-file scripts/lib/export-mysql.php <đường-dẫn-file-sql>
 * Chỉ ĐỌC database, không sửa gì. File .sql chứa hash mật khẩu và dữ liệu form – không commit (.gitignore có *.sql).
 *
 * @package WPP_Backup
 */

defined( 'ABSPATH' ) || exit;

global $wpdb;

$wpp_out = isset( $args[0] ) ? (string) $args[0] : '';
if ( '' === $wpp_out ) {
	WP_CLI::error( 'Thiếu đường dẫn file .sql đầu ra.' );
}

/**
 * Escape một giá trị cho câu lệnh INSERT của MySQL.
 *
 * @param mixed $value Giá trị.
 * @return string
 */
function wpp_sql_value( $value ) {
	if ( null === $value ) {
		return 'NULL';
	}
	$search  = array( '\\', "\0", "\n", "\r", "'", '"', "\x1a" );
	$replace = array( '\\\\', '\\0', '\\n', '\\r', "\\'", '\\"', '\\Z' );
	return "'" . str_replace( $search, $replace, (string) $value ) . "'";
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- script CLI ghi file cục bộ.
$wpp_fh = fopen( $wpp_out, 'wb' );
if ( ! $wpp_fh ) {
	WP_CLI::error( 'Không mở được file đầu ra.' );
}

fwrite( $wpp_fh, "-- Database export (MySQL-compatible) – " . get_bloginfo( 'name' ) . "\n" );
fwrite( $wpp_fh, '-- Site URL lúc xuất: ' . home_url() . "\n" );
fwrite( $wpp_fh, '-- Tạo lúc: ' . gmdate( 'Y-m-d H:i:s' ) . " UTC. Nguồn: SQLite (wp-content/database/.ht.sqlite).\n" );
fwrite( $wpp_fh, "-- Khi import lên hosting: đổi URL bằng `wp search-replace 'http://localhost:PORT' 'https://domain-moi' --all-tables`.\n\n" );
fwrite( $wpp_fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n" );

$wpp_tables = $wpdb->get_col( 'SHOW TABLES' );
$wpp_rows_total = 0;

foreach ( $wpp_tables as $wpp_table ) {
	$wpp_create = $wpdb->get_row( "SHOW CREATE TABLE `{$wpp_table}`", ARRAY_N ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tên bảng lấy từ SHOW TABLES.
	if ( empty( $wpp_create[1] ) ) {
		WP_CLI::warning( "Bỏ qua bảng {$wpp_table}: không đọc được CREATE TABLE." );
		continue;
	}
	fwrite( $wpp_fh, "-- Table `{$wpp_table}`\nDROP TABLE IF EXISTS `{$wpp_table}`;\n" . $wpp_create[1] . ";\n\n" );

	$wpp_offset = 0;
	$wpp_batch  = 200;
	do {
		$wpp_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpp_table}` LIMIT %d OFFSET %d", $wpp_batch, $wpp_offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $wpp_rows ) {
			break;
		}
		$wpp_cols   = '`' . implode( '`, `', array_keys( $wpp_rows[0] ) ) . '`';
		$wpp_values = array();
		foreach ( $wpp_rows as $wpp_row ) {
			$wpp_values[] = '(' . implode( ', ', array_map( 'wpp_sql_value', array_values( $wpp_row ) ) ) . ')';
		}
		fwrite( $wpp_fh, "INSERT INTO `{$wpp_table}` ({$wpp_cols}) VALUES\n" . implode( ",\n", $wpp_values ) . ";\n" );
		$wpp_rows_total += count( $wpp_rows );
		$wpp_offset     += $wpp_batch;
	} while ( count( $wpp_rows ) === $wpp_batch );
	fwrite( $wpp_fh, "\n" );
}

fwrite( $wpp_fh, "SET FOREIGN_KEY_CHECKS = 1;\n" );
fclose( $wpp_fh );
// phpcs:enable

WP_CLI::success( count( $wpp_tables ) . " bảng, {$wpp_rows_total} dòng → " . basename( $wpp_out ) );
