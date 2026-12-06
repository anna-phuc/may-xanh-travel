<?php
/**
 * Nội dung mặc định của các khối "Mây Xanh" (một nguồn): mục con mẫu cho trình soạn thảo (template khi chèn khối cha),
 * markup trang chủ / Khuyến mãi / Liên hệ do seed ghi (`{{block:…}}` trong seed/content/pages/*.html) và nội dung
 * dự phòng của theme. Số liệu trong chữ là ô giá trị mxt_token_span() (giữ chỗ, thuế phí, % trẻ em…; BE-MXT-R3-01),
 * nên đổi Cài đặt website là chữ đổi theo.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Mục con mẫu theo khối cha. Ảnh ghi bằng tên ảnh seed (`image`), đổi thành imageId/imageUrl khi dựng.
 *
 * @return array<string, array<int, array<string, mixed>>>
 */
function mxt_block_default_items() {
	return array(
		'mxt/hero'    => array(
			array(
				'icon' => 'clock',
				'text' => 'Giữ chỗ ' . mxt_token_span( 'hold' ),
			),
			array(
				'icon' => 'ticket',
				'text' => 'Vé điện tử PDF',
			),
			array(
				'icon' => 'headset',
				'text' => 'Hỗ trợ tiếng Việt',
			),
		),
		'mxt/promos'  => array(
			array(
				'image'    => 'wing-sky-window',
				'imageAlt' => 'Cánh máy bay nhìn qua cửa sổ',
				'badge'    => 'Giảm ' . mxt_token_span( 'promo_amount', 'baydi50k' ),
				'coupon'   => 'baydi50k',
				'title'    => 'Bay đi 50K – mã BAYDI50K cho mỗi đơn đặt chỗ',
				'url'      => '/khuyen-mai/#dieu-kien-baydi50k',
				'text'     => 'Nhập BAYDI50K ở bước thanh toán để giảm ngay ' . mxt_token_span( 'promo_amount', 'baydi50k' ) . ', áp dụng cho cả vé một chiều và khứ hồi.',
				'code'     => 'BAYDI50K',
				'cue'      => 'Xem điều kiện',
			),
			array(
				'image'    => 'ba-na-golden-bridge-hand',
				'imageAlt' => 'Cầu Vàng trên núi Bà Nà, Đà Nẵng',
				'badge'    => 'Cuối tuần',
				'title'    => 'Combo khứ hồi Hà Nội – Đà Nẵng cuối tuần',
				'url'      => '/tim-chuyen/?from=HAN&to=DAD',
				'text'     => 'Bay sáng thứ Bảy, về tối Chủ Nhật, chỉ khoảng 1 giờ 25 phút mỗi chiều. Chọn Khứ hồi để thấy tổng tiền cả hai chiều ngay từ đầu.',
				'cue'      => 'Xem chuyến',
			),
			array(
				'image'    => 'phu-quoc-khem-beach',
				'imageAlt' => 'Bãi Khem, đảo Phú Quốc, cát trắng và hàng dừa',
				'badge'    => 'Biển xanh',
				'title'    => 'Săn vé Phú Quốc mùa biển xanh',
				'url'      => '/tim-chuyen/?from=SGN&to=PQC',
				'text'     => 'Từ TP. Hồ Chí Minh chỉ khoảng 1 giờ bay. Dải 7 ngày ở trang kết quả cho thấy ngay ngày nào trong tuần có giá thấp nhất.',
				'cue'      => 'Xem chuyến',
			),
		),
		'promos-page' => array(
			array(
				'image'    => 'wing-sky-window',
				'imageAlt' => 'Cánh máy bay nhìn qua cửa sổ',
				'badge'    => 'Giảm ' . mxt_token_span( 'promo_amount', 'baydi50k' ),
				'coupon'   => 'baydi50k',
				'title'    => 'Mã BAYDI50K giảm ' . mxt_token_span( 'promo_amount', 'baydi50k' ) . ' cho mọi đơn',
				'url'      => '#dieu-kien-baydi50k',
				'text'     => 'Nhập mã ở bước thanh toán. Áp dụng cho vé một chiều và khứ hồi, mỗi đơn dùng một mã, tổng thanh toán không âm.',
				'code'     => 'BAYDI50K',
				'cue'      => 'Xem điều kiện',
			),
			array(
				'image'    => 'airplane-wing-over-ocean',
				'imageAlt' => 'Cánh máy bay trên biển mây',
				'badge'    => 'Em bé ' . mxt_token_span( 'infant_pct' ),
				'title'    => 'Em bé dưới 2 tuổi chỉ trả ' . mxt_token_span( 'infant_pct' ) . ' giá vé',
				'url'      => '/dieu-kien-ve-hoan-huy/',
				'text'     => 'Em bé ngồi cùng người lớn, không chiếm ghế riêng. Mỗi người lớn đi kèm tối đa một em bé; trẻ từ 2 đến dưới 12 tuổi trả ' . mxt_token_span( 'child_pct' ) . ' giá vé.',
				'cue'      => 'Xem điều kiện',
			),
			array(
				'image'    => 'phu-quoc-khem-beach',
				'imageAlt' => 'Bãi Khem, đảo Phú Quốc, cát trắng và hàng dừa',
				'badge'    => 'Biển xanh',
				'title'    => 'Săn vé Phú Quốc mùa biển xanh',
				'url'      => '/tim-chuyen/?from=SGN&to=PQC',
				'text'     => 'Chuyến sáng từ TP. Hồ Chí Minh chỉ khoảng 1 giờ bay. Dải 7 ngày ở trang kết quả cho thấy ngay ngày nào rẻ nhất trong tuần.',
				'cue'      => 'Xem chuyến',
			),
			array(
				'image'    => 'da-lat-hills-trees',
				'imageAlt' => 'Đồi thông Đà Lạt',
				'badge'    => '55 phút bay',
				'title'    => 'Đà Lạt cuối tuần, sáng đi chiều về',
				'url'      => '/tim-chuyen/?from=SGN&to=DLI',
				'text'     => 'Đường bay ngắn nhất của Mây Xanh: cất cánh buổi sáng, chiều về vẫn kịp ngắm đồi thông. Giá hiển thị đã gồm thuế phí.',
				'cue'      => 'Xem chuyến',
			),
		),
		'mxt/why'     => array(
			array(
				'icon'  => 'tag',
				'title' => 'Giá minh bạch, đã gồm thuế phí',
				'text'  => 'Giá vé từng loại khách và thuế phí ' . mxt_token_span( 'tax' ) . ' mỗi khách được tách dòng ngay từ bước chọn chuyến, không phí ẩn khi thanh toán.',
			),
			array(
				'icon'  => 'clock',
				'title' => 'Giữ chỗ ' . mxt_token_span( 'hold' ),
				'text'  => 'Điền xong thông tin hành khách là ghế được giữ ngay. Bạn có trọn ' . mxt_token_span( 'hold' ) . ' để kiểm tra lại và thanh toán thong thả.',
			),
			array(
				'icon'  => 'headset',
				'title' => 'Hỗ trợ tiếng Việt',
				'text'  => 'Đội ngũ tư vấn trả lời mỗi ngày từ 08:00 đến 21:00 qua hotline và email, kể cả thứ Bảy, Chủ Nhật.',
			),
			array(
				'icon'  => 'ticket',
				'title' => 'Vé điện tử gửi ngay qua email',
				'text'  => 'Thanh toán xong, mã đặt chỗ 6 ký tự và vé PDF có đủ hành trình, hành khách được gửi thẳng vào hộp thư của bạn.',
			),
		),
		'mxt/reviews' => array(
			array(
				'quote' => '“Đặt vé cho cả nhà bốn người chưa tới năm phút. Giá đã gồm thuế phí nên lúc thanh toán không bị bất ngờ, đồng hồ giữ chỗ cũng giúp mình bình tĩnh kiểm tra lại tên từng người.”',
				'name'  => 'Nguyễn Thu Trang',
				'city'  => 'Hà Nội',
			),
			array(
				'quote' => '“Mình hay bay Sài Gòn – Hà Nội đi công tác. Bộ lọc theo khung giờ rất tiện, chọn chuyến sáng sớm chỉ mất vài giây, vé PDF về email ngay sau khi thanh toán.”',
				'name'  => 'Trần Quốc Bảo',
				'city'  => 'TP. Hồ Chí Minh',
			),
			array(
				'quote' => '“Lần đầu bay cùng em bé nên mình khá lo. Form hành khách báo lỗi ngày sinh rất rõ, giá em bé chỉ ' . mxt_token_span( 'infant_pct' ) . ' và tra cứu bằng mã đặt chỗ cũng nhanh.”',
				'name'  => 'Lê Minh Anh',
				'city'  => 'Đà Nẵng',
			),
			array(
				'quote' => '“Giao diện dễ đọc trên điện thoại, nút bấm to. Mình so giá cả tuần bằng dải 7 ngày rồi đặt vé Cần Thơ – Hà Nội đúng ngày rẻ nhất, áp thêm mã BAYDI50K.”',
				'name'  => 'Phạm Gia Huy',
				'city'  => 'Cần Thơ',
			),
		),
		'mxt/faq'     => array(
			array(
				'question' => 'Chỗ được giữ trong bao lâu?',
				'answer'   => 'Khi bạn điền xong thông tin hành khách và chuyển sang thanh toán, hệ thống giữ chỗ trong ' . mxt_token_span( 'hold' ) . '. Hết thời gian này mà chưa thanh toán, ghế được trả lại và đặt chỗ chuyển sang “Đã huỷ”.',
				'open'     => true,
			),
			array(
				'question' => 'Trẻ em và em bé được tính giá thế nào?',
				'answer'   => 'Người lớn từ 12 tuổi trả giá đầy đủ. Trẻ em từ 2 đến dưới 12 tuổi trả ' . mxt_token_span( 'child_pct' ) . ' giá vé, em bé dưới 2 tuổi trả ' . mxt_token_span( 'infant_pct' ) . ' giá vé và ngồi cùng người lớn. Thuế phí ' . mxt_token_span( 'tax' ) . ' áp dụng cho mỗi khách trên mỗi chiều bay.',
			),
			array(
				'question' => 'Làm sao để tra cứu đặt chỗ của tôi?',
				'answer'   => 'Vào trang “Tra cứu đặt chỗ”, nhập mã đặt chỗ gồm 6 ký tự và email đã dùng khi đặt vé. Bạn sẽ thấy trạng thái, hành trình và tên hành khách đã được che bớt để bảo mật.',
			),
			array(
				'question' => 'Tôi có thể đổi hoặc hoàn vé không?',
				'answer'   => 'Có, tuỳ hạng vé. Phí đổi và hoàn của từng hạng được ghi ở trang “Điều kiện vé & hoàn huỷ”. Bảng phí trên trang web demo chỉ mang tính minh hoạ.',
			),
			array(
				'question' => 'Hành lý xách tay được mang bao nhiêu ký?',
				'answer'   => 'Hạng Phổ thông được 7 kg xách tay; Phổ thông đặc biệt có thêm 20 kg ký gửi; Thương gia được 10 kg xách tay và 40 kg ký gửi. Mức cụ thể hiện ở từng hạng vé khi bạn chọn chuyến.',
			),
			array(
				'question' => 'Vì sao vé ở đây là bản demo?',
				'answer'   => 'Mây Xanh Travel là trang web demo phục vụ mục đích trình diễn kỹ thuật. Hãng bay, chuyến bay và giá đều là dữ liệu giả lập, thanh toán chỉ chạy ở chế độ thử nên vé không có giá trị sử dụng.',
			),
		),
	);
}

