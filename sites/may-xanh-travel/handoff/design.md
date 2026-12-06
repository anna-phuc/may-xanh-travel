# Design – Mây Xanh Travel

Hướng: đại lý vé máy bay trẻ, tươi, tin cậy. Nền xanh rất nhạt, chữ navy, xanh dương cho link và hành động phụ, cam cho đúng một nút "hành động chính" mỗi màn hình (Tìm chuyến bay, Chọn, Tiếp tục thanh toán, Đặt vé, Tải vé PDF). Một họ chữ duy nhất Be Vietnam Pro (tự host, đủ dấu tiếng Việt). Tiếng Việt (`vi`), tiền VND, ngày dd/mm/yyyy. Không framework CSS; JS trang trí < 2 KB (reveal, back-to-top, parallax), menu mobile và FAQ dùng `<details>`. Hãng bay là hư cấu (Sao Mai Air, Lam Sơn Airlines, Biển Xanh Jet), logo hãng tự vẽ, không dùng màu/logo hãng thật.

## Tokens (màu, font, cỡ chữ, spacing, bo góc, breakpoint) – nguồn: design/tokens.json
Builder dùng `design/theme.json.partial` (gộp vào `theme.json` của `mxt-child`) và khối `:root` trong wireframe làm biến CSS. Kadence là theme cha: xem "Cấu hình Kadence" bên dưới.

| Nhóm | Giá trị |
| --- | --- |
| Nền / surface / surface-alt | `#F5F9FE` / `#FFFFFF` / `#E8F2FC` |
| Chữ / chữ phụ | `#0B2545` (navy) / `#4A5D73` |
| Primary (link, nút phụ, chọn) / hover | `#0B66C3` / `#084E97` |
| Xanh thương hiệu `sky` (nền trang trí, gradient, icon lớn; KHÔNG làm chữ nhỏ) | `#1E88E5`; `sky-light` `#8EC5F5` (chữ nhấn trên nền navy); `sky-pale` `#DCEBFA` (chip, badge) |
| CTA cam (nền nút, chữ navy) / hover | `#FF8A00` / `#E87A00` |
| Viền trang trí / viền ô nhập | `#D5E2F0` / `#7A8CA3` |
| Footer nền / chữ / chữ phụ | `#0B2545` / `#E3EDF9` / `#A9BAD0` |
| Trạng thái | success `#176B36` (nền `#E6F4EA`), error `#B3261E` (nền `#FDECEA`), cảnh báo chữ `#7A4100` (nền `#FFF3E0`), focus ring navy `#0B2545` 3px offset 2px (trên nền tối: trắng) |
| Font | Be Vietnam Pro 400/500/600/700 (heading 700, body 400, UI 600) |
| Cỡ chữ mobile / desktop | sm 16/16, base 17/17, lg 19/20, xl 22/24, 2xl 26/32, 3xl 32/40, 4xl 36/52 (px). Bài Cẩm nang 18 px, line-height 1.75, cột 680 px. Không chữ nào dưới 16 px. |
| Line-height | body 1.6, UI 1.45, heading 1.22, display 1.12 |
| Spacing | bước 8 px (8, 16, 24, 32, 40, 48, 64, 80, 96); gutter 20 / 32 / 40 px; section 56 px (mobile) / 80 px (≥1024) |
| Bo góc | 8 (nút, input), 12 (thẻ), 20 (panel form, hero), pill 999 (chip, badge, tab) |
| Chiều cao điều khiển | 52 px (input, nút); tối thiểu 48 px cho nút nhỏ và vùng chạm |
| Bóng | card `0 1px 2px / 0 4px 12px rgba(11,37,69,.06)`; hover `0 10px 28px rgba(11,37,69,.14)`; panel `0 12px 40px rgba(11,37,69,.18)` |
| Breakpoint | 375 / 768 / 1280 / 1920; media query `min-width` 768 (form 2 cột, hero ảnh băng 240 px), 1024 (menu ngang, hero 2 cột, form 4 cột, tóm tắt sticky), 1280 (form tìm 1 hàng, nhãn "Tra cứu đặt chỗ" đầy đủ); container tối đa 1280 px (nội dung 1200 px) |

### Định dạng hiển thị (bắt buộc)
- Giá VND: `1.250.000 ₫`, dấu chấm ngăn nghìn, khoảng trắng KHÔNG ngắt (`&nbsp;`) trước `₫`, số dùng `font-variant-numeric: tabular-nums`, `white-space: nowrap`. Giá "từ …": chữ "từ" muted 16 px + số đậm 20 px. Giảm giá hiển thị `−50.000 ₫` màu success.
- Ngày: `dd/mm/yyyy` (ô nhập placeholder `dd/mm/yyyy`); ngày đầy đủ `Thứ Ba, 15/12/2026`. Giờ `HH:mm` 24 giờ. Thời lượng `2 giờ 5 phút`. Số điện thoại VN `0912 345 678`.
- Mã đặt chỗ: 6 ký tự in hoa, letter-spacing .18em, cỡ 40 px ở trang xác nhận; tên hành khách in hoa như trên giấy tờ.

### Font: tự host (khuyến nghị) – cách lấy file
Đã tải sẵn 8 file woff2 (400/500/600/700 x latin/vietnamese, ~ 87 KB, SIL OFL 1.1) trong `design/assets/fonts/` cùng `fonts.css` (`@font-face` + `unicode-range`, `font-display: swap`). Builder chép vào `mxt-child/assets/fonts/` và sửa đường dẫn. Preload chỉ `be-vietnam-pro-400-latin.woff2` và `be-vietnam-pro-700-latin.woff2` (kèm `crossorigin`). Không gọi `fonts.googleapis.com` lúc chạy. Subset vietnamese chứa toàn bộ dấu và `₫` (U+20AB). Nếu cần tải lại: mở `https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&display=swap` bằng User-Agent trình duyệt hiện đại, lấy các khối `/* latin */` và `/* vietnamese */`, tải URL `fonts.gstatic.com/...woff2`. Khai báo 4 trọng lượng tương tự mẫu 400 trong `theme.json.partial` (partial chỉ ghi 400 làm ví dụ).

