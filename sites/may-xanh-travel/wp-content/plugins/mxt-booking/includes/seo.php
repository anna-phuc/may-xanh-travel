<?php
/**
 * SEO tự viết (không dùng plugin SEO, theo mẫu site 1 đã duyệt) – T22 + T25:
 * - meta description cho mọi trang, canonical cho trang lưu trữ (core đã in cho trang đơn), Open Graph;
 * - JSON-LD: `Organization` + `FAQPage` (trang chủ, câu hỏi đọc từ nội dung trang chủ), `Article` (bài Cẩm nang),
 *   `BreadcrumbList` (trang/bài);
 * - trang luồng đặt vé (tìm chuyến, hành khách, thanh toán, xác nhận, tra cứu, giỏ, tài khoản): `noindex`, không cache
 *   (`DONOTCACHEPAGE` cho WP Super Cache), không có trong sitemap; sitemap chỉ còn trang nội dung, bài, chuyên mục, thẻ
 *   và tác giả hư cấu.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/** Độ dài tối đa của meta description (ký tự). */
const MXT_SEO_DESC_LENGTH = 155;

/**
 * Slug các trang luồng đặt vé / WooCommerce: noindex, không cache, không vào sitemap.
 *
 * @return string[]
 */
function mxt_seo_app_slugs() {
	/**
	 * Lọc danh sách slug trang không index / không cache.
	 *
	 * @param string[] $slugs Slug.
	 */
	return (array) apply_filters( 'mxt_seo_app_slugs', array( 'tim-chuyen', 'hanh-khach', 'thanh-toan', 'xac-nhan', 'tra-cuu-dat-cho', 'gio-hang', 'tai-khoan' ) );
}

/**
 * Trang hiện tại là trang luồng đặt vé / giỏ / tài khoản?
 *
 * @return bool
 */
function mxt_seo_is_app_page() {
	if ( ! is_page() ) {
		return false;
	}
	$post = get_queried_object();
	if ( $post instanceof WP_Post && in_array( $post->post_name, mxt_seo_app_slugs(), true ) ) {
		return true;
	}
	return function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() );
}

/**
 * Chữ thuần từ HTML: bỏ thẻ, shortcode, thực thể; gộp khoảng trắng.
 *
 * @param string $html HTML.
 * @return string
 */
function mxt_seo_plain( $html ) {
	$html = function_exists( 'mxt_token_replace' ) ? mxt_token_replace( (string) $html ) : (string) $html;
	$text = wp_strip_all_tags( strip_shortcodes( $html ) );
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
}

/**
 * Cắt chữ theo ranh giới từ, thêm "…" khi bị cắt.
 *
 * @param string $text   Chữ.
 * @param int    $length Độ dài tối đa.
 * @return string
 */
function mxt_seo_truncate( $text, $length = MXT_SEO_DESC_LENGTH ) {
	$text = mxt_seo_plain( $text );
	if ( mb_strlen( $text ) <= $length ) {
		return $text;
	}
	$cut   = mb_substr( $text, 0, $length - 1 );
	$space = mb_strrpos( $cut, ' ' );
	if ( false !== $space && $space > $length / 2 ) {
		$cut = mb_substr( $cut, 0, $space );
	}
	return rtrim( $cut, " \t,.;:–-" ) . '…';
}

/**
 * Thay mã số liệu chính sách ([mxt_hold], [mxt_tax]…) trong chữ SEO bằng giá trị ở Cài đặt website; mã khác giữ nguyên
 * (mxt_seo_plain() sẽ bỏ).
 *
 * @param string $text Chữ.
 * @return string
 */
function mxt_seo_expand_rules( $text ) {
	// Ô giá trị (includes/setting-tokens.php) → giá trị hiện tại; giá trị đã escape HTML, mxt_seo_plain() giải mã.
	$text = function_exists( 'mxt_token_replace' ) ? mxt_token_replace( (string) $text ) : (string) $text;
	return (string) preg_replace_callback(
		'/\[(mxt_hold|mxt_tax|mxt_child_pct|mxt_infant_pct|mxt_max_pax)\s*\/?\]/',
		static function ( $m ) {
			return function_exists( 'mxt_core_rule_shortcode' ) ? html_entity_decode( mxt_core_rule_shortcode( array(), '', $m[1] ), ENT_QUOTES, 'UTF-8' ) : '';
		},
		(string) $text
	);
}

