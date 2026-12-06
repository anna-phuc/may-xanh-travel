# Review – Mây Xanh Travel (may-xanh-travel)

## Vòng 2 (2026-12-05)

Reviewer làm ở phiên riêng: chỉ đọc code, chỉ gửi GET tới site bằng curl và Playwright (`qa/node_modules`, `channel: 'chrome'`). Không POST, không đăng nhập quản trị, không đọc `.env`.

Đầu vào:
- BUILD-LOG mục "Fix review r1" và "Sửa BUG-023 (orchestrator)", `GATE: PASS`.
- QC-REPORT "Hồi quy sau Fix review r1" và "Kiểm lại BUG-023", `GATE: PASS`, 0 bug.

Đã đọc lại các tệp đổi:
- `mxt-child/functions.php` (đoạn 88–140) và `mxt-child/style.css`
- `mxt-booking/includes/form-newsletter.php` (docblock)
- `mxt-booking/assets/css/checkout.css` (đoạn 68–90)
- `README.md` (bước 4 "Cài từ đầu", mục Thanh toán)
- `handoff/RELEASE.md` (phần Builder thêm)

### Kiểm lại các mục vòng 1
| Mục | Kết quả | Bằng chứng |
| --- | --- | --- |
| RV-MXT-01 (Major) | **Đã đóng** | **Code:** `mxt_child_enqueue_assets()` (ưu tiên 30, sau Kadence) gọi `wp_dequeue_style` + `wp_deregister_style` cho `kadence-header` và `kadence-footer`. Kadence đăng ký 2 handle này bằng `preload_callback`, không handle nào khác phụ thuộc vào chúng. Gỡ đăng ký nên `print_styles` không in lại được. Hàm async footer và filter `style_loader_tag` đã bị gỡ (N7). `grep` trong theme và plugin không còn `async_footer`/`style_loader_tag`.<br>**curl `?rv2=1` (không qua cache):** `/` chỉ còn `kadence-global`, `mxt-child`, `mxt-forms`. `/tai-khoan/` và `/gio-hang/` vẫn đủ `kadence-woocommerce`, `kadence-account-woocommerce`, `kadence-content`, `mxt-checkout`. `/lien-he/` CSS form in inline. 0 thẻ `kadence-header-css`/`kadence-footer-css`, kể cả trang chủ trong cache WPSC.<br>So ảnh: Builder 53/54 giống từng byte (ảnh còn lại lệch 4 điểm ảnh, là nhiễu có sẵn). QC 171 + 48 ảnh ở 6 khung, sai khác đều giải thích được. Khớp thử nghiệm của Reviewer ở vòng 1 |
| Số đo RV-MXT-01, Reviewer tự chạy | **Đạt** | **Lighthouse mobile local** (`php -S`, không nén), mỗi trang 2 lần:<br>• trang chủ **91 / 91**, A11y/BP/SEO 100, LCP 3,08 s, FCP 2,40 s, CLS 0, TBT 0 (vòng 1: 84, LCP 3,98 s);<br>• trang kết quả HAN→SGN 2+1+1: 88 / 90, LCP 3,30 / 3,15 s, CLS 0, không tụt.<br>**Bản tĩnh chính thức qua server gzip tạm** (127.0.0.1, mô phỏng Vercel):<br>• trang chủ **97 / 97**, **LCP 2,48 s** (< 2,5 s, C-3 đạt), FCP 1,50 s, CLS 0, TBT 0;<br>• bài Cẩm nang 97, LCP 2,40 s;<br>• Liên hệ 99, LCP 1,81 s.<br>SEO bản tĩnh 83–85 chỉ do canonical và `Sitemap:` tương đối; hết khi xuất lại với `STATIC_BASE_URL` (N6, RELEASE).<br>Biên LCP trang chủ chỉ còn 20 ms, nên PageSpeed thật trên Vercel vẫn là MANUAL |
| RV-MXT-02 (Minor) | **Đã đóng** | README "Cài từ đầu" có bước 4 "Cài Dompdf cho plugin" trước `seed/setup.sh`. Lệnh `COMPOSER_VENDOR_DIR=../../wp-content/plugins/mxt-booking/vendor "$WPP_PHP" <composer.phar LocalWP> install --no-dev`, chạy trong `dev/mxt-booking-tests`, đúng đường dẫn tương đối. Có dòng `ls …/vendor/dompdf` để kiểm, có ghi chú về autoload. Builder đã thử bằng `--dry-run`: 5 gói runtime, không có PHPUnit. Số Lighthouse cũ (85) đã thay |
| N1 | Đã sửa | Docblock `form-newsletter.php:3-5` khớp hành vi SEC-MXT-04 |
| N2 | Đã sửa | `style.css` `Version: 0.2.2` = `MXT_CHILD_VERSION` |
| N4 | Đã sửa (tài liệu) | RELEASE "Việc của bạn": trên hosting tạo quản trị mới với login khác |
| N7 | Đã sửa | Cùng RV-MXT-01 |
| N8 | Đã sửa | README mục Thanh toán ghi rõ cổng sandbox bật ở mọi môi trường khác `production` |
| N3, N5, N6 | Giữ (không chặn) | N3 là refactor sang `templates/`. N5/N6 thuộc hosting và xuất lại với `STATIC_BASE_URL`, đã có trong RELEASE |

