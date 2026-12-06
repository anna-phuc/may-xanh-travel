<?php
/**
 * Pattern mxt/popular-routes – "Đường bay phổ biến": tiêu đề, mô tả, liên kết "Xem tất cả chuyến" + block động
 * mxt/popular-routes (thẻ tuyến, giá thấp nhất 60 ngày đã gồm thuế phí).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"section","className":"mxt-section"} -->
<section class="wp-block-group mxt-section" id="mxt-routes"><!-- wp:group {"className":"mxt-container"} -->
<div class="wp-block-group mxt-container"><!-- wp:group {"className":"mxt-section-head"} -->
<div class="wp-block-group mxt-section-head"><!-- wp:group -->
<div class="wp-block-group"><!-- wp:heading -->
<h2 class="wp-block-heading" id="mxt-routes-h">Đường bay phổ biến</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Giá thấp nhất trong 60 ngày tới cho 1 người lớn, hạng Phổ thông, đã gồm thuế phí.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:paragraph {"className":"mxt-more"} -->
<p class="mxt-more"><a href="/tim-chuyen/">Xem tất cả chuyến[mxt_icon name="arrow-right" class="mxt-ic-sm"]</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:mxt/popular-routes {"limit":8} /--></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
