<?php
/**
 * Tiện ích ảnh + bộ lọc render dùng chung cho các khối "Mây Xanh" (includes/blocks.php).
 *
 * QC-BACKEND BE-MXT-08 (A5): 8 block pattern + synced pattern đã được thay bằng khối tự viết, pattern KHÔNG còn đăng ký
 * (tệp cũ lưu ở `patterns-archived/`). Tệp này giữ phần các khối vẫn dùng:
 * - Ảnh seed theo tên (`mxt_pattern_image`) và markup block Image cho seed (`mxt_pattern_image_block`).
 * - Bộ lọc render_block giữ đúng HTML/hiệu năng: ảnh hero (LCP) `fetchpriority="high"`, không lazy, srcset/sizes khớp
 *   thẻ preload (hero tắt "ưu tiên tải" → class `mxt-img-lazy` → lazy); ảnh thẻ/bản tin lazy + sizes; section có
 *   `aria-labelledby`; mũi tên FAQ; lớp nền parallax của dải bản tin; hàng chip di động nhân bản từ hàng chip máy tính.
 * - Huy hiệu giá tốt của khối `mxt/route-badge` (đăng ký bằng blocks/route-badge/block.json).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ảnh mẫu của pattern: attachment do seed nhập (meta `mxt_seed_key` = `img-<name>`).
 *
 * @param string $name Tên ảnh seed, vd `hero-wing-sunset`.
 * @return array{id: int, url: string}|null
 */
function mxt_pattern_image( $name ) {
	$found = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'meta_key'       => 'mxt_seed_key', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- chỉ chạy khi trình soạn thảo/seed nạp pattern.
			'meta_value'     => 'img-' . $name, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- như trên.
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'no_found_rows'  => true,
		)
	);
	if ( ! $found ) {
		return null;
	}
	$url = wp_get_attachment_image_url( (int) $found[0], 'full' );
	return $url ? array(
		'id'  => (int) $found[0],
		'url' => (string) $url,
	) : null;
}

/**
 * Markup block core/image cho pattern (có attachment ID nếu ảnh đã có trong Media).
 *
 * @param string $name      Tên ảnh seed.
 * @param string $alt       Alt.
 * @param string $size      sizeSlug.
 * @param string $css_class Class của block.
 * @param string $fallback  URL dự phòng khi chưa có attachment ('' = bỏ ảnh).
 * @return string
 */
