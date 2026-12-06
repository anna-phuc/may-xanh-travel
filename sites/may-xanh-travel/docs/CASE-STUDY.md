# Case study – Mây Xanh Travel: plugin đặt vé máy bay trên WordPress

> Bản nháp do Reviewer viết ngày 2026-12-05. Chỗ ghi `[đo sau khi deploy]` sẽ điền sau khi có link Vercel và video.
> Website demo cho portfolio, vé không có giá trị sử dụng. Hãng bay, tác giả và khách hàng đều là nhân vật hư cấu.

## Vấn đề

Đại lý vé máy bay nội địa (hư cấu) cần một website tiếng Việt, giá VND, đi trọn luồng
**tìm chuyến → chọn vé → nhập hành khách → thanh toán → nhận mã đặt chỗ và vé điện tử**. Yêu cầu nghiệp vụ:

- Giá tính theo loại khách: trẻ em 75 %, em bé 10 %, thuế phí 450.000 ₫/khách/chiều. Khách không thể sửa giá phía trình duyệt.
- Giữ chỗ 15 phút, sau đó tự trả ghế. Hai khách cùng giành những ghế cuối thì không được bán vượt.
- Khách tra cứu được đặt chỗ của mình nhưng không xem được đặt chỗ của người khác.
- Có trang quản trị cho nhân viên: lọc đặt chỗ, xác nhận chuyển khoản, sửa giá/ghế từng chuyến, xuất CSV.
- Chạy được trên mobile 375 px. Mọi chữ (kể cả lỗi REST, email, PDF) bằng tiếng Việt có dấu.

Ràng buộc: không có GDS hay API hãng bay, không khóa thanh toán thật, WordPress chạy local trên SQLite. Ngoài WooCommerce
và 4 plugin vận hành được phép, mọi chức năng khác phải tự viết.

## Giải pháp

- **Lõi nghiệp vụ tách khỏi WordPress.** `Mxt_Pricing` (tính giá), `Mxt_Seat_Service` + interface repository (giữ, xác nhận,
  trả, hết hạn ghế), `Mxt_Hold_Limits` (chống giữ ghế hàng loạt) và `Mxt_Booking_Ref` (mã 6 ký tự) là PHP thuần. Nhờ vậy
  lõi test được bằng PHPUnit mà không cần nạp WordPress.
- **Dữ liệu theo ngày nằm trong bảng riêng**, không dùng post meta. `wp_mxt_flight_days` lưu lịch 60 ngày và ghế còn lại
  của từng hạng; `wp_mxt_holds` và `wp_mxt_bookings` lưu giữ chỗ và đặt chỗ. Ghế trừ nguyên tử
  `UPDATE … SET seats = seats - n WHERE seats >= n`, đổi trạng thái bằng compare-and-set, nên không âm ghế và không trả ghế hai lần.
- **WooCommerce chỉ làm lớp giỏ và thanh toán.** Mỗi đặt chỗ thành 1 dòng sản phẩm ảo. Giá luôn được tính lại ở server.
  Checkout so tổng của WooCommerce với báo giá của plugin. Store API và `add-to-cart` bị chặn. Một đặt chỗ chỉ sinh một đơn.
- **REST API riêng `mxt/v1`.** `search` có validate kiểu từng tham số, trả 400 kèm thông báo tiếng Việt. `lookup` cần nonce,
  có rate limit, và trả cùng một câu khi sai mã hay sai email. `form-token` phục vụ bẫy thời gian cho form trên trang đã cache.
- **Bảo mật form:** kiểm kiểu input → nonce → honeypot → token HMAC ≥ 3 s → rate limit theo IP đã băm → validate → PRG.
  Trang `/xac-nhan/` chỉ mở bằng liên kết ký HMAC và có hạn dùng.

## Phần tự code

| Khối | Nội dung |
| --- | --- |
| Plugin `mxt-booking` (~13.800 dòng PHP, 9 tệp JS không thư viện) | CPT chuyến bay mẫu, taxonomy hãng bay, 3 bảng tùy chỉnh, WP-CLI sinh lịch bay, REST, form tìm chuyến (combobox sân bay, date picker dùng được bằng bàn phím), trang kết quả lọc/sắp xếp không tải lại, form hành khách động theo số khách, giữ chỗ + WP-Cron, cầu nối WooCommerce, cổng thanh toán sandbox, email HTML + text, vé PDF (Dompdf), trang quản trị + CSV, form liên hệ/bản tin, SEO + JSON-LD |
| Child theme `mxt-child` (Kadence) | Header/footer riêng, trang chủ 7 khối, font Be Vietnam Pro tự host, chuyển động nhẹ (tắt khi bật reduced motion), giao diện My account |
| Kiểm thử | 69 test PHPUnit / 1.235 assertion (tính giá, tuổi biên, giữ/trả ghế, xen kẽ không bán vượt, kịch bản giữ ghế hàng loạt, 1.000 mã không trùng); Playwright + axe ở 6 khung hình |

## Kết quả

| Chỉ số | Số đo |
| --- | --- |
| Tổng tiền đúng công thức | HAN → SGN 2 NL + 1 TE + 1 EB: 5.933.000 ₫ (một chiều) / 11.267.000 ₫ (khứ hồi) / 11.217.000 ₫ (khứ hồi + `BAYDI50K`), khớp tính tay |
| Không bán vượt | 16 tiến trình song song giành 12 ghế: đúng 12 lượt giữ thành công, ghế không âm |
| Chất lượng code | PHPCS (WordPress Coding Standards) 0 lỗi, 0 cảnh báo; 0 PHP warning/notice khi bật WP_DEBUG |
| Truy cập (axe) | 0 vi phạm trên 22 trang × 375/1280, kể cả checkout và My account |
| Lighthouse mobile – local, không nén | Trang chủ 91, LCP 3,08 s, CLS 0 (trước khi tối ưu CSS: 84, LCP 3,98 s) |
| Lighthouse mobile – bản tĩnh qua gzip | Trang chủ 97, LCP 2,48 s, CLS 0; A11y 100, Best Practices 100 |
| Bảo mật | 1 vòng audit (8 mục, 2 Medium) → sửa hết: chặn lộ login qua trang tác giả, giới hạn giữ chỗ chưa thanh toán, tắt XML-RPC, `no-store` cho trang có dữ liệu cá nhân, liên kết xác nhận có hạn |
| PageSpeed Insights thật (Vercel) | `[đo sau khi deploy]` |
| Video luồng đặt vé | `[đo sau khi deploy]` (link video) |

## Bài học

- Lõi nghiệp vụ viết thuần PHP giúp test nhanh (69 test chạy trong 0,01 s). Tầng WordPress chỉ còn làm việc kết nối.
- Khi thay header/footer của theme cha, phải gỡ luôn CSS của phần bị thay. 45 KB CSS chặn hiển thị không dùng tới đã làm
  LCP trang chủ chậm gần 1 giây.
- Form trên trang đã cache cần token thời gian lấy qua endpoint không cache. Nếu in sẵn token trong HTML thì bẫy thời gian bị "đóng băng" theo bản cache.