/**
 * Meta description của request hiện tại (không bao giờ rỗng). Trang/bài: ô "Mô tả SEO" (hộp SEO, BE-MXT-09) → excerpt →
 * nội dung; trang chỉ có shortcode (luồng đặt vé) mà ô SEO trống → tagline.
 *
 * @return string Chữ thuần ≤ 155 ký tự (escape khi in).
 */
function mxt_seo_description() {
	$site = get_bloginfo( 'name' );
	$text = '';
	if ( is_singular() || ( is_front_page() && get_option( 'page_on_front' ) ) ) {
		$post = is_singular() ? get_queried_object() : get_post( (int) get_option( 'page_on_front' ) );
		if ( $post instanceof WP_Post && ! post_password_required( $post ) ) {
			$meta = (string) get_post_meta( $post->ID, 'mxt_meta_description', true );
			if ( '' !== trim( $meta ) ) {
				$text = $meta;
			} elseif ( '' !== trim( $post->post_excerpt ) ) {
				$text = $post->post_excerpt;
			} else {
				$text = excerpt_remove_blocks( strip_shortcodes( $post->post_content ) );
			}
		}
	} elseif ( is_home() ) {
		$page_id = (int) get_option( 'page_for_posts' );
		$meta    = $page_id ? (string) get_post_meta( $page_id, 'mxt_meta_description', true ) : '';
		$text    = '' !== trim( $meta ) ? $meta : ( $page_id ? (string) get_post_field( 'post_excerpt', $page_id ) : '' );
	} elseif ( is_category() || is_tag() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			$text = '' !== trim( $term->description ) ? $term->description
				/* translators: 1: tên chuyên mục/thẻ, 2: tên site. */
				: sprintf( __( 'Bài Cẩm nang bay về %1$s trên %2$s: kinh nghiệm hành lý, giấy tờ, check-in và săn vé rẻ.', 'mxt' ), $term->name, $site );
		}
	} elseif ( is_author() ) {
		$author = get_queried_object();
		if ( $author instanceof WP_User ) {
			$text = '' !== trim( $author->description ) ? $author->description
				/* translators: 1: tên tác giả, 2: tên site. */
				: sprintf( __( 'Bài viết của %1$s trên %2$s.', 'mxt' ), $author->display_name, $site );
		}
	} elseif ( is_search() ) {
		/* translators: 1: từ khóa, 2: tên site. */
		$text = sprintf( __( 'Kết quả tìm kiếm "%1$s" trên %2$s.', 'mxt' ), get_search_query( false ), $site );
	} elseif ( is_404() ) {
		$text = __( 'Không tìm thấy trang. Tìm chuyến bay mới hoặc quay về trang chủ Mây Xanh Travel.', 'mxt' );
	}
	$text = mxt_seo_expand_rules( $text );
	if ( '' === mxt_seo_plain( $text ) ) {
		$text = get_bloginfo( 'description' );
	}
	/**
	 * Lọc meta description (chữ thuần, trước khi cắt).
	 *
	 * @param string $text Mô tả.
	 */
	return mxt_seo_truncate( (string) apply_filters( 'mxt_seo_description', $text ) );
}

/**
 * Tiêu đề SEO riêng của trang/bài (ô "Tiêu đề SEO", BE-MXT-09); rỗng = tiêu đề tự sinh.
 *
 * @return string
 */
function mxt_seo_custom_title() {
	$id = is_singular() ? get_queried_object_id() : ( is_home() ? (int) get_option( 'page_for_posts' ) : 0 );
	if ( ! $id || post_password_required( $id ) ) {
		return '';
	}
	return mxt_seo_plain( mxt_seo_expand_rules( (string) get_post_meta( $id, 'mxt_seo_title', true ) ) );
}

/**
 * <title> dùng ô "Tiêu đề SEO" nếu có (đã đủ, không nối thêm tên site).
 *
 * @param string $title Tiêu đề do lõi đề xuất ('' = tự sinh).
 * @return string
 */
function mxt_seo_document_title( $title ) {
	$custom = mxt_seo_custom_title();
	return '' !== $custom ? $custom : $title;
}
add_filter( 'pre_get_document_title', 'mxt_seo_document_title', 20 );

/**
 * Canonical cho trang không phải trang đơn (core chỉ in cho trang đơn qua rel_canonical()).
 *
 * @return string
 */
function mxt_seo_archive_canonical() {
	$url = '';
	if ( is_home() ) {
		$page_id = (int) get_option( 'page_for_posts' );
		$url     = $page_id ? (string) get_permalink( $page_id ) : home_url( '/' );
	} elseif ( is_category() || is_tag() ) {
		$link = get_term_link( get_queried_object() );
		$url  = is_wp_error( $link ) ? '' : $link;
	} elseif ( is_author() ) {
		$url = get_author_posts_url( get_queried_object_id() );
	}
	$paged = (int) get_query_var( 'paged' );
	if ( '' !== $url && $paged > 1 ) {
		$url = user_trailingslashit( trailingslashit( $url ) . 'page/' . $paged, 'paged' );
	}
	return $url;
}

