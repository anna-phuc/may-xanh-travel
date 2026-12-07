<?php
/**
 * Tiện ích giao diện dùng chung cho shortcode của plugin: icon SVG (sprite inline), URL trang luồng đặt vé,
 * stepper 4 bước, logo hãng, điều kiện hạng vé, nhãn ngày, đăng ký + nạp CSS/JS có điều kiện.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/** Icon dùng trong giao diện (file trong assets/icons/, vẽ lại từ design/icons). */
const MXT_ICONS = array( 'plane', 'plane-takeoff', 'plane-landing', 'search', 'calendar', 'users', 'user', 'chevron-down', 'chevron-up', 'arrow-right', 'arrow-left-right', 'check', 'alert', 'info', 'plus', 'minus', 'filter', 'close', 'mail', 'clock', 'luggage', 'ticket', 'shield-check', 'credit-card', 'headset', 'download', 'qr-code', 'tag', 'menu', 'phone', 'map-pin', 'star' );

/**
 * Đánh dấu cần in sprite icon ở footer và trả về thẻ `<svg><use>`.
 *
 * @param string $name  Tên icon (trong MXT_ICONS).
 * @param string $css_class Class thêm.
 * @return string HTML đã an toàn.
 */
function mxt_icon( $name, $css_class = '' ) {
	if ( ! in_array( $name, MXT_ICONS, true ) ) {
		return '';
	}
	mxt_ui_flag( 'sprite', true );
	return '<svg class="mxt-ic' . ( '' !== $css_class ? ' ' . esc_attr( $css_class ) : '' ) . '" aria-hidden="true" focusable="false"><use href="#mxt-i-' . esc_attr( $name ) . '"></use></svg>';
}

/**
 * Cờ trạng thái giao diện trong request (sprite đã cần chưa, asset nào đã nạp…).
 *
 * @param string    $key   Khóa.
 * @param bool|null $value Giá trị mới (null = chỉ đọc).
 * @return bool
 */
function mxt_ui_flag( $key, $value = null ) {
	static $flags = array();
	if ( null !== $value ) {
		$flags[ $key ] = (bool) $value;
	}
	return ! empty( $flags[ $key ] );
}

/**
 * In sprite icon (một lần) ở footer nếu có shortcode dùng icon. JS cũng dùng chung sprite này.
 *
 * @return void
 */
function mxt_core_print_icon_sprite() {
	if ( ! mxt_ui_flag( 'sprite' ) || mxt_ui_flag( 'sprite_printed' ) ) {
		return;
	}
	mxt_ui_flag( 'sprite_printed', true );
	$symbols = '';
	foreach ( MXT_ICONS as $name ) {
		$file = MXT_BOOKING_DIR . 'assets/icons/' . $name . '.svg';
		if ( ! is_readable( $file ) ) {
			continue;
		}
		$svg = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- tệp cục bộ của plugin.
		if ( 1 === preg_match( '#<svg[^>]*>(.*)</svg>#s', $svg, $m ) ) {
			$symbols .= '<symbol id="mxt-i-' . esc_attr( $name ) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">' . $m[1] . '</symbol>';
		}
	}
	// Nội dung symbol là SVG tĩnh của plugin (path/circle/rect), lọc qua wp_kses với danh sách thẻ SVG.
	echo '<svg class="mxt-sprite" width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">' . wp_kses( $symbols, mxt_svg_kses() ) . '</svg>';
}
add_action( 'wp_footer', 'mxt_core_print_icon_sprite', 5 );

/**
 * Danh sách thẻ/thuộc tính SVG cho phép (sprite icon).
 *
 * @return array
 */
function mxt_svg_kses() {
	$common = array(
		'd'               => true,
		'cx'              => true,
		'cy'              => true,
		'r'               => true,
		'x'               => true,
		'y'               => true,
		'x1'              => true,
		'x2'              => true,
		'y1'              => true,
		'y2'              => true,
		'rx'              => true,
		'ry'              => true,
		'width'           => true,
		'height'          => true,
		'points'          => true,
		'fill'            => true,
		'stroke'          => true,
		'stroke-width'    => true,
		'stroke-linecap'  => true,
		'stroke-linejoin' => true,
		'transform'       => true,
	);
	return array(
		'symbol'   => array(
			'id'              => true,
			'viewbox'         => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
		),
		'path'     => $common,
		'circle'   => $common,
		'rect'     => $common,
		'line'     => $common,
		'polyline' => $common,
		'polygon'  => $common,
		'ellipse'  => $common,
		'g'        => $common,
	);
}

