# Mây Xanh Travel

Website đại lý vé máy bay nội địa (tiếng Việt, VND) dựng trên WordPress: theme cha Kadence + child theme `mxt-child`,
toàn bộ nghiệp vụ đặt vé trong plugin tự viết `mxt-booking`. Portfolio demo — vé không có giá trị sử dụng.
Ba hãng bay là hư cấu (Sao Mai Air, Lam Sơn Airlines, Biển Xanh Jet); dữ liệu chuyến bay là dữ liệu giả lập.

- URL local: http://localhost:8885
- Nền tảng: WordPress 7.x, PHP 8.2 (bản có sẵn trong ứng dụng LocalWP), SQLite (plugin SQLite Database Integration),
  Kadence (theme cha), WooCommerce 11 chỉ làm lớp giỏ + thanh toán. Không Docker, không MySQL, không Git trong quy trình dựng.
- Prefix `mxt_`, text domain `mxt`, locale `vi`, múi giờ `Asia/Ho_Chi_Minh`. Bình luận tắt toàn site.
- Tác giả bài viết là nhân vật hư cấu (Quang Minh, Thu Hà); tài khoản quản trị không đứng tên nội dung công khai.

## Demo

- Bản tĩnh (Vercel, giao diện + nội dung; form liên hệ, bản tin và tra cứu là bản demo: kiểm tra và báo đã gửi nhưng không gửi hay lưu gì): https://may-xanh-travel.vercel.app/
- Luồng đầy đủ (tìm chuyến → hành khách → thanh toán sandbox → xác nhận + vé PDF → tra cứu → admin) chạy ở bản WordPress trên máy: xem mục *Run it locally* trong [README của repo](../../README.md).
- Case study 1 trang: [`docs/CASE-STUDY.md`](docs/CASE-STUDY.md)

## Ảnh chụp

Chụp từ bản WordPress đầy đủ ở local (Chrome, 2026-12-05, dữ liệu seed). Ảnh trang quản trị và luồng thanh toán xem trong video.

| Trang chủ – desktop 1280 | Trang chủ – mobile 375 |
| --- | --- |
| ![Trang chủ desktop](docs/screenshots/home-desktop.jpg) | ![Trang chủ mobile](docs/screenshots/home-mobile.jpg) |

| Kết quả tìm chuyến HAN → SGN, 2 NL + 1 TE + 1 EB – desktop | Kết quả – mobile 375 |
| --- | --- |
| ![Kết quả tìm chuyến desktop](docs/screenshots/results-desktop.jpg) | ![Kết quả tìm chuyến mobile](docs/screenshots/results-mobile.jpg) |

| Form hành khách – mobile 375 | Tra cứu đặt chỗ – desktop |
| --- | --- |
| ![Form hành khách mobile](docs/screenshots/passengers-mobile.jpg) | ![Tra cứu đặt chỗ](docs/screenshots/lookup-desktop.jpg) |

## Cấu trúc

```
sites/may-xanh-travel/
  wp-content/themes/mxt-child/      child theme của Kadence (template, CSS/JS, font tự host, favicon SVG)
  wp-content/plugins/mxt-booking/   nghiệp vụ: chuyến bay, tìm chuyến, giữ chỗ, giá, đặt chỗ, email, PDF, admin, form, SEO
    includes/  assets/  blocks/ (khối "Mây Xanh", block.json)  data/  templates/  languages/ (mxt.pot)
    patterns-archived/ (pattern cũ, không nạp)  vendor/ (Dompdf, không commit)
  dev/mxt-booking-tests/            PHPUnit + composer.json/lock của plugin – NGOÀI thư mục plugin, không deploy (SEC-MXT-03)
  seed/setup.sh                     cấu hình (theme, plugin, ngôn ngữ, múi giờ, permalink, WooCommerce, 4 plugin vận hành)
  seed/seed.sh                      nội dung mẫu (chuyến bay, lịch 60 ngày, trang, bài, menu, ảnh, lớp WooCommerce)
  composer.json, phpcs.xml.dist     PHP_CodeSniffer + WordPress Coding Standards (chỉ dùng khi phát triển)
  handoff/                          PLAN, design, BUILD-LOG, QC-REPORT, REVIEW, RELEASE, STATUS
runtime/may-xanh-travel/            bản cài WordPress (không sửa tay; theme/plugin tự viết được symlink vào)
```

## Cài từ đầu

Chạy từ thư mục gốc dự án (thư mục chứa `scripts/` và `sites/`):

1. Cài ứng dụng LocalWP (chỉ dùng PHP 8.2, `wp-cli.phar` và `composer.phar` đi kèm).
2. Tạo bản cài WordPress, tài khoản quản trị và symlink:

   ```bash
   bash scripts/setup-site.sh may-xanh-travel
   ```

   Tài khoản quản trị (tên đăng nhập không phải `admin`) được lưu trong `sites/may-xanh-travel/.env` – không commit.
3. Chạy server trong một tab terminal riêng (để chạy suốt):

   ```bash
   bash scripts/serve.sh may-xanh-travel
   ```