function mxt_pattern_image_block( $name, $alt, $size, $css_class, $fallback = '' ) {
	$img = mxt_pattern_image( $name );
	if ( ! $img && '' === $fallback ) {
		return '';
	}
	$attrs = array(
		'sizeSlug'        => $size,
		'linkDestination' => 'none',
		'className'       => $css_class,
	);
	$src   = $fallback;
	$class = '';
	if ( $img ) {
		$attrs = array( 'id' => $img['id'] ) + $attrs;
		$src   = 'full' === $size ? $img['url'] : (string) wp_get_attachment_image_url( $img['id'], $size );
		$class = ' class="wp-image-' . $img['id'] . '"';
	}
	return '<!-- wp:image ' . wp_json_encode( $attrs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . ' -->' . "\n"
		. '<figure class="wp-block-image size-' . esc_attr( $size ) . ' ' . esc_attr( $css_class ) . '"><img src="' . esc_url( wp_make_link_relative( $src ) ) . '" alt="' . esc_attr( $alt ) . '"' . $class . '/></figure>' . "\n"
		. '<!-- /wp:image -->';
}

/**
 * Chất lượng WebP khi WordPress tạo ảnh con (ảnh hero tải lên dạng WebP): 75 thay cho 86 mặc định, để bản 768 px trên
 * di động (~27 KB) không nặng hơn ảnh hero-800.webp cũ của theme (32 KB) – giữ LCP. JPEG giữ mặc định của lõi.
 *
 * @param int    $quality   Chất lượng.
 * @param string $mime_type Kiểu ảnh.
 * @return int
 */
function mxt_core_webp_quality( $quality, $mime_type = '' ) {
	return 'image/webp' === $mime_type ? 75 : (int) $quality;
}
add_filter( 'wp_editor_set_quality', 'mxt_core_webp_quality', 10, 2 );

/**
 * Có class trong thuộc tính block không.
 *
 * @param array  $block     Block.
 * @param string $css_class Class.
 * @return bool
 */
function mxt_core_block_has_class( $block, $css_class ) {
	$classes = isset( $block['attrs']['className'] ) && is_string( $block['attrs']['className'] ) ? explode( ' ', $block['attrs']['className'] ) : array();
	return in_array( $css_class, $classes, true );
}

/**
 * Thuộc tính ảnh hero (LCP) dùng chung cho thẻ <img> và thẻ preload.
 *
 * @param int $id Attachment.
 * @return array{src: string, srcset: string, sizes: string, type: string}|null
 */
function mxt_core_hero_image_attrs( $id ) {
	$src = $id ? wp_get_attachment_image_url( $id, 'full' ) : false;
	if ( ! $src ) {
		return null;
	}
	return array(
		'src'    => (string) $src,
		'srcset' => (string) wp_get_attachment_image_srcset( $id, 'full' ),
		'sizes'  => '(min-width: 1024px) 50vw, 100vw',
		'type'   => (string) get_post_mime_type( $id ),
	);
}

/**
 * Attachment của ảnh hero trên trang chủ tĩnh (block Image có class `mxt-hero-img`), để theme in thẻ preload.
 *
 * @return int 0 nếu không có.
 */
function mxt_core_front_hero_image_id() {
	$page_id = (int) get_option( 'page_on_front' );
	$content = $page_id ? (string) get_post_field( 'post_content', $page_id, 'raw' ) : '';
	if ( '' === $content || ( false === strpos( $content, 'mxt-hero-img' ) && false === strpos( $content, 'wp:mxt/hero' ) ) ) {
		return 0;
	}
	$find = static function ( $blocks ) use ( &$find ) {
		foreach ( $blocks as $block ) {
			// Khối mxt/hero: ảnh chọn trong khối; tắt "ưu tiên tải" → không preload.
			if ( 'mxt/hero' === $block['blockName'] ) {
				$id = isset( $block['attrs']['imageId'] ) ? (int) $block['attrs']['imageId'] : 0;
				return ( ! isset( $block['attrs']['priority'] ) || ! empty( $block['attrs']['priority'] ) ) && $id && wp_attachment_is_image( $id ) ? $id : -1;
			}
			if ( 'core/image' === $block['blockName'] && mxt_core_block_has_class( $block, 'mxt-hero-img' ) && ! mxt_core_block_has_class( $block, 'mxt-img-lazy' ) && ! empty( $block['attrs']['id'] ) ) {
				return (int) $block['attrs']['id'];
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$id = $find( $block['innerBlocks'] );
				if ( $id ) {
					return $id;
				}
			}
		}
		return 0;
	};
	return max( 0, $find( parse_blocks( $content ) ) );
}

/**
 * Ảnh trong pattern: hero (LCP: fetchpriority high, không lazy, sizes 50vw/100vw), thẻ (lazy, sizes thẻ), nền bản tin
 * (lazy, trang trí). srcset/sizes đặt sẵn nên wp_filter_content_tags không tự thêm sizes khác.
 *
 * @param string $html  HTML block.
 * @param array  $block Block.
 * @return string
 */
function mxt_core_pattern_image_attrs( $html, $block ) {
	$id   = isset( $block['attrs']['id'] ) ? (int) $block['attrs']['id'] : 0;
	$mode = '';
	foreach ( array( 'mxt-hero-img', 'mxt-card-img', 'mxt-nl-img' ) as $css_class ) {
		if ( mxt_core_block_has_class( $block, $css_class ) ) {
			$mode = $css_class;
		}
	}
	if ( '' === $mode || ! is_string( $html ) ) {
		return $html;
	}
	$tags = new WP_HTML_Tag_Processor( $html );
	if ( ! $tags->next_tag( 'img' ) ) {
		return $html;
	}
	$srcset = $id ? (string) wp_get_attachment_image_srcset( $id, 'full' ) : '';
	if ( 'mxt-hero-img' === $mode ) {
		if ( mxt_core_block_has_class( $block, 'mxt-img-lazy' ) ) {
			// Hero không phải ảnh đầu trang (khối mxt/hero tắt "ưu tiên tải"): lazy như ảnh thường.
			$tags->set_attribute( 'loading', 'lazy' );
		} else {
			$tags->set_attribute( 'fetchpriority', 'high' );
			$tags->remove_attribute( 'loading' );
		}
		$sizes = '(min-width: 1024px) 50vw, 100vw';
	} else {
		$tags->set_attribute( 'loading', 'lazy' );
		$sizes = 'mxt-card-img' === $mode ? '(min-width: 1024px) 300px, (min-width: 768px) 50vw, 100vw' : '100vw';
	}
	$tags->set_attribute( 'decoding', 'async' );
	if ( '' !== $srcset ) {
		if ( 'mxt-card-img' === $mode ) {
			$srcset = (string) wp_get_attachment_image_srcset( $id, 'medium_large' );
		}
		$tags->set_attribute( 'srcset', $srcset );
		$tags->set_attribute( 'sizes', $sizes );
	}
	return $tags->get_updated_html();
}
add_filter( 'render_block_core/image', 'mxt_core_pattern_image_attrs', 10, 2 );

/**
 * Section (block Group thẻ <section>) tự có `aria-labelledby` = id của tiêu đề đầu tiên bên trong; lớp nền dải bản tin
 * có `data-parallax` (motion.js của theme) và ẩn với trình đọc màn hình; hero nhân bản hàng chip cho di động.
 *
 * @param string $html  HTML block.
 * @param array  $block Block.
 * @return string
 */
function mxt_core_pattern_group_attrs( $html, $block ) {
	if ( ! is_string( $html ) || '' === $html ) {
		return $html;
	}
	if ( mxt_core_block_has_class( $block, 'mxt-nl-bg' ) ) {
		$tags = new WP_HTML_Tag_Processor( $html );
		if ( $tags->next_tag() ) {
			$tags->set_attribute( 'data-parallax', true );
			$tags->set_attribute( 'aria-hidden', 'true' );
			return $tags->get_updated_html();
		}
		return $html;
	}
	if ( ! isset( $block['attrs']['tagName'] ) || 'section' !== $block['attrs']['tagName'] ) {
		return $html;
	}
	if ( mxt_core_block_has_class( $block, 'mxt-hero' ) && preg_match( '#<ul class="[^"]*\bmxt-chips-d\b[^"]*">.*?</ul>#s', $html, $chips ) ) {
		$end = strrpos( $html, '</div>' );
		if ( false !== $end ) {
			$html = substr( $html, 0, $end ) . str_replace( 'mxt-chips-d', 'mxt-chips-m', $chips[0] ) . substr( $html, $end );
		}
	}
	if ( preg_match( '#<h[1-6][^>]*\sid="([^"]+)"#', $html, $heading ) ) {
		$tags = new WP_HTML_Tag_Processor( $html );
		if ( $tags->next_tag( 'section' ) && null === $tags->get_attribute( 'aria-labelledby' ) && null === $tags->get_attribute( 'aria-label' ) ) {
			$tags->set_attribute( 'aria-labelledby', $heading[1] );
			$html = $tags->get_updated_html();
		}
	}
	return $html;
}
add_filter( 'render_block_core/group', 'mxt_core_pattern_group_attrs', 10, 2 );

/**
 * Câu hỏi FAQ (block Details có class `mxt-faq-item`): mũi tên ở cuối dòng hỏi, xoay khi mở (CSS của theme).
 *
 * @param string $html  HTML block.
 * @param array  $block Block.
 * @return string
 */
function mxt_core_pattern_faq_icon( $html, $block ) {
	if ( ! is_string( $html ) || ! mxt_core_block_has_class( $block, 'mxt-faq-item' ) || false !== strpos( $html, 'mxt-i-chevron-down' ) ) {
		return $html;
	}
	$pos = strpos( $html, '</summary>' );
	return false === $pos ? $html : substr( $html, 0, $pos ) . mxt_icon( 'chevron-down' ) . substr( $html, $pos );
}
add_filter( 'render_block_core/details', 'mxt_core_pattern_faq_icon', 10, 2 );

/**
 * Dòng "Xem điều kiện"/"Xem chuyến" trong thẻ (đoạn văn class `mxt-link-arrow`, không có liên kết riêng – cả thẻ là
 * liên kết): ẩn với trình đọc màn hình như bản cũ.
 *
 * @param string $html  HTML block.
 * @param array  $block Block.
 * @return string
 */
function mxt_core_pattern_card_cue( $html, $block ) {
	if ( ! is_string( $html ) || ! mxt_core_block_has_class( $block, 'mxt-link-arrow' ) || false !== strpos( $html, '<a' ) ) {
		return $html;
	}
	$tags = new WP_HTML_Tag_Processor( $html );
	if ( $tags->next_tag( 'p' ) ) {
		$tags->set_attribute( 'aria-hidden', 'true' );
		return $tags->get_updated_html();
	}
	return $html;
}
add_filter( 'render_block_core/paragraph', 'mxt_core_pattern_card_cue', 10, 2 );

/**
 * Huy hiệu "Giá tốt hôm nay – <tuyến> từ <giá>" (block động `mxt/route-badge`): giá thấp nhất 60 ngày (đã gồm thuế
 * phí) của tuyến, link tới ngày gần nhất còn chỗ. Tuyến chưa có giá → không in gì.
 *
 * @param string $from  Mã sân bay đi.
 * @param string $to    Mã sân bay đến.
 * @param string $label Dòng chữ đậm.
 * @return string
 */
function mxt_core_route_badge_html( $from, $to, $label = '' ) {
	$from = strtoupper( substr( sanitize_key( (string) $from ), 0, 3 ) );
	$to   = strtoupper( substr( sanitize_key( (string) $to ), 0, 3 ) );
	$key  = $from . '-' . $to;
	$a    = mxt_airport( $from );
	$b    = mxt_airport( $to );
	if ( ! $a || ! $b || $from === $to ) {
		return '';
	}
	$stats = mxt_popular_route_stats();
	if ( ! isset( $stats[ $key ] ) || $stats[ $key ]['min'] <= 0 ) {
		return '';
	}
	$url = add_query_arg(
		array(
			'from' => $from,
			'to'   => $to,
		),
		mxt_page_url( 'tim-chuyen' )
	);
	if ( '' !== $stats[ $key ]['next'] ) {
		$url = mxt_search_url(
			array(
				'from'        => $from,
				'to'          => $to,
				'date'        => $stats[ $key ]['next'],
				'return_date' => '',
				'adults'      => 1,
				'children'    => 0,
				'infants'     => 0,
				'cabin'       => 'eco',
			)
		);
	}
	$label = '' !== trim( (string) $label ) ? (string) $label : __( 'Giá tốt hôm nay', 'mxt' );
	/* translators: 1: thành phố đi, 2: thành phố đến, 3: giá thấp nhất. */
	$text = sprintf( __( '%1$s → %2$s từ %3$s', 'mxt' ), $a['city'], $b['city'], mxt_format_vnd( Mxt_Pricing::adult_display_price( (int) $stats[ $key ]['min'] ) ) );
	return '<a class="mxt-hero-badge" href="' . esc_url( $url ) . '">' . "\n\t\t\t\t\t\t\t"
		. mxt_icon( 'plane' ) . '<span><strong>' . esc_html( $label ) . '</strong>' . "\n\t\t\t\t\t\t\t" . esc_html( $text ) . "\t\t\t\t\t\t\t" . '</span>' . "\n\t\t\t\t\t\t" . '</a>';
}
