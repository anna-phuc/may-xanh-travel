<?php
/**
 * Pattern mxt/reviews – "Khách hàng nói gì": điểm tổng + 4 thẻ nhận xét (sao [mxt_stars], block Quote, người viết
 * [mxt_reviewer]). Khách hàng là nhân vật hư cấu, số liệu demo.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

$mxt_reviews = array(
	array( '“Đặt vé cho cả nhà bốn người chưa tới năm phút. Giá đã gồm thuế phí nên lúc thanh toán không bị bất ngờ, đồng hồ giữ chỗ cũng giúp mình bình tĩnh kiểm tra lại tên từng người.”', 'Nguyễn Thu Trang', 'Hà Nội' ),
	array( '“Mình hay bay Sài Gòn – Hà Nội đi công tác. Bộ lọc theo khung giờ rất tiện, chọn chuyến sáng sớm chỉ mất vài giây, vé PDF về email ngay sau khi thanh toán.”', 'Trần Quốc Bảo', 'TP. Hồ Chí Minh' ),
	array( '“Lần đầu bay cùng em bé nên mình khá lo. Form hành khách báo lỗi ngày sinh rất rõ, giá em bé chỉ 10% và tra cứu bằng mã đặt chỗ cũng nhanh.”', 'Lê Minh Anh', 'Đà Nẵng' ),
	array( '“Giao diện dễ đọc trên điện thoại, nút bấm to. Mình so giá cả tuần bằng dải 7 ngày rồi đặt vé Cần Thơ – Hà Nội đúng ngày rẻ nhất, áp thêm mã BAYDI50K.”', 'Phạm Gia Huy', 'Cần Thơ' ),
);
?>
<!-- wp:group {"tagName":"section","className":"mxt-section mxt-alt"} -->
<section class="wp-block-group mxt-section mxt-alt" id="mxt-reviews"><!-- wp:group {"className":"mxt-container"} -->
<div class="wp-block-group mxt-container"><!-- wp:group {"className":"mxt-section-head"} -->
<div class="wp-block-group mxt-section-head"><!-- wp:heading -->
<h2 class="wp-block-heading" id="mxt-reviews-h">Khách hàng nói gì</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"mxt-rating-sum"} -->
<p class="mxt-rating-sum"><strong>4,8</strong> trên 5 sao, từ 2.310 lượt đánh giá (số liệu demo)</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"mxt-reviews"} -->
<div class="wp-block-group mxt-reviews">
<?php foreach ( $mxt_reviews as $mxt_review ) : ?>
<!-- wp:group {"className":"mxt-card mxt-review mxt-reveal"} -->
<div class="wp-block-group mxt-card mxt-review mxt-reveal"><!-- wp:paragraph {"className":"mxt-stars"} -->
<p class="mxt-stars">[mxt_stars n="5"]</p>
<!-- /wp:paragraph -->

<!-- wp:quote -->
<blockquote class="wp-block-quote"><!-- wp:paragraph -->
<p><?php echo esc_html( $mxt_review[0] ); ?></p>
<!-- /wp:paragraph --></blockquote>
<!-- /wp:quote -->

<!-- wp:paragraph {"className":"mxt-who"} -->
<p class="mxt-who">[mxt_reviewer name="<?php echo esc_attr( $mxt_review[1] ); ?>" city="<?php echo esc_attr( $mxt_review[2] ); ?>"]</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
<?php endforeach; ?>
</div>
<!-- /wp:group --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
