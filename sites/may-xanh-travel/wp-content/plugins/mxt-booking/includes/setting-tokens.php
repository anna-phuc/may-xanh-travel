<?php
/**
 * Ô giá trị động trong chữ (QC-BACKEND BE-MXT-R3-01): định dạng RichText `mxt/setting-token`.
 *
 * - Trong trình soạn thảo khối, nút "Chèn giá trị từ Cài đặt website" (thanh công cụ của đoạn chữ, tiêu đề, mục danh
 *   sách và chữ trong khối "Mây Xanh") chèn thời gian giữ chỗ, thuế phí, % trẻ em, % em bé, số khách tối đa hoặc số tiền
 *   giảm của mã ưu đãi dưới dạng một ô: `<span class="mxt-token" data-mxt-token="hold">15 phút</span>`.
 *   Admin THẤY giá trị (không thấy mã thô), ô có nền nhạt + chú thích "Tự cập nhật từ Cài đặt website".
 * - Trang công khai: ô được thay bằng giá trị MỚI NHẤT mỗi lần dựng trang (bộ lọc render_block cho khối lõi;
 *   mxt_block_rich()/mxt_block_plain() cho chữ trong khối "Mây Xanh"), nên đổi Cài đặt website là mọi trang đổi theo
 *   (cache trang được làm mới khi lưu cài đặt – includes/site-settings.php).
 * - Mở trang trong trình soạn thảo: REST (context=edit) làm mới chữ trong các ô theo giá trị hiện tại.
 * - Mã cũ [mxt_hold], [mxt_tax], [mxt_child_pct], [mxt_infant_pct], [mxt_max_pax], [mxt_promo_amount …] vẫn chạy ở
 *   trang công khai (tương thích ngược); seed/migrate-tokens.php đổi nội dung đã có sang ô giá trị.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Các loại ô giá trị: khóa => [nhãn, shortcode tương ứng].
 *
 * @return array<string, array{0: string, 1: string}>
 */
function mxt_token_types() {
	return array(
		'hold'         => array( __( 'Thời gian giữ chỗ', 'mxt' ), 'mxt_hold' ),
		'tax'          => array( __( 'Thuế phí mỗi khách', 'mxt' ), 'mxt_tax' ),
		'child_pct'    => array( __( 'Giá trẻ em (% giá vé)', 'mxt' ), 'mxt_child_pct' ),
		'infant_pct'   => array( __( 'Giá em bé (% giá vé)', 'mxt' ), 'mxt_infant_pct' ),
		'max_pax'      => array( __( 'Số khách tối đa mỗi đơn', 'mxt' ), 'mxt_max_pax' ),
		'promo_amount' => array( __( 'Số tiền giảm của mã ưu đãi', 'mxt' ), 'mxt_promo_amount' ),
	);
}

/**
 * Giá trị hiện tại (chữ thuần, chưa escape) của một ô.
 *
 * @param string $key  Khóa ô (mxt_token_types()).
 * @param string $code Mã ưu đãi (promo_amount).
 * @param string $from Tổng đơn minh hoạ (promo_amount): có thì trả số tiền còn phải trả sau khi giảm.
 * @return string '' nếu không có giá trị (vd mã ưu đãi hết hạn).
 */
function mxt_token_value( $key, $code = '', $from = '' ) {
	switch ( $key ) {
		case 'hold':
			return mxt_rule_hold_text();
		case 'tax':
			return mxt_rule_tax_text();
		case 'child_pct':
			return mxt_rule_percent_text( 'child_percent' );
		case 'infant_pct':
			return mxt_rule_percent_text( 'infant_percent' );
		case 'max_pax':
			return (string) mxt_rule( 'max_pax' );
		case 'promo_amount':
			$amount = function_exists( 'mxt_promo_amount' ) ? mxt_promo_amount( (string) $code ) : 0;
			if ( $amount <= 0 ) {
				return '';
			}
			return '' !== (string) $from ? mxt_format_vnd( max( 0, absint( $from ) - $amount ) ) : mxt_format_vnd( $amount );
	}
	return '';
}

/**
 * Chữ hiện TRONG ô ở trình soạn thảo: giá trị hiện tại, hoặc ghi chú khi chưa có giá trị (để ô không bị rỗng/mất).
 *
 * @param string $key  Khóa.
 * @param string $code Mã ưu đãi.
 * @param string $from Tổng đơn minh hoạ.
 * @return string Chữ thuần.
 */