4. Cài Dompdf cho plugin (bắt buộc: thiếu bước này thì `/xac-nhan/?tai=pdf` lỗi 500 và email xác nhận không kèm vé PDF).
   `vendor/` của plugin nằm trong `.gitignore` nên bản clone không có sẵn. Cài bằng `composer.json`/`composer.lock` ở
   `dev/mxt-booking-tests/` với `--no-dev` (chỉ Dompdf và 4 thư viện nó cần, không có PHPUnit):

   ```bash
   source scripts/env.sh
   cd sites/may-xanh-travel/dev/mxt-booking-tests
   COMPOSER_VENDOR_DIR=../../wp-content/plugins/mxt-booking/vendor \
     "$WPP_PHP" /Applications/Local.app/Contents/Resources/extraResources/bin/composer/composer.phar install --no-dev
   cd ../../../..
   ls sites/may-xanh-travel/wp-content/plugins/mxt-booking/vendor/dompdf   # phải thấy dompdf  php-font-lib  php-svg-lib
   ```

   `COMPOSER_VENDOR_DIR` tính từ thư mục chứa `composer.json` (đường dẫn trên trỏ tới `wp-content/plugins/mxt-booking/vendor`).
   Composer sinh `vendor/autoload.php` của nó, thay bản `autoload.php` tối giản dùng khi phát triển; plugin chỉ
   `require` tệp này nên cả hai đều chạy được. Không cần `composer install` thường ở đây trừ khi muốn chạy PHPUnit
   (xem "Công cụ phát triển").
5. Cấu hình site rồi nạp nội dung (chạy lại nhiều lần không nhân đôi dữ liệu):

   ```bash
   bash sites/may-xanh-travel/seed/setup.sh
   bash sites/may-xanh-travel/seed/seed.sh
   ```

   `setup.sh`: theme Kadence + `mxt-child`, plugin `mxt-booking` (tạo 3 bảng tùy chỉnh), WooCommerce (VND, trang
   `/gio-hang/`, `/thanh-toan/`, `/tai-khoan/`, chỉ họ tên + SĐT + email), ngôn ngữ `vi`, permalink `/%postname%/`,
   `DISALLOW_FILE_EDIT`, bước 10 bật + cấu hình `updraftplus`, `two-factor`, `limit-login-attempts-reloaded`, `wp-super-cache`
   (plugin phải đã được cài từ wordpress.org; bước này không cài, không xóa).
   `seed.sh`: 82 chuyến bay mẫu (`data/`), lịch bay 60 ngày tới (cron hằng ngày kéo dài thêm), 3 hãng bay, trang luồng
   đặt vé, trang nội dung, Cẩm nang + 4 bài, 2 menu, ảnh từ `seed/images/`, sản phẩm ẩn "Đặt chỗ máy bay" và mã `BAYDI50K`.
6. Kiểm nhanh: `curl -s -o /dev/null -w "%{http_code}" http://localhost:8885/` → `200`; `bash qa/scripts/check-php-log.sh may-xanh-travel` → PASS.

WP-CLI: `bash scripts/wp.sh may-xanh-travel <lệnh wp>`. Email không gửi ra ngoài, được ghi vào `runtime/mail/may-xanh-travel/`.
Lệnh riêng của plugin: `wp mxt generate-schedule [--days=60]`, `wp mxt schedule-stats`, `wp mxt seed-flights <file.json>`.

## Công cụ phát triển

- **PHPCS (WordPress Coding Standards 3):** trong `sites/may-xanh-travel/`:
  `"$WPP_PHP" /Applications/Local.app/Contents/Resources/extraResources/bin/composer/composer.phar install` (một lần), rồi
  `"$WPP_PHP" vendor/bin/phpcs` → 0 lỗi, 0 cảnh báo (`source scripts/env.sh` để có `$WPP_PHP`). Quét `mxt-child` + `mxt-booking`,
  rule `WordPress` + `PHPCompatibilityWP`, text domain `mxt`, prefix `mxt_`/`Mxt_`/`MXT_`; bỏ qua `vendor/` và `dev/`
  (test theo quy ước PHPUnit). Ngoại lệ có lý do ghi trong `phpcs.xml.dist`.
- **PHPUnit 11.5:** trong `dev/mxt-booking-tests/` (chuyển ra khỏi plugin ở QC r1 / SEC-MXT-03 để không bị deploy cùng plugin):
  `"$WPP_PHP" vendor/bin/phpunit` → 88 test (tính giá, quy tắc giá cấu hình được, giữ/trả ghế, mã đặt chỗ, giới hạn giữ chỗ chưa thanh toán, mã ưu đãi).
  Máy không có composer: `"$WPP_PHP" tests/run.php` (runner tối giản đi kèm).
- `vendor/` (site, plugin, dev) nằm trong `.gitignore`. Plugin chỉ cần Dompdf để xuất vé PDF; cài cả khi chạy local
  lẫn khi deploy theo bước 4 của "Cài từ đầu" (`COMPOSER_VENDOR_DIR=../../wp-content/plugins/mxt-booking/vendor … install --no-dev`,
  chạy trong `sites/may-xanh-travel/dev/mxt-booking-tests/`). Không upload `dev/`, `composer.*`, `phpunit.xml*` lên hosting.

## Kiểm tay tổng tiền (S5-AC1)