### BUG-023: diff CSS của orchestrator (`checkout.css:79-84`)
- **Phạm vi selector:** cả 4 luật mới đều bắt đầu bằng `.mxt-co-page #payment ul.payment_methods li.wc_payment_method`. `.mxt-co-page` là khung bọc nội dung trang Thanh toán (`seed/woo.php:124`, dùng chung cho checkout và endpoint order-pay của cùng trang). Không selector nào chạm giỏ, My account, form hành khách, theme hay trang khác. Thay đổi ở order-pay (nếu đơn cần thanh toán) là có chủ ý: cùng vùng bấm ≥ 44 px.
- **Nội dung:** `li` thành hàng flex. Nhãn `flex: 1; min-height: 44px` nên bấm khoảng trống vẫn chọn được. `payment_box` xuống hàng `flex: 0 0 100%`. Padding dọc 14 → 3 px để thẻ giữ chiều cao. Không có `!important` mới, không selector toàn cục.
- **QC:** 6 khung đều đo được nhãn ≥ 44 px, 12/12 lần bấm chọn được, đúng 1 `payment_box` hiện. Từ 768 px trở lên chiều cao trang không đổi; ở 360/375 thấp hơn 1,3 %, không cắt chữ. axe 0, 0 tràn, 0 lỗi console.
- **Reviewer:** chấp nhận, không có ảnh hưởng ngoài phạm vi.

### Lệnh chạy lại (vòng 2)
| Lệnh | Kết quả |
| --- | --- |
| `"$WPP_PHP" vendor/bin/phpcs` (trong `sites/may-xanh-travel/`) | exit 0 |
| `dev/mxt-booking-tests`: `"$WPP_PHP" vendor/bin/phpunit` | OK (69 tests, 1235 assertions) |
| `bash qa/scripts/check-php-log.sh may-xanh-travel` (đầu, giữa, cuối phiên) | ✓ PASS |
| curl bảo mật | `/?author=1` 404; `/author/<login quản trị>/` 404; `/xmlrpc.php` 405 (XML-RPC tắt bằng filter) |
| `node scripts/check-handoff.mjs may-xanh-travel` | ✓ plan, design, build, qc, review |

### Xuất tĩnh chính thức (ghi đè bản thử vòng 1)
`bash scripts/static-export.sh may-xanh-travel` chạy lúc 2026-12-05 09:28 (trình mirror Node):
- Kết quả: **30 trang HTML** (gồm `404.html`), 92 tài nguyên, khoảng 7 MB, ✓ 0 link nội bộ lỗi.
- Không lộ: 0 `localhost`, 0 đường dẫn máy, 0 login quản trị, 0 tài khoản khách thử.
- Dải thông báo tiếng Việt có ở 30/30 trang. 0 thẻ CSS header/footer Kadence.
- Playwright qua server tĩnh: 12 URL × 375/1280 = 24/24 đạt. Mỗi trang đúng 1 H1, không tràn, có dải thông báo, "Website demo" 1 lần, 0 ảnh hỏng, 0 request lỗi, 0 lỗi console (trừ 404 cố ý).

Chi tiết ở RELEASE.md, mục "Kiểm tra bản tĩnh".

### Nit vòng 2 (không chặn)
| Mã | Mức | Vị trí | Ghi chú |
| --- | --- | --- | --- |
| N9 | Nit | `sites/may-xanh-travel/qa/` (343 MB: `qc-r1` 114 MB, `qc-r2` 105 MB, `qc-r4` 96 MB…) | Ảnh và JSONL của QC chưa nằm trong `.gitignore`. Người dùng cần quyết định có đưa vào repo hay không trước khi `git add` (RELEASE bước Git, giống LK RV-7) |
| N10 | Nit | `static/may-xanh-travel/wp-content/themes/kadence/assets/css/{header,footer}.min.css` | Hai tệp còn lại từ bản thử vòng 1. Script xuất không xoá tệp và trang không tham chiếu tới chúng, nên vô hại (45 KB). Người dùng có thể xoá trước khi commit (RELEASE) |

