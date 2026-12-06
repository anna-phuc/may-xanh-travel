# SECURITY-AUDIT – Mây Xanh Travel (may-xanh-travel)

Ngày rà: 2026-12-05 · Người rà: Senior Security Reviewer (chỉ đọc, không sửa code, không POST)
Phạm vi: code tự viết `wp-content/plugins/mxt-booking/` gồm `includes/` (40 tệp), `assets/js/`, `templates/`, `tests/`, `mxt-booking.php`, cùng `wp-content/themes/mxt-child/`. Thư mục `vendor/` (thư viện bên thứ ba) chỉ được xét về việc nó lộ ra web.
Chuẩn đối chiếu: `plan/builder-lessons.md` (RV-201/202/203, QC-LK-005) và PLAN.md (mục 3 quy tắc bảo mật, T11, T13–T18, T23).
Kiểm động: khoảng 45 request GET tới http://localhost:8885 (không POST, không tạo đặt chỗ). Sau khi kiểm, `debug.log` không có dòng mới.

## Tóm tắt

Lõi đặt vé được viết cẩn thận, các điểm chính đều đạt:
- **Dữ liệu và SQL:** mọi SQL qua `prepare`, `LIKE` có `esc_like`, ORDER BY theo whitelist.
- **Ghế:** trừ ghế nguyên tử (`UPDATE … WHERE seats >= n`). Chuyển trạng thái giữ chỗ và đặt chỗ đều dùng compare-and-set nên ghế không âm và không trả hai lần.
- **Giá:** giá luôn tính lại ở server từ DB, và checkout so tổng WooCommerce với báo giá của plugin. Store API và `add-to-cart` bị chặn.
- **Truy cập dữ liệu đặt chỗ:**
  - Trang `/xac-nhan/` dùng HMAC 128 bit với `hash_equals`; sai chữ ký trả 404 kèm `no-store`.
  - Tra cứu đặt chỗ có nonce, rate limit đặt trước bước tìm mã, sai mã hay sai email đều trả cùng một câu, và tên hành khách được che.
- **Quản trị:** mọi hành động có nonce và `manage_options`. CSV có chống chèn công thức.
- **PDF:** Dompdf tắt remote/PHP/JS và có `chroot`.
- **Email:** chỉ gửi khi đặt chỗ đã `confirmed`.

Có **2 mục Medium**:
- SEC-MXT-01: lộ tên đăng nhập quản trị (lỗi đã biết, đã xác nhận lại).
- SEC-MXT-02: giữ ghế hàng loạt 24 giờ qua kênh chuyển khoản. Đây là lỗi logic, làm tê liệt nghiệp vụ bán vé.

Ngoài ra có 6 mục Low.

| Mức | Số mục |
| --- | --- |
| Critical | 0 |
| High | 0 |
| Medium | 2 |
| Low | 6 |

## Bảng phát hiện