Công thức (PLAN mục 3, giá trị mặc định – đổi được ở Mây Xanh → Cài đặt website → Giá & chính sách): người lớn = giá
nền P; trẻ em (2–11 tuổi) = 75% P, em bé (< 2 tuổi) = 10% P, làm tròn LÊN tới 1.000 ₫;
thuế phí 450.000 ₫ mỗi khách mỗi chiều (kể cả em bé); khứ hồi = tổng hai chiều; `BAYDI50K` trừ 50.000 ₫ mỗi đặt chỗ.
Số liệu thật của dữ liệu seed, 2 người lớn + 1 trẻ em + 1 em bé, hạng Phổ thông:

| Ca | Chuyến (giá nền) | Tính tay | Tổng |
| --- | --- | --- | --- |
| 1. Một chiều HAN → SGN 20/12/2026 | SM101 06:15, P = 1.450.000 | vé 2 × 1.450.000 + ⌈1.087.500⌉ 1.088.000 + 145.000 = 4.133.000; thuế 4 × 450.000 = 1.800.000 | **5.933.000 ₫** |
| 2. Khứ hồi, về SGN → HAN 23/12/2026 | + LS203 06:45, P = 1.240.000 | chiều về: 2.480.000 + 930.000 + 124.000 = 3.534.000 + thuế 1.800.000 = 5.334.000; 5.933.000 + 5.334.000 | **11.267.000 ₫** |
| 3. Như ca 2 + mã `BAYDI50K` | | 11.267.000 − 50.000 | **11.217.000 ₫** |

Đã đối chiếu: trang kết quả và `GET /wp-json/mxt/v1/search` hiện 5.933.000 ₫ (ca 1) và 5.334.000 ₫ (chiều về ca 2);
`Mxt_Pricing::quote()` cho đúng 5.933.000 / 11.267.000 / 11.217.000. Ví dụ của PLAN (P = 1.500.000 và 1.800.000 →
6.075.000 / 13.005.000 / 12.955.000 ₫) nằm trong PHPUnit (`dev/mxt-booking-tests/tests/PricingTest.php`). Giá nền thay đổi theo ngày, nên khi kiểm
lại hãy lấy P ở cột "base" của API search rồi tính như trên.

## Thanh toán

Chỉ có cổng thử nghiệm (sandbox) và chuyển khoản với mã VietQR mẫu; không thu tiền thật, không dùng khóa API thật.
WooCommerce chỉ là lớp giỏ + thanh toán (không có cửa hàng/sản phẩm công khai); cấu hình nằm trong
`seed/setup.sh` (bước 9) và `seed/woo.php` (chạy từ `seed/seed.sh`).

- **Thanh toán thử (sandbox)** – cổng tự viết `mxt_sandbox` (`mxt-booking/includes/class-mxt-gateway-sandbox.php`):
  không gọi mạng, không thu tiền, đơn chuyển `processing` ngay → đặt chỗ `Đã xác nhận`, email + vé PDF.
  Cổng tự ẩn khi `wp_get_environment_type()` là `production` (bộ lọc `mxt_environment_type`); mọi môi trường khác
  (`local`, `development`, `staging`) đều bật cổng này – chấp nhận được vì vé demo không có giá trị. Nếu một ngày site
  dùng cổng thanh toán thật, đặt `WP_ENVIRONMENT_TYPE` = `production` để ẩn cổng thử.
- **Chuyển khoản VietQR (mẫu)** – cổng `bacs` có sẵn của WooCommerce, tài khoản và mã QR đều là MẪU
  (`assets/img/vietqr-sample.svg`, không quét được). Đơn `on-hold`, đặt chỗ `Chờ thanh toán`, giữ ghế tối đa 4 giờ
  (bộ lọc `mxt_transfer_hold_seconds`); KHÔNG gửi email xác nhận cho tới khi quản trị đổi đơn sang "Đang xử lý".
- Mã giảm giá demo: `BAYDI50K` (giảm 50.000 ₫ mỗi đặt chỗ).

### Stripe test mode (tùy chọn, người dùng tự làm – không cài sẵn)

Site không cài Stripe và không chứa khóa nào. Muốn thử thẻ quốc tế ở chế độ test:

1. Tự tạo tài khoản Stripe, bật **Test mode**, lấy cặp khóa `pk_test_…` / `sk_test_…` (không bao giờ dùng khóa `live`).
2. Ghi khóa vào `sites/may-xanh-travel/.env` (file không commit), ví dụ `STRIPE_TEST_PK=…`, `STRIPE_TEST_SK=…`.
3. Cài plugin miễn phí từ wordpress.org: `bash scripts/wp.sh may-xanh-travel plugin install woocommerce-gateway-stripe --activate`.
4. WooCommerce → Cài đặt → Thanh toán → Stripe: bật "Test mode", dán khóa test, lưu. Thẻ thử: `4242 4242 4242 4242`,
   hạn bất kỳ trong tương lai, CVC bất kỳ.
5. Ghi chú "Thẻ quốc tế (Stripe, chế độ test) – chưa cấu hình khóa test nên tạm tắt" ở trang thanh toán tự ẩn khi cổng
   `stripe` khả dụng (`mxt_core_woo_before_submit` trong `mxt-booking/includes/woo-config.php`).
   Cổng Stripe đi qua cùng cầu nối `Mxt_Woo_Bridge`: đơn `processing` → đặt chỗ xác nhận + email; chưa được kiểm thử
   trong dự án vì không có khóa.

## Phần tự code

