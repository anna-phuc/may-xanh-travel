# Release – Mây Xanh Travel (may-xanh-travel)

Reviewer cập nhật ngày 2026-12-05, sau khi `REVIEW.md` vòng 2 ra `GATE: APPROVED`: 0 mục Blocker/Major/Minor, các nit không chặn ghi ở REVIEW.
Mọi số đo kiểm trên bản WordPress đầy đủ chạy local (http://localhost:8885), trừ các dòng ghi rõ là "bản tĩnh".
Agent không push, không deploy, không xoá. Mọi lệnh ở mục "Việc của bạn" do người dùng tự chạy.

## Definition of Done (chỉ tick mục có bằng chứng)
- [x] T01–T27 xong (BUILD-LOG). T12B (checkout tự viết) không làm vì spike T02 đạt nên đi nhánh A (WooCommerce).
- [x] QC checklist chung + S5-AC1…6 + X-1…6 có bằng chứng trong `QC-REPORT.md` (vòng 1–3, hồi quy sau Fix review r1, kiểm lại BUG-023: `GATE: PASS`, 0 bug). Các mục MANUAL ghi ở dưới.
- [x] Security audit SEC-MXT-01…08 đã sửa (QC r2 xác nhận; Reviewer đọc lại code, không thấy lỗi mới).
- [x] Reviewer duyệt (`REVIEW.md` vòng 2 `GATE: APPROVED`). Reviewer tự chạy lại: PHPCS exit 0, PHPUnit 69 test / 1.235 assertion OK, `check-php-log` PASS, curl bảo mật.
- [x] S5-AC1 tổng tiền: 3 ca tính tay trong README (5.933.000 / 11.267.000 / 11.217.000 ₫). Reviewer đối chiếu lại ca 1 qua `GET /wp-json/mxt/v1/search`.
- [x] Lighthouse mobile trang chủ (local, `php -S` không nén): Perf **91**, A11y 100, BP 100, SEO 100, LCP 3,08 s, CLS 0, TBT 0. Trang kết quả: 88–90, CLS 0.
- [x] C-3 LCP < 2,5 s trên **bản tĩnh** phục vụ qua gzip (mô phỏng Vercel): trang chủ 97, **LCP 2,48 s**, CLS 0; bài Cẩm nang 97, LCP 2,40 s. (Bản local không nén có LCP 3,08 s do môi trường; PageSpeed thật xem mục (6).)
- [x] Bản WordPress đầy đủ chạy local; README có lệnh cài lại từ đầu, gồm bước cài Dompdf (RV-MXT-02).
- [x] README: giới thiệu, Demo (chỗ điền link), 6 ảnh chụp desktop + mobile (`sites/may-xanh-travel/docs/screenshots/`), phần tự code, nguồn ảnh, số đo. Case study nháp `sites/may-xanh-travel/docs/CASE-STUDY.md`.
- [x] Bản tĩnh `static/may-xanh-travel/`: 30 trang, 0 link localhost, có `404.html`, dải thông báo tiếng Việt, 0 login quản trị (mục "Kiểm tra bản tĩnh").
- [ ] Commit/merge vào `main`, push, link Vercel: người dùng, mục (3)–(5).
- [ ] PageSpeed Insights thật, Rich Results Test: người dùng, mục (6).
- [ ] **Video demo bản đầy đủ: bắt buộc cho site này** (spec mục 8). Người dùng làm, mục (7).
- [ ] Cài lại trên máy sạch (C-11), Firefox/WebKit/Safari iOS (C-2), khứ hồi + `BAYDI50K` qua checkout, ca "Hết chỗ", màn che dữ liệu `/xac-nhan/` sau 24 giờ: MANUAL, mục (8).

## Hai bản
| Bản | Vị trí | Cách chạy / deploy | Ghi chú |
| --- | --- | --- | --- |
| WordPress đầy đủ | Code: `sites/may-xanh-travel/`. Runtime: `runtime/may-xanh-travel/` (PHP 8.2 của LocalWP + SQLite). http://localhost:8885 | Chạy từ gốc dự án, theo thứ tự: `bash scripts/setup-site.sh may-xanh-travel` → `bash scripts/serve.sh may-xanh-travel` (tab riêng) → cài Dompdf (README bước 4) → `bash sites/may-xanh-travel/seed/setup.sh` → `bash sites/may-xanh-travel/seed/seed.sh` | Mọi tính năng chạy thật: tìm chuyến (REST), giữ chỗ 15 phút, WooCommerce checkout (sandbox / chuyển khoản VietQR mẫu), `BAYDI50K`, `/xac-nhan/`, email + vé PDF (ghi ra `runtime/mail/may-xanh-travel/`), tra cứu, form liên hệ/bản tin, trang quản trị "Mây Xanh", CSV |
| Tĩnh (Vercel) | `static/may-xanh-travel/` (xuất 2026-12-05 09:28, base tương đối) | Vercel: Root Directory `static/may-xanh-travel`, Framework Preset Other, Build Command để trống | 30 trang HTML: trang chủ, Khuyến mãi, Cẩm nang + 4 bài, Giới thiệu, Liên hệ, Điều kiện vé, Chính sách bảo mật, Tìm chuyến, Tra cứu, 2 trang tác giả, 4 chuyên mục, 10 thẻ, `404.html`. **Không chạy:** tìm chuyến (trang `/tim-chuyen/` chỉ có khung + ghi chú), giữ chỗ, hành khách, giỏ, thanh toán, xác nhận, vé PDF, tra cứu, form liên hệ/bản tin (`fieldset disabled` + ghi chú), REST, đăng nhập/My account, admin. `/hanh-khach/`, `/thanh-toan/`, `/xac-nhan/`, `/gio-hang/`, `/tai-khoan/` không được xuất và không có link nào trỏ tới |

## Kiểm tra bản tĩnh
Reviewer chạy `bash scripts/static-export.sh may-xanh-travel` ngày 2026-12-05 09:28, trình mirror Node, ghi đè bản thử vòng 1:
- **Kết quả xuất:** ✓ 30 trang HTML, 92 tài nguyên, khoảng 7 MB, 0 link nội bộ lỗi. Sitemap trang chỉ có 7 trang nội dung; trang luồng đặt vé là noindex, không nằm trong sitemap.
- **Không lộ thông tin:** 0 `localhost`, 0 đường dẫn máy (`/Users`, `/private`). Grep login quản trị (tên lấy từ tài liệu QC, không đọc `.env`) và tài khoản khách thử: 0 kết quả. Không có trang `/author/` của quản trị, chỉ có 2 tác giả hư cấu.
- **Dải thông báo:** "Bản xem tĩnh – tìm chuyến, đặt vé và thanh toán chỉ chạy ở bản WordPress đầy đủ (xem video demo trong README)." có ở 30/30 trang.
- **Form và REST:** 0 URL `wp-json` hay `form-token` trong HTML. Form liên hệ, bản tin và tra cứu bị khóa kèm ghi chú.
- **Playwright** (Chrome, server tĩnh tạm 127.0.0.1 có gzip, đã tắt sau khi đo), 12 URL × 375/1280 = **24/24 đạt**:
  - URL đã kiểm: `/`, `/tim-chuyen/` (có và không có query), `/tra-cuu-dat-cho/`, `/lien-he/`, `/khuyen-mai/`, `/cam-nang-bay/`, 1 bài, `/gioi-thieu/`, `/author/thu-ha/`, `/tag/hanh-ly/`, 404.
  - Mỗi URL: HTTP 200 (404 cố ý), đúng 1 H1, không tràn ngang, "Website demo" 1 lần, font Be Vietnam Pro tải được, 0 ảnh hỏng, 0 request lỗi, 0 lỗi console (trừ 404 cố ý).
  - Reviewer đã xem ảnh trang chủ ở 1280, Liên hệ ở 375 và Tìm chuyến ở 1280.
- **Lighthouse bản tĩnh** (mobile, gzip): trang chủ 97 / A11y 100 / BP 100 / SEO 85, LCP 2,48 s; bài 97, LCP 2,40 s; Liên hệ 99, LCP 1,81 s. SEO 83–85 chỉ vì canonical và `Sitemap:` đang là đường dẫn tương đối; sẽ hết sau khi xuất lại với `STATIC_BASE_URL` (mục 5).
- **Ghi chú:** `.mirror-map.json` chỉ chứa bảng ánh xạ đường dẫn. `EXPORT-INFO.txt` bị `.gitignore` gốc loại. Hai tệp `wp-content/themes/kadence/assets/css/{header,footer}.min.css` còn sót từ bản thử, không trang nào tham chiếu (REVIEW N10, xem mục 3).

## Gói bàn giao
| Hạng mục | Trạng thái |
| --- | --- |
| `sites/may-xanh-travel/README.md` | Có: giới thiệu, Demo (chỗ điền link Vercel + video), Ảnh chụp, cài từ đầu (gồm Dompdf), công cụ dev, 3 ca tổng tiền, thanh toán + Stripe test tùy chọn, phần tự code, giới hạn bản tĩnh, cache + plugin vận hành, rủi ro SQLite, bảo mật, đổi theme, nguồn ảnh, số đo |
| Ảnh chụp | 6 ảnh JPEG trong `sites/may-xanh-travel/docs/screenshots/`: trang chủ desktop/mobile, kết quả desktop/mobile, form hành khách mobile, tra cứu desktop. Ảnh admin và thanh toán có trong video |
| Case study | `sites/may-xanh-travel/docs/CASE-STUDY.md` (nháp: vấn đề → giải pháp → phần tự code → kết quả có số đo, chỗ `[đo sau khi deploy]`) |
| Video demo | Chưa có. Bắt buộc, người dùng quay (mục 7) |

## Plugin vận hành – cấu hình khi deploy thật
Bản local đã bật và cấu hình `updraftplus`, `two-factor`, `limit-login-attempts-reloaded`, `wp-super-cache` (`seed/setup.sh` bước 10, `seed/plugins-config.php`).

- **UpdraftPlus**
  - Local: chế độ `manual`, chỉ lưu `wp-content/updraft/`, không email.
  - Hosting: đặt lịch (files hằng tuần, database hằng ngày, giữ 4–7 bản), chọn nơi lưu ngoài máy chủ (bạn tự kết nối), thử khôi phục một lần.
- **Two Factor:** bật TOTP cho quản trị (mục 1).
- **Limit Login Attempts Reloaded:** giữ chế độ local, không dùng cloud app. Có thể bật email khi bị khóa sau khi có SMTP thật.
- **WP Super Cache**
  - Local chạy Simple (PHP).
  - Trên Apache/LiteSpeed: Advanced → "Expert" → "Update Mod_Rewrite Rules". Bật nén nếu server chưa nén.
  - Giữ các thiết lập: thời gian sống ≤ 3600 s, không cache URL có GET, không cache người đã đăng nhập.
  - Giữ danh sách loại trừ: `/tim-chuyen/`, `/hanh-khach/`, `/thanh-toan/`, `/xac-nhan/`, `/tra-cuu-dat-cho/`, `/gio-hang/`, `/tai-khoan/`, `/wp-json/`.
  - Add-on xuất tĩnh chỉ có tác dụng khi `WP_ENVIRONMENT_TYPE` = `local`.
- **Vé PDF:** cần Dompdf trong `wp-content/plugins/mxt-booking/vendor/`. Thư mục này không nằm trong Git: cài bằng `composer install --no-dev` (mục 1 / README bước 4).
- **Cổng sandbox:** tự ẩn khi `WP_ENVIRONMENT_TYPE` = `production`. Trên staging nó vẫn bật. Chuyển khoản VietQR là MẪU.

## Việc của bạn (người dùng) – Agent KHÔNG chạy các lệnh này
Chạy từ gốc dự án (thư mục chứa `scripts/` và `sites/`), theo thứ tự. Các bước trong wp-admin cần `bash scripts/serve.sh may-xanh-travel` đang chạy ở tab riêng.
Tài khoản quản trị nằm trong `sites/may-xanh-travel/.env`.

### (1) Bảo mật tài khoản và Dompdf (local, rồi lặp lại trên hosting nếu có)
- **2FA:** Users → Profile của quản trị → "Two-Factor Options" → bật "Authenticator App (TOTP)", quét mã, xác nhận, tạo và cất Recovery Codes.
  Plugin `two-factor` đã bật nhưng chưa bắt buộc, để QC còn đăng nhập được.
- **Mật khẩu mạnh** cho quản trị (C-9 phần MANUAL).
- **Nicename quản trị (SEC-MXT-01):** `user_nicename` đang trùng login. Code đã trả 404 cho `/?author=N` và trang tác giả không có bài. Nên đổi thêm (lệnh ghi DB, bạn tự chạy):
  ```bash
  bash scripts/wp.sh may-xanh-travel user update 1 --user_nicename=quan-tri-mxt
  ```
  Nếu wrapper từ chối, dùng trực tiếp `source scripts/env.sh && "$WPP_PHP" "$WPP_WPCLI" --path=runtime/may-xanh-travel user update 1 --user_nicename=quan-tri-mxt`.
- **Hosting (N4):** login quản trị local đã xuất hiện trong tài liệu handoff công khai. Trên hosting, tạo tài khoản quản trị MỚI với login khác (không chỉ đổi nicename), bật 2FA, rồi hạ quyền hoặc xoá tài khoản cũ.
- **Dompdf (RV-MXT-02):** mỗi lần cài từ bản clone (máy mới hoặc hosting), chạy trước `seed/setup.sh`:
  ```bash
  source scripts/env.sh
  cd sites/may-xanh-travel/dev/mxt-booking-tests
  COMPOSER_VENDOR_DIR=../../wp-content/plugins/mxt-booking/vendor \
    "$WPP_PHP" /Applications/Local.app/Contents/Resources/extraResources/bin/composer/composer.phar install --no-dev
  cd ../../../..
  ls sites/may-xanh-travel/wp-content/plugins/mxt-booking/vendor/dompdf   # phải thấy dompdf  php-font-lib  php-svg-lib
  ```
  Không upload `dev/`, `composer.*`, `phpunit.xml*`, `tests/` lên hosting.

### (2) Dọn dữ liệu thử (tùy chọn, ở local, wp-admin http://localhost:8885/wp-admin/)
Nên mở xem 1–2 bản ghi trước khi dọn, để tự thấy giao diện admin (cũng là cảnh cho video).

- **Mây Xanh → Đặt chỗ:** đặt chỗ thử #1–#21. Gồm:
  - #1–#13 (T11–T16);
  - #14–#16 (T17–T21);
  - #17 (T22–T27, không đơn);
  - #18 `W6SUWB` (sửa QC r1);
  - #19 `KHUJ8T` (QC r2);
  - #20 `BLJM4M` và #21 `STB77K` (QC hồi quy / BUG-023, không đơn, tự hết hạn).

  Bảng `wp_mxt_holds` có các hold thử #1–#13 (`booking_id` 0, đã released) và hold của các đặt chỗ trên. Trang quản trị không có nút xoá. Nếu muốn xoá hẳn, dùng SQL trên bản sao lưu; nếu không thì để nguyên, chúng không ảnh hưởng ghế khi đã huỷ hoặc hết hạn.
  Lưu ý: đặt chỗ đã xác nhận của đơn #110, #112 (completed) và #154 (processing) đang giữ ghế thật. Bấm "Huỷ đặt chỗ" để trả ghế trước khi xoá.
- **WooCommerce → Đơn hàng:**
  - #16 (spike T02, đã huỷ, meta `_mxt_spike_test`);
  - #110, #111, #112, #113 (T12–T16);
  - #154 (processing), #155 (đã hoàn tiền);
  - #178 (đã huỷ, refund #179);
  - #180 (đã huỷ, BAYDI50K).

  Chọn tất cả → Chuyển vào thùng rác → Xoá vĩnh viễn.
- **Sản phẩm:** #15 "Vé thử nghiệm SPIKE T02" (draft, SKU `MXT-SPIKE-T02`) → xoá. **GIỮ** sản phẩm ẩn #108 "Đặt chỗ máy bay" và mã giảm giá `baydi50k` #109: luồng đặt vé dùng chúng.
- **Liên hệ & bản tin (`mxt_inquiry`):** tổng 15 bản ghi thử, email đều `@example.com`. Chọn tất cả → Thùng rác.
  - #159–#169 (T23);
  - #171, #172 (sửa QC r1);
  - #182 `LH-URSVKA` (QC r2);
  - #183 bản tin `qc.r4.news@example.com` (QC hồi quy).
- **Users:** khách thử #4 `qa-mxt-r2` (role customer) → Xoá (không có bài).
- **Plugin tắt:** `akismet`, `hello` có thể gỡ trong wp-admin → Plugins. Wrapper của Agent không xoá.
- **Tệp:** email thử trong `runtime/mail/may-xanh-travel/` (giữ hay xoá tùy bạn). 8 ảnh cũ trong `sites/may-xanh-travel/design/assets/` (danh sách trong `design/assets/CREDITS.md`).
- Sau khi dọn: WP Super Cache → Delete Cache, rồi `bash qa/scripts/check-php-log.sh may-xanh-travel`.

### (3) Chuẩn bị Git
Dự án không có branch `site/may-xanh-travel` (Agent không dùng Git), nên commit thẳng lên `main`.
- **Quyết định về `sites/may-xanh-travel/qa/`** (343 MB ảnh và JSONL của QC: `qc-r1` 114 MB, `qc-r2` 105 MB, `qc-r4` 96 MB…, REVIEW N9). Nếu không muốn đưa lên repo, thêm dòng `sites/*/qa/qc-r*/` và `sites/*/qa/build-*/` vào `.gitignore` gốc trước khi `git add`.
- **Tệp thừa trong bản tĩnh (tùy chọn, REVIEW N10):** `static/may-xanh-travel/wp-content/themes/kadence/assets/css/header.min.css` và `footer.min.css` (không trang nào dùng). Bạn tự xoá nếu muốn.

```bash
git config user.name  "<tên hiển thị cá nhân>"
git config user.email "<email cá nhân>"        # không dùng email công việc
git status                                     # không có .env, runtime/, vendor/, .claude/settings.local.json
git check-ignore -v sites/may-xanh-travel/.env runtime sites/may-xanh-travel/vendor \
  sites/may-xanh-travel/wp-content/plugins/mxt-booking/vendor sites/may-xanh-travel/dev/mxt-booking-tests/vendor
U="$(grep '^WP_ADMIN_USER=' sites/may-xanh-travel/.env | cut -d= -f2)"; grep -rIl -- "$U" static/may-xanh-travel && echo "✗ CÓ login quản trị trong bản tĩnh" || echo "✓ không có login quản trị"
```

### (4) Commit và push
```bash
git add sites/may-xanh-travel static/may-xanh-travel
git commit -m "feat(mxt): Mây Xanh Travel – booking plugin, WooCommerce checkout, docs and static export"
git remote -v                                  # nếu chưa có remote: git remote add origin <URL repo GitHub của bạn>
git push -u origin main
```

### (5) Vercel
- Vercel → Add New → Project → Import repo → **Root Directory = `static/may-xanh-travel`** → Framework Preset = **Other** → Build Command để trống → Deploy.
- Sau lần deploy đầu, xuất lại với domain thật để canonical, og:url, sitemap và robots có URL tuyệt đối (SEO bản tĩnh hết 85). Bước này cần `serve.sh` đang chạy:
```bash
STATIC_BASE_URL=https://<project>.vercel.app bash scripts/static-export.sh may-xanh-travel
git add static/may-xanh-travel
git commit -m "chore(mxt): static export with Vercel base URL"
git push
```
- Điền link Vercel vào mục "Demo" của `sites/may-xanh-travel/README.md` và `docs/CASE-STUDY.md`, rồi commit và push.

### (6) Đo thật trên link Vercel (BUG-013 phần MANUAL)
- PageSpeed Insights (mobile + desktop) cho `/` và `/hanh-ly-xach-tay-va-ky-gui/`.
  - Số local để so: bản tĩnh có gzip, trang chủ 97 / LCP 2,48 s; bản WP local không nén 91 / LCP 3,08 s.
  - Biên LCP trang chủ chỉ còn khoảng 20 ms. Nếu PageSpeed báo LCP ≥ 2,5 s, ghi vào `handoff/STATUS.md` để mở task tối ưu tiếp (ví dụ inline CSS quan trọng, gom `forms.css` cho trang chủ).
- Ghi số vào README mục "Số đo" và `docs/CASE-STUDY.md` (chỗ `[đo sau khi deploy]`).
- Rich Results Test: `/` (Organization, FAQPage) và một bài (Article, BreadcrumbList).

### (7) Video demo bản đầy đủ (bắt buộc cho site này, 2–3 phút)
Quay trên local:
1. Tìm HAN → SGN khứ hồi, 2 NL + 1 TE + 1 EB; lọc và sắp xếp.
2. Chọn chuyến, nhập hành khách (cho thấy lỗi tuổi), đồng hồ giữ chỗ.
3. Thanh toán sandbox kèm `BAYDI50K`.
4. Trang `/xac-nhan/` và tải vé PDF; mở email trong `runtime/mail/may-xanh-travel/`.
5. Tra cứu đặt chỗ (đúng và sai email).
6. Form liên hệ.
7. wp-admin → Mây Xanh → Đặt chỗ (lọc, xác nhận chuyển khoản), Lịch bay, Xuất CSV.
8. Bật "reduce motion" của hệ điều hành.

Đăng unlisted, rồi điền link vào README mục "Demo".

### (8) Kiểm MANUAL còn lại
- Cài lại từ đầu trên máy sạch theo README (cần LocalWP và 4 plugin vận hành trong `runtime/may-xanh-travel/wp-content/plugins/`). Ghi kết quả vào `handoff/STATUS.md`.
- Firefox, WebKit, Safari iOS: luồng tìm → hành khách → thanh toán ở 375 px.
- Khứ hồi + `BAYDI50K` qua checkout (so với 11.217.000 ₫ khi giá nền như README). Ca "Hết chỗ": dùng chuyến LS202 6 ghế, hoặc sửa ghế trong Mây Xanh → Lịch bay.
- `/xac-nhan/` của một đặt chỗ đã quá 24 giờ phải che email và ngày sinh (SEC-MXT-05).
- PDF mở bằng trình đọc PDF thật: dấu tiếng Việt hiển thị đúng.

### (9) Khi deploy bản WordPress thật lên hosting (nếu có): chặn file nhạy cảm, tắt debug
Ở local, `scripts/router.php` trả 403 cho dotfile (`.ht.sqlite`, `.env`), `*.log`, `*.sql`, `*.zip`, `wp-config.php` và `mxt-booking/vendor|tests|dev`. Hosting KHÔNG có router này. `readme.html`, `license.txt` hiện vẫn trả 200 ở local.

Apache / LiteSpeed: thêm vào đầu `.htaccess` gốc, trước `# BEGIN WordPress`:
```apache
RedirectMatch 403 /\.(?!well-known/)
<FilesMatch "^\.">
	Require all denied
</FilesMatch>
<FilesMatch "\.(log|sql|zip|sqlite)$">
	Require all denied
</FilesMatch>
<FilesMatch "^(wp-config\.php|readme\.html|license\.txt|xmlrpc\.php|composer\.(json|lock)|phpunit\.xml(\.dist)?)$">
	Require all denied
</FilesMatch>
RedirectMatch 403 ^/wp-content/plugins/mxt-booking/(vendor|tests|dev)/
```
Nginx: trong `server { … }`, đặt trước `location ~ \.php$`:
```nginx
location ~ /\.(?!well-known/) { deny all; }
location ~* \.(log|sql|zip|sqlite)$ { deny all; }
location ~* ^/(wp-config\.php|readme\.html|license\.txt|xmlrpc\.php)$ { deny all; }
location ~* (^|/)(composer\.(json|lock)|phpunit\.xml(\.dist)?)$ { deny all; }
location ~* ^/wp-content/plugins/mxt-booking/(vendor|tests|dev)/ { deny all; }
```
`wp-config.php` trên hosting:
```php
define( 'WP_DEBUG', false );
define( 'WP_DEBUG_LOG', false );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_ENVIRONMENT_TYPE', 'production' );   // tắt cổng sandbox
```
Ở cấp PHP (php.ini hoặc `.user.ini`): `display_errors = Off`, `log_errors = On`. Cần log tạm thì đặt `WP_DEBUG_LOG` là đường dẫn NGOÀI thư mục web.
HTTPS + HSTS đặt ở web server. SMTP thật cho email do bạn tự cấu hình (Agent không cấu hình, không gửi email).
Dùng SQLite trên hosting thì đặt CSDL ngoài thư mục web, hoặc giữ luật deny dotfile. Nên dùng MySQL/MariaDB (README "Rủi ro SQLite").

Kiểm sau deploy: mỗi dòng phải trả 403 hoặc 404.
```bash
for p in wp-content/database/.ht.sqlite .env wp-content/debug.log backup.zip dump.sql wp-config.php readme.html license.txt xmlrpc.php .git/config \
  wp-content/plugins/mxt-booking/vendor/autoload.php wp-content/plugins/mxt-booking/composer.json wp-content/plugins/mxt-booking/tests/bootstrap.php; do
  printf '%s ' "$p"; curl -s -o /dev/null -w '%{http_code}\n' "https://<domain>/$p"
done
```
Sau đó mở `/`, `/lien-he/`, `/tim-chuyen/?from=HAN&to=SGN&date=<ngày tới>&adults=1` và gửi thử form. `/wp-json/mxt/v1/form-token?form=contact` và `/wp-json/mxt/v1/search?…` phải trả 200; không để WAF/CDN chặn hoặc cache `/wp-json/`.

GATE: PASS