/**
 * URL trang của luồng đặt vé theo slug (trang do seed tạo). Lọc được qua `mxt_page_url`.
 *
 * @param string $slug Slug trang (tim-chuyen, hanh-khach, thanh-toan, dieu-kien-ve-hoan-huy, chinh-sach-bao-mat…).
 * @return string
 */
function mxt_page_url( $slug ) {
	static $cache = array();
	if ( ! isset( $cache[ $slug ] ) ) {
		$page           = get_page_by_path( $slug );
		$cache[ $slug ] = ( $page instanceof WP_Post && 'publish' === $page->post_status ) ? get_permalink( $page ) : home_url( '/' . $slug . '/' );
	}
	/**
	 * Lọc URL trang luồng đặt vé.
	 *
	 * @param string $url  URL.
	 * @param string $slug Slug trang.
	 */
	return (string) apply_filters( 'mxt_page_url', $cache[ $slug ], $slug );
}

/**
 * Tên thứ đầy đủ (ISO 1 = Thứ Hai … 7 = Chủ Nhật).
 *
 * @param int $iso Thứ ISO.
 * @return string
 */
function mxt_weekday_name( $iso ) {
	$names = array(
		1 => __( 'Thứ Hai', 'mxt' ),
		2 => __( 'Thứ Ba', 'mxt' ),
		3 => __( 'Thứ Tư', 'mxt' ),
		4 => __( 'Thứ Năm', 'mxt' ),
		5 => __( 'Thứ Sáu', 'mxt' ),
		6 => __( 'Thứ Bảy', 'mxt' ),
		7 => __( 'Chủ Nhật', 'mxt' ),
	);
	return isset( $names[ $iso ] ) ? $names[ $iso ] : '';
}

/**
 * Ngày đầy đủ: `Thứ Ba, 15/12/2026`.
 *
 * @param string $ymd Ngày `Y-m-d`.
 * @return string
 */
function mxt_format_date_long( $ymd ) {
	if ( ! mxt_is_ymd( $ymd ) ) {
		return '';
	}
	return mxt_weekday_name( mxt_iso_weekday( $ymd ) ) . ', ' . mxt_format_date( $ymd );
}

/**
 * Đọc ngày người dùng nhập: `dd/mm/yyyy` hoặc `yyyy-mm-dd` → `Y-m-d` (rỗng nếu sai).
 *
 * @param mixed $value Giá trị (kiểm kiểu ở đây).
 * @return string
 */
function mxt_parse_user_date( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	$value = trim( $value );
	if ( 1 === preg_match( '#^(\d{2})/(\d{2})/(\d{4})$#', $value, $m ) ) {
		$value = $m[3] . '-' . $m[2] . '-' . $m[1];
	}
	return mxt_is_ymd( $value ) ? $value : '';
}

/**
 * Logo hãng (SVG tự vẽ, hư cấu) theo mã hãng.
 *
 * @param string $code Mã hãng (SM/LS/BX).
 * @return string URL hoặc rỗng.
 */
function mxt_airline_logo_url( $code ) {
	$files = array(
		'SM' => 'sao-mai-air.svg',
		'LS' => 'lam-son-airlines.svg',
		'BX' => 'bien-xanh-jet.svg',
	);
	/**
	 * Lọc bảng mã hãng → tệp logo trong assets/img/airlines/.
	 *
	 * @param array $files Mã => tên tệp.
	 */
	$files = (array) apply_filters( 'mxt_airline_logo_files', $files );
	return ( is_string( $code ) && isset( $files[ $code ] ) && is_string( $files[ $code ] ) ) ? MXT_BOOKING_URL . 'assets/img/airlines/' . rawurlencode( $files[ $code ] ) : '';
}

/**
 * Hành lý + điều kiện đổi/hoàn từng hạng (số giả lập, khớp trang Điều kiện vé & hoàn huỷ).
 *
 * @return array<string, array{bag: string, rules: string}>
 */
function mxt_cabin_info() {
	return array(
		'eco'  => array(
			'bag'   => __( 'Xách tay 7 kg', 'mxt' ),
			'rules' => __( 'Đổi vé: phí 300.000 ₫ · Không hoàn', 'mxt' ),
		),
		'prem' => array(
			'bag'   => __( 'Xách tay 7 kg + ký gửi 20 kg', 'mxt' ),
			'rules' => __( 'Đổi vé: phí 150.000 ₫ · Hoàn có phí', 'mxt' ),
		),
		'biz'  => array(
			'bag'   => __( 'Ký gửi 40 kg, phòng chờ', 'mxt' ),
			'rules' => __( 'Đổi miễn phí · Hoàn có phí', 'mxt' ),
		),
	);
}