| Tính năng | Ở đâu |
| --- | --- |
| Dữ liệu: CPT `mxt_flight` (chuyến mẫu), `mxt_inquiry` (liên hệ/bản tin, riêng tư, chỉ `manage_options`), taxonomy `mxt_airline`; 3 bảng `wp_mxt_flight_days`, `wp_mxt_holds`, `wp_mxt_bookings` (dbDelta, không cú pháp riêng MySQL) | `mxt-booking/includes/post-types.php`, `inquiries.php`, `class-mxt-db.php`, `class-mxt-repository.php` |
| Lịch bay theo ngày (60 ngày, cron kéo dài), lệnh WP-CLI | `schedule-generator.php`, `cli.php` |
| Tính giá thuần PHP (không phụ thuộc WordPress), giữ/trả ghế nguyên tử, mã đặt chỗ 6 ký tự | `class-mxt-pricing.php`, `class-mxt-seat-service.php`, `class-mxt-booking-ref.php` |
| REST `mxt/v1`: `search` (GET, `no-store`), `lookup` (POST + nonce + rate limit), `form-token` (GET, `no-store`) | `rest.php`, `lookup.php` |
| Form tìm chuyến (combobox sân bay, date picker có bàn phím), trang kết quả (lọc/sắp xếp tại chỗ, dải 7 ngày, khứ hồi 2 bước, chạy được khi tắt JS) | `shortcodes.php`, `results-page.php`, `assets/js/search-form.js`, `datepicker.js`, `results.js` |
| Form hành khách (tuổi theo loại khách, hộp tóm tắt lỗi), giữ chỗ có đồng hồ (mặc định 15 phút, cấu hình được), xác nhận bằng liên kết ký HMAC | `passenger-form.php`, `class-mxt-booking-service.php`, `booking-finalize.php`, `confirmation.php` |
| Cầu nối WooCommerce (giá tính lại ở server, giỏ 1 đặt chỗ, trạng thái đơn ↔ đặt chỗ), cổng sandbox | `class-mxt-woo-bridge.php`, `woo-config.php`, `class-mxt-gateway-sandbox.php` |
| Email tiếng Việt (text + HTML) và vé PDF (Dompdf, font DejaVu Sans) | `emails.php`, `class-mxt-ticket-pdf.php`, `templates/ticket.php` |
| Trang quản trị "Mây Xanh": danh sách đặt chỗ, xác nhận chuyển khoản/hủy, lịch bay, xuất CSV (chống CSV injection) | `admin-bookings.php`, `admin-flights.php`, `csv-export.php` |
| Form liên hệ + bản tin một hàng: lưu `mxt_inquiry`, email báo quản trị (Reply-To), nonce riêng, honeypot, token thời gian qua REST (trang được cache vẫn đúng), rate limit 5 lần/10 phút/IP, PRG + số tham chiếu | `forms.php`, `form-contact.php`, `form-newsletter.php`, `assets/js/form-stamp.js` |
| SEO không plugin: title, meta description, canonical, Open Graph, JSON-LD `Organization` + `FAQPage` (trang chủ) + `Article` + `BreadcrumbList`, `noindex` + không cache cho trang luồng đặt vé, sitemap chỉ trang nội dung | `seo.php` |
| Hiệu năng: chỉ nạp CSS/JS ở trang cần, bỏ asset WooCommerce ngoài giỏ/thanh toán/tài khoản, CSS nhỏ in thẳng vào `<head>`, ảnh hero WebP + preload | `assets.php`, `ui.php`, `mxt-child/functions.php` |
| Giao diện: header dính, menu di động, trang chủ 7 khối, chuyển động nhỏ (reveal, nút lên đầu trang, parallax) tắt khi `prefers-reduced-motion` | `mxt-child/` (`front-page.php`, `template-parts/`, `assets/css/main.css`, `assets/js/motion.js`) |
| Sửa nội dung trong admin: trang "Cài đặt website" (Settings API: liên hệ, giá & chính sách, form, dải bản tin, SEO), 19 khối "Mây Xanh" sửa trực tiếp trên khung soạn thảo, màn hình Sân bay, tự sinh lịch khi lưu chuyến mẫu + nút "Sinh lịch ngay", ô SEO cho trang/bài, shortcode số liệu, mã khuyến mãi đọc từ coupon WooCommerce | `site-settings.php`, `rules.php`, `blocks.php`, `blocks-content.php`, `blocks/*/block.json`, `assets/js/blocks.js`, `patterns.php` (bộ lọc ảnh/section), `admin-airports.php`, `schedule-generator.php`, `seo-fields.php`, `promos.php` |

## Editing content in wp-admin (sửa nội dung trong wp-admin)

Chủ site sửa được mọi nội dung hiển thị chính mà không đụng code. Site có cache trang (WP Super Cache); lưu Cài đặt
website hoặc mã ưu đãi là cache tự xóa. Sửa trang mà trang ngoài chưa đổi thì vào **Cài đặt → WP Super Cache → Xóa cache**.

### Mây Xanh → Cài đặt website