/**
 * Đổi `image` (tên ảnh seed) thành imageId + imageUrl (ảnh trong Thư viện do seed nhập).
 *
 * @param array $item Mục.
 * @return array
 */
function mxt_block_resolve_image( array $item ) {
	if ( isset( $item['image'] ) ) {
		$img = function_exists( 'mxt_pattern_image' ) ? mxt_pattern_image( (string) $item['image'] ) : null;
		unset( $item['image'] );
		if ( $img ) {
			$item = array(
				'imageId'  => $img['id'],
				'imageUrl' => wp_make_link_relative( (string) wp_get_attachment_image_url( $img['id'], 'medium_large' ) ),
			) + $item;
		}
	}
	return $item;
}

/**
 * Khối con mẫu dạng [tên, thuộc tính] cho template của trình soạn thảo.
 *
 * @return array<string, array<int, array{0: string, 1: array}>>
 */
function mxt_block_editor_templates() {
	$child = array(
		'mxt/hero'    => 'mxt/hero-chip',
		'mxt/promos'  => 'mxt/promo-card',
		'mxt/why'     => 'mxt/why-item',
		'mxt/reviews' => 'mxt/review',
		'mxt/faq'     => 'mxt/faq-item',
	);
	$out   = array();
	foreach ( mxt_block_default_items() as $parent => $items ) {
		if ( ! isset( $child[ $parent ] ) ) {
			continue;
		}
		foreach ( $items as $item ) {
			$out[ $parent ][] = array( $child[ $parent ], mxt_block_resolve_image( $item ) );
		}
	}
	return $out;
}