### Checklist vòng 2
| Mục | Kết quả | Ghi chú |
| --- | --- | --- |
| Bảo mật | ĐẠT | Không đổi PHP xử lý dữ liệu. Thay đổi chỉ ở enqueue, CSS và tài liệu. Kết luận vòng 1 giữ nguyên |
| Đúng spec / phạm vi | ĐẠT | C-3 đạt trên bản tĩnh có nén (LCP 2,48 s). Ngưỡng PLAN Perf ≥ 85 đạt ở local (91). BUG-023 nằm trong phạm vi checkout |
| Quy ước | ĐẠT | Biến `$mxt_child_handle` có prefix. Không sửa Kadence (dùng API dequeue). Phiên bản theme thống nhất |
| Chất lượng | ĐẠT | Code chết đã gỡ. Comment ghi lý do (RV-MXT-01, BUG-023) |
| Ngôn ngữ & nội dung | ĐẠT | Không đổi nội dung. README có thêm Demo, Ảnh chụp (6 ảnh trong `docs/screenshots/`), Số đo. Case study nháp ở `docs/CASE-STUDY.md` |
| Tự kiểm lại tiêu chí QC | ĐẠT | Đã chạy lại C-3 (Lighthouse local và tĩnh), C-5/C-10 (1 H1, footer demo trên bản tĩnh), C-7 (log PHP, console), S5-AC5 (PHPUnit) |

## Yêu cầu sửa (vòng 2)
Không còn mục Blocker, Major hay Minor. RV-MXT-01 và RV-MXT-02 đã đóng.

---

## Vòng 1 (2026-12-05)

Reviewer chạy ở phiên riêng và chỉ đọc code. Với site, chỉ gửi GET bằng curl và Playwright (`qa/node_modules`, `channel: 'chrome'`). Không POST form, không đăng nhập quản trị, không đọc `.env`.

**Đầu vào:**
- `PLAN.md` `GATE: PASS`: T01–T27 đã tick. T12B không làm, đúng nhánh A.
- `BUILD-LOG.md` `GATE: PASS`.
- `QC-REPORT.md` vòng 3 `GATE: PASS`: 0 bug, BUG-022 đã kiểm lại.
- `SECURITY-AUDIT.md`: SEC-MXT-01…08, QC r2 xác nhận PASS.
- `node scripts/check-handoff.mjs may-xanh-travel` cho kết quả ✓ ở plan, design, build, qc.

**Phạm vi đọc:** dự án không dùng Git nên Reviewer đọc trực tiếp các phần sau.
- `wp-content/plugins/mxt-booking/`: 51 tệp PHP, khoảng 13.800 dòng (bỏ `vendor/`), cùng 9 tệp JS và CSS.
- `wp-content/themes/mxt-child/`: 10 tệp PHP, `main.css`, `theme.js`, `motion.js`.
- `seed/`.
- `dev/mxt-booking-tests/`.

Reviewer đọc kỹ các luồng có rủi ro: input, nonce, rate limit, SQL, HMAC, giá, ghế, Woo bridge, email, PDF và admin.

