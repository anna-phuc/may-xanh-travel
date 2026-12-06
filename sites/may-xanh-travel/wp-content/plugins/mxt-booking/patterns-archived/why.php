<?php
/**
 * Pattern mxt/why – "Vì sao chọn Mây Xanh": 4 lý do (biểu tượng [mxt_icon], tiêu đề, mô tả).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

$mxt_why_items = array(
	array( 'tag', 'Giá minh bạch, đã gồm thuế phí', 'Giá vé từng loại khách và thuế phí 450.000 ₫ mỗi khách được tách dòng ngay từ bước chọn chuyến, không phí ẩn khi thanh toán.' ),
	array( 'clock', 'Giữ chỗ 15 phút', 'Điền xong thông tin hành khách là ghế được giữ ngay. Bạn có trọn 15 phút để kiểm tra lại và thanh toán thong thả.' ),
	array( 'headset', 'Hỗ trợ tiếng Việt', 'Đội ngũ tư vấn trả lời mỗi ngày từ 08:00 đến 21:00 qua hotline và email, kể cả thứ Bảy, Chủ Nhật.' ),
	array( 'ticket', 'Vé điện tử gửi ngay qua email', 'Thanh toán xong, mã đặt chỗ 6 ký tự và vé PDF có đủ hành trình, hành khách được gửi thẳng vào hộp thư của bạn.' ),
);
?>
<!-- wp:group {"tagName":"section","className":"mxt-section"} -->
<section class="wp-block-group mxt-section" id="mxt-why"><!-- wp:group {"className":"mxt-container"} -->
<div class="wp-block-group mxt-container"><!-- wp:group {"className":"mxt-section-head"} -->
<div class="wp-block-group mxt-section-head"><!-- wp:heading -->
<h2 class="wp-block-heading" id="mxt-why-h">Vì sao chọn Mây Xanh</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"mxt-why"} -->
<div class="wp-block-group mxt-why">
<?php foreach ( $mxt_why_items as $mxt_why_item ) : ?>
<!-- wp:group {"className":"mxt-why-item mxt-reveal"} -->
<div class="wp-block-group mxt-why-item mxt-reveal"><!-- wp:paragraph {"className":"mxt-why-ico"} -->
<p class="mxt-why-ico">[mxt_icon name="<?php echo esc_attr( $mxt_why_item[0] ); ?>"]</p>
<!-- /wp:paragraph -->

<!-- wp:group -->
<div class="wp-block-group"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading"><?php echo esc_html( $mxt_why_item[1] ); ?></h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p><?php echo esc_html( $mxt_why_item[2] ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
<?php endforeach; ?>
</div>
<!-- /wp:group --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
