# QC-BACKEND – Mây Xanh Travel (may-xanh-travel)

Vòng kiểm bổ sung: (1) nội dung front end có sửa được trong wp-admin không; (2) có dùng được Gutenberg để tái sử dụng nội dung không.
Môi trường: Kadence (theme cha) + `mxt-child` 0.2.2 + plugin `mxt-booking` 0.1.0 + WooCommerce 11.3.1, WP-CLI trên bản local (http://localhost:8885).

## Tóm tắt (5 dòng)

1. Trang nội dung (Giới thiệu, Khuyến mãi, Liên hệ, Điều kiện vé, Cẩm nang), menu, excerpt và SEO theo excerpt sửa được trong wp-admin; đã chứng minh sửa excerpt trang Giới thiệu và tên mục menu footer thì front đổi (có khôi phục).
2. Dữ liệu đặt vé sửa được không cần code: Chuyến bay mẫu (sân bay, giờ, ngày bay, giá nền 3 hạng, số ghế, dải giá), Hãng bay (mã, màu), Mây Xanh > Lịch bay (sửa giá và ghế từng chuyến-ngày), Mây Xanh > Đặt chỗ (xác nhận/hủy), Xuất CSV.
3. Không sửa được nếu không đụng code: hotline, email, giờ làm việc, mô tả ở footer; toàn bộ hero trang chủ và dải bản tin; mã khuyến mãi (hằng `Mxt_Pricing::PROMOS`, Woo coupon khác bị từ chối); thuế phí 450.000 ₫, % trẻ em/em bé, thời gian giữ chỗ 15 phút; danh sách sân bay.
4. Gutenberg: bật cho post/page; trang là block (chỉ 3 trang đặt vé dùng shortcode); có 2 block tùy biến (`mxt/search-form`, `mxt/popular-routes`) nhưng 0 pattern riêng, 0 synced pattern; trang chủ/Khuyến mãi/Liên hệ chứa khối Custom HTML thô. Kết luận Câu 1: Một phần. Câu 2: Một phần.
5. 3 bug Major, 7 Minor, 1 Nit. `check-php-log.sh`: PASS (0 warning/notice/fatal).

## Câu 1 – Nội dung nhìn thấy ở front end sửa ở đâu

Chú giải: PC = post content/block; PM = post meta; MENU = Appearance > Menus; CPT/TAX = custom post type/taxonomy; DB = bảng riêng của plugin (`mxt_flight_days`, `mxt_holds`, `mxt_bookings`); HC = chuỗi cứng trong PHP (`__()` chỉ sửa qua bản dịch; plugin có thư mục `languages/` nhưng chỉ chứa `index.php`).

### Trang chủ (`/`, `front-page.php`; trang "Trang chủ" ID 99)

| Khối | Nguồn dữ liệu | Vị trí sửa / file:line | Đánh giá |
| --- | --- | --- | --- |
| Hero: eyebrow "Vé máy bay nội địa" | HC | `front-page.php:72` | BE-MXT-02 |
| Hero: H1 "Bay khắp Việt Nam, giá rõ ràng từng đồng" | HC | `front-page.php:73` | BE-MXT-02 |
| Hero: mô tả (lead) | HC | `front-page.php:74` | BE-MXT-02 |
| Hero: 3 chip ("Giữ chỗ 15 phút", "Vé điện tử PDF", "Hỗ trợ tiếng Việt") | HC | `front-page.php:44-46` | BE-MXT-02 |
| Hero: ảnh + alt | Tệp theme `assets/img/hero-*.jpg/.webp`, alt HC | `front-page.php:58` | BE-MXT-02 |
| Hero: huy hiệu "Giá tốt hôm nay – Hà Nội → Đà Nẵng từ …" | Giá lấy từ DB lịch bay (`mxt_popular_route_stats`), nhãn và tuyến HAN-DAD cứng | `front-page.php:12-40,62` | Giá OK (tự cập nhật khi sửa giá), nhãn/tuyến cứng (Minor, gộp vào BE-MXT-02) |
| Form tìm chuyến | Shortcode `[mxt_search_form]`; nhãn/lỗi `__()` (`shortcodes.php:64-88`) | Nhãn: chỉ qua bản dịch (BE-MXT-10) | Nhúng cứng trong template |
| Mục "Đường bay phổ biến" (tiêu đề, mô tả, link) | HC `front-page.php:89-92` | Chỉ sửa code | BE-MXT-02 |
| Thẻ đường bay + giá thấp nhất 60 ngày | Shortcode `[mxt_popular_routes limit="8"]` đọc DB lịch bay | Đổi giá ở Mây Xanh > Lịch bay; số tuyến theo chuyến bay mẫu | OK |
| Khuyến mãi đang chạy, "Lý do chọn", Đánh giá, FAQ | PC của trang ID 99: MỘT khối Custom HTML dài 20 KB (`<!-- wp:html -->`, id `mxt-promos`, `mxt-why`, `mxt-reviews`, `mxt-faq`) | Pages > Trang chủ > sửa (khối HTML thô, gồm inline SVG và `<img srcset>`) | Sửa được nhưng phải sửa HTML (BE-MXT-07) |
| Dải bản tin: tiêu đề, mô tả, ảnh nền | HC `template-parts/newsletter.php:22-23` (ảnh `hero-800.jpg`) | Chỉ sửa code | BE-MXT-02 |
| Form bản tin: nhãn, thông báo | Shortcode `[mxt_newsletter_form]`, chữ `__()` | Chỉ qua bản dịch | BE-MXT-10 |
| SEO title/description trang chủ | `<title>`: Site Title + tagline (Settings > General); description từ excerpt/nội dung trang 99 (`seo.php:113-118`), JSON-LD mô tả tổ chức cứng `seo.php:293` | Settings > General; Pages > Excerpt | OK một phần (BE-MXT-09) |

### Header, footer, menu

| Khối | Nguồn | Vị trí sửa / file:line | Đánh giá |
| --- | --- | --- | --- |
| Menu chính (header + mobile), nút "Tra cứu đặt chỗ" | MENU "Menu chính" ID 33, 7 mục (vị trí `primary`); nếu chưa gán menu thì dùng mặc định `mxt_child_default_menu` | Appearance > Menus (đã chứng minh với mục menu footer; cùng cơ chế `mxt_child_menu_items`) | OK (mục có class `mxt-menu-cta` là nút CTA, sửa bằng CSS class của mục menu) |
| Menu footer "Hỗ trợ" | MENU "Menu footer" ID 34, 4 mục (vị trí `footer`) | Appearance > Menus | OK (đã chứng minh) |
| Logo (biểu tượng + chữ "Mây Xanh Travel") | HC `inc/template-tags.php:50-51` | Chỉ sửa code | BE-MXT-11 |
| Footer: đoạn giới thiệu | HC `inc/template-tags.php:248` | Chỉ sửa code | BE-MXT-01 |
| Footer: số hotline `1900 12 34` (link `tel:+84190012345`) | HC `inc/template-tags.php:269` | Chỉ sửa code | BE-MXT-01 |
| Footer: email `hotro@mayxanhtravel.example` | HC `inc/template-tags.php:270` | Chỉ sửa code | BE-MXT-01 |
| Footer: giờ làm việc "08:00 – 21:00 hằng ngày" | HC `inc/template-tags.php:272` | Chỉ sửa code | BE-MXT-01 |
| Footer: cột "Hãng bay hợp tác" | Taxonomy `mxt_airline` (`mxt_airlines()`), có danh sách dự phòng cứng | Chuyến bay > Hãng bay | OK |
| Footer: dòng demo "Website demo — vé không có giá trị sử dụng", bản quyền | HC `inc/template-tags.php:276-277` (năm tự động) | Chỉ sửa code | Chấp nhận (dòng bắt buộc) nhưng nên là option |
| Nút "Lên đầu trang", skip link | HC + filter `gettext` (`functions.php:64`) | Chỉ sửa code | Chấp nhận |

### Trang con, bài, lưu trữ

| Khối | Nguồn | Vị trí sửa | Đánh giá |
| --- | --- | --- | --- |
| Giới thiệu (ID 117): H1, lede, nội dung | Title, excerpt, PC dạng block chuẩn | Pages > Giới thiệu | OK (đã chứng minh sửa excerpt) |
| Khuyến mãi (ID 123): H1, lede, các thẻ khuyến mãi, bảng điều kiện | Title, excerpt, PC (1 khối Custom HTML chứa danh sách thẻ + các khối khác) | Pages > Khuyến mãi | Sửa được nhưng là HTML thô; thẻ KHÔNG sinh từ dữ liệu mã (BE-MXT-03, BE-MXT-07) |
| Điều kiện vé & hoàn huỷ (ID 124), Chính sách bảo mật (ID 3) | PC block chuẩn | Pages | OK |
| Liên hệ (ID 118): hotline, email, địa chỉ, giờ | PC: khối Custom HTML `mxt-contact-info` (lặp lại thông tin footer) | Pages > Liên hệ | Sửa được ở đây nhưng footer không đổi theo (BE-MXT-01) |
| Liên hệ: form (nhãn, chủ đề, lỗi, thông báo) | Shortcode `[mxt_contact_form]` trong PC; chữ `__()` (`form-contact.php:26-31,67-81`) | Vị trí: Pages > Liên hệ. Chữ: chỉ qua bản dịch | BE-MXT-10 |
| Cẩm nang bay (`/cam-nang-bay/`, `page_for_posts` ID 127): H1 + lede | Title + excerpt của trang 127 (nếu trống thì dùng chuỗi mặc định `home.php:14`) | Pages > Cẩm nang bay | OK |
| Bài cẩm nang (single): tiêu đề, nội dung, tác giả, phút đọc, "Bài liên quan" | Post + PC + user; nhãn HC (`single.php:37,44,101`) | Posts | OK |
| Lưu trữ category/tag | TAX | Posts > Categories | OK |
| Tìm chuyến (`/tim-chuyen/`, ID 100) | Shortcode `[mxt_search_results]`; kết quả đọc DB lịch bay; chuỗi `__()` trong `results-page.php:215-225` | Dữ liệu chuyến: xem mục Quản trị đặt vé. Chữ: chỉ qua bản dịch | OK dữ liệu; BE-MXT-10 chữ |
| Hành khách (ID 101), Xác nhận (ID 103), Tra cứu (ID 115) | Shortcode `[mxt_passenger_form]`, `[mxt_confirmation]`, `[mxt_lookup_form]`; thông báo lỗi trong `helpers.php:314-...` | Chỉ qua bản dịch | BE-MXT-10 |
| Giỏ hàng, Thanh toán, Tài khoản (Woo) | Block/shortcode WooCommerce (ID 9, 10, 11) | WooCommerce > Settings; chữ cổng thanh toán sandbox theo plugin | OK |
| 404 | HC `404.php:16-24` | Chỉ sửa code | Chấp nhận |
| SEO các trang đặt vé | HC `seo.php:89-95` (tìm chuyến, hành khách, thanh toán, xác nhận, tra cứu, giỏ, tài khoản) | Chỉ sửa code | Nit trong BE-MXT-09 |
| SEO trang/bài khác | Excerpt, nếu trống thì nội dung (`seo.php:113-118`); không có ô SEO riêng | Pages/Posts > Excerpt | BE-MXT-09 |

### Quản trị đặt vé (trang "Mây Xanh" và các CPT)

| Việc cần làm | Có sửa trong wp-admin không? | Đường dẫn / file:line | Ghi chú |
| --- | --- | --- | --- |
| Thêm chuyến bay mới | Có | Menu "Chuyến bay" > Thêm chuyến (`mxt_flight`): số hiệu, hãng, điểm đi/đến, giờ cất cánh, thời gian bay, ngày bay trong tuần, giá nền + số ghế cho 3 hạng, dải giá (`meta-boxes.php:30-110`) | Bản thân mẫu chưa sinh ngày bay, xem BE-MXT-06 |
| Sửa giá nền / số ghế mẫu | Có | Chuyến bay > sửa mẫu | Chỉ ảnh hưởng ngày sinh sau (có ghi chú trong hộp) |
| Sửa giá và ghế của một chuyến vào một ngày cụ thể | Có | Mây Xanh > Lịch bay > "Sửa" (`admin-flights.php:121-213`); lọc theo điểm đi/đến/ngày | Giá nhập 1–100.000.000 ₫, ghế 0–999 |
| Thêm/sửa hãng bay, mã, màu | Có | Chuyến bay > Hãng bay (term meta `mxt_code`, `mxt_color`) | Hiện 3 hãng |
| Xem, xác nhận, hủy đặt chỗ; xuất CSV | Có | Mây Xanh > Đặt chỗ; Mây Xanh > Xuất CSV (`admin-bookings.php:23-29`) | |
| Xem tin nhắn liên hệ / bản tin | Có | CPT `mxt_inquiry` (menu Inquiries) | `show_in_rest=false`, cố ý riêng tư |
| Thêm/sửa sân bay, tuyến | KHÔNG | Danh sách 8 sân bay là tệp `data/airports.php` (chỉ filter `mxt_airports`) | BE-MXT-05 |
| Thêm/sửa mã giảm giá, mức giảm | KHÔNG | Hằng `Mxt_Pricing::PROMOS = array( 'BAYDI50K' => 50000 )` (`class-mxt-pricing.php:53`); `coupon_is_valid` từ chối mọi coupon Woo khác hoặc khác số tiền (`class-mxt-woo-bridge.php:359-366`). Coupon Woo ID 109 `baydi50k` chỉ là bản sao để Woo tính giảm giá | BE-MXT-03 |
| Đổi thuế phí/khách (450.000 ₫), % giá trẻ em (75) / em bé (10), tối đa 9 khách, thời gian giữ chỗ 15 phút | KHÔNG | Hằng trong `class-mxt-pricing.php:32-47`, `class-mxt-seat-service.php:33` (`HOLD_TTL = 900`), `class-mxt-hold-limits.php:25-40` | BE-MXT-04 |
| Sinh lại lịch bay từ mẫu | KHÔNG có nút | `wp mxt generate-schedule` (WP-CLI) hoặc cron hằng ngày `mxt_extend_schedule` (`schedule-generator.php:254-269`) | BE-MXT-06 |

### Bằng chứng "sửa trong backend, front đổi"

Giá trị gốc ghi trước khi sửa: excerpt trang 117 = `Đại lý vé máy bay nội địa với giá rõ ràng từng đồng, giữ chỗ 15 phút và vé điện tử gửi ngay qua email.`; tiêu đề mục menu 142 (menu footer) = `Chính sách bảo mật`.

| Bước | Lệnh (qua `scripts/wp.sh may-xanh-travel`) | Kết quả |
| --- | --- | --- |
| Sửa tạm | `post update 117 --post_excerpt="QC-TEMP lead"`; `menu item update 142 --title="QC-TEMP menu"` | `Success` |
| Kiểm front | `curl /gioi-thieu/` đếm `QC-TEMP lead`; `curl /` và `/gioi-thieu/` đếm `QC-TEMP menu` | 3 (lede, meta description, Open Graph); 1; 1 (menu footer xuất hiện trên mọi trang). Cache không cản trở. |
| Khôi phục | `post update 117 --post_excerpt="<gốc>"`; `menu item update 142 --title="Chính sách bảo mật"` | `Success` |
| Kiểm lại | `curl` đếm `QC-TEMP` trên `/gioi-thieu/` và `/`; `post get 117 --field=post_excerpt`; `menu item list 34` | 0 và 0; excerpt và tiêu đề mục menu đúng bản gốc |

Ngoài ra đã chứng minh bằng code (không sửa dữ liệu) rằng sửa hotline ở trang Liên hệ không đổi footer: footer đọc từ `template-tags.php:269-272`, trang Liên hệ đọc từ PC (ID 118).

## Câu 2 – Gutenberg và khả năng tái sử dụng

### Trạng thái block editor

| Hạng mục | Kết quả (từ `wp eval`) |
| --- | --- |
| Dùng block editor | `post`, `page`, `wp_block` (REST bật) |
| Không dùng block editor | `product` (`show_in_rest=false`, cố ý: `woo-config.php:353`, sản phẩm đặt vé ẩn), `shop_order`, `shop_coupon`, `mxt_flight` (`post-types.php:130`), `mxt_inquiry` (`inquiries.php:54`), `attachment`, `wp_navigation` |
| Classic Editor / filter tắt block editor | Không có (plugin Classic Editor không cài) |
| Nội dung trang | Trang nội dung là block chuẩn (Giới thiệu 15 block, Điều kiện vé 15, Chính sách 11, bài cẩm nang 13–21 block). Trang trang-chu: 1 block `wp:html` (20.558 ký tự). Khuyen-mai (11 block) và Lien-he (11 block) mỗi trang có 1 khối `wp:html`. Trang đặt vé: 1 block `wp:shortcode`. Trang Cẩm nang bay (ID 127) không có nội dung (dùng làm trang bài viết). |
| Synced pattern / `wp_block` | 0 bản ghi |
| Template / template part | Không dùng (theme PHP cổ điển; có 1 `wp_navigation`) |

### Pattern, block, shortcode

| Hạng mục | Hiện có | Kết quả thử bằng `wp eval` (không tạo post) |
| --- | --- | --- |
| Pattern riêng của site | Không có (pattern liệt kê chỉ là của WooCommerce, danh mục pattern mặc định của core) | N/A |
| `patterns/` của child theme, `register_block_pattern` | Không có | N/A |
| Block `mxt/search-form` (thuộc tính `compact`) | Có, động, `ServerSideRender` (`shortcodes.php:336-366`) | `do_blocks('<!-- wp:mxt/search-form /-->')` ra form (9.345 ký tự, có `<form>`) |
| Block `mxt/popular-routes` (thuộc tính `limit`, `from`) | Có (`popular-routes.php:246-273`) | `do_blocks(... {"limit":2} ...)` ra 2 thẻ tuyến bay (2.343 ký tự) |
| Shortcode | `mxt_search_form`, `mxt_search_results`, `mxt_passenger_form`, `mxt_confirmation`, `mxt_lookup_form`, `mxt_popular_routes`, `mxt_contact_form`, `mxt_newsletter_form` | `do_shortcode` ra HTML đúng: contact 4.837 ký tự, newsletter 1.634, lookup 2.512 |
| Form liên hệ, bản tin, tra cứu chèn vào page/post bất kỳ | Có bằng shortcode (khối Shortcode); chưa có block riêng | OK |
| Hero, dải bản tin, khối liên hệ/khuyến mãi | Dựng bằng PHP template hoặc HTML thô, không phải block/pattern | Không dùng lại được |

### Kết luận Câu 2: **Một phần**

Thành phần động (form tìm chuyến, tuyến phổ biến, form liên hệ, bản tin, tra cứu) chèn lại được vào trang bất kỳ qua block hoặc shortcode, và hai block tùy biến chạy đúng. Nhưng không có pattern hay synced pattern nào, các khối trình bày lớn (khuyến mãi, FAQ, liên hệ, hero, bản tin) là HTML thô hoặc PHP nên không tái sử dụng được.

### Đề xuất (không tự sửa code)

| Việc | Công sức |
| --- | --- |
| Đăng ký pattern trong `mxt-booking` (category `mxt`): "Hero tìm chuyến", "Lưới khuyến mãi", "Khối liên hệ", "FAQ (accordion/details)", "Dải bản tin" bằng core block (Group, Columns, Details, Buttons) thay cho khối Custom HTML | 1 ngày |
| Chuyển nội dung 3 trang (Trang chủ, Khuyến mãi, Liên hệ) từ `wp:html` sang block chuẩn/pattern; footer và trang Liên hệ cùng lấy hotline/email từ một nguồn | 0,5-1 ngày |
| Trang Settings "Mây Xanh" (hotline, email, giờ làm việc, mô tả footer, dòng demo, nhãn hero/bản tin, thuế phí, thời gian giữ chỗ) hoặc Customizer; template đọc option | 1-1,5 ngày |
| Quản lý mã khuyến mãi trong admin: cho `Mxt_Pricing::discount_for()` đọc Woo coupon `fixed_cart` đang bật (hoặc option) thay cho hằng; Khuyến mãi page sinh thẻ từ coupon (block `mxt/promotions`) | 1-1,5 ngày |
| Thêm block `mxt/newsletter`, `mxt/contact-form`, `mxt/lookup-form` bọc shortcode có sẵn | 0,25 ngày |
| Nút "Sinh lịch bay" ở Mây Xanh > Lịch bay (và tự sinh khi lưu mẫu) | 0,5 ngày |
| Trang quản lý sân bay/tuyến (option hoặc CPT) | 1 ngày |

## Danh sách BUG

| Mã | Mức | Mô tả | Bằng chứng | Đề xuất sửa |
| --- | --- | --- | --- | --- |
| BE-MXT-01 | Major | Thông tin liên hệ kinh doanh cứng trong footer: hotline, email, giờ làm việc, đoạn giới thiệu. Trang Liên hệ lại có bản riêng trong PC nên phải sửa ở hai nơi, trong đó một nơi là code; sửa trang Liên hệ không đổi footer. | `inc/template-tags.php:248,269,270,272`; `post get 118` chứa cùng hotline/email | Lưu trong option (Settings > Mây Xanh), footer và trang Liên hệ cùng đọc (shortcode `[mxt_contact_info]`). |
| BE-MXT-02 | Major | Hero trang chủ (eyebrow, H1, lead, 3 chip, ảnh, alt, huy hiệu/tuyến HAN-DAD), tiêu đề + mô tả mục "Đường bay phổ biến", dải bản tin (tiêu đề, mô tả, ảnh) là chuỗi cứng `__()`/tệp theme; `front-page.php` không dùng nội dung hero nào từ admin. Không có tệp dịch nên cũng không sửa được. | `front-page.php:44-46,58,62,72-74,89-92`; `template-parts/newsletter.php:22-23`; `languages/` chỉ có `index.php` | Chuyển hero/CTA thành pattern hoặc option; ảnh hero chọn từ Media. |
| BE-MXT-03 | Major | Mã khuyến mãi không quản trị được: `BAYDI50K` là hằng trong code; Woo coupon khác (hoặc cùng mã nhưng khác số tiền) bị `coupon_is_valid` từ chối "Mã giảm giá này không áp dụng cho vé máy bay". Thẻ khuyến mãi ở trang chủ và trang Khuyến mãi là HTML tĩnh, tách rời dữ liệu mã. Admin muốn thêm/đổi mã phải sửa code. | `class-mxt-pricing.php:53`; `class-mxt-woo-bridge.php:359-366`; coupon ID 109 `baydi50k`; PC trang 99, 123 | Cho phép Woo coupon `fixed_cart` đang bật làm nguồn mã (giữ kiểm tra server), sinh thẻ khuyến mãi từ coupon. |
| BE-MXT-04 | Minor | Quy tắc giá/chính sách không có giao diện quản trị: thuế phí 450.000 ₫/khách, giá trẻ em 75 %, em bé 10 %, tối đa 9 khách, giữ chỗ 900 giây, hạn mức giữ chỗ. Chuỗi "15 phút", "450.000 ₫" lặp lại trong nhiều chuỗi hiển thị nên đổi hằng cũng phải sửa chuỗi. | `class-mxt-pricing.php:32-47`; `class-mxt-seat-service.php:33`; `class-mxt-hold-limits.php:25-40`; `helpers.php:316`; `admin-flights.php:~58` | Đưa vào option; chuỗi dùng placeholder `%d`. |
| BE-MXT-05 | Minor | Danh sách sân bay (8) là tệp dữ liệu; không thêm/sửa sân bay hoặc tuyến từ admin (chỉ filter `mxt_airports`). | `data/airports.php`; `helpers.php:~230` | Option/CPT sân bay hoặc ghi rõ phạm vi demo. |
| BE-MXT-06 | Minor | Thêm hoặc sửa "Chuyến bay mẫu" không sinh lịch ngay: không có nút sinh lịch trong admin; ngày bay chỉ được sinh bởi cron hằng ngày hoặc `wp mxt generate-schedule`. Chuyến mới có thể chưa xuất hiện ở front tới 1 ngày; admin không được báo. | `meta-boxes.php:169` (chỉ lưu meta); `schedule-generator.php:254-269`; `cli.php:8` | Gọi bộ sinh lịch khi lưu mẫu hoặc thêm nút + thông báo. |
| BE-MXT-07 | Minor | Trang chủ, Khuyến mãi, Liên hệ chứa khối Custom HTML thô (inline SVG, `<img srcset>` với đường dẫn upload cố định, class `mxt-*`): sửa được chỉ khi sửa HTML, ảnh không đổi bằng Media Library, thẻ khuyến mãi lặp lại ở 2 trang. FAQ cũng nằm trong khối này. | `post get 99` (1 khối `wp:html`, 20.558 ký tự); `post get 123`, `118` (mỗi trang 1 khối `wp:html`) | Chuyển sang block chuẩn + pattern (xem Đề xuất). |
| BE-MXT-08 | Minor | Tái sử dụng Gutenberg hạn chế: 0 pattern riêng, 0 synced pattern; chỉ 2 block tùy biến; form liên hệ/bản tin/tra cứu chỉ có shortcode, không có block. | `wp eval`: pattern ngoài core chỉ của WooCommerce; `wp_block` = 0; `blocks.js` chỉ đăng ký `mxt/search-form`, `mxt/popular-routes` (`blocks.js:17,48`) | Xem Đề xuất Câu 2. |
| BE-MXT-09 | Minor | SEO không có ô riêng cho từng trang; description trang đặt vé, tổng và schema tổ chức là chuỗi cứng; trang chủ lấy description từ nội dung HTML của trang 99 (cắt tự động) vì không có excerpt. | `seo.php:89-95,109,142,293`; `post get 99` excerpt trống | Thêm excerpt cho trang chủ hoặc ô SEO; chuỗi cứng chuyển sang option. |
| BE-MXT-10 | Minor | Toàn bộ nhãn form, lỗi validate, thông báo (liên hệ, tìm chuyến, hành khách, tra cứu, giữ chỗ hết hạn) chỉ sửa qua code; plugin khai báo `Domain Path` nhưng `languages/` rỗng. Với site tiếng Việt, chuỗi nguồn đã là tiếng Việt nên không có đường dịch để sửa trong admin. | `form-contact.php:67-81`; `shortcodes.php:64-88`; `helpers.php:314-316`; `ls plugins/mxt-booking/languages` chỉ có `index.php` | Cài Loco Translate hoặc gom thông báo kinh doanh quan trọng vào option. |
| BE-MXT-11 | Nit | Logo (biểu tượng + chữ) cứng trong template; không hỗ trợ `custom-logo`. | `inc/template-tags.php:50-51` | `add_theme_support( 'custom-logo' )` với SVG mặc định. |

## Kiểm tra log

`bash qa/scripts/check-php-log.sh may-xanh-travel`: `C-07 PASS – không có PHP warning/notice/fatal (Deprecated: 0 dòng)`.
Dữ liệu tạm đã khôi phục nguyên trạng (xem mục Bằng chứng); không tạo/xóa post nào.

Kết quả vòng 1 (đã được thay bằng vòng 2 bên dưới): FAIL – 10 (3 Major, 7 Minor, 1 Nit).

## Vòng 2 – kiểm lại sau sửa (2026-12-05)

Phạm vi: Major BE-MXT-01, 02, 03 sau mục "Sửa QC-BACKEND (Major)" của BUILD-LOG (plugin `mxt-booking` 0.2.0, theme `mxt-child` 0.3.0). Không sửa code. Script kiểm nằm ngoài repo (thư mục tạm); tài khoản quản trị được nạp trong tiến trình Playwright từ cấu hình site, không in ra.

### 1. Bảng đóng bug Major

| Bug | Kết quả | Bằng chứng (WP-CLI sửa tạm, xóa cache WPSC bằng `wp eval 'wp_cache_clear_cache();'`, curl, khôi phục) |
| --- | --- | --- |
| BE-MXT-01 (hotline, email, giờ, giới thiệu một nguồn) | ĐÓNG | `option patch update mxt_site_settings phone/phone_tel/hours` → curl `/`: footer có giá trị mới (1 chỗ); `/lien-he/`: 2 chỗ (thẻ liên hệ + footer), giờ làm việc 2 chỗ; JSON-LD `"telephone":"+84190077666"`, link `tel:+84190077666`. Khôi phục bằng `option update --format=json` từ bản sao gốc: `diff` rỗng (giống hệt), 0 chữ `QC R2 TEMP` ở `/` và `/lien-he/` |
| BE-MXT-02 (hero/trang chủ thành pattern, 0 Custom HTML) | ĐÓNG | Sửa H1 trong nội dung trang #99 (script tạm không tạo revision) → curl `/` thấy "QC R2 TEMP heading" (1); khôi phục: 0, md5 nội dung `8a66a199…` giống trước. Synced pattern #189: đổi tiêu đề → `/` và `/khuyen-mai/` đều có (1, 1); khôi phục: 0, 0, md5 `9d80183a…` giống trước. Editor (mục 2): 0 khối `core/html`, 0 `core/freeform` ở #99, #123, #118 |
| BE-MXT-03 (mã khuyến mãi từ coupon Woo) | ĐÓNG | `post meta update 109 coupon_amount 60000` → `/khuyen-mai/` "Giảm 60.000 ₫" (2 thẻ), `/` "Giảm 60.000 ₫" (1); khôi phục 50000 → "Giảm 50.000 ₫" (2 và 1). `date_expires` = hôm qua → 0 thẻ khuyến mãi; đặt lại rỗng → 2 thẻ. PHPUnit 79 test OK. Checkout (mục 3): `BAYDI50K` giảm đúng 50.000 ₫, mã không tồn tại bị từ chối |

### 2. Trình duyệt có đăng nhập (Playwright, Chrome, 1280)

| Kiểm tra | Kết quả |
| --- | --- |
| Mở Mây Xanh › Cài đặt website | 200, 9 ô nhập, có nhãn |
| Lưu giá trị hợp lệ (giờ làm việc "QC R2 UI TEMP …") | Thông báo "đã lưu" hiện; ô giữ giá trị; `/lien-he/` (khách ẩn danh) hiển thị giá trị mới |
| Giá trị sai (số gọi `abc!!`, email `khong-phai-email`, bỏ kiểm HTML5 để gửi lên server) | Bị từ chối, 2 thông báo `settings-error`: "Số gọi (liên kết tel:) trống hoặc không hợp lệ – giữ giá trị cũ." và "Email hỗ trợ trống hoặc không hợp lệ – giữ giá trị cũ."; cả 2 ô giữ giá trị cũ; không có thông báo "đã lưu" |
| Khôi phục | Nhập lại giá trị gốc qua giao diện; `option get` so với bản sao gốc: giống hệt |
| Block editor Trang chủ #99 / Khuyến mãi #123 / Liên hệ #118 | 126 / 44 / 11 khối; 0 khối `isValid=false`, 0 `core/missing`, 0 `core/html`, 0 `core/freeform`; 0 hộp `.block-editor-warning`; 0 lỗi console; `isEditedPostDirty` = false (không bấm Update/Publish) |
| Trình chèn mẫu | Danh mục "Mây Xanh" có trong danh sách; REST `block-patterns/patterns` có 8 mẫu `mxt/*` (hero, popular-routes, promos, why, reviews, faq, newsletter, contact); trình chèn liệt kê 9 mục (8 + synced "Dải đăng ký nhận tin"); 0 lỗi console |

Ghi chú tiến trình: hộp "Chào mừng bạn đến với trình chỉnh sửa" che trình chèn; script đóng bằng phím Escape (đây là hành vi mặc định của WordPress, không phải lỗi).

### 3. Hồi quy nhanh (375 và 1280)

- Trang `/`, `/tim-chuyen/?…`, `/lien-he/`, `/khuyen-mai/`, `/gioi-thieu/`: 200, đúng 1 H1, tràn ngang 0, 0 lỗi console, 0 request lỗi (10/10 OK). Ảnh hero trang chủ: `fetchpriority="high"`, không có `loading` (375: 335 px, 1280: 576 px).
- Luồng tìm chuyến khứ hồi HAN⇄SGN (SM101 + LS203, 2 NL + 1 TE + 1 EB) → hành khách → thanh toán, KHÔNG đặt vé: tổng 11.267.000 ₫; mã `ZZTEST99` bị từ chối, tổng không đổi; `baydi50k` → 11.217.000 ₫ (giảm 50.000 ₫), dòng mã BAYDI50K hiện; 375 và 1280 đều PASS (16/16), 0 lỗi console, 0 request lỗi.
- PHPUnit (`dev/mxt-booking-tests`): OK, 79 test, 1.281 assertion.
- PHPCS (`phpcs.xml.dist`: `mxt-child` + `mxt-booking`): exit 0, 0 lỗi, 0 cảnh báo.
- `bash qa/scripts/check-php-log.sh may-xanh-travel`: `C-07 PASS`.

### 4. Bug mới vòng 2

| Mã | Mức | Mô tả | Tái hiện | Mong đợi / Thực tế |
| --- | --- | --- | --- | --- |
| BE-MXT-R2-01 | Minor | Lưu "Cài đặt website" không làm mới bộ nhớ đệm trang của WP Super Cache. Moc-core đã có hook làm mới; `mxt-booking` thì chưa. | Làm nóng `/lien-he/` (curl 2 lần), `option patch update mxt_site_settings hours "QC R2 CACHE hours"`, chờ 4 s, curl `/lien-he/` (có `X-WP-Super-Cache: Served supercache file`). Cũng thấy trong giao diện: sau khi khôi phục giá trị, trang ẩn danh vẫn còn giá trị tạm đến khi cache hết hạn | Mong đợi: front đổi ngay. Thực tế: 0 lần xuất hiện giá trị mới cho tới khi xóa cache tay (sau đó 2 lần). Tự hết sau TTL WPSC 1800 s. Đề xuất: `add_action( 'update_option_mxt_site_settings', 'wp_cache_clear_cache' )` có kiểm `function_exists` |
| BE-MXT-R2-02 | Minor | Lưu coupon `BAYDI50K` (đổi số tiền) không làm mới cache trang `/khuyen-mai/` và `/`. Chỉ kiểm bằng `WC_Coupon::save()` qua WP-CLI (cùng hook như màn hình admin; chưa kiểm bằng giao diện) | Làm nóng `/khuyen-mai/`; `eval '$c=new WC_Coupon(109); $c->set_amount(60000); $c->save();'`; chờ 4 s; curl | Mong đợi "Giảm 60.000 ₫". Thực tế còn "Giảm 50.000 ₫" đến khi cache hết hạn hoặc xóa tay. Giá ở checkout vẫn đúng vì checkout không cache. Đã khôi phục 50000 |

Cả hai chỉ gây hiển thị cũ tối đa 30 phút trên trang công khai, không sai tiền ở giỏ/thanh toán. Không có hồi quy.

### 5. Dữ liệu thử đã tạo / đổi (đều đã khôi phục)

- Hold ghế #43, #44, #45, #46 (trạng thái `active`, tự hết hạn sau 15 phút; từ hai lượt chạy luồng thanh toán, không đặt vé, không đơn hàng).
- Phiên giỏ hàng Woo của Playwright (khách ẩn danh).
- Option `mxt_site_settings`, nội dung #99 và #189, coupon #109 (`coupon_amount`, `date_expires` nay là chuỗi rỗng thay vì không có khóa; cùng nghĩa với Woo): đã trả về giá trị gốc; 0 revision mới (script tắt revision).
- Không xóa gì, không đặt đơn, không gửi email.

Cập nhật: 0 Major mở, không hồi quy; 2 Minor mới (BE-MXT-R2-01, R2-02); 7 Minor và 1 Nit của vòng 1 chưa đụng tới (ngoài phạm vi sửa Major).

Gate vòng 2 (đã thay bằng gate vòng 3 ở cuối tệp): PASS

## Vòng 3 – kiểm Minor/Nit và editor (2026-12-05)

QC-BACKEND vòng 3 sau "Sửa QC-BACKEND (Minor/Nit)". Đăng nhập editor bằng cookie tạm (helper `qa/helpers/wp-cookie-login.mjs`, user ID 1, hết hạn 1 giờ; không dùng mật khẩu, không đọc `.env`, không ghi giá trị cookie). Kịch bản: `qa/scripts/be-r3-mxt-editor1.mjs`, `be-r3-mxt-editor1b.mjs`, `…editor2.mjs` … `…editor7.mjs`, `be-r3-mxt-admin.mjs`, `be-r3-mxt-regress.mjs`. Ảnh và JSON: `qa/artifacts/may-xanh-travel/be-r3/`. Không bấm Cập nhật/Lưu trong editor; mỗi lần mở lại trang là bỏ thay đổi.

### 1. Editor khối (trang chủ #99, Khuyến mãi #123, Liên hệ #118) – 1440×900

| Kiểm | Kết quả | Bằng chứng |
| --- | --- | --- |
| Khối invalid / `core/html` / cảnh báo khối | PASS | #99: 27 khối `mxt/*`, #123: 15 khối, #118: 6 khối; invalid 0, `core/html` 0, `.block-editor-warning` 0 (`editor1.json`) |
| Lỗi console khi mở 3 trang và khi thao tác | PASS | 0 lỗi console, 0 pageerror (`editor1.json`, `editor2.json`) |
| Khối giống front (CSS theme trong canvas) | PASS | `home-top.png`, `home-s1..s5.png`, `khuyen-mai-*.png`, `lien-he-*.png`: bố cục, phông, màu, thẻ, hero khớp front; canvas có 150+ stylesheet theme |
| Gõ trực tiếp vào chữ trên canvas (không mở thanh bên) | PASS 13/13 | `hero.heading`, `hero.lead`, `hero-chip.text`, `promos.heading`, `promo-card.title`, `why.heading`, `why-item.title`, `reviews.heading`, `review.quote`, `faq.heading`, `faq-item.question`, `faq-item.answer`: thuộc tính khối đổi ngay sau khi gõ (`editor2.json`, `editor3.json`; `typed.png`) |
| Thay ảnh hero bằng MediaUpload | PASS (qua thanh công cụ) | Thanh công cụ "Thay ảnh" → "Mở tất cả tập tin" → chọn ảnh → `imageId` 122 / `imageUrl` đổi; `media-modal.png`, `hero-image-replaced.png`. Bấm thẳng vào ảnh không mở được: xem BE-MXT-R3-02 |
| Sửa liên kết nút/thẻ | PASS | Thẻ khuyến mãi: nút "Liên kết của thẻ" → "Sửa liên kết" → `url` đổi thành `/qcr3-link/` (`link-control.png`) |
| Thêm bằng "+" và xóa bằng thanh công cụ | PASS 3/3 | FAQ 6→7→6, thẻ khuyến mãi 3→4→3, nhận xét 4→5→4 (Tùy chọn → Xóa); `add-faq.png`, `add-promo.png`, `add-review.png` |
| Dải bản tin dùng chung: link tới Cài đặt website | PASS một phần | Trên canvas có hộp thông báo kèm link "Mở Cài đặt website" (`admin.php?page=mxt-settings`). Thanh bên chỉ có mô tả và 2 công tắc, không có link: BE-MXT-R3-03 |
| Trình chèn: category "Mây Xanh", 0 pattern của site | PASS | Category đầu tiên "MÂY XANH"; 19 khối nhóm `mxt` (5 khối con chỉ chèn được trong khối cha theo `parent`); REST `block-patterns/patterns` và cài đặt editor: 0 pattern `mxt/*` (`editor2.json`, `inserter-blocks.png`) |
| Mã thô trên canvas | FAIL (Minor) | BE-MXT-R3-01 |

### 2. Cài đặt website – nhóm "Giá & chính sách" (đã khôi phục)

- Lưu hợp lệ (giữ chỗ 20 phút, thuế 500.000, trẻ em 80%): thông báo "Đã lưu mọi cài đặt". Front trang chủ ẩn danh, đọc cả bằng URL thường (không query) sau 4 giây: "Giữ chỗ 20 phút" ×3 (0 còn 15), "500.000 ₫" ×6, "80% giá vé" ×2; 0 mã thô ngoài front. Trang chủ đổi ngay, nên BE-MXT-R2-01 (làm mới cache) không còn tái hiện.
- Giá trị sai (cố ý bỏ ràng buộc HTML của trình duyệt để thử phía máy chủ): giữ chỗ 99 phút; thuế −5; trẻ em 150%; khách tối đa 99. Cả 4 bị từ chối, giữ giá trị cũ, thông báo tiếng Việt kiểu `"…" trống hoặc không hợp lệ – giữ giá trị cũ`; front vẫn 20 phút.
- Khôi phục: `wp option update mxt_site_settings` từ bản sao trước khi thử. Kiểm lại: option giống hệt bản gốc (`optionEqual true`), trang chủ "Giữ chỗ 15 phút" ×3. (`admin-settings.json`, `settings-saved.png`)

### 3. Mây Xanh › Sân bay

- Thêm VCL (Tam Kỳ, "Sân bay Chu Lai (QC thử)"): thông báo "Đã thêm sân bay VCL"; trang chủ có "Tam Kỳ (VCL)" và `/tim-chuyen/` có VCL.
- Trùng mã VCL bị từ chối ("Mã VCL đã có trong danh sách"); mã `vn1` và `AB` bị từ chối ("đúng 3 chữ cái in hoa A–Z").
- Bấm Xóa HAN (đồng ý hộp xác nhận): "Không xoá được sân bay HAN: còn 42 chuyến bay mẫu dùng sân bay này…"; HAN vẫn còn trong option (`airports-delete-blocked.png`).
- Tắt VCL (không xóa): option `VCL.active = false`, `/tim-chuyen/` không còn VCL. Ghi lại để người dùng dọn (mục 8).

### 4. Sinh lịch và hộp SEO, Customizer

- Lịch bay theo ngày → "Sinh lịch ngay", bấm 2 lần: cả hai lần có thông báo "Lịch bay: thêm 0 chuyến-ngày mới, 4308 chuyến-ngày đã có giữ nguyên (82 chuyến mẫu, 05/12/2026 – 02/02/2027)"; tổng dòng `mxt_flight_days` 4390 → 4390 → 4390, không nhân đôi (`schedule-generated.png`). Nút nằm ở trang Lịch bay theo ngày, không nằm trong màn sửa 1 chuyến mẫu; đường lưu chuyến mẫu đã được Builder chứng minh bằng WP-CLI, QC không bấm Cập nhật nên không chạy lại.
- Hộp SEO (tiêu đề SEO 0/70, mô tả): có ở page #99, page #117 và bài mới (`seo-box-99.png`, `seo-box-117.png`).
- Customizer có điều khiển `custom_logo` trong Site Identity (`customizer-logo.png`).

### 5. Hồi quy front 375/1280 (`regress.json`, `front-*.png`)

Trang chủ, Khuyến mãi, Liên hệ, Tìm chuyến → Hành khách (không thanh toán): 8/8 trang 200, đúng 1 H1, không tràn ngang (scrollWidth = viewport), 0 lỗi console, 0 request lỗi/ngoài site, 0 mã `[mxt_` trên front. Ảnh hero trang chủ `fetchpriority="high"`, không có `loading` (375 và 1280).

### 6. Kiểm tự động khác

- PHPUnit (`dev/mxt-booking-tests`): OK, 88 test, 1318 assertion.
- PHPCS (`sites/may-xanh-travel`): 90/90 tệp, 0 lỗi, 0 cảnh báo, exit 0.
- `bash qa/scripts/check-php-log.sh may-xanh-travel`: C-07 PASS.

### 7. Bug vòng 3

| Mã | Mức | Mô tả | Tái hiện | Mong đợi / Thực tế | Khung hình / ảnh |
| --- | --- | --- | --- | --- | --- |
| BE-MXT-R3-01 | Minor | Canvas editor hiện mã thô thay giá trị | Mở `/wp-admin/post.php?post=99&action=edit` (và 123) | Mong đợi: thấy "15 phút", "450.000 ₫", "75%", "10%". Thực tế: thấy `[mxt_hold]`, `[mxt_tax]`, `[mxt_child_pct]`, `[mxt_infant_pct]`, `[mxt_promo_amount]` (front đúng). Trang chủ #99: `mxt/hero` (lead), `mxt/hero-chip`, `mxt/promo-card` (nhãn, mô tả), `mxt/why-item` (tiêu đề, mô tả), `mxt/review`, `mxt/faq-item` (câu trả lời). Khuyến mãi #123: `mxt/promo-card` (tiêu đề, mô tả, nhãn), mục danh sách `core/list-item` có `[mxt_promo_amount code="baydi50k"]`, đoạn `core/paragraph` có `[mxt_promo_amount code="baydi50k" from="1650000"]`. #118 không bị. Gõ trực tiếp mã là chủ ý (Builder có panel "Mã số liệu trong chữ") nhưng trái yêu cầu "thấy ngay giá trị" | 1440; `home-top.png`, `home-s1.png`, `khuyen-mai-top.png`, `add-promo.png`, `editor1b.json` |
| BE-MXT-R3-02 | Minor | "Bấm ảnh để thay" không hoạt động | Trong #99/#123 bấm vào ảnh hero hoặc ảnh thẻ khuyến mãi | Mô tả khối ghi "bấm ảnh để thay" và ảnh có `title` "Bấm để thay ảnh". Thực tế: `img.mxt-ed-pick` có `pointer-events: none` (CSS front) và bị phủ bởi `div.mxt-hero-media` / `.mxt-zoom` / `.mxt-sf-top`; Playwright báo "intercepts pointer events", bấm chỉ chọn khối. Thay ảnh vẫn làm được bằng nút "Thay ảnh" trên thanh công cụ (PASS) | 1440; `dbg-hero.png`, `editor4.json` |
| BE-MXT-R3-03 | Minor | Thanh bên của "Dải đăng ký nhận tin" không có link tới Cài đặt website | Chọn khối `mxt/newsletter`, mở thanh bên Khối | Mong đợi (brief A5): thanh bên hiện thông báo kèm link tới Cài đặt website. Thực tế: thanh bên chỉ có mô tả, 2 công tắc (Ảnh nền, Dòng mô tả); link chỉ nằm trên canvas | 1440; `newsletter-sidebar.png`, `newsletter-sidebar2.png` |

Đếm: Blocker 0, Major 0, Minor 3. Bug Minor/Nit vòng 1 và R2-01, R2-02: R2-01 không tái hiện (mục 2); R2-02 chưa kiểm lại (cần lưu coupon, ngoài phạm vi vòng này).

### 8. Dữ liệu thử tạo/đổi

- Sân bay VCL "Sân bay Chu Lai (QC thử)": đã thêm rồi TẮT, không xóa. **Chờ người dùng duyệt xóa** (Mây Xanh › Sân bay → Xóa VCL).
- Option `mxt_site_settings`: đã khôi phục giống hệt bản gốc.
- Hold ghế từ 2 lượt chạy luồng Tìm chuyến → Hành khách (không đặt vé, không đơn): tự hết hạn sau 15 phút.
- Chỉnh sửa trong editor #99/#123 không được lưu. Trình soạn thảo đã tự lưu bản tự động (autosave) cho #99 (thông báo "Có bản tự động lưu"); đây là bản nháp phụ, không đổi nội dung đã đăng. **Chờ người dùng duyệt xóa**, hoặc bỏ qua.
- Không xóa gì, không đặt đơn, không gửi email.

### 9. MANUAL (không đánh PASS)

- Thử gõ bằng bàn phím tiếng Việt (Telex/VNI) trong RichText, kéo-thả đổi thứ tự khối bằng chuột, Safari/iOS.
- Rich Results Test thật cho FAQPage; PageSpeed Insights thật.

Kết luận vòng 3: PASS (3 Minor, sửa ở vòng 4).

## Vòng 4 – kiểm lại BE-MXT-R3-01..03 (2026-12-05)

Đăng nhập editor bằng `qa/helpers/wp-cookie-login.mjs` (không đọc `.env`, không bấm Cập nhật/Lưu/Delete Cache, không khôi phục autosave, không tạo đơn/đặt chỗ/inquiry). Kịch bản: `qa/scripts/be-r4-mxt-editor1.mjs`, `be-r4-mxt-editor2.mjs`, `be-r4-mxt-values.mjs`, `be-r4-mxt-regress.mjs`, `be-r4-mxt-total.mjs` (+ `be-r4-mxt-dbg*.mjs` để tách lỗi). Ảnh, JSON: `qa/artifacts/may-xanh-travel/be-r4/`. Không có `debug.log` trước và sau.

### 1. Editor, ô giá trị (1440×900)

| Kiểm | Kết quả | Bằng chứng |
| --- | --- | --- |
| 15 trang/bản thử mở trong editor: khối invalid, `core/html`, cảnh báo khối, mã `[mxt_` trên canvas, lỗi console | PASS | #99 (27 khối `mxt/*`), #123 (5 `mxt/*`, 15 khối), #124, #133, #117, #118 (1 `mxt/contact`), #130, #128, #132, #100, #101, #103, #115, #189: invalid 0, `core/html` 0, `.block-editor-warning` 0, `[mxt_` 0, console 0 (`audit-pages-first-run.txt`). #127 "Cẩm nang bay" không có nội dung/khối nên editor không có khối để kiểm |
| Ô giá trị hiện số thật | PASS | #99: "15 phút", "450.000 ₫", "75%", "10%", "50.000 ₫"; #123: "50.000 ₫", "1.600.000 ₫", "75%", "10%"; #124: thêm "9"; #133, #117, #130 cũng có ô; tất cả `hold` đều "15 phút" |
| Nền nhạt | PASS | `rgba(245, 165, 36, 0.22)` trên mọi ô (`audit-pages-first-run.txt`; `token-hover.png`) |
| Tooltip | PASS | `::after` content = "Tự cập nhật từ Cài đặt website" khi rê chuột |
| Popover | PASS | Chọn ô: "Thời gian giữ chỗ — Tự cập nhật từ Cài đặt website: đổi giá trị ở đó thì mọi trang đổi theo…", link "Sửa trong Cài đặt website" → `admin.php?page=mxt-settings` (`token-popover.png`) |
| Nút "Chèn giá trị từ Cài đặt website": chèn rồi xóa | PASS 5/5 | Đoạn văn #124, tiêu đề #124, mục danh sách #123, ô FAQ trả lời (khối `mxt/faq-item`) và đoạn lead hero (khối `mxt/hero`) trên #99: menu 6 mục (giữ chỗ, thuế, % trẻ em, % em bé, số khách tối đa, giảm của BAYDI50K, mỗi mục kèm giá trị), chèn +1 ô, khối vẫn hợp lệ; bấm vào ô rồi Backspace thì ô bị xóa, số ô về như cũ, khối hợp lệ (`insert-*.png`, `editor1.json`). Không lưu |

### 2. Đổi cài đặt và mã Woo, rồi khôi phục

- Đổi: `hold_minutes` 15 → 20, `tax_per_pax` 450000 → 500000 (`update_option` như form admin) và `coupon_amount` BAYDI50K 50000 → 60000 (`WC_Coupon::save()`).
- Front ẩn danh, URL thường: trang chủ "giữ chỗ 20 phút", "500.000 ₫", "Giảm 60.000 ₫"; Khuyến mãi "Giảm 60.000 ₫" và "60.000 ₫ cho"; Điều kiện vé "Giữ chỗ 20 phút", "500.000 ₫"; `[mxt_` 0 (`values-changed.json`).
- Editor #99/#123/#124: "20 phút", "500.000 ₫", "60.000 ₫", "1.590.000 ₫" (số tiền còn phải trả của mã).
- Khôi phục: `mxt_site_settings` (từ bản lưu trước) và coupon #109 về 50000. `cmp` trước/sau: JSON option giống hệt, `option list mxt_*` giống hệt, meta coupon #109 giống hệt. Front + editor sau khôi phục giống `values-before.json` (editor 3 trang giống hệt; trang Khuyến mãi/Điều kiện vé về 15 phút) (`settings-before/after.json`, `options-before/after.csv`, `coupon-before/after.json`, `values-restored.json`).

### 3. Bấm ảnh

PASS: bấm thẳng ảnh hero mở Thư viện (nút `aria-label` "Thay ảnh: Cánh máy bay trên biển mây lúc hoàng hôn"), bấm thẳng ảnh thẻ khuyến mãi mở Thư viện, Tab tới nút rồi Enter mở Thư viện (`tabIndex 0`, tới được bằng phím Tab thật). Nút "Thay ảnh" trên toolbar vẫn còn ở khối hero và thẻ khuyến mãi (`hero-click-media.png`, `promo-click-media.png`, `toolbar-replace.png`).

### 4. Thanh bên 5 khối

PASS 5/5: `mxt/newsletter`, `mxt/newsletter-form`, `mxt/contact`, `mxt/contact-info`, `mxt/contact-form` đều có panel "Nội dung dùng chung" (mở sẵn, đầu thanh bên) với link "Sửa trong Cài đặt website" → `admin.php?page=mxt-settings`. Bấm link ở bản tin mở đúng trang "Mây Xanh – Cài đặt website" (h1 "Cài đặt website"). 3 khối con chèn tạm trong editor để kiểm, không lưu (`panel-*.png`).

### 5. Thêm/xóa và gõ trực tiếp

- FAQ 6 → 7 → 6, thẻ khuyến mãi 3 → 4 → 3, nhận xét 4 → 5 → 4 bằng "+" và Tùy chọn → Xóa; 0 khối invalid sau mỗi lần (`add-*.png`).
- Gõ trực tiếp PASS 12/12 (cùng bộ ô như vòng 3, gồm hero.heading, hero.lead, hero-chip.text, promos.heading, promo-card.title, why.heading, why-item.title, reviews.heading, review.quote, faq.heading, faq-item.answer, faq-item.question): thuộc tính khối đổi ngay (`editor2.json`, `typed.png`). Lưu ý: lần đầu script nhầm tên thuộc tính của hero-chip (`label`, thực là `text`), đã sửa script, test lại PASS.

### 6. Hồi quy front, kiểm tự động

- Front 375/1280 (`regress.json`): Trang chủ, Khuyến mãi, Liên hệ, Tìm chuyến → Hành khách: 8/8 trang 200, đúng 1 H1, scrollWidth = viewport, 0 lỗi console, 0 request lỗi/ngoài site, `[mxt_` 0, dòng "Website demo" ở footer đúng 1 lần, ảnh hero trang chủ `fetchpriority="high"` không có `loading`.
- Tìm chuyến HAN → SGN 2 NL + 1 TE + 1 EB hạng Phổ thông → Hành khách (không đặt): thẻ "Tổng 4 khách: 5.534.000 ₫"; trang Hành khách hiện 5.534.000 ₫. Kiểm lại công thức: vé người lớn 1.760.000 ₫ gồm thuế 450.000 → giá gốc 1.310.000; 2×1.760.000 + (75%×1.310.000 + 450.000) + (10%×1.310.000 + 450.000) = 5.533.500 → làm tròn nghìn 5.534.000 ₫ (đúng).
- PHPUnit: OK, 88 test, 1318 assertion. PHPCS (`sites/may-xanh-travel`): exit 0, 0 lỗi, 0 cảnh báo. `bash qa/scripts/check-php-log.sh may-xanh-travel`: C-07 PASS (không có debug.log).

### 7. Bug vòng 4

Blocker 0, Major 0, Minor 0. Hai Nit, không chặn:

| Mã | Mức | Mô tả | Tái hiện | Thực tế |
| --- | --- | --- | --- | --- |
| BE-MXT-R4-01 | Nit | Chèn ô giá trị khi con trỏ đang ở cuối một ô khác thì ô mới nhập vào trong ô cũ | #124, tiêu đề đầu tiên đã có ô "15 phút", bấm vào tiêu đề, End, "Chèn giá trị…" → "Giữ chỗ" | Nội dung thành `<span class="mxt-token" data-mxt-token="hold">15 phút15 phút</span>` (một ô, chữ lặp). Khối vẫn hợp lệ. Gõ thêm một ký tự sau ô rồi chèn thì bình thường. Ảnh `dbg-heading.png` |
| BE-MXT-R4-02 | Nit | pageerror ngắt quãng từ lõi WordPress khi mở Thư viện liên tiếp rất nhanh | #99: bấm ảnh hero (Esc), Enter (Esc), bấm ảnh thẻ khuyến mãi, tất cả không chờ | `Cannot read properties of null (reading 'style')` tại `wp-includes/js/plupload/moxie.min.js` (`t.init`); gặp 1 trong 2-3 lần chạy; không gặp khi chờ 1,5-2,5 s giữa các lần mở; không liên quan mã site |

### 8. Dữ liệu thử vòng 4

- Đã đổi rồi khôi phục: option `mxt_site_settings` và coupon #109 (giống hệt bản gốc, meta `cmp`). Không tạo đơn/đặt chỗ/inquiry, không xóa gì. Hold ghế từ 1 lượt Tìm chuyến → Hành khách tự hết hạn.
- Không bấm Lưu: chỉnh sửa/chèn/gõ trong editor bị bỏ khi mở lại trang. Trình soạn thảo tắt autosave trong phiên (`autosaveInterval` 100000).
- Vẫn chờ người dùng duyệt xóa (từ vòng 3): sân bay VCL đã tắt, autosave #99.

### 9. MANUAL

Gõ Telex/VNI trong RichText, kéo-thả khối bằng chuột, Safari/iOS, Rich Results Test, PageSpeed Insights thật.

GATE: PASS
