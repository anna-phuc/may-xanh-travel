<?php
/**
 * Bảo mật form dùng chung (bài học RV-201/202): IP băm HMAC, rate limit theo IP băm, bẫy thời gian có chữ ký,
 * chữ ký HMAC cho tham số URL, lưu tạm giá trị nhập sai (đọc một lần).
 *
 * Thứ tự bắt buộc trong mọi handler: kiểm kiểu input → nonce → honeypot → bẫy thời gian → rate limit → validate
 * → mới được ghi transient/bản ghi. Không lưu IP thô ở bất kỳ đâu.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/** Số giây tối thiểu từ lúc tải form tới lúc gửi (bẫy thời gian). */
const MXT_FORM_MIN_SECONDS = 3;

/** Tuổi tối đa của token thời gian (giây). */
const MXT_FORM_MAX_AGE = 7200;

/** Cửa sổ rate limit (giây). */
const MXT_RATE_WINDOW = 600;

/**
 * IP của client: chỉ REMOTE_ADDR đã qua FILTER_VALIDATE_IP (không tin X-Forwarded-For). IPv6 gom theo /64.
 *
 * @return string Chuỗi rỗng nếu không xác định được.
 */
function mxt_client_ip() {
	$raw = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$ip  = filter_var( $raw, FILTER_VALIDATE_IP );
	$ip  = false === $ip ? '' : $ip;
	if ( '' !== $ip && false !== strpos( $ip, ':' ) ) {
		$packed = inet_pton( $ip );
		if ( false !== $packed ) {
			$ip = bin2hex( substr( $packed, 0, 8 ) ) . '::/64';
		}
	}
	/**
	 * Lọc IP dùng cho rate limit (vd sau reverse proxy tin cậy). Không trả IP thô ra ngoài.
	 *
	 * @param string $ip IP đã kiểm.
	 */
	$filtered = apply_filters( 'mxt_client_ip', $ip );
	return is_string( $filtered ) ? $filtered : $ip;
}

/**
 * Băm HMAC của IP (không lưu IP thô).
 *
 * @return string 24 ký tự hex.
 */
function mxt_ip_hash() {
	return substr( hash_hmac( 'sha256', 'ip|' . mxt_client_ip(), wp_salt( 'auth' ) ), 0, 24 );
}

/**
 * Khóa transient rate limit.
 *
 * @param string $bucket Tên nhóm (vd `pax_fail`).
 * @return string
 */
function mxt_rate_key( $bucket ) {
	return 'mxt_rl_' . sanitize_key( $bucket ) . '_' . mxt_ip_hash();
}

/**
 * Số lần đã đếm trong cửa sổ hiện tại.
 *
 * @param string $bucket Nhóm.
 * @return int
 */
function mxt_rate_count( $bucket ) {
	$data = get_transient( mxt_rate_key( $bucket ) );
	return ( is_array( $data ) && isset( $data['n'] ) ) ? (int) $data['n'] : 0;
}

/**
 * Đếm thêm một lần (cửa sổ cố định tính từ lần đầu). Chỉ gọi SAU khi nonce + honeypot + bẫy thời gian đã qua.
 *
 * @param string $bucket Nhóm.
 * @param int    $window Cửa sổ đếm (giây), mặc định MXT_RATE_WINDOW.
 * @return int Số lần sau khi cộng.
 */
function mxt_rate_hit( $bucket, $window = MXT_RATE_WINDOW ) {
	$key  = mxt_rate_key( $bucket );
	$data = get_transient( $key );
	$now  = time();
	if ( ! is_array( $data ) || ! isset( $data['n'], $data['t'] ) ) {
		$data = array(
			'n' => 0,
			't' => $now,
		);
	}
	$data['n'] = (int) $data['n'] + 1;
	$ttl       = max( 1, max( 1, (int) $window ) - ( $now - (int) $data['t'] ) );
	set_transient( $key, $data, $ttl );
	return $data['n'];
}

/**
 * Token thời gian có chữ ký để đặt trong form: `<timestamp>.<hmac>`.
 *
 * @param string $form Tên form (chữ ký riêng từng form).
 * @return string
 */
