<?php
/**
 * Pattern mxt/hero – Hero tìm chuyến (trang chủ): ảnh (block Image, LCP), huy hiệu giá tốt (block mxt/route-badge),
 * eyebrow, H1, mô tả, 3 chip, form tìm chuyến (block mxt/search-form). Hàng chip di động do plugin nhân bản khi render.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"section","className":"mxt-hero"} -->
<section class="wp-block-group mxt-hero" id="mxt-hero"><!-- wp:group {"className":"mxt-container"} -->
<div class="wp-block-group mxt-container"><!-- wp:group {"className":"mxt-hero-grid"} -->
<div class="wp-block-group mxt-hero-grid"><!-- wp:group {"className":"mxt-hero-media"} -->
<div class="wp-block-group mxt-hero-media"><?php echo mxt_pattern_image_block( 'hero-wing-sunset', 'Cánh máy bay trên biển mây lúc hoàng hôn', 'full', 'mxt-hero-img', ( defined( 'MXT_CHILD_URI' ) ? MXT_CHILD_URI . '/assets/img/hero-1400.webp' : '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup block dựng bằng esc_*. ?>

<!-- wp:mxt/route-badge {"from":"HAN","to":"DAD"} /--></div>
<!-- /wp:group -->

<!-- wp:group {"className":"mxt-hero-copy"} -->
<div class="wp-block-group mxt-hero-copy"><!-- wp:paragraph {"className":"mxt-eyebrow"} -->
<p class="mxt-eyebrow">[mxt_icon name="plane" class="mxt-ic-sm"]Vé máy bay nội địa</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading" id="mxt-hero-h">Bay khắp Việt Nam, giá rõ ràng từng đồng</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"mxt-lead"} -->
<p class="mxt-lead">Tìm chuyến của 3 hãng bay, giữ chỗ 15 phút và nhận vé điện tử qua email. Giá đã gồm thuế phí, không phí ẩn khi thanh toán.</p>
<!-- /wp:paragraph -->

<!-- wp:list {"className":"mxt-chips mxt-chips-d"} -->
<ul class="wp-block-list mxt-chips mxt-chips-d"><!-- wp:list-item -->
<li>[mxt_icon name="clock"]Giữ chỗ 15 phút</li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li>[mxt_icon name="ticket"]Vé điện tử PDF</li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li>[mxt_icon name="headset"]Hỗ trợ tiếng Việt</li>
<!-- /wp:list-item --></ul>
<!-- /wp:list --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"mxt-hero-form"} -->
<div class="wp-block-group mxt-hero-form"><!-- wp:mxt/search-form /--></div>
<!-- /wp:group --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