/**
 * Ảnh đại diện (Open Graph / JSON-LD).
 *
 * @param WP_Post $post Bài.
 * @return array{url: string, width: int, height: int, alt: string}|array{}
 */
function mxt_seo_image( $post ) {
	$id  = (int) get_post_thumbnail_id( $post );
	$src = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;
	if ( ! $src ) {
		return array();
	}
	return array(
		'url'    => (string) $src[0],
		'width'  => (int) $src[1],
		'height' => (int) $src[2],
		'alt'    => mxt_seo_plain( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
	);
}

/**
 * In meta description, canonical (trang lưu trữ) và Open Graph.
 *
 * @return void
 */
function mxt_seo_print_meta() {
	$description = mxt_seo_description();
	printf( '<meta name="description" content="%s">' . "\n", esc_attr( $description ) );

	$canonical = is_singular() ? (string) wp_get_canonical_url() : mxt_seo_archive_canonical();
	if ( ! is_singular() && '' !== $canonical ) {
		printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $canonical ) );
	}
	if ( mxt_seo_is_app_page() || is_404() || is_search() ) {
		return; // Trang không index: chỉ cần title + description.
	}

	$post  = is_singular() ? get_queried_object() : null;
	$title = is_front_page() ? get_bloginfo( 'name' ) : ( $post instanceof WP_Post ? get_the_title( $post ) : wp_get_document_title() );
	if ( '' !== mxt_seo_custom_title() ) {
		$title = mxt_seo_custom_title();
	}
	$image = $post instanceof WP_Post ? mxt_seo_image( $post ) : array();
	// Trang không có ảnh riêng (trang chủ, chuyên mục, thẻ, trang tĩnh) dùng ảnh hero của trang chủ khi chia sẻ.
	if ( ! $image && defined( 'MXT_CHILD_URI' ) ) {
		$image = array(
			'url'    => MXT_CHILD_URI . '/assets/img/hero-1400.jpg',
			'width'  => 1400,
			'height' => 787,
			'alt'    => __( 'Cánh máy bay trên biển mây lúc hoàng hôn', 'mxt' ),
		);
	}
	$tags = array(
		'og:locale'      => 'vi_VN',
		'og:type'        => is_singular( 'post' ) ? 'article' : 'website',
		'og:site_name'   => get_bloginfo( 'name' ),
		'og:title'       => mxt_seo_plain( $title ),
		'og:description' => $description,
	);
	if ( '' !== $canonical ) {
		$tags['og:url'] = $canonical;
	}
	if ( $image ) {
		$tags['og:image']        = $image['url'];
		$tags['og:image:width']  = (string) $image['width'];
		$tags['og:image:height'] = (string) $image['height'];
		if ( '' !== $image['alt'] ) {
			$tags['og:image:alt'] = $image['alt'];
		}
	}
	if ( $post instanceof WP_Post && 'post' === $post->post_type ) {
		$tags['article:published_time'] = (string) get_post_time( 'c', false, $post );
		$tags['article:modified_time']  = (string) get_post_modified_time( 'c', false, $post );
	}
	foreach ( $tags as $property => $content ) {
		printf( '<meta property="%s" content="%s">' . "\n", esc_attr( $property ), esc_attr( $content ) );
	}
	printf( '<meta name="twitter:card" content="%s">' . "\n", esc_attr( $image ? 'summary_large_image' : 'summary' ) );
}
add_action( 'wp_head', 'mxt_seo_print_meta', 4 );

/**
 * Câu hỏi thường gặp của trang chủ, đọc từ nội dung trang chủ (khối `mxt/faq`; nội dung cũ: `<details><summary>`).
 *
 * @return array<int, array{q: string, a: string}>
 */