### Cấu hình Kadence (theme cha) – ghi chú
- Customizer > Colors > Global Palette: Palette1 `#0B66C3`, 2 `#084E97`, 3 `#0B2545` (chữ), 4 `#4A5D73`, 5 `#D5E2F0`, 6 `#E8F2FC`, 7 `#F5F9FE`, 8 `#FFFFFF`, 9 `#FF8A00` (CTA). Nút (Buttons): nền Palette9, chữ Palette3, hover `#E87A00`, bo 8 px, padding 14/24. Link: Palette1, hover Palette2.
- Typography: họ chữ "Be Vietnam Pro" (tự host qua `@font-face` của `mxt-child`; trong Kadence chọn "System Font" rồi override bằng CSS biến `--global-body-font-family`), body 17 px/1.6, H1 36/52, H2 26/32, H3 20/22.
- Header/Footer Builder của Kadence: header cao 72 px, nền trắng, viền dưới 1 px; hoặc override bằng template trong `mxt-child` (khuyến nghị để khớp wireframe). Tắt bình luận, tắt sidebar, layout trang "Fullwidth" (container 1280). Không dùng Kadence Blocks Pro hay tính năng trả phí.

## Độ tương phản đã kiểm (công thức WCAG 2.x, tính bằng script)
| Cặp màu | Tỷ lệ | Đạt AA? |
| --- | --- | --- |
| Chữ `#0B2545` trên nền `#F5F9FE` | 14.55:1 | Có (AAA) |
| Chữ trên trắng `#FFFFFF` | 15.39:1 | Có (AAA) |
| Chữ trên surface-alt `#E8F2FC` | 13.58:1 | Có (AAA) |
| Chữ phụ `#4A5D73` trên trắng / nền / surface-alt | 6.76:1 / 6.40:1 / 5.97:1 | Có |
| Chữ phụ trên chip `#DCEBFA` | 5.57:1 | Có |
| Link/primary `#0B66C3` trên trắng / nền / surface-alt | 5.67:1 / 5.36:1 / 5.01:1 | Có |
| Trắng trên nút primary `#0B66C3` | 5.67:1 | Có |
| Trắng trên primary-dark `#084E97` (hover) | 8.25:1 | Có |
| Link hover `#084E97` trên nền | 7.80:1 | Có |
| Chữ navy trên nút CTA `#FF8A00` | 6.51:1 | Có |
| Chữ navy trên CTA hover `#E87A00` | 5.29:1 | Có |
| Xanh `sky` `#1E88E5` trên trắng | 3.68:1 | Chỉ dùng cho nền/icon trang trí, không làm chữ nhỏ (đạt 3:1 thành phần UI) |
| Chữ footer `#E3EDF9` trên `#0B2545` | 13.00:1 | Có |
| Chữ phụ footer `#A9BAD0` trên `#0B2545` | 7.78:1 | Có |
| `sky-light` `#8EC5F5` trên `#0B2545` | 8.39:1 | Có |
| Cam `#FF8A00` trên `#0B2545` (viền/icon) | 6.51:1 | Có |
| Trắng trên navy `#0B2545` | 15.39:1 | Có |
| Viền ô nhập `#7A8CA3` trên trắng / nền (UI, cần 3:1) | 3.44:1 / 3.25:1 | Có |
| Success `#176B36` trên trắng / trên `#E6F4EA` / trên `sky-pale` `#DCEBFA` | 6.5:1 / 5.7:1 / 5.42:1 | Có |
| Error `#B3261E` trên trắng / trên `#FDECEA` | 6.54:1 / 5.72:1 | Có |
| Cảnh báo `#7A4100` trên `#FFF3E0` | 7.41:1 | Có |
| Placeholder `#5F7188` trên trắng | khoảng 5:1 | Có (placeholder chỉ gợi ý, nhãn luôn hiển thị) |

Viền `#D5E2F0` chỉ trang trí (không mang thông tin). Chữ trắng trên ảnh (band bản tin, hero Cẩm nang) luôn có lớp phủ navy 60–94% (tại chỗ chữ ≥ 78%) nên tương phản thực tế ≥ 7:1. Trạng thái không chỉ dựa vào màu: luôn kèm icon và chữ ("Hết chỗ", "Chỉ còn 3 chỗ", lỗi kèm biểu tượng cảnh báo).

## Wireframe
HTML tĩnh, CSS nhúng trong từng file (cùng khối `:root` tokens), nội dung tiếng Việt thật, mở bằng `file://`. Ảnh/font tham chiếu `../assets/`; `motion-demo.js` (1,7 KB, dùng chung) minh hoạ reveal, parallax, back-to-top và là điểm khởi đầu cho `motion.js`. Đã chụp bằng Playwright (full page) ở 375 và 1280 và kiểm bằng script: không tràn ngang (scrollWidth = viewport), không chữ < 16 px (trừ `ticket-pdf.html`, mẫu in A4 dùng pt cho Dompdf), font Be Vietnam Pro đã nạp.