| Nhóm | Ô | Dùng ở |
| --- | --- | --- |
| Liên hệ | tên thương hiệu, hotline (chữ hiển thị), số gọi `+84…`, email hỗ trợ, giờ làm việc, địa chỉ, câu thời gian phản hồi, đoạn giới thiệu ở footer | footer, trang Liên hệ, JSON-LD `Organization`, trang thanh toán, email, vé PDF |
| Giá & chính sách (BE-MXT-04) | thuế phí mỗi khách mỗi chiều (0–5.000.000 ₫), % giá trẻ em (0–100), % giá em bé (0–100), số khách tối đa mỗi đơn (1–9), thời gian giữ chỗ (5–60 phút), số đặt chỗ chờ thanh toán / IP, / email, số lượt giữ chỗ mỗi giờ | `Mxt_Pricing` (tính giá ở server, REST, giỏ WooCommerce), form tìm chuyến/hành khách, đồng hồ giữ chỗ, mọi chữ "15 phút", "450.000 ₫", "75%", "10%" |
| Form | chủ đề form liên hệ (mỗi dòng một chủ đề, 1–12 dòng), thông báo gửi thành công của form liên hệ và form bản tin | form liên hệ, form bản tin |
| Dải bản tin | tiêu đề, mô tả, ảnh nền (chọn trong Thư viện) | khối "Dải đăng ký nhận tin" ở trang chủ và trang Khuyến mãi |
| SEO | mô tả doanh nghiệp | JSON-LD `Organization` |

Giá trị ngoài khoảng hoặc sai định dạng (email, số gọi, số nguyên) thì giữ giá trị cũ và hiện thông báo lỗi. Ô bỏ trống
dùng mặc định. Mặc định = số liệu PLAN (450.000 ₫, 75%, 10%, 9 khách, 15 phút), nên 3 ca tổng tiền ở mục "Kiểm tay
tổng tiền" không đổi khi chưa sửa gì.

**Mã số liệu** gõ được trong mọi trang/bài, chữ của khối "Mây Xanh", ô Mô tả SEO và đoạn tóm tắt trang:

| Mã | In ra (mặc định) |
| --- | --- |
| `[mxt_hold]` | thời gian giữ chỗ, "15 phút" |
| `[mxt_tax]` | thuế phí mỗi khách, "450.000 ₫" |
| `[mxt_child_pct]`, `[mxt_infant_pct]` | "75%", "10%" |
| `[mxt_max_pax]` | "9" |
| `[mxt_phone]`, `[mxt_phone link="0"]` | hotline có liên kết `tel:` (`link="0"`: chỉ chữ) |
| `[mxt_email]`, `[mxt_email link="0"]` | email hỗ trợ có liên kết `mailto:` |
| `[mxt_hours]`, `[mxt_address]` | giờ làm việc, địa chỉ |
| `[mxt_contact_info]` | 4 thẻ liên hệ của trang Liên hệ |
| `[mxt_promo_amount code="baydi50k"]` | số tiền giảm của mã (đọc từ coupon), vd "50.000 ₫"; thêm `from="1650000"` để in số tiền còn phải trả |
| `[mxt_icon name="clock"]`, `[mxt_stars n="5"]`, `[mxt_reviewer name="…" city="…"]` | icon SVG, hàng sao, tên + thành phố người đánh giá |

### Khối "Mây Xanh" (BE-MXT-08) – sửa trực tiếp trên trang

Trang chủ, Khuyến mãi và Liên hệ dựng bằng khối tự viết, nhóm **Mây Xanh** trong trình chèn (nút +). Trình soạn thảo nạp
CSS của theme, nên khung soạn thảo trông như trang thật:
- **Chữ** (tiêu đề, mô tả, chữ nút, nhãn, câu hỏi, lời nhận xét…): bấm vào chữ trên trang và gõ. Ô trống hiện chữ gợi ý,
  trang ngoài bỏ phần trống.
- **Ảnh**: bấm vào ảnh để chọn ảnh khác trong Thư viện, hoặc nút **Thay ảnh** trên thanh công cụ. Mô tả ảnh (alt) và
  nút **Bỏ ảnh** ở cột phải.
- **Liên kết** (thẻ khuyến mãi, "Xem tất cả chuyến", "Xem khuyến mãi"): nút **Liên kết** trên thanh công cụ của khối.
- **Mục lặp** (chip hero, thẻ khuyến mãi, lý do, nhận xét, câu hỏi FAQ) là khối con: nút + để thêm, thanh công cụ để
  nhân bản, xóa, kéo đổi thứ tự.
- Cột phải chỉ có tùy chọn phụ: bật/tắt phần (huy hiệu, form tìm chuyến, thẻ liên hệ, ảnh/mô tả dải bản tin), số thẻ
  tuyến, lọc điểm đi, kiểu section/lưới, cấp tiêu đề thẻ, biểu tượng, số sao, câu hỏi mở sẵn, mã ưu đãi của thẻ.

