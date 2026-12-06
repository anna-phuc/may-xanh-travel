<?php
/**
 * 8 sân bay nội địa dùng trong dữ liệu giả lập (tên sân bay là tên giả lập cho bản demo).
 * Đều múi giờ +7 (Asia/Ho_Chi_Minh). Nạp lười qua mxt_airports(), lọc được bằng filter `mxt_airports`.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

return array(
	'HAN' => array(
		'code' => 'HAN',
		'city' => __( 'Hà Nội', 'mxt' ),
		'name' => __( 'Sân bay Nội Bài (giả lập)', 'mxt' ),
		'tz'   => 'Asia/Ho_Chi_Minh',
	),
	'SGN' => array(
		'code' => 'SGN',
		'city' => __( 'TP. Hồ Chí Minh', 'mxt' ),
		'name' => __( 'Sân bay Tân Sơn Nhất (giả lập)', 'mxt' ),
		'tz'   => 'Asia/Ho_Chi_Minh',
	),
	'DAD' => array(
		'code' => 'DAD',
		'city' => __( 'Đà Nẵng', 'mxt' ),
		'name' => __( 'Sân bay Đà Nẵng (giả lập)', 'mxt' ),
		'tz'   => 'Asia/Ho_Chi_Minh',
	),
	'CXR' => array(
		'code' => 'CXR',
		'city' => __( 'Nha Trang', 'mxt' ),
		'name' => __( 'Sân bay Cam Ranh (giả lập)', 'mxt' ),
		'tz'   => 'Asia/Ho_Chi_Minh',
	),
	'PQC' => array(
		'code' => 'PQC',
		'city' => __( 'Phú Quốc', 'mxt' ),
		'name' => __( 'Sân bay Phú Quốc (giả lập)', 'mxt' ),
		'tz'   => 'Asia/Ho_Chi_Minh',
	),
	'HPH' => array(
		'code' => 'HPH',
		'city' => __( 'Hải Phòng', 'mxt' ),
		'name' => __( 'Sân bay Cát Bi (giả lập)', 'mxt' ),
		'tz'   => 'Asia/Ho_Chi_Minh',
	),
	'VCA' => array(
		'code' => 'VCA',
		'city' => __( 'Cần Thơ', 'mxt' ),
		'name' => __( 'Sân bay Cần Thơ (giả lập)', 'mxt' ),
		'tz'   => 'Asia/Ho_Chi_Minh',
	),
	'DLI' => array(
		'code' => 'DLI',
		'city' => __( 'Đà Lạt', 'mxt' ),
		'name' => __( 'Sân bay Liên Khương (giả lập)', 'mxt' ),
		'tz'   => 'Asia/Ho_Chi_Minh',
	),
);