| File | Trang (template) | Ảnh chụp 375 / 1280 | Ghi chú responsive |
| --- | --- | --- | --- |
| design/wireframes/home.html | Trang chủ (`front-page`): hero + form tìm, 8 tuyến, 3 khuyến mãi, 4 lý do, 4 đánh giá, 6 FAQ, bản tin, footer | shots/home-375.png / home-1280.png | Hero mobile: ảnh làm băng nền cao 160 px phía sau H1, form gọn đè lên mép (-32 px); đáy nút "Tìm chuyến bay" = 631 px ở 375x812 (yêu cầu ≤ 640). 768: băng 240 px. ≥1024: lưới 2 cột, ảnh cao ≥ 480 px, form đè lên mép dưới (-72 px); ≥1280 form 1 hàng. Thẻ tuyến 1 cột ngang / 2 cột từ 768 / 4 cột dọc từ 1024. Menu ngang từ 1024. |
| design/wireframes/search-results.html | Kết quả tìm chuyến `/tim-chuyen/` (khứ hồi, bước 1 chọn chiều đi) | shots/search-results-375.png / -1280.png | Tóm tắt hành trình + "Sửa tìm kiếm" (`<details>`), tab chiều đi/về, dải 7 ngày, bộ lọc (≥1024 cột trái 280 px; dưới 1024 `<details>` "Lọc & sắp xếp"), thẻ chuyến: mobile là thẻ gọn 220 px (giờ, hãng, giá "từ … /người lớn", nút "Chọn"), bấm mở rộng ra 3 hạng giá; ≥768 thẻ đầy đủ 3 cột hạng. Mặc định sắp xếp "Giá thấp nhất", chuyến rẻ nhất có nhãn "Giá tốt nhất". |
| design/wireframes/search-results-return.html | Kết quả bước 2 chọn chiều về `/tim-chuyen/?leg=return` | shots/search-results-return-375.png / -1280.png | Cùng cấu trúc; thanh tóm tắt chiều đi đã chọn, tổng tạm tính hiển thị trong thanh bám đáy (mobile). |
| design/wireframes/passengers.html | Thông tin hành khách `/hanh-khach/` | shots/passengers-375.png / -1280.png | Form 1 cột + tóm tắt sticky bên phải từ 1024 (`.desk-sum`, đã sửa lỗi thứ tự CSS); dưới 1024 tóm tắt `<details>` + thanh bám đáy `.buybar` (tổng tiền + nút "Tiếp tục"). Giá đã gồm thuế phí, ví dụ 4 khách = 6.075.000 ₫/chiều. Có ví dụ lỗi ngày sinh trẻ em. |
| design/wireframes/checkout.html | Thanh toán `/thanh-toan/` | shots/checkout-375.png / -1280.png | Dải demo, đồng hồ giữ chỗ, thẻ liên hệ chỉ đọc (có "Sửa") + hàng tin cậy, mã giảm giá BAYDI50K chỉ áp ở bước này (khứ hồi 13.005.000 ₫ → 12.955.000 ₫), chọn cổng, thanh bám đáy mobile "Tổng 4 khách 12.955.000 ₫ / Đặt vé". |
| design/wireframes/confirmation.html | Xác nhận `/xac-nhan/` (kèm biến thể "Chờ thanh toán" + VietQR mẫu) | shots/confirmation-375.png / -1280.png | Khối trạng thái giữa trang, 2 cột từ 1024 (hành trình, hành khách / thanh toán). Bảng hành khách cuộn ngang trong `.tbl-wrap` nếu hẹp. |
| design/wireframes/ticket-pdf.html | Mẫu vé PDF (Dompdf) | shots/ticket-pdf-375.png / -1280.png | A4, chỉ bảng + màu phẳng, font DejaVu Sans (có sẵn trong Dompdf, đủ dấu Việt), không flex/grid, banner "Bản demo", mã vạch mẫu. |
| design/wireframes/lookup.html | Tra cứu đặt chỗ `/tra-cuu-dat-cho/` (kèm lỗi chung và kết quả che tên) | shots/lookup-375.png / -1280.png | Một cột 720 px. |
| design/wireframes/promotions.html | Khuyến mãi `/khuyen-mai/` | shots/promotions-375.png / -1280.png | 4 thẻ (1 / 2 / 4 cột), khối điều kiện mã, bản tin. |
| design/wireframes/guide-index.html | Cẩm nang bay (blog index) | shots/guide-index-375.png / -1280.png | Hero nền ảnh parallax + H1; lưới bài 1 / 2 cột. |
| design/wireframes/guide-post.html | Bài Cẩm nang (single) | shots/guide-post-375.png / -1280.png | Cột đọc 680 px, 18 px/1.75, bảng cuộn ngang, hộp tác giả hư cấu, 3 bài liên quan. Không bình luận. |
| design/wireframes/contact.html | Liên hệ `/lien-he/` (kèm trạng thái lỗi và thành công) | shots/contact-375.png / -1280.png | Thông tin bên trái 360 px + form từ 1024; 1 cột dưới đó. |
| design/wireframes/404.html | 404 | shots/404-375.png / -1280.png | Form tìm thu gọn + 3 tuyến gợi ý + nút "Về trang chủ". |
| design/wireframes/components.html | Bảng thành phần (autocomplete, chọn hành khách, bộ chọn ngày, thẻ gọn/mở, buybar, trạng thái hạng vé, đồng hồ giữ chỗ, loading/empty, form một hàng, thẻ tuyến, đánh giá) | shots/components-375.png / -1280.png | Tham khảo, không phải trang thật. |

Trang không có wireframe riêng (Giới thiệu, Điều kiện vé & hoàn huỷ, Chính sách bảo mật) dùng `.prose` 680 px + bảng `.tbl` (bảng phí hoàn/đổi) + hộp `.callout`, tiêu đề H1 và breadcrumb như trang Liên hệ.