function mxt_seo_home_faq() {
	$page_id = (int) get_option( 'page_on_front' );
	$content = $page_id ? (string) get_post_field( 'post_content', $page_id, 'raw' ) : '';
	$items   = array();
	if ( '' === $content || ( false === strpos( $content, 'mxt-faq' ) && false === strpos( $content, 'wp:mxt/faq' ) ) ) {
		return $items;
	}
	// BE-MXT-08: khối mxt/faq (câu hỏi/trả lời trong thuộc tính khối con mxt/faq-item; mã số liệu thay bằng giá trị).
	if ( function_exists( 'mxt_block_faq_pairs' ) ) {
		foreach ( mxt_block_faq_pairs( $content ) as $pair ) {
			$q = mxt_seo_plain( mxt_seo_expand_rules( $pair['q'] ) );
			$a = mxt_seo_plain( mxt_seo_expand_rules( $pair['a'] ) );
			if ( '' !== $q && '' !== $a ) {
				$items[] = array(
					'q' => $q,
					'a' => $a,
				);
			}
		}
		if ( $items ) {
			return $items;
		}
	}
	// Nội dung cũ dựng bằng block Details (pattern trước BE-MXT-08).
	if ( preg_match_all( '#<details[^>]*>\s*<summary[^>]*>(.*?)</summary>(.*?)</details>#su', $content, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $m ) {
			$q = mxt_seo_plain( $m[1] );
			$a = mxt_seo_plain( $m[2] );
			if ( '' !== $q && '' !== $a ) {
				$items[] = array(
					'q' => $q,
					'a' => $a,
				);
			}
		}
	}
	return $items;
}

/**
 * JSON-LD `Organization` của Mây Xanh Travel: email, số gọi, địa chỉ đọc từ Mây Xanh → Cài đặt website (BE-MXT-01).
 *
 * @return array<string, mixed>
 */
function mxt_seo_organization() {
	$data = array(
		'@context'     => 'https://schema.org',
		'@type'        => 'Organization',
		'name'         => get_bloginfo( 'name' ),
		'url'          => home_url( '/' ),
		'description'  => mxt_seo_plain( mxt_seo_expand_rules( mxt_site_setting( 'org_description' ) ) ),
		'email'        => mxt_site_setting( 'email' ),
		'address'      => array(
			'@type'          => 'PostalAddress',
			'streetAddress'  => mxt_site_setting( 'address' ),
			'addressCountry' => 'VN',
		),
		'areaServed'   => 'VN',
		'contactPoint' => array(
			'@type'             => 'ContactPoint',
			'contactType'       => 'customer service',
			'telephone'         => mxt_site_setting( 'phone_tel' ),
			'email'             => mxt_site_setting( 'email' ),
			'availableLanguage' => array( 'Vietnamese' ),
		),
	);
	if ( defined( 'MXT_CHILD_URI' ) ) {
		$data['logo'] = MXT_CHILD_URI . '/assets/img/favicon.svg';
	}
	return $data;
}

/**
 * Chuỗi breadcrumb (khớp breadcrumb hiển thị của theme): Trang chủ / [Cẩm nang bay] / trang hiện tại.
 *
 * @return array<int, array{0: string, 1: string}>
 */
function mxt_seo_trail() {
	if ( is_front_page() || ! is_singular() || mxt_seo_is_app_page() ) {
		return array();
	}
	$post  = get_queried_object();
	$trail = array( array( __( 'Trang chủ', 'mxt' ), home_url( '/' ) ) );
	if ( $post instanceof WP_Post && 'post' === $post->post_type ) {
		$blog = (int) get_option( 'page_for_posts' );
		if ( $blog ) {
			$trail[] = array( get_the_title( $blog ), (string) get_permalink( $blog ) );
		}
	}
	if ( $post instanceof WP_Post ) {
		$trail[] = array( mxt_seo_plain( get_the_title( $post ) ), (string) get_permalink( $post ) );
	}
	return $trail;
}

/**
 * In các khối JSON-LD.
 *
 * @return void
 */