/**
 * Stepper 4 bước của luồng đặt vé.
 *
 * @param int $current Bước hiện tại 1–4.
 * @return string HTML.
 */
function mxt_render_steps( $current ) {
	$steps = array(
		1 => __( 'Chọn chuyến', 'mxt' ),
		2 => __( 'Hành khách', 'mxt' ),
		3 => __( 'Thanh toán', 'mxt' ),
		4 => __( 'Xác nhận', 'mxt' ),
	);
	$html  = '<ol class="mxt-steps" aria-label="' . esc_attr__( 'Các bước đặt vé', 'mxt' ) . '">';
	foreach ( $steps as $n => $label ) {
		$class = $n < $current ? 'is-done' : ( $n === $current ? 'is-current' : '' );
		$html .= '<li class="' . esc_attr( $class ) . '"' . ( $n === $current ? ' aria-current="step"' : '' ) . '>';
		$html .= '<span class="mxt-steps-n">' . ( $n < $current ? mxt_icon( 'check' ) . '<span class="screen-reader-text">' . esc_html__( 'Đã xong:', 'mxt' ) . '</span>' : esc_html( (string) $n ) ) . '</span>';
		$html .= '<span class="mxt-steps-t">' . esc_html( $label ) . '</span></li>';
	}
	return $html . '</ol>';
}

/**
 * Đăng ký CSS/JS của plugin (nạp thật sự chỉ ở trang có shortcode).
 *
 * @return void
 */