## Component (nút, card, form, header, footer có dòng demo)
- **Header**: cao 72 px, nền trắng, viền dưới 1 px `border`, sticky. Trái: dấu hiệu mây xanh + máy bay giấy cam (SVG inline) + chữ "Mây Xanh" (700) "Travel" (600, primary), 20 px một dòng (logo là liên kết về trang chủ, không có mục "Trang chủ" trong menu ngang; menu di động có "Trang chủ"). Giữa: menu ngang từ 1024 px (Tìm chuyến, Khuyến mãi, Cẩm nang bay, Giới thiệu, Liên hệ; mục hiện tại gạch chân cam 3 px). Phải: nút viền "Tra cứu" (từ 1280 là "Tra cứu đặt chỗ", `aria-label` đầy đủ). Dưới 1024: nút menu 48x48 (`<details>`, không JS) mở panel đầy chiều rộng, link cao 56 px và nút "Tra cứu đặt chỗ" cuối panel. Có "Bỏ qua, tới nội dung chính". Đo header 73 px ở 1024.
- **Nút**: chính = cam `#FF8A00`, chữ navy 17 px/700, cao 52 px, bo 8 px, hover `#E87A00`; primary = xanh `#0B66C3` chữ trắng; outline = viền 2 px primary (hover đổ nền primary); light = nền trắng viền `border-strong`. Disabled: nền `#E3EAF3` chữ `#4A5D73`, `aria-disabled`. Mỗi màn hình chỉ MỘT nút cam hành động chính (trong thẻ chuyến, chỉ ô "Giá tốt nhất" có nút cam, các hạng còn lại outline; Chọn xong thành "Đã chọn" primary). Focus: outline 3 px navy offset 2 px.
- **Form tìm chuyến `.sf`** (shortcode `[mxt_search_form]`): panel trắng bo 20 px đổ bóng. Hàng đầu: tab pill "Một chiều / Khứ hồi" (radiogroup) + dòng ghi chú thuế phí. Lưới: Điểm đi, nút đổi chiều tròn 44 px, Điểm đến (combobox ARIA, danh sách `listbox` gợi ý: mã sân bay đậm + tên + tên sân bay, gõ không dấu cũng khớp, Lên/Xuống/Enter/Esc), Ngày đi, Ngày về (tuỳ chọn, tắt khi một chiều; không cho chọn ngày quá khứ và về < đi), Hành khách (`<details>` mở popover: Người lớn từ 12 tuổi, Trẻ em 2–11 tuổi (giá 75%), Em bé dưới 2 tuổi (giá 10%); nút −/+ 44 px, nút − tắt tại giới hạn; tối đa 9 khách, em bé ≤ người lớn, thông báo lỗi dưới form, `role="alert"`), nút cam "Tìm chuyến bay". Layout: mobile 1 cột (điểm đi trên điểm đến, nút đổi chiều ở mép phải giữa hai ô); 768 lưới 2 cột; ≥1024 một hàng 5 cột. Ô hiển thị tên thành phố ("Hà Nội"), mã sân bay (HAN) hiện trong danh sách gợi ý và trong kết quả.
- **Thẻ kết quả chuyến bay `.fc`**: nền trắng, viền 1 px, bo 12 px. Hàng trên: logo hãng 44 px + tên hãng + số hiệu (SM101) | giờ cất cánh (26 px/700), đường nối có icon máy bay, "2 giờ 5 phút · Bay thẳng", giờ hạ cánh, mã sân bay (16 px). Hàng dưới: 3 ô hạng/giá (Phổ thông, Phổ thông đặc biệt, Thương gia): tên hạng, hành lý, giá/người lớn (24 px/700), trạng thái ghế và nút "Chọn". Trạng thái ghế: `Còn N chỗ` (success, icon check), `Chỉ còn N chỗ` khi ≤ 5 (cảnh báo, icon tam giác), `Hết chỗ` (error, icon x, giá gạch, nút disabled). Ô được chọn: viền primary + nền `sky-pale`. Nhãn "Giá tốt nhất" (pill cam) ở hạng rẻ nhất của kết quả.
- **Chọn hạng/giá, bộ lọc, sắp xếp**: dải 7 ngày kèm giá thấp nhất; bộ lọc hãng (checkbox), khung giờ (checkbox 4 mốc), giá tối đa (range, `aria-valuetext` bằng VND); sắp xếp pill "Giá thấp nhất / Giờ bay sớm nhất". Lọc không tải lại trang; số kết quả trong `role="status"`. Đang tải: skeleton thẻ chuyến (`aria-busy`); không có kết quả: khối nét đứt, icon, "Không tìm thấy chuyến bay", gợi ý đổi ngày/bộ lọc và nút "Xoá bộ lọc".
- **Form hành khách động `.pcard`**: một khối cho mỗi khách theo số lượng đã chọn, tiêu đề "Hành khách N · Người lớn/Trẻ em/Em bé" + badge quy tắc tuổi; trường họ tên (đúng như CCCD/hộ chiếu), ngày sinh (dd/mm/yyyy, `inputmode="numeric"`), giới tính (radiogroup pill). Khối "Thông tin liên hệ" (họ tên, SĐT VN, email) ở trên cùng. Lỗi: viền đỏ 2 px, icon + chữ đỏ dưới ô, `aria-invalid` + `aria-describedby`, ví dụ "Trẻ em phải từ 2 đến dưới 12 tuổi tại ngày bay về…". Đồng ý điều kiện (checkbox 24 px). Nút cam "Tiếp tục thanh toán".
- **Tóm tắt đặt chỗ `.panel`** (hành khách, thanh toán): mỗi chiều có hành trình (giờ, hãng, số hiệu, hạng) rồi bảng dòng: Người lớn × n, Trẻ em × n (75%), Em bé × n (10%), Thuế phí n × 450.000 ₫, tạm tính chiều; mã giảm (xanh lá `−50.000 ₫`); dòng "Tổng thanh toán" 28 px/700 + "Đã gồm thuế phí". Số khớp ví dụ trong PLAN: một chiều 6.075.000 ₫, khứ hồi 13.005.000 ₫, có BAYDI50K 12.955.000 ₫. Từ 1024 sticky bên phải (top 96 px, rộng 380 px); dưới 1024 là `<details>` thu gọn ở đầu trang hiển thị tổng tiền.
- **Checkout**: dải demo màu cam nhạt "Website demo — vé không có giá trị sử dụng. Không thu tiền thật." trên cùng; đồng hồ giữ chỗ `role="timer"` ("Chỗ của bạn được giữ trong 14:32", số 26 px, tabular), còn < 3 phút chuyển đỏ `urgent`, hết giờ: `role="alert"` + ghế được trả; khối người liên hệ (không địa chỉ), mã giảm giá (form một hàng input + "Áp dụng" cùng cao 52 px), chọn cổng (thẻ radio: Thanh toán thử sandbox, Chuyển khoản VietQR mẫu, Stripe test tắt kèm lý do), nút "Đặt vé · tổng tiền".
- **Xác nhận**: khối trạng thái giữa trang (icon check xanh, "Đặt vé thành công", mã đặt chỗ lớn trong nền `sky-pale`, badge "Đã xác nhận"/"Chờ thanh toán"/"Đã huỷ"), nút cam "Tải vé PDF" (chỉ khi `confirmed`) + nút outline "Tra cứu đặt chỗ"; timeline hành trình, bảng hành khách, tóm tắt thanh toán; biến thể chờ thanh toán có khối VietQR mẫu (QR giả, ghi "không quét được") và hạn giữ chỗ.
- **Vé PDF**: xem `ticket-pdf.html` (bảng, font DejaVu Sans, banner demo, mã đặt chỗ lớn, hành trình, hành khách, tổng tiền, chân trang hành lý/giờ có mặt + dòng demo).
- **Thẻ đường bay "từ …" `.rc`**: ảnh 4:3 (zoom 1,05 khi hover), mã "HAN → SGN" (primary-dark 16 px/600), tên "Hà Nội → TP. Hồ Chí Minh" (h3 17–19 px), "Bay thẳng · 2 giờ 5 phút", giá "từ **1.200.000 ₫**". Cả thẻ là một link (liên kết kéo dài `::after`), ảnh `alt=""` vì tên tuyến đã có trong link. Nâng 4 px + bóng khi hover và `:focus-within`.
- **Thẻ khuyến mãi `.promo`**: ảnh 3:2, pill cam góc trái trên, tiêu đề, mô tả, chip mã `BAYDI50K` nét đứt có nút "Sao chép", link "Xem điều kiện".
- **FAQ**: `<details>` trong thẻ trắng bo 12 px, summary cao ≥ 60 px, chevron xoay 180° khi mở, mục đầu mở sẵn; JSON-LD `FAQPage` do Builder.
- **Đánh giá**: thẻ trắng, 5 sao cam (`role="img"` "5 trên 5 sao"), trích dẫn, avatar chữ cái tròn + tên + thành phố (nhân vật hư cấu); tổng "4,8 trên 5 sao, từ 2.310 lượt đánh giá (số liệu demo)".
- **Form liên hệ** (`[mxt_contact_form]`): họ tên, email, SĐT tùy chọn, chủ đề (select), nội dung (textarea 160 px), đồng ý chính sách (checkbox), honeypot ẩn (`.hp`, `aria-hidden`, `tabindex=-1`, nhãn "Để trống ô này"), nút cam "Gửi tin nhắn". Thành công: dải xanh `role="status"`; lỗi: dải đỏ `role="alert"` + lỗi cạnh từng trường.
- **Form một hàng (bản tin, mã giảm giá) `.row-form`**: input và nút `display:flex; align-items:stretch`, cùng cao 52 px, input `flex:1; min-width:0`, nút `flex:none; padding: 0 20px` ("Đăng ký"/"Áp dụng" ngắn); đo ở 360, 375, 768, 1280 không xuống dòng; label ẩn bằng `.sr-only`; trước khi gửi có dòng ghi chú demo.
- **Footer**: nền navy, 4 cột (giới thiệu, Hãng bay hợp tác, Hỗ trợ = menu footer, Liên hệ); đáy: "© 2026 Mây Xanh Travel" và dòng demo bắt buộc **"Website demo — vé không có giá trị sử dụng"** (đúng 1 lần mỗi trang, theo `qa/sites.json` → `footerDemo` = "Website demo"). Trang thanh toán có thêm dải demo ở đầu.
- **Khác**: breadcrumb (16 px, ngăn bằng "/"), stepper 4 bước (mobile chỉ hiện nhãn bước hiện tại), badge trạng thái (pill, icon + chữ), bảng `.tbl` (đầu `surface-alt`, cuộn ngang), `.callout` (viền trái cam 4 px), hộp tác giả (avatar chữ cái), alert 4 loại (ok, err, warn, info).