/**
 * Markup khối mẫu cho seed (`{{block:<khóa>}}`) và dự phòng của theme.
 *
 * Khóa: hero, popular-routes, promos, promos-page, why, reviews, faq, newsletter, contact.
 *
 * @param string $key Khóa.
 * @return string Markup block ('' nếu khóa lạ).
 */
function mxt_block_seed_markup( $key ) {
	$items  = mxt_block_default_items();
	$nested = static function ( $parent_name, $child, array $attrs, array $entries ) {
		$inner = '';
		foreach ( $entries as $item ) {
			$inner .= mxt_block_markup( $child, mxt_block_resolve_image( $item ), '', true ) . "\n";
		}
		return mxt_block_markup( $parent_name, $attrs, rtrim( $inner ) );
	};
	switch ( $key ) {
		case 'hero':
			$img = function_exists( 'mxt_pattern_image' ) ? mxt_pattern_image( 'hero-wing-sunset' ) : null;
			return $nested(
				'mxt/hero',
				'mxt/hero-chip',
				$img ? array(
					'imageId'  => $img['id'],
					'imageUrl' => wp_make_link_relative( $img['url'] ),
				) : array( 'imageUrl' => defined( 'MXT_CHILD_URI' ) ? MXT_CHILD_URI . '/assets/img/hero-1400.webp' : '' ),
				$items['mxt/hero']
			);
		case 'popular-routes':
			return mxt_block_markup( 'mxt/popular-routes', array( 'layout' => 'section' ), '', true );
		case 'promos':
			return $nested( 'mxt/promos', 'mxt/promo-card', array(), $items['mxt/promos'] );
		case 'promos-page':
			return $nested(
				'mxt/promos',
				'mxt/promo-card',
				array(
					'layout'    => 'grid',
					'cardLevel' => 2,
				),
				$items['promos-page']
			);
		case 'why':
			return $nested( 'mxt/why', 'mxt/why-item', array(), $items['mxt/why'] );
		case 'reviews':
			return $nested( 'mxt/reviews', 'mxt/review', array(), $items['mxt/reviews'] );
		case 'faq':
			return $nested( 'mxt/faq', 'mxt/faq-item', array(), $items['mxt/faq'] );
		case 'newsletter':
			return mxt_block_markup( 'mxt/newsletter', array(), '', true );
		case 'contact':
			return mxt_block_markup( 'mxt/contact', array(), '', true );
	}
	return '';
}
