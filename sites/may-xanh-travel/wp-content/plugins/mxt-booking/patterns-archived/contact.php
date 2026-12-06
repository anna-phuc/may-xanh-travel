<?php
/**
 * Pattern mxt/contact – khối liên hệ: 4 thẻ [mxt_contact_info] (đọc Mây Xanh → Cài đặt website, cùng nguồn với footer)
 * + form liên hệ [mxt_contact_form].
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"className":"mxt-wide mxt-contact-grid"} -->
<div class="wp-block-group mxt-wide mxt-contact-grid"><!-- wp:shortcode -->
[mxt_contact_info]
<!-- /wp:shortcode -->

<!-- wp:group {"className":"mxt-panel mxt-contact-form"} -->
<div class="wp-block-group mxt-panel mxt-contact-form"><!-- wp:heading -->
<h2 class="wp-block-heading">Gửi tin nhắn</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Bạn cần hỗ trợ đặt vé, muốn đổi chuyến hay có góp ý cho website? Hãy để lại lời nhắn kèm mã đặt chỗ (nếu có), chúng tôi sẽ liên hệ lại sớm nhất.</p>
<!-- /wp:paragraph -->

<!-- wp:shortcode -->
[mxt_contact_form]
<!-- /wp:shortcode --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