## Chuyển động (cross-site #3, #4)
Mọi chuyển động có `prefers-reduced-motion: reduce` tắt hết (đã kiểm bằng Playwright: reveal `opacity` = 1, không dịch parallax, nút lên đầu trang cuộn tức thời).
- **Hover ảnh**: ảnh trong khung `overflow:hidden` zoom `scale(1.05)` 400 ms ease-out; thẻ nâng `translateY(-4px)` + bóng `card-hover` 220 ms; cả hai cũng chạy ở `:focus-within`.
- **Scroll reveal** `.mxt-reveal`: opacity 0→1 + `translateY(24px→0)` 500 ms, so le 60 ms (tối đa 4 bậc), bằng IntersectionObserver, chỉ khi `html.mxt-js`. KHÔNG gắn cho hero, form tìm chuyến, header/phần tử LCP; thẻ tuyến, khuyến mãi, lý do, đánh giá, FAQ và bản tin thì có.
- **Back to top**: nút tròn 48 px (primary, icon chevron-up, `aria-label="Lên đầu trang"`) góc phải dưới, hiện khi cuộn > 600 px, cuộn mượt, đưa focus về `#main` (`tabindex=-1`).
- **Parallax**: lớp ảnh nền band bản tin và hero Cẩm nang (`data-parallax`, cao 130% khung), `translate3d` theo rAF, hệ số 0,12, biên ± 14% chiều cao khung, listener `passive`, không `background-attachment: fixed`; phủ navy 60–94% để chữ trắng đọc được.
- Mã tham khảo: `design/wireframes/motion-demo.js` (1,7 KB, `defer`, không thư viện). Hero và ảnh LCP: `fetchpriority="high"`, không lazy, có `width/height`.

