<?php
/**
 * Bootstrap test đơn vị: chỉ nạp lớp PHP thuần (không nạp WordPress).
 *
 * Dùng chung cho PHPUnit (`vendor/bin/phpunit -c phpunit.xml.dist`) và runner dự phòng `tests/run.php`.
 *
 * @package Mxt_Booking
 */

declare( strict_types=1 );

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

if ( ! defined( 'MXT_TESTING' ) ) {
	define( 'MXT_TESTING', true );
}

// Bộ test nằm ngoài plugin (SEC-MXT-03): dev/mxt-booking-tests/tests → wp-content/plugins/mxt-booking.
$mxt_root = dirname( __DIR__, 3 ) . '/wp-content/plugins/mxt-booking';

require_once $mxt_root . '/includes/class-mxt-pricing.php';
require_once $mxt_root . '/includes/class-mxt-booking-ref.php';
require_once $mxt_root . '/includes/class-mxt-hold-limits.php';
require_once $mxt_root . '/includes/interface-mxt-seat-repository.php';
if ( is_file( $mxt_root . '/includes/class-mxt-seat-service.php' ) ) {
	require_once $mxt_root . '/includes/class-mxt-seat-service.php';
	require_once __DIR__ . '/support/class-mxt-memory-seat-repository.php';
}