### Lệnh và số đo Reviewer tự chạy lại
| Lệnh / kiểm | Kết quả |
| --- | --- |
| `source scripts/env.sh` → `cd sites/may-xanh-travel && "$WPP_PHP" vendor/bin/phpcs` | exit 0: 0 lỗi, 0 cảnh báo (WordPress + PHPCompatibilityWP, text domain `mxt`, prefix `mxt_`/`Mxt_`/`MXT_`). Có 183 chú thích `phpcs:ignore`; Reviewer đã đọc hết 108 chỗ `OutputNotEscaped`. Gần như tất cả là icon SVG tĩnh (`mxt_icon()`/`mxt_child_icon()` qua `wp_kses`) hoặc HTML dựng sẵn bằng `esc_*`. `$f['attr']`, `$js_hidden`, `$err_msg()` là chuỗi cố định hoặc đã escape. Không chỗ nào in input thô |
| `dev/mxt-booking-tests`: `"$WPP_PHP" vendor/bin/phpunit` | **OK (69 tests, 1235 assertions)**. Runner dự phòng `tests/run.php`: 69 đạt, 0 lỗi. Test có ý nghĩa: 3 ca ví dụ PLAN, làm tròn trẻ em/em bé, 9/10 khách, em bé > người lớn, tuổi biên (11 tuổi 364 ngày, em bé tròn 2 tuổi), giữ/trả/hết hạn idempotent, xen kẽ không bán vượt, rollback khi lỗi lưu, kịch bản seat-spinning SEC-MXT-02, 1.000 mã không trùng |
| `bash qa/scripts/check-php-log.sh may-xanh-travel` (đầu và cuối phiên) | ✓ PASS: 0 warning, notice hay fatal |
| `wp plugin list --skip-update-check` (chỉ đọc) | Đang bật: woocommerce, sqlite-database-integration, mxt-booking, updraftplus, two-factor, limit-login-attempts-reloaded, wp-super-cache. Đang tắt (không xoá): akismet, hello. Khớp cross-site mục 7. Theme: `mxt-child` (cha Kadence) |
| `wp option get default_comment_status` / `wp config get DISALLOW_FILE_EDIT` / `WP_ENVIRONMENT_TYPE` | `closed` / `1` / `local` |
| `wp post list --post_type=post,page --post_status=publish` + `wp user list` | 18 trang và bài. Tất cả do tác giả hư cấu đứng tên (#2 Quang Minh, #3 Thu Hà), comment `closed`. Quản trị #1 không đứng tên nội dung nào |
| curl bảo mật (GET) | `/?author=1` 404 (0 lần chuỗi login); `/author/<login quản trị>/` 404; `/author/quang-minh/` 200; `/xmlrpc.php` 405 (filter đã tắt); 0 thẻ `generator`; `/wp-json/wp/v2/users` chỉ trả 2 tác giả hư cấu; `/wp-json/wp/v2/types/mxt_inquiry` 401; `/wp-json/wp/v2/mxt_inquiry` 404; `/wp-json/wp/v2/comments` `[]`; `/xac-nhan/?ma=ABCDEF&t=000…` 404; `search?from=XXX` 400 kèm message tiếng Việt; `search?from[]=HAN` 400; `/hanh-khach/` có `Cache-Control: … no-store, private`, `Referrer-Policy: same-origin`, `X-Robots-Tag: noindex`. Gọi thẳng `includes/class-mxt-pricing.php`, `templates/ticket.php`, `includes/rest.php`, `data/airports.php`, `mxt-child/functions.php` thì nhận 200 với 0 byte (có guard ABSPATH, không lộ đường dẫn); `vendor/autoload.php` 403 (router local) |
| Lighthouse mobile, local `php -S`, chạy 2 lần | Trang chủ **84 / 84**, A11y 100, BP 100, SEO 100, LCP 3,98 s, FCP 2,55–2,58 s, CLS 0, TBT 0. Trang kết quả `/tim-chuyen/?…HAN→SGN 20/12, 2+1+1`: **86 / 89**, A11y 100, BP 100, SEO 69 (noindex có chủ đích), LCP 3,15–3,46 s, CLS 0 |
| Lighthouse bản tĩnh qua server gzip tạm (mô phỏng Vercel) | Trang chủ **95**, LCP **2,78 s**, CLS 0. Bài Cẩm nang 97, LCP 2,48 s. SEO 85 là do canonical và Sitemap trong robots.txt đang ở dạng tương đối; sẽ hết khi xuất lại với `STATIC_BASE_URL`. Xem RV-MXT-01 |
| `grep -rIl "/User[s]/" sites/may-xanh-travel` (bỏ `.env`, `vendor/`) | Chỉ có `handoff/PLAN.md`, và đó là câu quy tắc "không đường dẫn `/Users/` trong repo", không phải đường dẫn thật. Code, seed, qa, README: 0 |
| `grep` `var_dump\|print_r(\|error_log(\|console.log\|debugger` và `lorem\|ipsum` và khóa `sk_/pk_/api_key/secret/password=` | 0 / 0 / 0 |

### Tự kiểm lại tiêu chí QC đã đánh PASS (Playwright của Reviewer, script trong scratchpad, không ghi vào repo)
| Tiêu chí | Kết quả Reviewer | Khớp QC |
| --- | --- | --- |
| S5-AC1 (một chiều) | `GET search` HAN→SGN 20/12/2026, 2 NL + 1 TE + 1 EB: SM101 có base 1.450.000, total **5.933.000 ₫**. Tính tay: 2 × 1.450.000 + ⌈1.087.500⌉ 1.088.000 + 145.000 + 4 × 450.000 = 5.933.000, khớp README ca 1 | Có |
| S5-AC4 | Tham số sai và tham số mảng đều trả 400 kèm `code` và message tiếng Việt; không sinh dòng mới trong debug.log | Có |
| S5-AC5 | PHPUnit 69/1235 OK, `run.php` 69 đạt | Có |
| X-2 bản tin một hàng (360) | Lệch y = 0, ô và nút cùng cao 52 px, chữ 17 px | Có |
| X-3 reduced motion | 26 phần tử reveal, 0 phần tử bị ẩn hay transform khi `reducedMotion: 'reduce'`; parallax `background-attachment: scroll`; `motion.js` 2.616 byte, không dùng thư viện | Có |
| X-4 hero (1280, 1920) | Ảnh 576 × 480, khối chữ 576 × 480; ảnh LCP có `fetchpriority="high"`, không `loading=lazy`, không nằm trong phần tử reveal | Có |
| X-6, C-5, C-10, C-8 (375, 11 trang) | Mỗi trang: 1 H1, "Website demo" đúng 1 lần, `lang="vi"`, 0 form bình luận, 0 từ tiếng Anh trong danh sách quét, không tràn ngang, 0 lỗi console (trừ 404 cố ý) | Có |
| S5-AC6 (375, kết quả) | 5 thẻ chuyến, `scrollWidth` 375 | Có |

### Đối chiếu SECURITY-AUDIT: đã sửa đúng, không sinh lỗi mới
| Mã | Kết luận Reviewer (đọc code) |
| --- | --- |
| SEC-MXT-01 | `includes/author-privacy.php` (giống mẫu xdj-core) gắn `template_redirect` ưu tiên 1. Có `?author=` thì luôn 404; tác giả không có bài/trang công khai cũng 404. Hàm gọi `nocache_headers()` và gỡ `redirect_canonical`. curl đúng như mong đợi. Phần đổi `user_nicename` giao cho người dùng |
| SEC-MXT-02 | `Mxt_Hold_Limits` là lớp thuần, có test; `hold-limits.php` đọc giới hạn qua filter. `mxt_core_handle_passengers()` giữ đúng thứ tự: nonce → honeypot → bẫy thời gian → rate limit (`pax_fail` 5/10 phút, `pax_ok` 3/giờ) → resolve → validate → `pending_block` (2 theo IP băm và 2 theo email) → giữ ghế. Chuyển khoản: tối đa 1 đơn mỗi liên hệ, trần 20 % sức chứa, giữ 4 giờ. `count_pending_by()` lấy cột từ danh sách trắng, giá trị qua `prepare` |
| SEC-MXT-03 | Plugin chỉ còn `assets data includes languages templates vendor` (vendor chỉ có dompdf, masterminds, sabberworm và autoload tự viết có guard ABSPATH). Test và composer nằm ở `dev/`. Các lớp thuần có `defined( 'ABSPATH' ) \|\| defined( 'MXT_TESTING' ) \|\| exit;`; bootstrap thoát khi không chạy CLI |
| SEC-MXT-04 | Email đã đăng ký vẫn nhận cùng trạng thái `sent`, rate limit đặt trước nhánh "đã có", `exists` đã bị gỡ khỏi `mxt_form_messages()`. Còn sót câu cũ trong docblock (N1) |
| SEC-MXT-05 | Hạn liên kết lấy từ DB (ngày bay cuối + 30 ngày, có filter) nên không cần ký thêm `h`. Hết hạn thì xử lý như liên kết sai (404). Sau 24 giờ che email và ngày sinh |
| SEC-MXT-06 | `live_order_of()` được kiểm ở `maybe_add_from_link`, `validate_checkout` và `order_created`. Đơn trùng bị huỷ kèm meta `_mxt_duplicate_of`; `order_status_changed` bỏ qua đơn trùng |
| SEC-MXT-07 | Trang luồng đặt vé gửi `nocache_headers()` và `Referrer-Policy` (curl đã xác nhận) |
| SEC-MXT-08 | `xmlrpc_enabled` false, `xmlrpc_methods` rỗng, bỏ X-Pingback và RSD, gỡ generator của WP và Woo |
| Lỗi mới? | Không thấy. Mọi `register_rest_route` đều có `permission_callback`: search/fares/form-token công khai có chủ đích, lookup kiểm nonce `wp_rest`. Admin dùng `manage_options` + `check_admin_referer` theo hành động và id. `mxt_form_return_url()` qua `wp_validate_redirect`. JS `results.js` escape mọi giá trị trước khi đưa vào `innerHTML`. Cổng sandbox chỉ chạy khi môi trường khác `production` (N8) |

### Checklist
| Mục | Kết quả | Ghi chú |
| --- | --- | --- |
| Bảo mật | ĐẠT | Input kiểm kiểu trước khi sanitize (`mxt_input_string`/`mxt_input_list`/REST `validate_callback`). Escape đầy đủ. 100 % SQL qua `prepare`, cột và ORDER BY lấy từ danh sách trắng. Mọi form có nonce, honeypot, token HMAC ≥ 3 s, rate limit theo IP băm và PRG. Giá tính lại ở server và đối chiếu với tổng Woo. Trừ ghế nguyên tử, chuyển trạng thái bằng CAS. Email khách chỉ gửi khi `confirmed`. `/xac-nhan/` dùng HMAC, `hash_equals` và có hạn. Tra cứu trả lời giống nhau khi sai mã hay sai email. Không có khóa thật, không lộ login quản trị, XML-RPC tắt, không có generator, không có file dev trong plugin |
| Đúng spec / phạm vi | ĐẠT (trừ RV-MXT-01) | 9 hạng mục "Phần tự code" của spec đều có. WooCommerce nhánh A đúng PLAN mục 8. Plugin đúng cross-site mục 7. Form liên hệ lưu `mxt_inquiry` và gửi email quản trị. Bản tin một hàng. Hero cân đối. Reduced motion. Không bình luận. Footer demo 1 lần. Tác giả hư cấu. **C-3 (LCP < 2,5 s, Perf ≥ 85) chưa đạt ở trang chủ, có nguyên nhân trong code: RV-MXT-01** |
| Quy ước | ĐẠT | Prefix `mxt_core_*`/`mxt_*`/`Mxt_`/`MXT_` (plugin) và `mxt_child_*` (theme). Text domain `mxt`. CSS/JS qua `wp_enqueue_scripts`, defer. CPT, taxonomy, bảng và REST nằm trong plugin; theme chỉ hiển thị. Không sửa Kadence hay plugin bên thứ ba (đổi qua hook). Seed idempotent theo khóa (BUILD-LOG ghi số đếm 2 lần chạy). Không dùng Git nên không áp dụng commit message |
| Chất lượng | ĐẠT (có nit) | Lõi nghiệp vụ tách thành lớp thuần có test (Pricing, Seat_Service + interface repository, Hold_Limits, Booking_Ref). Không có debug sót, không truy vấn thừa rõ ràng. Một số hàm dựng HTML dài (N3). Sẽ có code chết sau RV-MXT-01 (N7) |
| Ngôn ngữ & nội dung | ĐẠT | Phía khách 100 % tiếng Việt có dấu, gồm cả chuỗi Woo, Kadence, LLAR (`i18n-overrides.php`). Nội dung thật, không Lorem. Ảnh Unsplash có nguồn trong README và `design/assets/CREDITS.md`. Logo, icon, favicon tự vẽ. Tên hãng hư cấu |
| Tự kiểm lại tiêu chí QC | ĐẠT | Đã chạy lại S5-AC1, S5-AC4, S5-AC5, S5-AC6, X-2, X-3, X-4, X-6, C-5, C-8, C-10; mọi kết quả khớp QC |

### Đánh giá BUG-013 (Perf trang chủ 84 < 85): **yêu cầu sửa** (RV-MXT-01), không chấp nhận chỉ để MANUAL
Lý do cụ thể, có số đo:
1. **Nguyên nhân chính nằm trong code, không do môi trường.** LCP của trang chủ chia theo pha: TTFB 451 ms, load delay 304 ms, load time 121 ms, **render delay 3.105 ms (78 %)**. Ảnh hero đã preload nên tải nhanh; thứ giữ màn hình trắng là 4 tệp CSS chặn hiển thị. Theo audit `unused-css-rules`, `kadence/assets/css/header.min.css` (25 KB) và `footer.min.css` (20 KB) **100 % không dùng**. Lý do: `mxt_child_swap_header_footer()` đã gỡ header và footer của Kadence rồi in markup riêng, nhưng CSS của chúng vẫn được nạp trên mọi trang. `header.min.css` nạp chặn hiển thị trong `<head>`.
2. **Có bằng chứng sửa an toàn.** Reviewer chép bản tĩnh vào scratchpad rồi gỡ 2 thẻ `<link>` đó ở `/`, `/lien-he/`, `/hanh-ly-xach-tay-va-ky-gui/`. So ảnh toàn trang ở 375 và 1280 (reduced motion), cộng ảnh menu di động đang mở ở 375: **giống nhau từng byte PNG** (6/6 toàn trang, 3/3 menu).
3. **Hiệu quả đo được.** Cùng server gzip: trang chủ Perf 95 → **97**, LCP 2,78 s → **2,48 s**, đạt C-3 (< 2,5 s) ngay trên bản tĩnh mà người dùng sẽ deploy. Nếu giữ nguyên, trang chủ trượt C-3 kể cả khi đã nén (2,78 s), và PageSpeed thật trên Vercel nhiều khả năng cũng trượt.
4. Không đổi ngưỡng. Nén gzip trên hosting vẫn là việc của người dùng (RELEASE). Sau khi sửa, BUG-013 chỉ còn phần MANUAL: đo PageSpeed thật.

## Yêu cầu sửa (vòng 1)
| Mã | Mức | File:dòng | Vấn đề | Cách sửa gợi ý ("Xong khi…") |
| --- | --- | --- | --- | --- |
| RV-MXT-01 | **Major** | `wp-content/themes/mxt-child/functions.php:88-135` (`mxt_child_enqueue_assets`), `:146-156` (`mxt_child_async_footer_css`) | CSS header và footer của Kadence (`kadence-header` 25 KB, chặn hiển thị trong `<head>`; `kadence-footer` 20 KB) vẫn nạp trên mọi trang dù child theme đã thay toàn bộ markup header/footer. Lighthouse báo 100 % không dùng. Hậu quả: trang chủ mobile Perf 84, LCP 3,98 s ở local; bản tĩnh có gzip LCP 2,78 s. Trượt C-3 (LCP < 2,5 s) và ngưỡng PLAN (Perf ≥ 85), tức BUG-013 | Trong `mxt_child_enqueue_assets()` thêm `wp_dequeue_style( 'kadence-header' ); wp_dequeue_style( 'kadence-footer' );` cho mọi trang phía khách. Nếu Kadence in lazily qua `print_styles` thì gỡ đúng điểm đó. Gỡ `mxt_child_async_footer_css()` và `add_filter( 'style_loader_tag', … )` (thành code chết, N7). Bump `MXT_CHILD_VERSION`. **Xong khi:** (a) không trang nào còn `kadence-header-css` / `kadence-footer-css`; (b) so ảnh toàn trang trước/sau ở 375 và 1280 trên `/`, `/tim-chuyen/?…`, `/hanh-khach/?…`, `/lien-he/`, một bài Cẩm nang, `/tra-cuu-dat-cho/`, 404, `/gio-hang/`, `/thanh-toan/` (có hàng nếu được), `/tai-khoan/` (đăng nhập) giống nhau, hoặc khác biệt được giải thích và sửa bằng CSS của child; menu di động mở và đóng như cũ; (c) Lighthouse mobile local trang chủ ≥ 85, ghi LCP vào BUILD-LOG; (d) axe 0, `check-php-log` PASS, PHPCS exit 0; (e) xoá cache WP Super Cache sau khi sửa |
| RV-MXT-02 | Minor | `sites/may-xanh-travel/README.md:28-59` (mục "Cài từ đầu") | `vendor/` của plugin nằm trong `.gitignore` (gồm cả `vendor/autoload.php` tự viết), nhưng các bước cài từ đầu không có bước cài Dompdf. Bước này chỉ có ở "Công cụ phát triển" với chữ "khi deploy". Người clone repo về làm theo README sẽ bị `/xac-nhan/?tai=pdf` trả 500 và email xác nhận không kèm PDF (S5-AC3, C-11, DoD "cài lại được theo README") | Thêm bước 4b vào "Cài từ đầu" (trước `seed/setup.sh`), lệnh cụ thể chạy trong `sites/may-xanh-travel/dev/mxt-booking-tests/`: `COMPOSER_VENDOR_DIR=../../wp-content/plugins/mxt-booking/vendor "$WPP_PHP" <đường dẫn composer.phar của LocalWP> install --no-dev`. Ghi rõ composer sẽ thay `autoload.php` tự viết bằng autoload của Composer, cả hai đều dùng được. Thêm 1 dòng kiểm: `ls wp-content/plugins/mxt-booking/vendor/dompdf`. Sửa dòng README "Lighthouse mobile trang chủ 85" (`:221`) theo số mới sau RV-MXT-01. **Xong khi** README có bước này và không còn số cũ |

### Nit (không chặn, không tính vào gate)
| Mã | Mức | File:dòng | Ghi chú |
| --- | --- | --- | --- |
| N1 | Nit | `wp-content/plugins/mxt-booking/includes/form-newsletter.php:4` | Docblock đầu tệp còn ghi email đã có thì "vẫn báo 'Bạn đã trong danh sách'". Sau SEC-MXT-04 hành vi là trả `sent` giống email mới; nên sửa câu cho khớp |
| N2 | Nit | `wp-content/themes/mxt-child/style.css:6` | `Version: 0.1.0` khác `MXT_CHILD_VERSION` `0.2.1` (`functions.php:14`). Nên để hai giá trị trùng nhau (AKD đã sửa tương tự ở N3) |
| N3 | Nit | `includes/passenger-form.php:356` (194 dòng), `shortcodes.php:165` (136), `results-page.php:36` (118), `post-types.php:105` (110) | Các hàm dựng HTML hoặc khai báo dài. Logic đã tách ra helper, nhưng nên chuyển phần markup sang `templates/*.php` để dễ bảo trì. Không cần làm trong vòng này |
| N4 | Nit | `handoff/BUILD-LOG.md`, `QC-REPORT.md`, `SECURITY-AUDIT.md` | Login quản trị local được ghi nguyên văn trong tài liệu sẽ lên repo công khai. Bản tĩnh không lộ (đã kiểm). Khi có hosting thật: tạo tài khoản quản trị với login khác, không chỉ đổi nicename (ghi vào RELEASE "Việc của bạn", giống LK RV-6) |
| N5 | Nit | `/readme.html`, `/license.txt` (core) | Local vẫn trả 200. RELEASE đã có luật deny cho hosting |
| N6 | Nit | `static/may-xanh-travel/robots.txt`, canonical | Xuất tương đối nên Lighthouse SEO của bản tĩnh là 85. Sẽ hết sau khi người dùng xuất lại với `STATIC_BASE_URL` (đã có trong RELEASE) |
| N7 | Nit | `wp-content/themes/mxt-child/functions.php:146-156` | Sẽ thành code chết khi làm RV-MXT-01. Gỡ cùng lúc |
| N8 | Nit | `includes/woo-config.php:33-35` | Cổng sandbox bật cho mọi môi trường khác `production` (kể cả `staging`). Hợp lý cho demo, vé không có giá trị. Nên ghi thêm 1 câu trong README phần Thanh toán |

### Ghi chú quy trình
- Trong lúc đánh giá BUG-013, Reviewer đã chạy thử `bash scripts/static-export.sh may-xanh-travel` để đo bản tĩnh có nén. Kết quả: 30 trang HTML, 94 tài nguyên, khoảng 7 MB, ✓ 0 link nội bộ lỗi, 0 `localhost`, 0 lần login quản trị hay tài khoản khách thử. Dải thông báo tiếng Việt có ở 30/30 trang. `/tim-chuyen/`, `/tra-cuu-dat-cho/`, `/lien-he/` có ghi chú tĩnh và `fieldset disabled`. Không có trang hay link `/hanh-khach/`, `/thanh-toan/`, `/xac-nhan/`. Playwright 12 URL × 375/1280 qua server tĩnh: 0 request lỗi, 0 lỗi console (trừ 404 cố ý), CSS, font và ảnh tải đủ.
- **Đây là bản thử của vòng 1, chưa phải bản phát hành.** `static/may-xanh-travel/` sẽ được Reviewer xuất lại ở vòng 2 sau khi RV-MXT-01 xong. Người dùng chưa nên commit thư mục này. RELEASE.md giữ nguyên tới khi APPROVED.
- Không tạo bản ghi nào, không gửi POST nào, không đọc `.env`. Server tĩnh tạm (cổng 8898/8899) do Reviewer mở, chỉ nghe 127.0.0.1, và đã được tắt.

### Việc tiếp theo
- wp-builder: sửa RV-MXT-01, RV-MXT-02 (và N1, N2, N7 nếu tiện), ghi BUILD-LOG mục "Fix review r1" kèm số đo "Xong khi".
- qa-tester: hồi quy hẹp. Gồm so ảnh và layout 6 khung trên các trang ở RV-MXT-01(b), menu di động, Woo (giỏ, thanh toán, tài khoản), axe, Lighthouse trang chủ và trang kết quả.
- reviewer vòng 2: kiểm lại, xuất tĩnh chính thức, viết RELEASE.md, README (ảnh chụp, Demo), `docs/CASE-STUDY.md`.

GATE: APPROVED