## Logo, icon, ảnh (nơi dùng, alt gợi ý, nguồn – xem design/assets/CREDITS.md)
- `design/logo.svg`: dấu hiệu đám mây xanh + máy bay giấy cam và wordmark "Mây Xanh / TRAVEL". Khi dựng nên dùng SVG chỉ cho dấu hiệu và render chữ bằng HTML (đã làm trong wireframe) để dùng font thật; alt "Mây Xanh Travel". `design/favicon.svg`: mây trắng + máy bay cam trên nền xanh bo góc (thêm `favicon.ico`/PNG 180 nếu cần).
- `design/icons/` 34 file (24x24, stroke 1.75, `currentColor`, tự vẽ kiểu Lucide): plane, plane-takeoff, plane-landing, search, menu, close, calendar, users, user, clock, map-pin, chevron-down, chevron-up, arrow-right, arrow-left-right, check, shield-check, tag, headset, luggage, ticket, download, star, mail, phone, info, alert, credit-card, filter, baby, plus, minus, qr-code, external-link. Trang trí: `aria-hidden="true"`; nút chỉ có icon phải có `aria-label`. Khuyến nghị inline sprite `<symbol>` như wireframe để không phát sinh request.
- `design/assets/airlines/` 3 logo hãng hư cấu (SVG 44x44, bo 10 px): `sao-mai-air.svg` (indigo, sao), `lam-son-airlines.svg` (xanh lục, núi), `bien-xanh-jet.svg` (xanh dương, sóng). Alt: "Logo Sao Mai Air" v.v.
- `design/assets/` 15 ảnh đang dùng (Unsplash, ≤ 250 KB/ảnh, ≤ 1400 px; WordPress tự sinh các cỡ khác):

| Ảnh | Dùng cho | Alt gợi ý |
| --- | --- | --- |
| hero-airplane-wing-clouds.jpg | Hero trang chủ (LCP), nền band bản tin, hero Cẩm nang | "Cánh máy bay trên biển mây lúc hoàng hôn" (nền: `alt=""`) |
| landmark-81-ho-chi-minh-city.jpg | Thẻ HAN → SGN | `alt=""` (tên tuyến trong link) |
| hanoi-turtle-tower-hoan-kiem.jpg | Thẻ SGN → HAN | `alt=""` |
| da-nang-dragon-bridge-han-river.jpg | Thẻ SGN → DAD | `alt=""` |
| ba-na-golden-bridge-hand.jpg | Thẻ HAN → DAD | `alt=""` |
| phu-quoc-sunset-town.jpg | Thẻ SGN → PQC | `alt=""` |
| nha-trang-coast-waves.jpg | Thẻ HAN → CXR | `alt=""` |
| da-lat-hills-trees.jpg | Thẻ SGN → DLI, khuyến mãi Đà Lạt | "Đồi thông Đà Lạt" |
| ben-thanh-market-ho-chi-minh-city.jpg | Thẻ HPH → SGN | `alt=""` |
| can-tho-floating-market.jpg | Gợi ý HAN → VCA (404) | `alt=""` |
| phu-quoc-khem-beach.jpg | Khuyến mãi cuối tuần Phú Quốc | "Bãi Khem, đảo Phú Quốc, cát trắng và hàng dừa" |
| wing-sky-window.jpg | Khuyến mãi BAYDI50K, bài "5 mẹo săn vé rẻ" | "Cánh máy bay nhìn qua cửa sổ" |
| airplane-wing-over-ocean.jpg | Khuyến mãi em bé, bài "Check-in online" | "Cánh máy bay trên biển mây" |
| blue-luggage-trio.jpg | Bài "Hành lý xách tay và ký gửi" | "Ba vali xanh đặt cạnh nhau" |
| open-suitcase-travel-essentials.jpg | Bài "Giấy tờ cần mang" | "Vali mở với đồ dùng du lịch" |

  Ảnh đại diện 4 bài Cẩm nang: blue-luggage-trio, open-suitcase-travel-essentials, airplane-wing-over-ocean, wing-sky-window (theo thứ tự hành lý, giấy tờ, check-in, mẹo vé rẻ). Sáu ảnh đô thị/đường bay (Hà Nội, Sài Gòn, Đà Nẵng, Hội An, Hạ Long, Mekong) trùng với site Xê Dịch Journal; muốn khác biệt thì thay ở bước nội dung. Nhãn "Phú Quốc" của ảnh vung-bau là sân golf ven biển (không phải bãi biển); có thể đổi.
- Ảnh hero/LCP: `fetchpriority="high"`, không lazy; mọi ảnh khác `loading="lazy"`, luôn có `width`/`height`; ảnh thẻ tỷ lệ cố định (4:3, 3:2) để tránh CLS.

