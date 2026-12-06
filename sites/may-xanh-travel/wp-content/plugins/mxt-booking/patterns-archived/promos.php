<?php
/**
 * Pattern mxt/promos – "Khuyến mãi đang chạy": 3 thẻ (ảnh Media + nhãn, tiêu đề liên kết, mô tả, mã). Số tiền giảm
 * lấy từ mã ưu đãi WooCommerce qua [mxt_promo_amount code="…"], không gõ tay.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

?>
<!-- wp:group {"tagName":"section","className":"mxt-section mxt-alt"} -->
<section class="wp-block-group mxt-section mxt-alt" id="mxt-promos"><!-- wp:group {"className":"mxt-container"} -->
<div class="wp-block-group mxt-container"><!-- wp:group {"className":"mxt-section-head"} -->
<div class="wp-block-group mxt-section-head"><!-- wp:group -->
<div class="wp-block-group"><!-- wp:heading -->
<h2 class="wp-block-heading" id="mxt-promos-h">Khuyến mãi đang chạy</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Mã giảm giá nhập ở bước thanh toán, mỗi đơn dùng một mã. Giá hiển thị luôn đã gồm thuế phí.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:paragraph {"className":"mxt-more"} -->
<p class="mxt-more"><a href="/khuyen-mai/">Xem khuyến mãi [mxt_icon name="arrow-right"]</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"mxt-promo-grid mxt-home-promos"} -->
<div class="wp-block-group mxt-promo-grid mxt-home-promos">
<?php
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- markup block dựng bằng esc_*, chữ là nội dung tĩnh của pattern.
echo mxt_pattern_promo_card( 'wing-sky-window', 'Cánh máy bay nhìn qua cửa sổ', 'Giảm [mxt_promo_amount code="baydi50k"]', 'Bay đi 50K – mã BAYDI50K cho mỗi đơn đặt chỗ', '/khuyen-mai/#dieu-kien-baydi50k', 'Nhập BAYDI50K ở bước thanh toán để giảm ngay [mxt_promo_amount code="baydi50k"], áp dụng cho cả vé một chiều và khứ hồi.', 'BAYDI50K', 'Xem điều kiện' ) . "\n\n";
echo mxt_pattern_promo_card( 'ba-na-golden-bridge-hand', 'Cầu Vàng trên núi Bà Nà, Đà Nẵng', 'Cuối tuần', 'Combo khứ hồi Hà Nội – Đà Nẵng cuối tuần', '/tim-chuyen/?from=HAN&to=DAD', 'Bay sáng thứ Bảy, về tối Chủ Nhật, chỉ khoảng 1 giờ 25 phút mỗi chiều. Chọn Khứ hồi để thấy tổng tiền cả hai chiều ngay từ đầu.', '', 'Xem chuyến' ) . "\n\n";
echo mxt_pattern_promo_card( 'phu-quoc-khem-beach', 'Bãi Khem, đảo Phú Quốc, cát trắng và hàng dừa', 'Biển xanh', 'Săn vé Phú Quốc mùa biển xanh', '/tim-chuyen/?from=SGN&to=PQC', 'Từ TP. Hồ Chí Minh chỉ khoảng 1 giờ bay. Dải 7 ngày ở trang kết quả cho thấy ngay ngày nào trong tuần có giá thấp nhất.', '', 'Xem chuyến' );
// phpcs:enable
?>
</div>
<!-- /wp:group --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