| Khối | Gồm |
| --- | --- |
| Hero tìm chuyến (`mxt/hero` + `mxt/hero-chip`) | ảnh (bật **Ưu tiên tải ảnh** → `fetchpriority="high"`, không lazy, preload; tắt khi hero không ở đầu trang), dòng nhỏ, H1, mô tả, chip, huy hiệu giá tốt (chọn tuyến ở cột phải), form tìm chuyến |
| Form tìm chuyến (`mxt/search-form`) | ghi chú và chữ nút sửa trực tiếp; tùy chọn dạng thu gọn |
| Đường bay phổ biến (`mxt/popular-routes`) | tiêu đề, mô tả, liên kết; thẻ tuyến + giá thấp nhất 60 ngày tự tính (biến thể "Lưới thẻ tuyến" = chỉ lưới) |
| Khuyến mãi (`mxt/promos` + `mxt/promo-card`) | kiểu section (trang chủ) hoặc lưới (trang Khuyến mãi); thẻ: ảnh, nhãn, tiêu đề, mô tả, mã, dòng "Xem …"; gõ `[mxt_promo_amount]` và chọn mã ở cột phải để hiện số tiền giảm |
| Vì sao chọn Mây Xanh (`mxt/why` + `mxt/why-item`) | biểu tượng, tiêu đề, mô tả |
| Khách hàng nói gì (`mxt/reviews` + `mxt/review`) | điểm tóm tắt; số sao, lời nhận xét, tên, thành phố |
| Câu hỏi thường gặp (`mxt/faq` + `mxt/faq-item`) | câu hỏi, câu trả lời; JSON-LD `FAQPage` của trang chủ đọc chính các khối này |
| Dải đăng ký nhận tin (`mxt/newsletter`) | dùng chung, nội dung sửa ở Cài đặt website → Dải bản tin |
| Khối liên hệ (`mxt/contact`) | 4 thẻ liên hệ (Cài đặt website) + tiêu đề, lời dẫn của khung form |
| Form liên hệ, Form đăng ký nhận tin, Form tra cứu đặt chỗ, Thông tin liên hệ | form/khối động, xem trước trong trình soạn thảo |