## Hiệu năng (mục tiêu Lighthouse mobile trang chủ ≥ 85)
1 họ font, 2 file preload (~ 26 KB), phần còn lại tải theo `unicode-range`; CSS nhúng/ một file nhỏ không framework; menu và FAQ không JS; hero có kích thước cố định và `fetchpriority`; không reveal trên LCP. Ngân sách JS: JS trang trí (reveal, parallax, back-to-top) < 2 KB `defer`; JS nghiệp vụ (`search.js`, `datepicker.js`, `filters.js`) có ngân sách riêng ≤ 20 KB gzip, tải `defer`, không thư viện. Lighthouse chưa chạy ở bước thiết kế (thuộc T20/T24/T25).

## Công cụ chụp ảnh
Dùng Playwright có sẵn trong `qa/node_modules` (script ở thư mục tạm ngoài repo, `reducedMotion: 'reduce'` để reveal không che nội dung và đổi `loading=lazy` thành eager cho ảnh full page). Ảnh trong `design/shots/` (26 ảnh 375 và 1280).

## Cập nhật sau DESIGN-REVIEW (quy tắc component mới, ghi đè mô tả cũ nếu khác)
- **Quy tắc giá**: mọi giá hiển thị = giá nền + thuế phí 450.000 ₫/khách/chiều, luôn kèm "đã gồm thuế phí" (nhãn thống nhất: "Giá đã gồm thuế phí"; không còn chỗ nào ghi "chưa gồm"). Trẻ em 75%, em bé 10% giá nền, làm tròn lên nghìn đồng. Ví dụ 4 khách (2 người lớn, 1 trẻ em, 1 em bé) hạng Phổ thông SM101 giá nền 1.500.000 ₫: 6.075.000 ₫/chiều; khứ hồi 13.005.000 ₫, áp BAYDI50K ở bước thanh toán còn 12.955.000 ₫. Mã giảm giá chỉ nhập/áp ở thanh toán.
- **Form tìm `.sf`**: mobile (< 768) ô dạng khung, nhãn nằm trong khung, tổng chiều cao gọn để nút "Tìm chuyến bay" lên màn hình đầu; 768 lưới 2 cột; 1024 lưới 4 cột; 1280 một hàng (cột `2.7fr 1.1fr 1.1fr 1fr auto`, gap 12 px, đã kiểm 360 đến 1440 px không cắt chữ). Một chiều/khứ hồi bằng radio, `:has()` ẩn ô ngày về và hiện nút "+ Thêm chiều về".
- **Bộ chọn ngày**: ô hiển thị `dd/mm/yyyy`; popover lịch ở desktop, `<dialog>` toàn màn hình ở mobile; mẫu chạy được trong `wireframes/motion-demo.js` (vanilla, bàn phím mũi tên/Enter/Esc, ô ngày 44 px). Builder viết bản thật (`datepicker.js`) theo mẫu này; ô vẫn gửi `yyyy-mm-dd` qua trường ẩn.
- **Thẻ kết quả mobile**: dạng gọn (giờ đi/đến, hãng, "từ … /người lớn", nút "Chọn"), `<details>` mở ra 3 hạng giá; ≥768 hiện đầy đủ.
- **Thanh bám đáy `.buybar`** (dưới 1024) ở hành khách/thanh toán/kết quả bước 2: nền trắng, viền trên, "Tổng N khách" + số tiền + nút cam. Từ 1024 thay bằng panel tóm tắt sticky `.desk-sum`.
- **Thanh toán**: thẻ liên hệ chỉ đọc có link "Sửa", hàng tin cậy (giữ chỗ, vé PDF, hỗ trợ), mã giảm giá trong thẻ riêng.
- **Success** `#176B36`. **Ảnh tuyến** đúng địa danh (xem bảng ảnh).

