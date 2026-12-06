<?php
/**
 * BE-MXT-R3-01 – đổi mã số liệu cũ trong nội dung đã có sang ô giá trị (định dạng mxt/setting-token):
 * [mxt_hold], [mxt_tax], [mxt_child_pct], [mxt_infant_pct], [mxt_max_pax], [mxt_promo_amount code="…" from="…"]
 * → <span class="mxt-token" data-mxt-token="…">giá trị</span>, để trình soạn thảo hiện giá trị thay vì mã thô.
 *
 * Chạy: bash scripts/wp.sh may-xanh-travel eval-file sites/may-xanh-travel/seed/migrate-tokens.php
 * (seed/seed.sh bước 7, sau content.php). Backup trước: bash scripts/backup-site.sh may-xanh-travel.
 *
 * - Chỉ cập nhật post_content (trang, bài, synced pattern); không xóa bài, không đổi gì khác. Idempotent: hết mã cũ thì
 *   không ghi gì.
 * - Thuộc tính JSON của khối "Mây Xanh" (vd chữ thẻ khuyến mãi; [mxt_promo_amount] không ghi mã → mã chọn cho thẻ)
 *   và HTML của khối lõi (đoạn văn, tiêu đề, mục danh sách). Bỏ qua khối shortcode/HTML/code.
 * - Trang đang đồng bộ với seed (dấu md5 `_mxt_seed_db` khớp) → cập nhật dấu sau khi ghi, để seed không coi là sửa tay.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/lib.php';

if ( ! function_exists( 'mxt_token_from_shortcodes' ) ) {
	WP_CLI::error( 'Thiếu mxt_token_from_shortcodes() – plugin mxt-booking chưa bật hoặc chưa cập nhật.' );
}

/**
 * Đổi mã cũ trong một nội dung khối (giữ nguyên mọi byte khác).
 *
 * @param string $content post_content.
 * @return string
 */
function mxt_migrate_tokens_content( $content ) {
	$parts = preg_split( '#(<!--\s+/?wp:[a-z][a-z0-9_-]*(?:/[a-z][a-z0-9_-]*)?\s.*?/?-->)#s', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! is_array( $parts ) ) {
		return $content;
	}
	$skip  = array( 'core/shortcode', 'core/html', 'core/code', 'core/preformatted' );
	$stack = array();
	$out   = '';
	foreach ( $parts as $part ) {
		if ( 1 === preg_match( '#^<!--\s+(/)?wp:([a-z][a-z0-9_-]*(?:/[a-z][a-z0-9_-]*)?)\s(.*?)(/)?-->$#s', $part, $m ) ) {
			$name = false === strpos( $m[2], '/' ) ? 'core/' . $m[2] : $m[2];
			if ( '/' === $m[1] ) {
				array_pop( $stack );
				$out .= $part;
				continue;
			}
			$json = trim( $m[3] );
			if ( 0 === strpos( $name, 'mxt/' ) && '' !== $json && false !== strpos( $json, '[mxt_' ) ) {
				$attrs = json_decode( $json, true );
				if ( is_array( $attrs ) ) {
					$coupon = 'mxt/promo-card' === $name && isset( $attrs['coupon'] ) && is_string( $attrs['coupon'] ) ? $attrs['coupon'] : '';
					foreach ( $attrs as $key => $value ) {
						if ( is_string( $value ) ) {
							$attrs[ $key ] = mxt_token_from_shortcodes( $value, $coupon );
						}
					}
					$part = '<!-- wp:' . $m[2] . ' ' . serialize_block_attributes( $attrs ) . ' ' . ( isset( $m[4] ) && '/' === $m[4] ? '/' : '' ) . '-->';
				}
			}
			if ( ! isset( $m[4] ) || '/' !== $m[4] ) {
				$stack[] = $name;
			}
			$out .= $part;
			continue;
		}
		$top  = $stack ? end( $stack ) : '';
		$out .= in_array( $top, $skip, true ) ? $part : mxt_token_from_shortcodes( $part );
	}
	return $out;
}

// Kiểm thử: nạp hàm mà không chạy vòng cập nhật.
if ( defined( 'MXT_MIGRATE_TOKENS_LIB_ONLY' ) ) {
	return;
}

$mxt_ids     = get_posts(
	array(
		'post_type'      => array( 'page', 'post', 'wp_block' ),
		'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'orderby'        => 'ID',
		'order'          => 'ASC',
	)
);
$mxt_changed = 0;
$mxt_pattern = '/\[(mxt_hold|mxt_tax|mxt_child_pct|mxt_infant_pct|mxt_max_pax|mxt_promo_amount)\b[^\]]*\]/';
foreach ( $mxt_ids as $mxt_id ) {
	$mxt_old = (string) get_post_field( 'post_content', $mxt_id, 'raw' );
	if ( 1 !== preg_match( $mxt_pattern, $mxt_old ) ) {
		continue;
	}
	$mxt_new = mxt_migrate_tokens_content( $mxt_old );
	if ( $mxt_new === $mxt_old ) {
		continue;
	}
	$mxt_in_sync = hash_equals( (string) get_post_meta( $mxt_id, '_mxt_seed_db', true ), md5( $mxt_old ) );
	$mxt_result  = wp_update_post(
		array(
			'ID'           => $mxt_id,
			'post_content' => wp_slash( $mxt_new ),
		),
		true
	);
	if ( is_wp_error( $mxt_result ) ) {
		WP_CLI::warning( '#' . $mxt_id . ': ' . $mxt_result->get_error_message() );
		continue;
	}
	if ( $mxt_in_sync ) {
		update_post_meta( $mxt_id, '_mxt_seed_db', md5( (string) get_post_field( 'post_content', $mxt_id, 'raw' ) ) );
	}
	preg_match_all( $mxt_pattern, (string) get_post_field( 'post_content', $mxt_id, 'raw' ), $mxt_left );
	WP_CLI::log( sprintf( '  ↳ #%d %s: đổi mã số liệu → ô giá trị (còn %d mã cũ)', $mxt_id, get_post_field( 'post_name', $mxt_id ), count( $mxt_left[0] ) ) );
	++$mxt_changed;
}
WP_CLI::log( '• Ô giá trị (BE-MXT-R3-01): ' . $mxt_changed . ' bài/trang cập nhật' );
