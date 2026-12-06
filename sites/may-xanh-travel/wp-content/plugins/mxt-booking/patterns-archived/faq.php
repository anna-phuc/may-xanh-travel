<?php
/**
 * Pattern mxt/faq – "Câu hỏi thường gặp": block Details (class `mxt-faq-item`, mũi tên do plugin chèn khi render).
 * Trên trang chủ, seo.php đọc các cặp hỏi/đáp này để in JSON-LD FAQPage.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

$mxt_faq = array(
	array( 'Chỗ được giữ trong bao lâu?', 'Khi bạn điền xong thông tin hành khách và chuyển sang thanh toán, hệ thống giữ chỗ trong 15 phút. Hết thời gian này mà chưa thanh toán, ghế được trả lại và đặt chỗ chuyển sang “Đã huỷ”.' ),
	array( 'Trẻ em và em bé được tính giá thế nào?', 'Người lớn từ 12 tuổi trả giá đầy đủ. Trẻ em từ 2 đến dưới 12 tuổi trả 75% giá vé, em bé dưới 2 tuổi trả 10% giá vé và ngồi cùng người lớn. Thuế phí 450.000 ₫ áp dụng cho mỗi khách trên mỗi chiều bay.' ),
	array( 'Làm sao để tra cứu đặt chỗ của tôi?', 'Vào trang “Tra cứu đặt chỗ”, nhập mã đặt chỗ gồm 6 ký tự và email đã dùng khi đặt vé. Bạn sẽ thấy trạng thái, hành trình và tên hành khách đã được che bớt để bảo mật.' ),
	array( 'Tôi có thể đổi hoặc hoàn vé không?', 'Có, tuỳ hạng vé. Phí đổi và hoàn của từng hạng được ghi ở trang “Điều kiện vé & hoàn huỷ”. Bảng phí trên trang web demo chỉ mang tính minh hoạ.' ),
	array( 'Hành lý xách tay được mang bao nhiêu ký?', 'Hạng Phổ thông được 7 kg xách tay; Phổ thông đặc biệt có thêm 20 kg ký gửi; Thương gia được 10 kg xách tay và 40 kg ký gửi. Mức cụ thể hiện ở từng hạng vé khi bạn chọn chuyến.' ),
	array( 'Vì sao vé ở đây là bản demo?', 'Mây Xanh Travel là trang web demo phục vụ mục đích trình diễn kỹ thuật. Hãng bay, chuyến bay và giá đều là dữ liệu giả lập, thanh toán chỉ chạy ở chế độ thử nên vé không có giá trị sử dụng.' ),
);
?>
<!-- wp:group {"tagName":"section","className":"mxt-section"} -->
<section class="wp-block-group mxt-section" id="mxt-faq"><!-- wp:group {"className":"mxt-container"} -->
<div class="wp-block-group mxt-container"><!-- wp:group {"className":"mxt-section-head"} -->
<div class="wp-block-group mxt-section-head"><!-- wp:heading -->
<h2 class="wp-block-heading" id="mxt-faq-h">Câu hỏi thường gặp</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"mxt-faq"} -->
<div class="wp-block-group mxt-faq">
<?php foreach ( $mxt_faq as $mxt_faq_i => $mxt_faq_item ) : ?>
<!-- wp:details {<?php echo 0 === $mxt_faq_i ? '"showContent":true,' : ''; ?>"className":"mxt-faq-item mxt-reveal"} -->
<details class="wp-block-details mxt-faq-item mxt-reveal"<?php echo 0 === $mxt_faq_i ? ' open' : ''; ?>><summary><?php echo esc_html( $mxt_faq_item[0] ); ?></summary><!-- wp:paragraph {"className":"mxt-faq-a"} -->
<p class="mxt-faq-a"><?php echo esc_html( $mxt_faq_item[1] ); ?></p>
<!-- /wp:paragraph --></details>
<!-- /wp:details -->
<?php endforeach; ?>
</div>
<!-- /wp:group --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