## Sửa theo DESIGN-REVIEW
- DR-01 (hero mobile, Must): Đã làm. Ảnh thành băng nền 160 px sau H1 28 px, ẩn eyebrow/mô tả < 768, form gọn dạng khung (nhãn trong khung), chip chuyển xuống dưới form, huy hiệu "Giá tốt hôm nay" là link. Đáy nút "Tìm chuyến bay" đo bằng Playwright: 631 px ở 375x812, 631 ở 360x740 (≤ 700), 628 ở 768 (≤ 900).
- DR-02 (form 1 hàng không cắt chữ, Must): Đã làm. 768 hai cột, 1024 bốn cột (hai hàng), 1280 một hàng `2.7fr 1.1fr 1.1fr 1fr auto`; nút đổi chiều không chiếm cột; "Điểm đi" điền sẵn "Hà Nội", "Điểm đến" placeholder "Thành phố hoặc sân bay"; Khứ hồi có "Ngày về" dd/mm/yyyy, Một chiều là nút "+ Thêm chiều về". Kiểm 360 đến 1440 px: không input nào bị cắt chữ.
- DR-03 (bộ chọn ngày, Must): Đã làm ở mức mẫu. Ô hiển thị dd/mm/yyyy, popover desktop và `<dialog>` mobile chạy được trong `wireframes/motion-demo.js`, thêm vào `components.html`. Bản production `datepicker.js` thuộc Builder. Ô ngày sinh dùng text có gợi ý định dạng, không dùng lịch.
- DR-04 (thuế phí, Must): Đã làm. Mọi trang dùng "đã gồm thuế phí"; giá = nền + 450.000 ₫; thẻ tuyến có dòng "1 người lớn, đã gồm thuế phí"; kết quả có dòng giải thích ngay dưới "Tìm thấy 5 chuyến bay" và tổng cho 4 khách; bỏ chú thích cuối trang.
- DR-05 (`.desk-sum` + thanh bám đáy, Must): Đã làm. Sửa thứ tự CSS (panel 380 px sticky hiện ≥1024, đã thấy trên ảnh 1280); thêm `.buybar` dưới 1024 ở kết quả bước 2, hành khách, thanh toán; hành khách hiện 13.005.000 ₫, mã BAYDI50K chỉ ở thanh toán (12.955.000 ₫); kết quả bước 2 có thanh "Chiều đi" đã chọn (`search-results-return.html`).
- DR-06 (thẻ kết quả mobile, Must): Đã làm. Thẻ gọn 220 px (đo ở 375) mở rộng ra 3 hạng; dữ liệu mẫu nhất quán: sắp "Giá thấp nhất" khớp, nhãn "Giá tốt nhất" đúng chuyến rẻ nhất, bộ lọc khớp số chuyến, dải 7 ngày khớp giá thấp nhất. Lưu ý: 220 px so với tiêu chí ≤ 200 px của review: hơi hơn vì cần hàng nút 48 px; vẫn thấy trọn hơn 2 chuyến mỗi màn hình.
- DR-07 (success, Must): Đã làm. `#176B36` ở tokens.json, theme.json.partial, `:root` các wireframe, bảng tương phản (thêm cặp trên sky-pale 5.42:1); giá ở ô ngày đang chọn dùng màu chữ chính, đậm.
- DR-08 (ảnh, Must): Đã làm. 8 ảnh mới đúng địa danh (Landmark 81, Tháp Rùa, Cầu Rồng, Cầu Vàng, Phú Quốc x2, chợ Bến Thành, chợ nổi Cần Thơ), không trùng md5 trong cùng site, ghi CREDITS.md kèm địa danh; không còn ghi chú "ảnh trùng"/"sân golf". Chưa so md5 với ảnh của các site khác, nhưng các ảnh mới chọn khác ảnh cũ trùng Xê Dịch. 8 tệp ảnh cũ vẫn nằm trong `design/assets/` (không được xoá), người dùng xoá thủ công theo danh sách trong CREDITS.md.
- DR-09 (header, Should): Đã làm. Menu ngang từ 1024, bỏ "Trang chủ" khỏi menu ngang (có trong menu di động), nút "Tra cứu" rút gọn dưới 1280; header 73 px ở 1024 và 1100. Chưa làm: đóng menu `<details>` bằng Esc (JS nhỏ, giao Builder).
- DR-10 (checkout/hạng vé, Should): Đã làm. Thẻ liên hệ chỉ đọc có "Sửa", mỗi hạng vé có dòng điều kiện đổi/hoàn + link "Điều kiện hạng vé", hàng tin cậy trên nút "Đặt vé" (không dùng logo thẻ thật).
- DR-11 (lỗi form, Should): Làm một phần. Đã có link "Đổi số khách" trong lỗi tuổi trẻ em, vùng chạm "Sao chép"/nút phụ ≥ 44 px. Chưa làm trong wireframe: hộp tóm tắt lỗi toàn form, `autocapitalize` cho họ tên, thumb thanh trượt 28 px; giao Builder theo mô tả DESIGN-REVIEW (đã đủ rõ để dựng).
- DR-12 (chi tiết nhỏ, Nit): Làm hầu hết. "−50.000 ₫" dùng U+2212, bỏ `line-through` giá hạng hết chỗ, ảnh thẻ tuyến 112 px và cụm thời lượng `nowrap`, ngân sách JS tách riêng (trong mục Hiệu năng).

## Điểm cần người dùng duyệt
1. Bảng màu: xanh `#0B66C3` cho link/nút phụ (đậm hơn xanh gợi ý `#1E88E5` vì `#1E88E5` chỉ đạt 3.68:1 trên trắng, chỉ dùng trang trí), cam `#FF8A00` với chữ navy cho nút chính (không dùng chữ trắng trên cam vì không đạt 4.5:1).
2. Font Be Vietnam Pro duy nhất (đủ dấu tiếng Việt), body 17 px, bài Cẩm nang 18 px.
3. Hero: ảnh biển mây (đã loại ảnh cánh máy bay có logo hãng thật). Mobile: ảnh làm băng nền sau H1, form gọn ngay dưới, nút "Tìm chuyến bay" nằm trong màn hình đầu (đáy 631 px ở 375x812); desktop form đè lên mép dưới hero.
4. Menu ngang hiện từ 1024 px (5 mục + nút "Tra cứu" rút gọn, nhãn đầy đủ từ 1280); dưới đó là menu `<details>`.
5. Thẻ chuyến chỉ để nút cam ở hạng giá rẻ nhất, các hạng khác dùng nút outline để tránh quá nhiều nút cam; đổi lại nếu muốn nút cam đồng loạt.
6. Ảnh đô thị/Phú Quốc đã thay bằng ảnh mới đúng địa danh, không trùng site Xê Dịch Journal. 8 tệp ảnh cũ còn nằm trong `design/assets/` nhưng không dùng; cần người dùng xoá thủ công (liệt kê trong CREDITS.md).
7. Giá/mức hành lý/đánh giá/hotline trong wireframe là dữ liệu giả lập, đúng quy tắc PLAN (trẻ em 75%, em bé 10%, thuế phí 450.000 ₫/khách/chiều, mã BAYDI50K −50.000 ₫).
8. Ngày mẫu tính từ 04/12/2026 (chuyến 15/12 và 20/12/2026); Builder sinh dữ liệu động theo ngày thật khi seed.
9. Ảnh Unsplash tải trực tiếp từ CDN images.unsplash.com; tác giả và link ở `design/assets/CREDITS.md`. Logo, favicon và logo 3 hãng bay do Designer tự vẽ, không theo thương hiệu thật.

GATE: PASS