function mxt_core_register_assets() {
	$ver = MXT_BOOKING_VERSION;
	$url = MXT_BOOKING_URL . 'assets/';
	$dir = MXT_BOOKING_DIR . 'assets/';
	$v   = static function ( $file ) use ( $dir, $ver ) {
		return is_readable( $dir . $file ) ? $ver . '.' . filemtime( $dir . $file ) : $ver;
	};

	wp_register_style( 'mxt-forms', $url . 'css/forms.css', array(), $v( 'css/forms.css' ) );
	// Dropdown + lịch theo giao diện (dùng chung): form-controls.js / datepicker.js. Xem docs/form-controls-ux.md.
	wp_register_style( 'mxt-form-controls', $url . 'css/form-controls.css', array( 'mxt-forms' ), $v( 'css/form-controls.css' ) );
	wp_register_style( 'mxt-search-form', $url . 'css/search-form.css', array( 'mxt-forms', 'mxt-form-controls' ), $v( 'css/search-form.css' ) );
	wp_register_style( 'mxt-results', $url . 'css/results.css', array( 'mxt-search-form' ), $v( 'css/results.css' ) );
	wp_register_style( 'mxt-checkout', $url . 'css/checkout.css', array( 'mxt-forms' ), $v( 'css/checkout.css' ) );

	$defer = array(
		'in_footer' => true,
		'strategy'  => 'defer',
	);
	wp_register_script( 'mxt-form-controls', $url . 'js/form-controls.js', array(), $v( 'js/form-controls.js' ), $defer );
	wp_add_inline_script( 'mxt-form-controls', 'window.mxtFormControls = ' . wp_json_encode( mxt_core_form_controls_config() ) . ';', 'before' );
	wp_register_script( 'mxt-datepicker', $url . 'js/datepicker.js', array( 'mxt-form-controls' ), $v( 'js/datepicker.js' ), $defer );
	wp_register_script( 'mxt-search-form', $url . 'js/search-form.js', array( 'mxt-datepicker' ), $v( 'js/search-form.js' ), $defer );
	wp_register_script( 'mxt-results', $url . 'js/results.js', array( 'mxt-search-form' ), $v( 'js/results.js' ), $defer );
	wp_register_script( 'mxt-passenger-form', $url . 'js/passenger-form.js', array(), $v( 'js/passenger-form.js' ), $defer );
	wp_register_script( 'mxt-hold-timer', $url . 'js/hold-timer.js', array(), $v( 'js/hold-timer.js' ), $defer );
	wp_register_script( 'mxt-co-buybar', $url . 'js/checkout-buybar.js', array(), $v( 'js/checkout-buybar.js' ), $defer );
	wp_register_script( 'mxt-lookup', $url . 'js/lookup.js', array(), $v( 'js/lookup.js' ), $defer );
	wp_localize_script(
		'mxt-lookup',
		'mxtLookup',
		array(
			'i18n' => array(
				'booking'    => __( 'Đặt chỗ', 'mxt' ),
				'passengers' => __( 'Hành khách', 'mxt' ),
				'ref'        => mxt_lookup_message( 'ref' ),
				'email'      => mxt_lookup_message( 'email' ),
				'nonce'      => mxt_lookup_message( 'nonce' ),
				'error'      => mxt_lookup_message( 'error' ),
			),
		)
	);
	wp_localize_script(
		'mxt-hold-timer',
		'mxtTimer',
		array(
			/* translators: %d: số phút còn lại. */
			'left'    => __( 'Còn %d phút giữ chỗ.', 'mxt' ),
			'expired' => mxt_error_message( 'hold_expired' ),
		)
	);

	wp_localize_script( 'mxt-datepicker', 'mxtCfg', mxt_core_js_config() );
	wp_localize_script(
		'mxt-passenger-form',
		'mxtPax',
		array(
			'today' => mxt_today(),
			'i18n'  => array(
				'required'    => __( 'Vui lòng nhập họ và tên', 'mxt' ),
				'contactName' => __( 'Họ và tên chỉ gồm chữ cái và khoảng trắng (2–80 ký tự).', 'mxt' ),
				'nameWords'   => __( 'Nhập đủ họ và tên (ít nhất 2 từ), chỉ gồm chữ cái.', 'mxt' ),
				'phone'       => __( 'Số điện thoại cần 10 số, bắt đầu bằng 0', 'mxt' ),
				'email'       => __( 'Email chưa đúng, ví dụ ten@example.com', 'mxt' ),
				'dobRequired' => __( 'Vui lòng nhập ngày sinh', 'mxt' ),
				'dobFormat'   => __( 'Ngày sinh theo dạng dd/mm/yyyy', 'mxt' ),
				'dobInvalid'  => __( 'Ngày sinh không hợp lệ.', 'mxt' ),
				'gender'      => __( 'Vui lòng chọn giới tính', 'mxt' ),
				'agree'       => __( 'Vui lòng đồng ý với Điều kiện vé & hoàn huỷ và Chính sách bảo mật', 'mxt' ),
				/* translators: %d: số mục lỗi. */
				'summary'     => __( 'Có %d mục cần sửa', 'mxt' ),
				'changePax'   => __( 'Đổi số khách', 'mxt' ),
				'whenOne'     => __( 'ngày bay', 'mxt' ),
				'whenRound'   => __( 'ngày bay về', 'mxt' ),
				'under1'      => __( 'dưới 1 tuổi', 'mxt' ),
				/* translators: %d: số tuổi. */
				'age'         => __( '%d tuổi', 'mxt' ),
				/* translators: 1: "ngày bay"/"ngày bay về", 2: ngày dd/mm/yyyy, 3: tuổi. */
				'ageAdult'    => __( 'Người lớn phải từ 12 tuổi trở lên tại %1$s (%2$s). Ngày sinh này là %3$s.', 'mxt' ),
				/* translators: 1: "ngày bay"/"ngày bay về", 2: ngày dd/mm/yyyy, 3: tuổi. */
				'ageChild'    => __( 'Trẻ em phải từ 2 đến dưới 12 tuổi tại %1$s (%2$s). Ngày sinh này là %3$s.', 'mxt' ),
				/* translators: 1: "ngày bay"/"ngày bay về", 2: ngày dd/mm/yyyy, 3: tuổi. */
				'ageInfant'   => __( 'Em bé phải dưới 2 tuổi tại %1$s (%2$s). Ngày sinh này là %3$s.', 'mxt' ),
				'expired'     => mxt_error_message( 'hold_expired' ),
			),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'mxt_core_register_assets', 5 );

/**
 * Cấu hình chung cho JS (ngày theo múi giờ site, sân bay, câu tiếng Việt).
 *
 * @return array
 */
function mxt_core_js_config() {
	$airports = array();
	foreach ( mxt_airports() as $code => $airport ) {
		$airports[] = array(
			'code' => $code,
			'city' => $airport['city'],
			'name' => $airport['name'],
		);
	}
	return array(
		'today'    => mxt_today(),
		'maxDate'  => mxt_add_days( mxt_today(), MXT_SEARCH_MAX_DAYS_AHEAD ),
		'airports' => $airports,
		'maxPax'   => Mxt_Pricing::rule( 'max_pax' ),
		'i18n'     => array(
			'months'      => array( __( 'Tháng 1', 'mxt' ), __( 'Tháng 2', 'mxt' ), __( 'Tháng 3', 'mxt' ), __( 'Tháng 4', 'mxt' ), __( 'Tháng 5', 'mxt' ), __( 'Tháng 6', 'mxt' ), __( 'Tháng 7', 'mxt' ), __( 'Tháng 8', 'mxt' ), __( 'Tháng 9', 'mxt' ), __( 'Tháng 10', 'mxt' ), __( 'Tháng 11', 'mxt' ), __( 'Tháng 12', 'mxt' ) ),
			'weekdays'    => array( __( 'Chủ Nhật', 'mxt' ), __( 'Thứ Hai', 'mxt' ), __( 'Thứ Ba', 'mxt' ), __( 'Thứ Tư', 'mxt' ), __( 'Thứ Năm', 'mxt' ), __( 'Thứ Sáu', 'mxt' ), __( 'Thứ Bảy', 'mxt' ) ),
			'weekdaysMin' => array( __( 'T2', 'mxt' ), __( 'T3', 'mxt' ), __( 'T4', 'mxt' ), __( 'T5', 'mxt' ), __( 'T6', 'mxt' ), __( 'T7', 'mxt' ), __( 'CN', 'mxt' ) ),
			'pickDate'    => __( 'Chọn ngày', 'mxt' ),
			'pickDep'     => __( 'Chọn ngày đi', 'mxt' ),
			'pickRet'     => __( 'Chọn ngày về', 'mxt' ),
			/* translators: 1: thứ, 2: ngày, 3: tháng, 4: năm (số, không thêm số 0). */
			'dayLabel'    => __( '%1$s, ngày %2$s tháng %3$s năm %4$s', 'mxt' ),
			'pickDob'     => __( 'Chọn ngày sinh', 'mxt' ),
			/* translators: %s: ngày sinh đang chọn, vd "Thứ Bảy, 05/09/2015". */
			'changeDob'   => __( 'Đổi ngày sinh, đang chọn %s', 'mxt' ),
			'month'       => __( 'Tháng', 'mxt' ),
			'year'        => __( 'Năm', 'mxt' ),
			'dateHint'    => __( 'Gõ ngày dạng dd/mm/yyyy hoặc nhấn phím mũi tên xuống để mở lịch.', 'mxt' ),
			'prevMonth'   => __( 'Tháng trước', 'mxt' ),
			'nextMonth'   => __( 'Tháng sau', 'mxt' ),
			'moreMonths'  => __( 'Xem thêm tháng', 'mxt' ),
			'close'       => __( 'Đóng', 'mxt' ),
			'done'        => __( 'Xong', 'mxt' ),
			'noMatch'     => __( 'Không có sân bay phù hợp', 'mxt' ),
			'adults'      => /* translators: %d: số khách. */ __( '%d người lớn', 'mxt' ),
			'children'    => /* translators: %d: số khách. */ __( '%d trẻ em', 'mxt' ),
			'infants'     => /* translators: %d: số khách. */ __( '%d em bé', 'mxt' ),
			'paxShort'    => /* translators: %d: số khách. */ __( '%d khách', 'mxt' ),
			'errFrom'     => __( 'Vui lòng chọn điểm đi.', 'mxt' ),
			'errTo'       => __( 'Vui lòng chọn điểm đến.', 'mxt' ),
			'errSame'     => __( 'Điểm đến phải khác điểm đi.', 'mxt' ),
			'errDate'     => __( 'Vui lòng chọn ngày đi.', 'mxt' ),
			'errFormat'   => __( 'Ngày theo dạng dd/mm/yyyy, ví dụ 15/12/2026.', 'mxt' ),
			'errPast'     => __( 'Không thể chọn ngày trong quá khứ.', 'mxt' ),
			'errFar'      => __( 'Chỉ tìm được chuyến bay trong vòng 365 ngày tới.', 'mxt' ),
			'errRet'      => __( 'Vui lòng chọn ngày về hoặc chuyển sang Một chiều.', 'mxt' ),
			'errRetOrder' => __( 'Ngày về không được trước ngày đi.', 'mxt' ),
			'errPaxMax'   => mxt_error_message( 'pax_max' ),
			'errInfants'  => mxt_error_message( 'infants_exceed_adults' ),
			'errAdults'   => mxt_error_message( 'adults_min' ),
		),
	);
}

/**
 * Nạp một nhóm asset (đã đăng ký ở `wp_enqueue_scripts`). Gọi lại nhiều lần vô hại.
 *
 * @param string $group search | results | passengers.
 * @return void
 */
function mxt_core_enqueue( $group ) {
	if ( ! wp_script_is( 'mxt-search-form', 'registered' ) ) {
		return;
	}
	switch ( $group ) {
		case 'results':
			wp_enqueue_style( 'mxt-results' );
			wp_enqueue_script( 'mxt-results' );
			break;
		case 'passengers':
			wp_enqueue_style( 'mxt-forms' );
			wp_enqueue_style( 'mxt-form-controls' );
			wp_enqueue_script( 'mxt-datepicker' ); // Nút lịch ngày sinh (kéo theo form-controls.js cho ô tháng/năm).
			wp_enqueue_script( 'mxt-passenger-form' );
			if ( ! mxt_is_static_export() ) {
				wp_enqueue_script( 'mxt-form-stamp' );
			}
			break;
		default:
			wp_enqueue_style( 'mxt-search-form' );
			wp_enqueue_script( 'mxt-search-form' );
	}
}

/**
 * Cấu hình cho form-controls.js (window.mxtFormControls, in trước script).
 *
 * `popupHost` = selector nơi đặt danh sách dropdown + popover lịch (datepicker.js dùng chung): 'main' giữ popup
 * trong landmark (axe "region"). <main id="inner-wrap"> của Kadence static, không overflow/transform nên không cắt
 * popup; chuỗi rỗng = <body>.
 *
 * @return array
 */
function mxt_core_form_controls_config() {
	/**
	 * Lọc cấu hình dropdown / lịch.
	 *
	 * @param array $config popupHost.
	 */
	return (array) apply_filters( 'mxt_core_form_controls_config', array( 'popupHost' => 'main' ) );
}

/**
 * Nạp dropdown theo giao diện (form có <select> nhưng không có ô ngày, vd. form liên hệ). Gọi lại nhiều lần vô hại.
 *
 * @return void
 */
function mxt_core_form_controls_enqueue() {
	if ( ! wp_script_is( 'mxt-form-controls', 'registered' ) ) {
		return;
	}
	wp_enqueue_style( 'mxt-form-controls' );
	wp_enqueue_script( 'mxt-form-controls' );
}

/**
 * Nạp asset sớm (trong <head>) khi trang đang xem chứa shortcode/block của plugin, tránh nháy giao diện.
 *
 * @return void
 */
function mxt_core_enqueue_for_content() {
	if ( ! is_singular() ) {
		return;
	}
	$post = get_post();
	if ( ! $post instanceof WP_Post ) {
		return;
	}
	$content = (string) $post->post_content;
	if ( has_shortcode( $content, 'mxt_search_results' ) ) {
		if ( mxt_is_static_export() ) {
			wp_enqueue_style( 'mxt-results' ); // Bản tĩnh: không JS gọi REST.
		} else {
			mxt_core_enqueue( 'results' );
			add_action( 'wp_head', 'mxt_core_results_noscript_style', 20 );
		}
	} elseif ( has_shortcode( $content, 'mxt_search_form' ) || has_block( 'mxt/search-form', $post ) ) {
		mxt_core_enqueue( 'search' );
	}
	if ( has_shortcode( $content, 'mxt_passenger_form' ) ) {
		mxt_core_enqueue( 'passengers' );
	}
	if ( has_shortcode( $content, 'mxt_confirmation' ) ) {
		wp_enqueue_style( 'mxt-checkout' );
	}
	if ( has_shortcode( $content, 'mxt_lookup_form' ) ) {
		wp_enqueue_style( 'mxt-checkout' );
		if ( ! mxt_is_static_export() ) {
			wp_enqueue_script( 'mxt-lookup' );
		}
	}
}
add_action( 'wp_enqueue_scripts', 'mxt_core_enqueue_for_content', 20 );

/**
 * Trang kết quả: phần chỉ chạy bằng JS (`[data-mxt-js]`) có sẵn trong bố cục ngay từ HTML để không xô lệch khi JS
 * dựng xong (CLS, QC r1 BUG-003); trình duyệt tắt JS thì ẩn chúng bằng style trong <noscript>.
 *
 * @return void
 */
function mxt_core_results_noscript_style() {
	echo '<noscript><style>.mxt-ui [data-mxt-js]{display:none!important}</style></noscript>' . "\n";
}