Shortcode cũ (`[mxt_search_form]`, `[mxt_contact_form]`…) vẫn chạy. 8 block pattern và synced pattern cũ không còn trong
trình chèn (tệp lưu ở `mxt-booking/patterns-archived/`; bản ghi synced pattern #189 vẫn còn, chờ chủ dự án quyết định xóa).

### Trang và bài – ô SEO (BE-MXT-09)

Hộp **SEO** dưới khung soạn thảo của mọi trang/bài: **Tiêu đề SEO** (≤ 70 ký tự, trống = tiêu đề trang + tên website) và
**Mô tả SEO** (≤ 160 ký tự, trống = đoạn tóm tắt hoặc đầu nội dung). Mô tả của trang chủ và các trang đặt vé
(tìm chuyến, hành khách, thanh toán, xác nhận, tra cứu, giỏ, tài khoản) nằm trong ô này (seed ghi sẵn khi ô trống).

### Mây Xanh → Sân bay (BE-MXT-05)

Thêm, sửa, tắt/bật sân bay: mã IATA 3 chữ in hoa (không trùng, không đổi sau khi tạo), thành phố, tên sân bay. Sân bay
tắt không hiện trong form tìm chuyến nhưng chuyến và đặt chỗ cũ vẫn hiện đúng tên. Không xóa được sân bay đang có chuyến
mẫu (báo số chuyến) hay sân bay cuối cùng. Mặc định là 8 sân bay trong `mxt-booking/data/airports.php`; bộ lọc
`mxt_airports` vẫn dùng được.

### Chuyến bay mẫu và lịch bay (BE-MXT-06)

Thêm hoặc sửa một **Chuyến bay mẫu** rồi bấm Cập nhật: lịch 60 ngày tới của chuyến đó tự sinh (ngày đã có giữ nguyên giá
và ghế, không nhân đôi), thông báo ở đầu màn hình cho biết số ngày đã thêm. **Mây Xanh → Lịch bay → Sinh lịch ngay** chạy
cho mọi chuyến mẫu (như cron hằng ngày).

### Logo và tên website (BE-MXT-11)

**Giao diện → Tùy biến → Nhận diện website (Customize → Site Identity)**: chọn **Logo** (ảnh, cao tối đa 80 px) để thay
logo chữ ở header. Không có logo thì header in biểu tượng máy bay + **Tiêu đề website** (chữ cuối tô màu), nên đổi
tiêu đề là logo chữ đổi theo.

### Mã khuyến mãi – Marketing → Mã ưu đãi (WooCommerce)

Mã dùng được cho vé khi đủ các điều kiện:
- loại **Giảm giá cố định cho giỏ hàng**, số tiền là số nguyên đồng;
- mã chỉ gồm chữ và số, tối đa 20 ký tự;
- phần "Sản phẩm" để trống hoặc chứa sản phẩm ẩn "Đặt chỗ máy bay" (#108), và không loại trừ sản phẩm này.

Hạn dùng, giới hạn số lượt, email được phép… do WooCommerce kiểm. Tổng tiền ở trang thanh toán, xác nhận, email và
vé PDF đều tính theo số tiền của coupon. Mã `BAYDI50K` (#109) là coupon như vậy. Khi WooCommerce tắt, lõi đặt vé dùng
hằng dự phòng `Mxt_Pricing::PROMOS` (chỉ `BAYDI50K` = 50.000 ₫).

Thẻ khuyến mãi là nội dung, không tự sinh từ coupon: khi tắt hoặc đổi một mã, sửa thẻ tương ứng. Số tiền trong thẻ tự
cập nhật nhờ `[mxt_promo_amount]` và để trống nếu mã hết hạn.

### Dịch giao diện (BE-MXT-10)

Chuỗi giao diện viết bằng tiếng Việt trong `__()` (text domain `mxt`, dùng chung cho theme và plugin). Tệp mẫu:
`mxt-booking/languages/mxt.pot` và `mxt-child/languages/mxt.pot`. Tạo lại sau khi đổi chuỗi:

```bash
bash scripts/wp.sh may-xanh-travel i18n make-pot sites/may-xanh-travel/wp-content/plugins/mxt-booking sites/may-xanh-travel/wp-content/plugins/mxt-booking/languages/mxt.pot --domain=mxt --exclude=patterns-archived,vendor
bash scripts/wp.sh may-xanh-travel i18n make-pot sites/may-xanh-travel/wp-content/themes/mxt-child sites/may-xanh-travel/wp-content/themes/mxt-child/languages/mxt.pot --domain=mxt
```

Dịch: mở `.pot` bằng Poedit (miễn phí) → lưu `mxt-<locale>.po`/`.mo`, ví dụ `mxt-en_US.mo`, vào
`wp-content/languages/plugins/mxt-booking-en_US.mo` (plugin) và `wp-content/languages/themes/mxt-child-en_US.mo` (theme),
hoặc vào thư mục `languages/` của plugin/theme. Chuỗi trong trình soạn thảo khối (`assets/js/blocks.js`) cần thêm tệp
JSON: `bash scripts/wp.sh may-xanh-travel i18n make-json <thư mục chứa .po>`. Chuỗi kinh doanh (chủ đề form, thông báo
gửi thành công, chữ dải bản tin) sửa ở Cài đặt website, không cần dịch.

## Bản tĩnh (Vercel) – giới hạn

Bản tĩnh (`static/may-xanh-travel/`, Reviewer xuất sau khi duyệt) chỉ để xem giao diện. Khi xuất, plugin nhận header
`X-Static-Export: 1` (chỉ ở bản cài `local`) và:

- KHÔNG in URL REST (`form-token`, `search`, `lookup`) và không nạp JS token/tra cứu;
- form liên hệ, bản tin, tra cứu hiện ở trạng thái khóa (`<fieldset disabled>`) kèm dòng "Bản xem tĩnh: form này chỉ hoạt
  động ở bản WordPress đầy đủ…", nên khách không gửi được POST tới host tĩnh (không có lỗi 405);
- `/tim-chuyen/` chỉ hiện khung trang và ghi chú (không gọi API); tìm chuyến, giữ chỗ, thanh toán, xác nhận, vé PDF,
  admin chỉ chạy ở bản WordPress đầy đủ (local).

Add-on `mxt-booking/includes/wpsc-static-export.php` (đăng ký trong cấu hình WP Super Cache bởi `seed/plugins-config.php`)
bảo đảm lượt xuất tĩnh không nhận và không tạo trang cache; điều kiện chỉ đúng khi `WP_ENVIRONMENT_TYPE` là `local`.

## Cache và plugin vận hành (cross-site mục 7)

- **WP Super Cache:** chế độ Simple (PHP), thời gian sống 1800 s (nonce form trong trang cache không hết hạn), không cache
  khi có tham số GET, không cache `/tim-chuyen/`, `/hanh-khach/`, `/thanh-toan/`, `/xac-nhan/`, `/tra-cuu-dat-cho/`,
  giỏ/tài khoản, `/wp-json/`, người đã đăng nhập. Bản ghi liên hệ/bản tin/đơn hàng mới KHÔNG xóa cache trang
  (`mxt_core_keep_page_cache`). Form trên trang cache lấy token thời gian qua REST nên vẫn đúng.
- **UpdraftPlus:** sao lưu thủ công, chỉ lưu cục bộ (`wp-content/updraft/`), không email, không remote.
- **Two Factor:** đã bật plugin, không bắt buộc cho tài khoản nào ở local.
- **Limit Login Attempts Reloaded:** chế độ local (không cloud), thông báo khóa chỉ ghi log.
- Cấu hình cho hosting thật: `handoff/RELEASE.md`.

## Rủi ro và giới hạn của SQLite

- SQLite khóa cả file khi ghi: nhiều lượt đặt chỗ cùng lúc được xử lý tuần tự (đã thử 16 tiến trình song song giành 12 ghế →
  đúng 12 giữ được, không âm ghế), nhưng dưới tải cao sẽ chậm. Production nên dùng MySQL/MariaDB; code chỉ dùng `$wpdb` +
  `dbDelta`, không `ON DUPLICATE KEY`, `INSERT IGNORE`, `FOR UPDATE`, `ENGINE=`, nên chạy được trên MySQL.
- Plugin SQLite Database Integration dịch SQL của WordPress; một số plugin bên thứ ba dùng SQL riêng của MySQL có thể lỗi.
- Toàn bộ dữ liệu nằm trong `wp-content/database/.ht.sqlite`: trên hosting phải chặn truy cập file này (RELEASE.md) và sao lưu
  bằng UpdraftPlus hoặc chép file khi server dừng.
- WooCommerce chạy với HPOS tắt (lưu đơn trong bảng bài viết) vì đây là đường đã kiểm trên SQLite (spike T02).

## Bảo mật cơ bản

`DISALLOW_FILE_EDIT` bật; tài khoản quản trị không tên `admin`, không đứng tên nội dung công khai; mọi form có nonce,
kiểm quyền, sanitize/escape; dữ liệu liên hệ chỉ người có `manage_options` xem được; `/xac-nhan/` chỉ mở bằng liên kết ký HMAC
(sai 1 ký tự → 404); tra cứu có rate limit và không tiết lộ mã nào tồn tại. Không có đường dẫn tuyệt đối của máy dev trong repo.

## Đổi theme (dữ liệu nằm trong plugin)

Đã kiểm 2026-12-05: `wp theme activate twentytwentyfive` → 82 chuyến bay, 17 đặt chỗ, 4.390 dòng lịch bay, 11 bản ghi liên hệ/bản tin
không đổi, CPT `mxt_flight` và REST `mxt/v1` vẫn đăng ký, `/`, `/tim-chuyen/`, `/tra-cuu-dat-cho/` trả 200 → kích hoạt lại `mxt-child`,
menu vẫn gắn đúng vị trí.

## Nguồn ảnh, font, icon

Ảnh chụp đều từ Unsplash (Unsplash License, https://unsplash.com/license), đã nén ≤ 1400 px / ≤ 250 KB. Bảng đầy đủ
(trang nguồn từng ảnh) ở `design/assets/CREDITS.md`.

| Ảnh trong site | Tác giả (Unsplash) | Dùng ở |
| --- | --- | --- |
| `mxt-child/assets/img/hero-1400.jpg`, `hero-800.jpg` (+ bản `.webp` chuyển từ chính ảnh này; `seed/images/hero-wing-sunset.webp` là bản chép vào Thư viện cho pattern hero); `routes/may-troi-*.jpg` | Ben Everett | Hero trang chủ, band bản tin, nền hero Cẩm nang |
| `seed/images/wing-sky-window.jpg` | Octav Cado | Bài "Mẹo săn vé rẻ", thẻ khuyến mãi `BAYDI50K` |
| `seed/images/airplane-wing-over-ocean.jpg` | Max van den Oetelaar | Bài "Check-in online", thẻ khuyến mãi |
| `seed/images/open-suitcase-travel-essentials.jpg` | Marissa Grootes | Bài "Giấy tờ cần mang" |
| `seed/images/blue-luggage-trio.jpg` | American Green Travel | Bài "Hành lý xách tay và ký gửi" |
| `seed/images/phu-quoc-khem-beach.jpg`; `routes/phu-quoc-bai-khem-*.jpg` | Vivu Vietnam | Thẻ khuyến mãi Phú Quốc |
| `seed/images/da-lat-hills-trees.jpg`; `routes/da-lat-*.jpg` | Gia Tu Tran | Thẻ SGN → DLI, khuyến mãi Đà Lạt |
| `seed/images/ba-na-golden-bridge-hand.jpg` | jet dela cruz | Thẻ khuyến mãi "Combo khứ hồi Hà Nội – Đà Nẵng cuối tuần" (trang chủ) |
| `routes/landmark-81-*.jpg` | Quinn Nguyen | Thẻ HAN → SGN |
| `routes/cau-rong-*.jpg` | Cong Long Vu | Thẻ SGN → DAD |
| `routes/cau-vang-*.jpg` | jet dela cruz | Thẻ HAN → DAD |
| `routes/phu-quoc-sunset-town-*.jpg` | Vivu Vietnam | Thẻ SGN → PQC |
| `routes/nha-trang-*.jpg` | zibik | Thẻ HAN → CXR |
| `routes/hoan-kiem-*.jpg` | trung do | Thẻ SGN → HAN |
| `routes/ben-thanh-*.jpg` | l ch | Thẻ HPH → SGN |
| `routes/can-tho-*.jpg` | Long (lTiga) Nguyen | Thẻ gợi ý HAN → VCA (trang 404) |

(`routes/` = `mxt-booking/assets/img/routes/`.) Font Be Vietnam Pro (SIL OFL 1.1) tự host trong
`mxt-child/assets/fonts/`, không gọi Google Fonts. Icon SVG, favicon (`mxt-child/assets/img/favicon.svg`) và logo ba hãng
bay hư cấu là hình tự vẽ.

## Số đo (Reviewer, 2026-12-05)

| Đo | Kết quả |
| --- | --- |
| Lighthouse mobile – bản WordPress local (`php -S`, không nén) | Trang chủ 91, A11y/BP/SEO 100, LCP 3,08 s, CLS 0, TBT 0; kết quả tìm chuyến 88–90, LCP 3,15–3,30 s |
| Lighthouse mobile – bản tĩnh qua server có gzip (mô phỏng Vercel) | Trang chủ 97, LCP 2,48 s, CLS 0; bài Cẩm nang 97, LCP 2,40 s; Liên hệ 99, LCP 1,81 s |
| Sửa hiệu năng đáng kể nhất | Bỏ CSS header/footer của Kadence không dùng (45 KB chặn hiển thị) → trang chủ local 84 → 91, LCP 3,98 → 3,08 s |
| PHPUnit / PHPCS / log PHP | 69 test, 1.235 assertion OK / 0 lỗi, 0 cảnh báo / 0 warning, notice |

## Còn thiếu (người dùng làm)

- Video demo 2–3 phút (luồng tìm → hành khách → thanh toán sandbox → xác nhận → vé PDF, tra cứu, form liên hệ,
  trang quản trị Mây Xanh), rồi điền link vào mục "Demo".
- Link Vercel của bản tĩnh (mục "Demo") và PageSpeed Insights thật trên link đó.
- Cài lại từ đầu trên máy sạch theo README (chưa làm, cần bản cài mới).