function mxt_token_editor_text( $key, $code = '', $from = '' ) {
	$value = mxt_token_value( $key, $code, $from );
	if ( '' !== $value ) {
		return $value;
	}
	/* translators: %s: mã ưu đãi. */
	return sprintf( __( '(mã %s chưa dùng được)', 'mxt' ), strtoupper( '' !== (string) $code ? (string) $code : '?' ) );
}

/**
 * Thuộc tính data-* của một thẻ span ô giá trị.
 *
 * @param string $attrs Chuỗi thuộc tính của thẻ mở (dạng HTML, dấu nháy kép).
 * @return array{token: string, code: string, from: string}|null null nếu không phải ô hợp lệ.
 */
function mxt_token_parse_attrs( $attrs ) {
	if ( 1 !== preg_match( '/\bclass="[^"]*\bmxt-token\b[^"]*"/', $attrs ) || 1 !== preg_match( '/\bdata-mxt-token="([a-z_]+)"/', $attrs, $t ) ) {
		return null;
	}
	if ( ! isset( mxt_token_types()[ $t[1] ] ) ) {
		return null;
	}
	$code = preg_match( '/\bdata-mxt-code="([A-Za-z0-9]{1,20})"/', $attrs, $c ) ? strtolower( $c[1] ) : '';
	$from = preg_match( '/\bdata-mxt-from="(\d{1,12})"/', $attrs, $f ) ? $f[1] : '';
	return array(
		'token' => $t[1],
		'code'  => $code,
		'from'  => $from,
	);
}

/**
 * Markup một ô giá trị (seed, chuyển nội dung cũ, mục mẫu của khối). Chữ bên trong = giá trị hiện tại.
 *
 * @param string $key  Khóa.
 * @param string $code Mã ưu đãi (promo_amount).
 * @param string $from Tổng đơn minh hoạ (promo_amount).
 * @return string
 */
function mxt_token_span( $key, $code = '', $from = '' ) {
	$code = strtolower( (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ) );
	$from = (string) preg_replace( '/\D/', '', (string) $from );
	$html = '<span class="mxt-token" data-mxt-token="' . esc_attr( $key ) . '"';
	if ( 'promo_amount' === $key && '' !== $code ) {
		$html .= ' data-mxt-code="' . esc_attr( $code ) . '"';
		if ( '' !== $from ) {
			$html .= ' data-mxt-from="' . esc_attr( $from ) . '"';
		}
	}
	return $html . '>' . esc_html( mxt_token_editor_text( $key, $code, $from ) ) . '</span>';
}

/**
 * Trang công khai: thay mọi ô giá trị trong HTML bằng giá trị hiện tại (đã escape). Ô hỏng giữ nguyên chữ bên trong.
 *
 * @param string $html         HTML.
 * @param string $default_code Mã ưu đãi dùng khi ô promo_amount không ghi mã (thẻ khuyến mãi).
 * @return string
 */
function mxt_token_replace( $html, $default_code = '' ) {
	if ( ! is_string( $html ) || false === strpos( $html, 'mxt-token' ) ) {
		return is_string( $html ) ? $html : '';
	}
	return (string) preg_replace_callback(
		'#<span\b([^>]*)>(.*?)</span>#s',
		static function ( $m ) use ( $default_code ) {
			$t = mxt_token_parse_attrs( $m[1] );
			if ( null === $t ) {
				return $m[0];
			}
			$code = '' !== $t['code'] ? $t['code'] : (string) $default_code;
			return esc_html( mxt_token_value( $t['token'], $code, $t['from'] ) );
		},
		$html
	);
}

/**
 * Bộ lọc render_block: ô giá trị trong khối lõi (đoạn văn, tiêu đề, mục danh sách…) → giá trị hiện tại.
 *
 * @param string $content HTML khối.
 * @param array  $block   Khối.
 * @return string
 */
function mxt_token_render_block( $content, $block ) {
	unset( $block );
	return mxt_token_replace( $content );
}
add_filter( 'render_block', 'mxt_token_render_block', 9, 2 );