function mxt_seo_print_json_ld() {
	$graphs = array();
	if ( is_front_page() ) {
		$graphs[] = mxt_seo_organization();
		$faq      = mxt_seo_home_faq();
		if ( $faq ) {
			$entities = array();
			foreach ( $faq as $item ) {
				$entities[] = array(
					'@type'          => 'Question',
					'name'           => $item['q'],
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => $item['a'],
					),
				);
			}
			$graphs[] = array(
				'@context'   => 'https://schema.org',
				'@type'      => 'FAQPage',
				'mainEntity' => $entities,
			);
		}
	}
	if ( is_singular( 'post' ) ) {
		$post   = get_queried_object();
		$author = get_userdata( (int) $post->post_author );
		$image  = mxt_seo_image( $post );
		$data   = array(
			'@context'         => 'https://schema.org',
			'@type'            => 'Article',
			'headline'         => mxt_seo_truncate( get_the_title( $post ), 110 ),
			'description'      => mxt_seo_truncate( '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : $post->post_content ),
			'datePublished'    => (string) get_post_time( 'c', false, $post ),
			'dateModified'     => (string) get_post_modified_time( 'c', false, $post ),
			'mainEntityOfPage' => (string) get_permalink( $post ),
			'inLanguage'       => 'vi',
			'publisher'        => array(
				'@type' => 'Organization',
				'name'  => get_bloginfo( 'name' ),
				'url'   => home_url( '/' ),
			),
		);
		if ( $author ) {
			$data['author'] = array(
				'@type' => 'Person',
				'name'  => $author->display_name,
			);
		}
		if ( $image ) {
			$data['image'] = $image['url'];
		}
		$graphs[] = $data;
	}
	$trail = mxt_seo_trail();
	if ( count( $trail ) > 1 ) {
		$items = array();
		foreach ( $trail as $i => $crumb ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => $crumb[0],
				'item'     => $crumb[1],
			);
		}
		$graphs[] = array(
			'@context'        => 'https://schema.org',
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		);
	}
	foreach ( $graphs as $graph ) {
		// JSON_HEX_TAG đổi < > thành < > → dữ liệu không đóng được thẻ script.
		echo '<script type="application/ld+json">' . wp_json_encode( $graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON mã hóa với JSON_HEX_TAG.
	}
}
add_action( 'wp_head', 'mxt_seo_print_json_ld', 20 );

/**
 * `noindex` cho trang luồng đặt vé, tìm kiếm nội bộ và 404 (vẫn follow link).
 *
 * @param array $robots Chỉ thị robots.
 * @return array
 */
function mxt_seo_robots( $robots ) {
	if ( mxt_seo_is_app_page() || is_search() ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
		unset( $robots['max-image-preview'] );
	}
	return $robots;
}
add_filter( 'wp_robots', 'mxt_seo_robots' );

/**
 * Trang luồng đặt vé / giỏ / tài khoản: không bao giờ vào cache trang (WP Super Cache đọc DONOTCACHEPAGE).
 *
 * @return void
 */
function mxt_seo_no_cache_app_pages() {
	if ( ! mxt_seo_is_app_page() ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- hằng của plugin cache.
	}
	// Trang có thể hiển thị lại dữ liệu cá nhân (hành khách, liên hệ): cấm proxy/CDN lưu (SEC-MXT-07).
	nocache_headers();
	header( 'Referrer-Policy: same-origin' );
	header( 'X-Robots-Tag: noindex, follow' );
}
add_action( 'template_redirect', 'mxt_seo_no_cache_app_pages', 1 );

/**
 * Sitemap trang: bỏ trang luồng đặt vé / Woo.
 *
 * @param array  $args      Tham số WP_Query.
 * @param string $post_type Loại bài.
 * @return array
 */
function mxt_seo_sitemap_pages( $args, $post_type ) {
	if ( 'page' !== $post_type ) {
		return $args;
	}
	$exclude = array();
	foreach ( mxt_seo_app_slugs() as $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page instanceof WP_Post ) {
			$exclude[] = (int) $page->ID;
		}
	}
	$args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), $exclude ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- tối đa 7 trang.
	return $args;
}
add_filter( 'wp_sitemaps_posts_query_args', 'mxt_seo_sitemap_pages', 10, 2 );

/**
 * Sitemap: bỏ loại bài sản phẩm WooCommerce (sản phẩm duy nhất là sản phẩm kỹ thuật ẩn).
 *
 * @param array $post_types Loại bài.
 * @return array
 */
function mxt_seo_sitemap_post_types( $post_types ) {
	unset( $post_types['product'] );
	return $post_types;
}
add_filter( 'wp_sitemaps_post_types', 'mxt_seo_sitemap_post_types' );

/**
 * Sitemap tác giả: chỉ tác giả hư cấu (vai trò author), không quản trị/biên tập.
 *
 * @param array $args Tham số WP_User_Query.
 * @return array
 */
function mxt_seo_sitemap_users( $args ) {
	$args['role__in'] = array( 'author' );
	return $args;
}
add_filter( 'wp_sitemaps_users_query_args', 'mxt_seo_sitemap_users' );

/**
 * Sitemap: bỏ taxonomy của WooCommerce (danh mục/thẻ sản phẩm trả 404 ở site này).
 *
 * @param array $taxonomies Taxonomy.
 * @return array
 */
function mxt_seo_sitemap_taxonomies( $taxonomies ) {
	unset( $taxonomies['product_cat'], $taxonomies['product_tag'] );
	return $taxonomies;
}
add_filter( 'wp_sitemaps_taxonomies', 'mxt_seo_sitemap_taxonomies' );