function mxt_time_token( $form ) {
	$ts = (string) time();
	return $ts . '.' . substr( hash_hmac( 'sha256', 'tt|' . $form . '|' . $ts, wp_salt( 'nonce' ) ), 0, 20 );
}

/**
 * Kiểm token thời gian: chữ ký đúng, đã qua ít nhất MXT_FORM_MIN_SECONDS và chưa quá MXT_FORM_MAX_AGE.
 *
 * @param string $form  Tên form.
 * @param string $token Giá trị gửi lên (đã kiểm kiểu chuỗi).
 * @return string '' nếu hợp lệ; `fast` (quá nhanh), `expired` (quá 2 giờ, chữ ký đúng) hoặc `invalid` (sai định
 *                dạng / chữ ký – coi là bot).
 */
function mxt_time_token_check( $form, $token ) {
	if ( ! is_string( $token ) || 1 !== preg_match( '/^(\d{9,11})\.([a-f0-9]{20})$/', $token, $m ) ) {
		return 'invalid';
	}
	$expected = substr( hash_hmac( 'sha256', 'tt|' . $form . '|' . $m[1], wp_salt( 'nonce' ) ), 0, 20 );
	if ( ! hash_equals( $expected, $m[2] ) ) {
		return 'invalid';
	}
	$age = time() - (int) $m[1];
	if ( $age < MXT_FORM_MIN_SECONDS ) {
		return 'fast';
	}
	return $age > MXT_FORM_MAX_AGE ? 'expired' : '';
}

/**
 * Chữ ký HMAC ngắn cho tham số hiển thị trên URL (mã/đặt chỗ).
 *
 * @param string $context Ngữ cảnh (vd `booking`).
 * @param string $value   Giá trị cần ký.
 * @return string 32 ký tự hex.
 */
function mxt_sign( $context, $value ) {
	return substr( hash_hmac( 'sha256', $context . '|' . $value, wp_salt( 'nonce' ) ), 0, 32 );
}

/**
 * Kiểm chữ ký HMAC (so sánh thời gian hằng).
 *
 * @param string $context   Ngữ cảnh.
 * @param string $value     Giá trị.
 * @param mixed  $signature Chữ ký nhận được.
 * @return bool
 */
function mxt_sign_ok( $context, $value, $signature ) {
	return is_string( $signature ) && 32 === strlen( $signature ) && hash_equals( mxt_sign( $context, $value ), $signature );
}

/**
 * Lưu tạm giá trị nhập + lỗi để hiển thị lại sau redirect (PRG). TTL ≤ 10 phút, ≤ 8 KB, đọc một lần.
 *
 * Chỉ gọi SAU khi nonce + honeypot + bẫy thời gian đã qua (RV-202).
 *
 * @param string $form Tên form.
 * @param array  $data Dữ liệu đã cắt theo maxlength, chỉ khóa đã biết.
 * @return string Token ngẫu nhiên (đặt vào URL `mxt_token`), rỗng nếu quá lớn.
 */
function mxt_flash_store( $form, array $data ) {
	$json = wp_json_encode( $data );
	if ( false === $json || strlen( $json ) > 8192 ) {
		return '';
	}
	$token = strtolower( wp_generate_password( 20, false, false ) );
	set_transient( 'mxt_flash_' . sanitize_key( $form ) . '_' . $token, $data, 600 );
	return $token;
}

/**
 * Đọc rồi xóa ngay dữ liệu tạm.
 *
 * @param string $form  Tên form.
 * @param mixed  $token Token từ URL (kiểm kiểu ở đây).
 * @return array|null
 */
function mxt_flash_take( $form, $token ) {
	if ( ! is_string( $token ) || 1 !== preg_match( '/^[a-z0-9]{20}$/', $token ) ) {
		return null;
	}
	$key  = 'mxt_flash_' . sanitize_key( $form ) . '_' . $token;
	$data = get_transient( $key );
	delete_transient( $key );
	return is_array( $data ) ? $data : null;
}
