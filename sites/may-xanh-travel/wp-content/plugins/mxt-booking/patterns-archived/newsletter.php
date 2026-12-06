<?php
/**
 * Pattern mxt/newsletter – dải "Nhận ưu đãi vé rẻ mỗi tuần": ảnh nền (block Image, parallax), tiêu đề, mô tả, form bản
 * tin một hàng [mxt_newsletter_form]. Seed lưu thêm một bản synced pattern (wp_block) dùng chung trang chủ + Khuyến mãi.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"section","className":"mxt-nl"} -->
<section class="wp-block-group mxt-nl" id="mxt-newsletter"><!-- wp:group {"className":"mxt-nl-bg"} -->
<div class="wp-block-group mxt-nl-bg"><?php echo mxt_pattern_image_block( 'hero-wing-sunset', '', 'full', 'mxt-nl-img', ( defined( 'MXT_CHILD_URI' ) ? MXT_CHILD_URI . '/assets/img/hero-800.webp' : '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup block dựng bằng esc_*. ?></div>
<!-- /wp:group -->

<!-- wp:group {"className":"mxt-container"} -->
<div class="wp-block-group mxt-container"><!-- wp:group {"className":"mxt-nl-in mxt-reveal"} -->
<div class="wp-block-group mxt-nl-in mxt-reveal"><!-- wp:heading -->
<h2 class="wp-block-heading" id="mxt-nl-h">Nhận ưu đãi vé rẻ mỗi tuần</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Mỗi thứ Năm một email ngắn: đường bay đang giảm giá và mã khuyến mãi mới. Huỷ đăng ký bất cứ lúc nào.</p>
<!-- /wp:paragraph -->

<!-- wp:shortcode -->
[mxt_newsletter_form]
<!-- /wp:shortcode --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