| Mã | Mức | File:dòng | Vấn đề và kịch bản khai thác | Cách sửa cụ thể cho Builder |
| --- | --- | --- | --- | --- |
| SEC-MXT-01 | Medium | `plugins/mxt-booking/mxt-booking.php:25-89` (không có module chặn trang tác giả); `includes/seo.php:131-136, 168-169` | **Lộ tên đăng nhập quản trị.** Đã xác nhận bằng curl: `GET /?author=1` trả **200**, HTML chứa 3 link `/author/mxt-owner/`. `GET /author/mxt-owner/` trả **200**, dù user 1 có 0 bài công khai. `display_name` đã đổi thành "Ban điều hành Mây Xanh" nhưng slug vẫn trùng login. Riêng users sitemap đã đúng: chỉ còn `quang-minh` và `thu-ha` (`seo.php:489-493`). Kẻ tấn công biết login thì chỉ còn phải dò mật khẩu qua `wp-login.php`/`xmlrpc.php`. Điều này vi phạm luật CLAUDE.md. | 1) Tạo `includes/author-privacy.php`, chép logic của `sites/xe-dich-journal/wp-content/plugins/xdj-core/includes/author-privacy.php` và đổi prefix thành `mxt_core_author_post_types()` (trả `array( 'post', 'page' )`) / `mxt_core_author_archive_404()`. Hàm gắn vào `template_redirect` ưu tiên 1. Khi có `?author=` trong query string hoặc user có 0 bài công khai thì: `set_404()`, `status_header( 404 )`, `nocache_headers()`, `remove_action( 'template_redirect', 'redirect_canonical' )`. 2) Thêm `require_once MXT_BOOKING_DIR . 'includes/author-privacy.php';` vào `mxt-booking.php`. 3) Ghi STATUS để người dùng tự đổi `user_nicename` của admin cho khác login. 4) Kiểm lại: `/?author=1` → 404, không còn chuỗi `mxt-owner`; `/author/mxt-owner/` → 404; `/author/quang-minh/` → 200. Xóa cache WP Super Cache trước khi kiểm. |
| SEC-MXT-02 | Medium | `includes/passenger-form.php:17-21, 646, 670-675`; `includes/class-mxt-woo-bridge.php:564-569`; `includes/booking-finalize.php:17, 380-396` | **Giữ ghế hàng loạt (seat spinning) qua chuyển khoản.** Mỗi IP được tạo 5 lượt giữ chỗ hợp lệ trong 10 phút, mỗi lượt tới 9 ghế (`MAX_PAX`). Khi đơn chọn BACS (đang bật) chuyển sang `on-hold`, `mxt_booking_await_transfer()` **gia hạn giữ ghế 24 giờ** mà không giới hạn theo email, IP hay chuyến bay. Kịch bản: một script trên 1 IP đặt 5 × 9 = 45 ghế mỗi 10 phút rồi chọn chuyển khoản. Chuyến HAN→SGN có 120 ghế phổ thông, 24 ghế Phổ thông đặc biệt, 12 ghế thương gia (`/wp-json/mxt/v1/search` cho thấy `seats_left` 120/24/12). Vì vậy chuyến hết vé sau khoảng 30 phút và bị khóa 24 giờ. Đổi IP thì khóa được cả lịch bay. Trên bản demo, cổng sandbox xác nhận ngay mà không cần tiền, nên còn "mua hết" vĩnh viễn được. Cổng sandbox tự tắt ở production, nhưng nhánh BACS thì vẫn còn. | **Bắt buộc ít nhất (a) và (b):** (a) Giới hạn đặt chỗ chưa thanh toán: trong `mxt_core_handle_passengers()`, trước bước 7, từ chối khi IP băm đã có ≥ 2 đặt chỗ `pending`, hoặc email liên hệ đã có ≥ 2 đặt chỗ `pending` còn hạn. Viết thêm hàm repository `count_pending_by_email( $email )` dùng `$wpdb->prepare`. Có thể thêm cột `ip_hash CHAR(24)` vào `mxt_bookings` (`Mxt_DB` tăng version) để đếm theo IP; chỉ lưu giá trị băm, không lưu IP thô. (b) Gia hạn chuyển khoản có điều kiện: trong `mxt_booking_await_transfer()` chỉ gia hạn khi email/IP băm có tối đa 1 đơn chuyển khoản đang chờ, và tổng ghế đang giữ cho chuyển khoản trên chuyến-ngày ≤ 20 % sức chứa. Vượt mức thì trả `''`: đơn vẫn `on-hold` nhưng ghế hết hạn sau 15 phút như thường, và có ghi chú đơn. Giảm `MXT_TRANSFER_HOLD_SECONDS` xuống 2–6 giờ (lọc được qua `mxt_transfer_hold_seconds`). (c) Nên làm thêm: tăng cửa sổ `pax_ok` lên 3 lượt/giờ/IP; Builder tự viết test PHPUnit cho trần ghế chuyển khoản (thuộc logic thuần ở `Mxt_Seat_Service`). |
| SEC-MXT-03 | Low | `plugins/mxt-booking/vendor/` (phpunit, sebastian/*, nikic/php-parser, myclabs, phar-io… từ `require-dev` trong `composer.json:10-11`); `tests/*.php`; `.phpunit.cache/`; `composer.lock`; `phpunit.xml.dist`; các tệp lớp thiếu chặn ABSPATH `includes/class-mxt-pricing.php`, `class-mxt-booking-ref.php`, `class-mxt-seat-service.php`, `interface-mxt-seat-repository.php` | **Tệp phát triển bị lộ ra web, kèm lộ đường dẫn tuyệt đối.** Đã kiểm: `GET …/mxt-booking/tests/PricingTest.php`, `tests/support/class-mxt-memory-seat-repository.php`, `vendor/phpunit/phpunit/src/Framework/TestCase.php` đều trả 200 với **PHP Fatal error có đường dẫn tuyệt đối của máy**. `composer.lock` và `vendor/bin/phpunit` tải được (lộ phiên bản thư viện). Trên hosting có `display_errors` tắt thì chỉ còn lộ phiên bản. Dev dependencies trong thư mục web là bề mặt tấn công thừa; các bản PHPUnit cũ từng có RCE `eval-stdin.php`. Bản 11 hiện tại không có lỗi đó. | 1) Đóng gói bằng `composer install --no-dev --optimize-autoloader` để `vendor/` chỉ còn dompdf và phụ thuộc của nó. Chạy test bằng một bản `vendor` dev đặt ngoài plugin, hoặc cài dev xong thì cài lại `--no-dev`. 2) Chuyển `tests/`, `phpunit.xml.dist`, `.phpunit.cache/` ra ngoài thư mục plugin (ví dụ `sites/may-xanh-travel/tests/mxt-booking/`), hoặc ít nhất thêm `if ( 'cli' !== PHP_SAPI ) { exit; }` đầu `tests/bootstrap.php` và từng `*Test.php`. 3) Các tệp lớp thuần thêm `defined( 'ABSPATH' ) \|\| defined( 'MXT_TESTING' ) \|\| exit;`; `tests/bootstrap.php` định nghĩa `MXT_TESTING`. 4) RELEASE.md nhắc người dùng đặt luật 403 cho `wp-content/plugins/*/(vendor\|tests)/`, `composer.(json\|lock)`, `phpunit.xml*`, và tắt `display_errors` trên production. |
| SEC-MXT-04 | Low | `includes/form-newsletter.php:62-64`; `includes/forms.php:284` | **Dò được email nào đã đăng ký bản tin.** Email đã có thì trả `mxt_status=exists` ("Bạn đã trong danh sách…"), email mới thì trả `sent`. Rate limit 5 lần/10 phút/IP làm việc dò chậm lại nhưng không chặn được. Mộc đã sửa đúng lỗi này (RV-209). | Ở nhánh đã có, gọi `mxt_form_redirect( 'newsletter', 'sent' )` (không tạo bản ghi thứ hai, không gửi mail). Bỏ trạng thái `exists` khỏi `mxt_form_messages()`. |
| SEC-MXT-05 | Low | `includes/confirmation.php:32-46, 205, 229`; `includes/booking-finalize.php:239-253` | **Liên kết `/xac-nhan/` không bao giờ hết hạn.** Token là `HMAC(ref)` không gắn thời hạn. Ai có link (email bị chuyển tiếp, lịch sử trình duyệt, ảnh chụp màn hình) đều xem được vĩnh viễn họ tên đầy đủ, **ngày sinh** của mọi hành khách và email liên hệ, và tải được vé PDF. | Ký kèm hạn: thêm tham số `h` (unix time) bằng ngày bay cuối + 30 ngày, và `t = mxt_sign( 'ref', $ref . '\|' . $h )`. Kiểm `time() <= $h` trong `mxt_confirmation_booking()`; hết hạn thì hiện thông báo chung kèm link tra cứu. Có thể che ngày sinh trên trang (`dd/mm/****`); PDF vẫn giữ đầy đủ. |
| SEC-MXT-06 | Low | `includes/class-mxt-woo-bridge.php:133-163, 171-197, 514-540` | **Một đặt chỗ có thể sinh nhiều đơn.** `maybe_add_from_link()` chỉ kiểm `mxt_booking_hold_valid()`, không kiểm `order_id`. Đặt chỗ chuyển khoản (`on-hold`, còn giữ ghế 24 giờ) mở lại link "Tiếp tục thanh toán" thì được bỏ vào giỏ lần nữa và tạo đơn thứ hai. `order_created()` ghi đè `order_id`, nên đơn cũ thành mồ côi ở `on-hold`: cron và nút huỷ của quản trị không còn huỷ nó. Với cổng thật, khách có thể bị thu tiền hai lần. | Trong `maybe_add_from_link()`: nếu `$booking['order_id']` trỏ tới đơn chưa ở `cancelled/failed/refunded` thì `wp_safe_redirect( $order->get_checkout_payment_url() )` (khi đơn `pending`), hoặc chuyển tới `mxt_booking_view_url()`. Không đưa vào giỏ lần nữa. Trong `order_created()`: nếu đặt chỗ đã gắn đơn khác còn hiệu lực thì `$order->update_status( 'cancelled', … )` và không ghi đè. |
| SEC-MXT-07 | Low | `includes/seo.php:437-446` | Trang luồng đặt vé (`/hanh-khach/`, `/tim-chuyen/`, `/thanh-toan/`) chỉ đặt `DONOTCACHEPAGE` và `X-Robots-Tag`, **không gửi `Cache-Control`**. Đã kiểm: `/hanh-khach/` không có header này. Trang này hiển thị lại dữ liệu cá nhân (họ tên, ngày sinh, SĐT, email) khi có `mxt_token` sau lỗi validate. Trên hosting có CDN hoặc proxy, dữ liệu này có thể bị lưu cache. `/xac-nhan/` và `/tra-cuu-dat-cho/` đã có `no-store`. | Trong `mxt_seo_no_cache_app_pages()` gọi thêm `nocache_headers();`. Có thể thêm `header( 'Referrer-Policy: same-origin' );`. |
| SEC-MXT-08 | Low | Toàn site (core): `GET /xmlrpc.php` → 405 "accepts POST requests only", tức XML-RPC đang bật | Cho phép thử nhiều mật khẩu trong một request (`system.multicall`). Rủi ro này đi cùng SEC-MXT-01. | Trong `mxt-booking` thêm `add_filter( 'xmlrpc_enabled', '__return_false' );` và `add_filter( 'xmlrpc_methods', static fn() => array() );`. RELEASE.md nhắc người dùng chặn `xmlrpc.php` trên hosting. |

Ghi chú nhỏ (không xếp mục): `includes/lookup.php:408` gọi `sanitize_key( $_SERVER['REQUEST_METHOD'] )` mà thiếu `wp_unslash`. Vô hại nhưng PHPCS sẽ báo.

## Đã kiểm, không có vấn đề

- **Input (RV-201):** `mxt_input_string()` kiểm `is_string` rồi mới `wp_unslash`, sanitize và cắt độ dài (`helpers.php:267-273`). REST `mxt/v1` khai báo `args` với `validate_callback` kiểm kiểu trước (`rest.php:36-290`, `lookup.php:213-229`). Thử thực tế: `search?from[]=`, `airline[a]=`, `fares?date[]=`, `form-token?form[]=` đều trả **400**. `/hanh-khach/?mxt_sel[]=…`, `/tim-chuyen/?from[]=…`, `/xac-nhan/?ma[]=…`, `/lien-he/?mxt_token[]=…` trả 200/404 sạch. `/thanh-toan/?mxt_b[]=1` trả 303. debug.log không có dòng mới.
- **Output:** mọi HTML dựng bằng `esc_html/esc_attr/esc_url`; SVG sprite qua `wp_kses( mxt_svg_kses() )`. Email HTML escape từng giá trị (`emails.php:115-149`). Template PDF escape (`templates/ticket.php`), và Dompdf đặt `isRemoteEnabled/isPhpEnabled/isJavascriptEnabled = false`, `chroot` là thư mục plugin (`class-mxt-ticket-pdf.php`). Bảng quản trị escape từng cột (`class-mxt-bookings-table.php:170-278`). JSON-LD dùng `JSON_HEX_TAG` (`seo.php:409-412`). JS `results.js` qua `esc()` cho mọi giá trị server. Thử XSS phản xạ ở `?s=` và `/tim-chuyen/?date=` thì mọi chỗ đều đã escape.
- **SQL:** toàn bộ `class-mxt-repository.php` dùng `$wpdb->prepare`. Tên cột ghế lấy từ hằng `SEAT_COLUMNS`. `LIKE` qua `esc_like` (dòng 639). ORDER BY và chiều sắp xếp theo whitelist (dòng 661-662). `IN` dùng placeholder `%d` (dòng 721-722).
- **CSRF/quyền:**
  - Menu và hành động quản trị dùng `manage_options` cùng `check_admin_referer` riêng theo hành động và id (`admin-bookings.php:151-160`); CSV (`csv-export.php:134-135`); sửa giá/ghế (`admin-flights.php:173-179`). Gọi không có quyền → 400/403.
  - Meta box chuyến bay kiểm nonce và `edit_post`. Term hãng kiểm `manage_options`.
  - `permission_callback`: `/search` và `/fares` công khai có chủ đích (dữ liệu chuyến giả lập, chỉ đọc); `/form-token` chỉ trả token; `/lookup` bắt buộc nonce `wp_rest`, thiếu thì 403/404.
- **Truy cập dữ liệu đặt chỗ (IDOR):**
  - `/xac-nhan/` cần `t = HMAC(ref)` 32 hex và so bằng `hash_equals`. Sai thì 404, kèm `no-store`, `noindex`, `Referrer-Policy: same-origin` (đã kiểm header).
  - Vé PDF chỉ tải khi `confirmed`, được stream thẳng (không ghi ra đĩa), tên tệp lọc `[A-Z0-9]`.
  - Màn giữ chỗ và link thanh toán ký `HMAC(id|created_at)`.
  - Tra cứu: rate limit 5 lần/10 phút trên IP băm, đếm cả lần sai và đặt trước khi tìm mã. Sai mã hay sai email đều 1 truy vấn, 1 `hash_equals`, cùng HTTP 404 và cùng câu. Tên được che `N** V** A`, kết quả không có giá, SĐT hay email. Trang tra cứu có `DONOTCACHEPAGE` và `no-store`.
  - Mã đặt chỗ là 6 ký tự từ bảng 32 ký tự (`random_int`), cột UNIQUE.
  - CPT `mxt_inquiry` và `mxt_flight` không public, không REST, không sitemap; cap map về `manage_options`; inquiry có `create_posts = do_not_allow` (`post-types.php:83-139`, `inquiries.php:32-63`). `/wp-json/wp/v2/types/mxt_inquiry` → 401.
- **Logic giá và ghế:**
  - Giá luôn lấy từ DB qua `Mxt_Pricing`. `set_prices()` ghi đè giá giỏ, và `validate_checkout()` so `grand_total` với tổng WooCommerce (`class-mxt-woo-bridge.php:298-307, 450-462`).
  - Giỏ chỉ nhận qua link ký HMAC. `woocommerce_add_to_cart_validation` chặn mọi đường thêm khác. Store API `/wc/store/*` bị gỡ (đã kiểm 404).
  - Coupon chỉ nhận mã trong `PROMOS`, loại `fixed_cart` và đúng số tiền; tổng không âm.
  - Số khách tối đa 9, em bé không vượt người lớn, tuổi kiểm phía server.
  - Trừ ghế nguyên tử, chuyển trạng thái bằng compare-and-set, release/expire không cộng ghế hai lần (`class-mxt-seat-service.php`, `class-mxt-repository.php:210-226, 308-318`). Cron dọn giữ chỗ hết hạn.
  - Cổng sandbox tự tắt khi môi trường là `production`.
- **Form spam (QC-LK-005, RV-202):**
  - Thứ tự xử lý là nonce → honeypot (mảng cũng coi là bot) → token thời gian HMAC (≥ 3 s, ≤ 2 giờ) → rate limit → validate → ghi (`forms.php:169-226`, `passenger-form.php:620-692`).
  - Token lấy qua REST `no-store` (đã kiểm header). Form hành khách in token sẵn trong HTML nhưng trang đó không cache.
  - IP chỉ lấy từ `REMOTE_ADDR` rồi `FILTER_VALIDATE_IP`, gom IPv6 theo /64, băm HMAC; không lưu IP thô.
  - Flash lưu tối đa 10 phút, tối đa 8 KB, đọc một lần, khóa ngẫu nhiên 20 ký tự.
  - PRG qua `wp_validate_redirect` + `wp_safe_redirect`.
  - Email form chỉ gửi tới `admin_email`; subject qua `sanitize_text_field`; Reply-To qua `is_email`. Email cho khách chỉ gửi khi `confirmed`. Email gốc của WooCommerce đã tắt.
- **Xuất tĩnh và cache:** `wpsc-static-export.php:20` chỉ tin header khi môi trường `local`; `wpp_is_static_export()` của mu-plugin cũng kiểm `local`. Cấu hình WP Super Cache loại các URI luồng đặt vé và `wp-json`, và `wp_cache_no_cache_for_get = 1`. Bản tĩnh không in URL endpoint token.
- **Lộ thông tin khác:** không có `var_dump/print_r/error_log` trong code chạy. Không có khóa hoặc secret hard-code (QR và tài khoản BACS là mẫu, ghi rõ "demo"). Không có đường dẫn tuyệt đối trong code. `DISALLOW_FILE_EDIT = 1`. `/wp-json/wp/v2/users` chỉ trả 2 tác giả hư cấu, `/users/1` → 401. `/wp-content/debug.log` → 403.
- **File/include:** mọi tệp chạy trong WordPress có `defined( 'ABSPATH' ) || exit;` (ngoại lệ ghi ở SEC-MXT-03). `include` và `require` dùng đường dẫn cố định. Tên icon lấy từ hằng `MXT_ICONS`. Plugin không nhận upload và không ghi tệp theo input.

GATE: CHANGES_REQUESTED – 2