/**
 * Chữ trong ô (dạng JSON của thuộc tính khối, giống serialize_block_attributes()).
 *
 * @param string $text Chữ đã escape HTML.
 * @return string
 */
function mxt_token_json_text( $text ) {
	$json = substr( (string) wp_json_encode( $text, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 1, -1 );
	return str_replace( array( '--', '<', '>', '&', '\\"' ), array( '\\u002d\\u002d', '\\u003c', '\\u003e', '\\u0026', '\\u0022' ), $json );
}

/**
 * Làm mới chữ trong các ô giá trị của markup khối (HTML của khối lõi và thuộc tính JSON của khối "Mây Xanh") theo
 * giá trị hiện tại – để trình soạn thảo luôn hiện số mới nhất. Chỉ đổi chữ bên trong ô.
 *
 * @param string $markup post_content.
 * @return string
 */
function mxt_token_refresh_markup( $markup ) {
	if ( ! is_string( $markup ) || false === strpos( $markup, 'mxt-token' ) ) {
		return is_string( $markup ) ? $markup : '';
	}
	// Dạng HTML (khối lõi).
	$markup = (string) preg_replace_callback(
		'#<span\b([^>]*)>([^<]*)</span>#',
		static function ( $m ) {
			$t = mxt_token_parse_attrs( $m[1] );
			return null === $t ? $m[0] : '<span' . $m[1] . '>' . esc_html( mxt_token_editor_text( $t['token'], $t['code'], $t['from'] ) ) . '</span>';
		},
		$markup
	);
	// Dạng JSON trong dấu phân cách khối: \u003cspan class=\u0022mxt-token\u0022 …\u003e…\u003c/span\u003e.
	return (string) preg_replace_callback(
		'#\\\\u003cspan((?:(?!\\\\u003e).)*?)\\\\u003e((?:(?!\\\\u003c).)*?)\\\\u003c/span\\\\u003e#s',
		static function ( $m ) {
			$t = mxt_token_parse_attrs( str_replace( '\\u0022', '"', $m[1] ) );
			return null === $t ? $m[0] : '\\u003cspan' . $m[1] . '\\u003e' . mxt_token_json_text( esc_html( mxt_token_editor_text( $t['token'], $t['code'], $t['from'] ) ) ) . '\\u003c/span\\u003e';
		},
		$markup
	);
}

/**
 * REST (trình soạn thảo, context=edit): chữ trong ô giá trị = giá trị hiện tại.
 *
 * @param WP_REST_Response $response Phản hồi.
 * @param WP_Post          $post     Bài.
 * @param WP_REST_Request  $request  Yêu cầu.
 * @return WP_REST_Response
 */
function mxt_token_rest_prepare( $response, $post, $request ) {
	unset( $post );
	if ( ! $response instanceof WP_REST_Response || ! $request instanceof WP_REST_Request || 'edit' !== $request->get_param( 'context' ) ) {
		return $response;
	}
	$data = $response->get_data();
	if ( isset( $data['content']['raw'] ) && is_string( $data['content']['raw'] ) && false !== strpos( $data['content']['raw'], 'mxt-token' ) ) {
		$data['content']['raw'] = mxt_token_refresh_markup( $data['content']['raw'] );
		$response->set_data( $data );
	}
	return $response;
}
foreach ( array( 'post', 'page', 'wp_block' ) as $mxt_token_type ) {
	add_filter( 'rest_prepare_' . $mxt_token_type, 'mxt_token_rest_prepare', 10, 3 );
}
unset( $mxt_token_type );
add_filter( 'rest_prepare_autosave', 'mxt_token_rest_prepare', 10, 3 );

/**
 * Trình soạn thảo: mặc định chữ của khối (block.json, vd mô tả hero) hiện giá trị hiện tại trong ô.
 *
 * @param array $metadata Metadata block.json.
 * @return array
 */
function mxt_token_block_metadata( $metadata ) {
	if ( ! is_admin() || ! isset( $metadata['name'], $metadata['attributes'] ) || ! is_string( $metadata['name'] ) || 0 !== strpos( $metadata['name'], 'mxt/' ) ) {
		return $metadata;
	}
	foreach ( $metadata['attributes'] as $key => $def ) {
		if ( isset( $def['default'] ) && is_string( $def['default'] ) && false !== strpos( $def['default'], 'mxt-token' ) ) {
			$metadata['attributes'][ $key ]['default'] = mxt_token_refresh_markup( $def['default'] );
		}
	}
	return $metadata;
}
add_filter( 'block_type_metadata', 'mxt_token_block_metadata' );

/**
 * Đổi mã cũ trong một đoạn HTML/chữ sang ô giá trị: [mxt_hold] → <span class="mxt-token" …>15 phút</span>.
 *
 * @param string $html         Chữ.
 * @param string $default_code Mã ưu đãi cho [mxt_promo_amount] không ghi code (thẻ khuyến mãi).
 * @return string
 */
function mxt_token_from_shortcodes( $html, $default_code = '' ) {
	if ( ! is_string( $html ) || false === strpos( $html, '[mxt_' ) ) {
		return is_string( $html ) ? $html : '';
	}
	$map = array();
	foreach ( mxt_token_types() as $key => $type ) {
		$map[ $type[1] ] = $key;
	}
	return (string) preg_replace_callback(
		'/\[(mxt_hold|mxt_tax|mxt_child_pct|mxt_infant_pct|mxt_max_pax|mxt_promo_amount)\b([^\]]*)\]/',
		static function ( $m ) use ( $map, $default_code ) {
			$atts = shortcode_parse_atts( trim( str_replace( '/', '', $m[2] ) ) );
			$atts = is_array( $atts ) ? $atts : array();
			$code = isset( $atts['code'] ) ? (string) $atts['code'] : (string) $default_code;
			$from = isset( $atts['from'] ) ? (string) $atts['from'] : '';
			if ( 'promo_amount' === $map[ $m[1] ] && '' === $code ) {
				return $m[0]; // Không biết mã nào → giữ mã cũ (vẫn chạy ở trang công khai).
			}
			return mxt_token_span( $map[ $m[1] ], $code, $from );
		},
		$html
	);
}

/**
 * Dữ liệu cho nút "Chèn giá trị từ Cài đặt website": danh sách ô (giá trị hiện tại) + đường dẫn trang cài đặt.
 *
 * @return array
 */
function mxt_token_editor_data() {
	$items = array();
	foreach ( mxt_token_types() as $key => $type ) {
		if ( 'promo_amount' === $key ) {
			continue;
		}
		$items[] = array(
			'token' => $key,
			'label' => $type[0],
			'text'  => mxt_token_editor_text( $key ),
		);
	}
	if ( function_exists( 'wc_get_coupon_id_by_code' ) ) {
		$ids = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $id ) {
			$code = strtolower( (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) get_the_title( $id ) ) );
			if ( '' === $code || '' === mxt_token_value( 'promo_amount', $code ) ) {
				continue;
			}
			$items[] = array(
				'token' => 'promo_amount',
				'code'  => $code,
				/* translators: %s: mã ưu đãi, vd BAYDI50K. */
				'label' => sprintf( __( 'Số tiền giảm của mã %s', 'mxt' ), strtoupper( $code ) ),
				'text'  => mxt_token_value( 'promo_amount', $code ),
			);
		}
	}
	return array(
		'items'       => $items,
		'settingsUrl' => admin_url( 'admin.php?page=mxt-settings' ),
		'couponsUrl'  => admin_url( 'edit.php?post_type=shop_coupon' ),
	);
}

/**
 * Script định dạng `mxt/setting-token` cho trình soạn thảo khối (mọi khối có chữ RichText).
 *
 * @return void
 */
function mxt_token_editor_assets() {
	$file = MXT_BOOKING_DIR . 'assets/js/setting-tokens.js';
	wp_enqueue_script(
		'mxt-setting-tokens',
		MXT_BOOKING_URL . 'assets/js/setting-tokens.js',
		array( 'wp-rich-text', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-data' ),
		MXT_BOOKING_VERSION . '.' . (string) filemtime( $file ),
		true
	);
	wp_add_inline_script( 'mxt-setting-tokens', 'window.mxtTokens = ' . wp_json_encode( mxt_token_editor_data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . ';', 'before' );
	wp_set_script_translations( 'mxt-setting-tokens', 'mxt', MXT_BOOKING_DIR . 'languages' );
}
add_action( 'enqueue_block_editor_assets', 'mxt_token_editor_assets' );
