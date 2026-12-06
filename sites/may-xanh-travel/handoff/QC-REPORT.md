# QC report – Mây Xanh Travel (may-xanh-travel)

# HỒI QUY SAU "FIX REVIEW R1" (2026-12-05)

Người kiểm: qa-tester · Chrome hệ thống · 6 khung 360/375/768/1024/1280/1440 · ảnh và số đo thô trong `sites/may-xanh-travel/qa/qc-r4/` (`layout.jsonl`, `chrome.jsonl`, `checkout.jsonl`, `account.jsonl`, `news.jsonl`, `diff.jsonl`, `axe.jsonl`, `interact.jsonl`). Script mới: `qa/scripts/mxt-qc-r4-{diff,chrome,checkout,news}.mjs` (+ chạy lại `mxt-qc-layout/interact/axe.mjs`, `mxt-qc-r3.mjs account`, `mxt-qc-r2-hold.mjs`). Phiên khách #4 còn hiệu lực (không đặt lại mật khẩu, không thử mật khẩu sai). Không sửa code site.

## Tóm tắt
- Gỡ CSS `kadence-header`/`kadence-footer` **không làm vỡ giao diện**: so ảnh toàn trang với vòng 2/3 bằng canvas, mọi sai khác còn lại đều giải thích được (xem bảng), header/footer/menu giữ nguyên ở 6 khung.
- 0 tràn ngang, 1 H1, "Website demo" 1 lần, axe 0 vi phạm, 0 lỗi console (trừ 404 cố ý), `check-php-log` PASS.
- Phần Builder chưa so (My account đã đăng nhập, giỏ + thanh toán CÓ HÀNG): sạch.
- Form bản tin: email mới và email đã có trả cùng một thông báo, cùng URL.
- Tìm thấy **1 bug Minor mới** (BUG-023) ở trang thanh toán có hàng: vùng chạm chọn phương thức thanh toán cao 22 px từ 768 px trở lên.

## Kết quả
| Hạng mục | Kết quả | Bằng chứng |
| --- | --- | --- |
| HTML không còn CSS Kadence header/footer | PASS | curl `/`, `/lien-he/`, `/tai-khoan/`, `/thanh-toan/` (URL có tham số mới để tránh cache cũ): `kadence-header-css`/`kadence-footer-css` = 0 |
| Header dính | PASS | `position: sticky`, `top: 0` trước và sau khi cuộn 900 px, cao 73 px, ở cả 6 khung (`chrome.jsonl`, `h-scrolled-*.png`) |
| Nút "Tra cứu đặt chỗ" | PASS | ≥ 1024: 132×48 (1024) / 202×48 (1280, 1440), hiện trong header; < 1024: nằm cuối menu di động (`h-menu-open-375.png`), href `/tra-cuu-dat-cho/` |
| Menu ngang (≥ 1024) | PASS | 5 mục: Tìm chuyến, Khuyến mãi, Cẩm nang bay, Giới thiệu, Liên hệ |
| Menu di động (360/375/768) mở/đóng | PASS | Mở: `open`=true, 7 mục (6 liên kết + "Tra cứu đặt chỗ"), `scrollWidth` = vw; đóng lại: `open`=false; ảnh `i-menu-360/375/768` giống từng điểm ảnh với vòng 2 (7 `i-*` khác chỉ do nhãn "Đã huỷ" ở order-pay, xem dưới) |
| Footer | PASS | ≥ 1024: logo + 3 cột (Hãng bay, Hỗ trợ, Liên hệ) thẳng hàng (`distinctLefts` 3), 768: 2 cột, ≤ 375: 1 cột; "Website demo" đúng 1 lần (`chrome.jsonl`) |
| So ảnh toàn trang với vòng 2 (28 trang × 6 khung + tương tác) | PASS | 171 ảnh: **91 giống từng điểm ảnh**; 66 lệch chỉ trong vùng nút "Back to top" cố định ở góc phải dưới (x > w−110, ~1.500 điểm ảnh, nhiễu thời điểm chụp); còn lại giải thích được: `account-login-*` và `account-lost-*` (đổi do sửa BUG-019/022 ở vòng 3: nút 48 px, màu con mắt; trang cao hơn 2–3 px ở 360/375), `b6-hold-375` (đặt chỗ khác), `results-empty-375` (6 điểm ảnh khử răng cưa) (`diff.jsonl`) |
| So ảnh My account với vòng 3 (8 trang × 6 khung) | PASS | 48 ảnh: 42 giống từng điểm ảnh; 6 lệch (`edit-account-*`) đúng 360 điểm ảnh = màu 3 con mắt đổi theo sửa BUG-022 |
| My account đã đăng nhập × 6 khung | PASS | 48 lượt (dashboard, đơn hàng, xem đơn, địa chỉ, sửa địa chỉ, order-pay, sửa tài khoản, downloads sau chuyển hướng): 200, 1 H1, "Website demo" 1, axe 0, sw = vw, 0 console, 0 từ tiếng Anh, `downloads` → 302 `/tai-khoan/`, con mắt dy 0 và 44×44 (`account.jsonl`) |
| Giỏ + thanh toán CÓ HÀNG × 6 khung | PASS (trừ BUG-023) | Đặt chỗ thử #20 `BLJM4M` (giữ 15 phút, không đặt đơn): `/gio-hang/` chuyển `/thanh-toan/`, đồng hồ 14:44…14:18, H1 1, "Website demo" 1, axe 0, 0 console, sw = vw, 0 phần tử tràn, 0 chồng lấn (`checkout.jsonl`, `checkout-full-1280.png` đã xem: bố cục 2 cột, tóm tắt bên phải, nút "Đặt vé · 1.900.000 ₫") |
| Bản tin (SEC-MXT-04 / N1) | PASS | 1 email mới `qc.r4.news@example.com` + 1 email đã có → cùng "Cảm ơn bạn đã đăng ký! Ưu đãi mới sẽ có trong hộp thư mỗi thứ Năm." và cùng URL `?mxt_form=newsletter&mxt_status=sent` (`news.jsonl`); `mxt_inquiry` 14 → 15 (+1 do email mới, email đã có không tạo bản ghi) |
| Order-pay đơn đã huỷ | PASS | Chỉ đổi dòng trạng thái thành "Đã huỷ" (nhãn BUG-021), phần khác giống vòng 2 |
| Toàn site 6 khung | PASS | 168 lượt: 0 tràn ngang, 0 phần tử tràn, H1 = 1, "Website demo" = 1; console chỉ ở 2 trang 404 cố ý (`confirm-invalid`, `404`) |
| axe | PASS | 22 trang × 375/1280: 0 critical/serious (không có mức khác), 44 link nội bộ 0 lỗi |
| `check-php-log` | PASS | 0 warning/notice/fatal sau mọi lượt |

## Bug list
Mức: Blocker 0 · Major 0 · Minor 1.

| Mã | Mức | Trang / khung hình | Bước tái hiện | Mong đợi | Thực tế | Ảnh |
| --- | --- | --- | --- | --- | --- | --- |
| BUG-023 | Minor | `/thanh-toan/` có hàng, 768 / 1024 / 1280 / 1440 | Có đặt chỗ giữ chỗ → mở checkout → đo `label[for=payment_method_bacs]` và bấm vào phần trống của thẻ "Chuyển khoản VietQR (mẫu)" | Vùng chạm chọn phương thức ≥ 44 px cao (như 375) và bấm vào cả thẻ thì chọn được | Radio 22×22, nhãn chỉ 243×22 px; thẻ cao 55 px nhưng bấm vào chỗ trống của thẻ KHÔNG chọn (kiểm: bấm cạnh phải thẻ → `checked`=false; bấm nhãn → true). ≤ 375 thì nhãn đủ lớn, nên chỉ lỗi trên máy tính bảng/desktop. Gợi ý: `.wc_payment_method > label { display:flex; min-height:44px; width:100% }` hoặc phủ nhãn lên cả thẻ | `checkout-full-768.png`, `checkout-full-1280.png`, `checkout.jsonl` |

## Kiểm lại BUG-023 (sau sửa của orchestrator, `checkout.css`)
Kiểm lại BUG-023: **PASS**. Dùng đặt chỗ thử mới #21 `STB77K` (hold #40, giữ 15 phút, không đặt đơn; #20 bị thay thế/huỷ tự động khi tạo #21); đo ở `/thanh-toan/` có hàng × 360/375/768/1024/1280/1440 (`qc-r5/pay.jsonl`, script `qa/scripts/mxt-qc-r5-pay.mjs`):
- Nhãn cao ≥ 44 px ở mọi khung: 768–1440 nhãn 594/438/678 × **44** (Sandbox) và 596/440/680 × 44 (Chuyển khoản), 360/375 nhãn 44–49 px (hai dòng chữ); nhãn phủ gần hết thẻ (cách mép phải thẻ 17 px, chỉ còn đệm của thẻ).
- Bấm vào khoảng trống bên phải chữ nhãn (cách mép phải nhãn 24 px) → chọn được phương thức ở cả 2 thẻ × 6 khung (12/12 `checked` = true); vòng 2 trước sửa: bấm cạnh phải thẻ = không chọn.
- Đổi phương thức hiển thị đúng `payment_box`: chọn Chuyển khoản → hộp "Hiện mã QR mẫu và nội dung chuyển khoản sau khi đặt…", chọn Sandbox → hộp "Giả lập thanh toán thành công…", mỗi lần đúng 1 hộp hiện (`visibleBoxes` = 1).
- Radio + chữ thẳng hàng: lệch tâm radio so với nhãn −0,5…+0,5 px ở mọi thẻ (radio 22×22) (`pay-bacs-360.png`, `checkout-full-1280.png` đã xem).
- Chiều cao thẻ không đổi đáng kể: toàn trang ≥ 768 giống hệt vòng 4 (2274 / 2083 / 1960 / 1960 px); 360 và 375 thấp hơn 39 và 44 px (3269 → 3230, 3218 → 3174; ~1,3%) do thẻ gọn lại, không có chữ bị cắt.
- axe 0 vi phạm mọi mức, 0 tràn ngang (sw = vw), 0 lỗi console, 0 vùng chạm nhỏ, H1 1, "Website demo" 1 ở cả 6 khung; `check-php-log` PASS.
Còn lại: 0 bug (Blocker 0 · Major 0 · Minor 0).

## Ghi chú / bản ghi thử
- Đặt chỗ thử mới: `mxt_bookings` #20 `BLJM4M` (và #21 `STB77K` ở lần kiểm lại BUG-023) (hold #39, 1 ghế Phổ thông HAN→SGN 12/12, `pending`, hết hạn sau 15 phút, không có đơn, không có email); sẽ tự hết hạn và trả ghế qua cron (QC không đổi trạng thái).
- Bản ghi bản tin mới: 1 `mxt_inquiry` (email `qc.r4.news@example.com`, tổng 15). Không có đơn, tài khoản hay email mới ngoài email quản trị của bản tin.
- `mxt-qc-interact.mjs` có thêm biến `QC_NO_LOGIN_ERR` để bỏ lượt đăng nhập sai (không thử mật khẩu sai trong vòng này); `mxt-qc-r4-diff.mjs` so ảnh bằng Chrome canvas (ngưỡng 24/255 mỗi kênh).
- MANUAL như trước: PageSpeed thật (Builder báo local Perf 91/92 sau sửa, QC không đo lại vòng này), Firefox/WebKit/Safari iOS, khứ hồi + `BAYDI50K`, "Hết chỗ", màn che dữ liệu sau 24 giờ, luật deny trên hosting.

---

# Lịch sử – VÒNG 3 (2026-12-05, kiểm hẹp sau sửa BUG-018…021; kết thúc GATE: PASS sau kiểm lại BUG-022)

Người kiểm: qa-tester · Chrome hệ thống · 6 khung 360/375/768/1024/1280/1440 · ảnh và số đo thô trong `sites/may-xanh-travel/qa/qc-r3/` (`r3-*.png`, `account.jsonl`, `regress.jsonl`, `login-eyes.jsonl`). Script mới: `qa/scripts/mxt-qc-r3.mjs` (`account`, `login-eyes`, `regress`) và chạy lại `mxt-qc-r2-account.mjs`.
Không tạo đặt chỗ/đơn/tài khoản mới, không thử mật khẩu sai, không sửa code site.

## Tóm tắt vòng 3
- BUG-018, 019, 020, 021 đều PASS ở cả 6 khung hình.
- Nút hiện mật khẩu (con mắt) đã nằm giữa ô: lệch tâm 0 px, 44×44, nằm trong ô ở mọi khung, cả trang đăng nhập lẫn "Tài khoản". Nhưng biểu tượng quá nhạt (tương phản ~1,3:1) → **BUG-022 (Minor)**.
- Hồi quy nhanh sạch: 0 tràn ngang, axe 0 vi phạm, 0 lỗi console, 1 H1, "Website demo" 1 lần; `check-php-log` PASS.
- Kết luận: 1 bug Minor còn lại.

## Kiểm lại BUG-018…021
| Mã | Kết quả | Bằng chứng |
| --- | --- | --- |
| BUG-018 | PASS | `/tai-khoan/edit-account/`: dòng gợi ý nay là "Tên này sẽ hiển thị trong trang Tài khoản của bạn." (`r3-edit-account-375.png`, `r3-edit-account-1280.png`); quét từ tiếng Anh trên 8 trang `/tai-khoan/*` × 6 khung: 0 từ (`account.jsonl`, `enWords` rỗng) |
| BUG-019 | PASS | Mọi nút/ô trên dashboard, đơn hàng, xem đơn, địa chỉ, sửa địa chỉ, sửa tài khoản, order-pay × 6 khung: `smallTargets` chỉ còn link menu mobile đóng 10×57 (đã loại từ vòng 1, nằm trong panel đóng); "Xem" 48 px cao (`r3-orders-768.png`), "Lưu thay đổi", ô Quốc gia 48 px |
| BUG-020 | PASS | Dòng "Xin chào, Trần Thị QA" thẳng hàng trong thẻ menu; menu còn 5 mục "Trang tài khoản / Đơn hàng / Địa chỉ / Tài khoản / Đăng xuất"; < 1024 px menu dạng viên thuốc phía trên, ≥ 1024 px menu trái 234–260 px, đỉnh menu và nội dung cùng top 189 (1024/1280/1440: nội dung x=332/340/420); `/tai-khoan/downloads/` → **302** `Location: /tai-khoan/` ở cả 6 khung (`account.jsonl`, `downloads-302`); `r3-orders-1280.png`, `r3-edit-account-375.png` |
| BUG-021 | PASS | `wc_get_order_status_name()` (`eval-file` chỉ đọc): on-hold/pending "Chờ thanh toán", processing/completed "Đã xác nhận", cancelled "Đã huỷ" = nhãn đặt chỗ `mxt_booking_status_label()`; My account (đơn #178, #180): "Đã huỷ", 0 "Tạm giữ" ở 6 khung; `/xac-nhan/` dùng "Đã xác nhận"; 43 email trong `runtime/mail/may-xanh-travel/`: 0 "Tạm giữ", "Chờ thanh toán" 5, "Đã xác nhận" 10, "Đã huỷ" 3 (3 email "Đã hủy" còn lại là email quản trị cũ của đơn spike T02 ngày 04/12, không phải email khách). Lưu ý: đơn hoàn tiền toàn phần hiển thị "Đã hoàn lại tiền" ở My account (nhãn Woo, trạng thái khác "Đã huỷ" nên không tính lỗi); không còn đơn `on-hold` thật để xem trên giao diện (kiểm qua `eval-file`) |

## Nút hiện mật khẩu (con mắt)
| Trang | Kết quả | Số đo (tâm nút − tâm ô, cỡ nút, nằm trong ô) |
| --- | --- | --- |
| `/tai-khoan/edit-account/` 3 ô (hiện tại, mới, xác nhận) × 360/375/768/1024/1280/1440 | PASS vị trí | dy = 0 px ở cả 18 nút, 44×44, trong ô cao 48 px, `translate: none` (`account.jsonl`, `edit-account-eyes`; ảnh `r3-edit-account-1280.png`) |
| `/tai-khoan/` đăng nhập × 6 khung | PASS vị trí | dy = 0 px, 44×44, trong ô 48 px (`login-eyes.jsonl`) |
| Độ tương phản biểu tượng | **FAIL → BUG-022** | Biểu tượng là mặt nạ `::after` nền `rgb(213,226,240)` trên ô trắng ⇒ ~1,3:1 (WCAG 1.4.11 cần ≥ 3:1); nhìn ảnh thấy mắt rất mờ (`r3-edit-account-1280.png`) |

## Hồi quy nhanh (6 khung, ẩn danh)
| Trang | Kết quả | Bằng chứng |
| --- | --- | --- |
| `/`, `/tim-chuyen/?…` (một chiều 2+1+1), `/hanh-khach/`, `/thanh-toan/` (giỏ trống → `/gio-hang/` thông báo "Chưa có đặt chỗ nào…"), `/tra-cuu-dat-cho/` | PASS | 30 lượt (5 trang × 6 khung): sw = vw, 0 phần tử tràn, axe 0 vi phạm mọi mức (reducedMotion), 0 lỗi console, 1 H1, "Website demo" 1, 0 từ tiếng Anh, 0 vùng chạm nhỏ ngoài các mục đã loại ở vòng 1/2 (`regress.jsonl`) |
| My account × 6 khung (8 trang gồm downloads sau chuyển hướng) | PASS | 48 lượt: 200, 1 H1, "Website demo" 1, axe 0, sw = vw, 0 console |
| Đăng nhập khách thử #4 | PASS | Quên mật khẩu → `.eml` mới "Đặt lại mật khẩu…" → "Mật khẩu của bạn đã được đặt lại thành công." → đăng nhập đúng (1 lần) → "Xin chào, Trần Thị QA" |
| `check-php-log` | PASS | 0 warning/notice/fatal sau mọi lượt chạy |
| Checkout có hàng | MANUAL | Không tạo đặt chỗ mới theo yêu cầu vòng 3; vòng 2 đã kiểm 375, Builder không đổi checkout |

## Bug list vòng 3
Mức: Blocker 0 · Major 0 · Minor 1.

| Mã | Mức | Trang / khung hình | Bước tái hiện | Mong đợi | Thực tế | Ảnh |
| --- | --- | --- | --- | --- | --- | --- |
| BUG-022 | Minor | `/tai-khoan/` (đăng nhập), `/tai-khoan/edit-account/` mọi khung | Mở trang, nhìn nút hiện mật khẩu bên phải ô mật khẩu; đo màu `::after` | Biểu tượng con mắt rõ, tương phản ≥ 3:1 với nền ô (WCAG 1.4.11) vì đây là dấu hiệu duy nhất của nút (nhãn `aria-label` chỉ cho trình đọc) | Biểu tượng màu `rgb(213,226,240)` trên nền trắng ≈ 1,3:1, gần như không thấy. Gợi ý: đặt màu của mặt nạ `::after` thành `var(--mxt-ink-muted)` hoặc tối hơn (≥ #6B7A90) | `r3-edit-account-1280.png`, `r3-edit-account-375.png` |

## Số đo / ghi chú
- Phiên khách thử #4: mật khẩu đã đặt lại ngẫu nhiên qua luồng quên mật khẩu, chỉ ở thư mục tạm ngoài repo; token đặt lại trong `account.jsonl` đã che `…`.
- Bản ghi thử mới: chỉ 1 email đặt lại mật khẩu (`runtime/mail/may-xanh-travel/`). Không có đặt chỗ, đơn, tài khoản, bản ghi liên hệ mới.
- MANUAL còn lại như vòng 2 (PageSpeed thật cho BUG-013, Firefox/WebKit/Safari iOS, khứ hồi + `BAYDI50K`, "Hết chỗ", màn che dữ liệu sau 24 giờ, checkout có hàng ở 768/1280, luật deny trên hosting).

### Kiểm lại BUG-022 (sau sửa của orchestrator, child theme 0.2.1)
Kiểm lại BUG-022: **PASS**. `::before`/`::after` của `button.show-password-input` nay `rgb(74,93,115)` (#4A5D73); đo pixel thật trên ảnh chụp nút: biểu tượng tối nhất `rgb(74,93,115)` trên nền ô `rgb(255,255,255)` ⇒ tương phản **6,76:1** (≥ 3:1) ở 6 khung 360/375/768/1024/1280/1440, cả trang đăng nhập (1 nút) và `/tai-khoan/edit-account/` (3 nút). Tâm nút − tâm ô = 0 px ở cả 24 lần đo, nút 44×44, nằm trong ô; axe 0 vi phạm mọi mức và 0 lỗi console ở cả 12 lượt (6 khung × 2 trang); `check-php-log` PASS. Ảnh đã xem: `r3b-edit-account-1280.png`, `r3b-login-375.png` (con mắt rõ, cân giữa ô). Dùng phiên khách #4 đang có, không thử mật khẩu sai, không tạo bản ghi mới. Còn lại vòng 3: 0 bug.

Mức sau kiểm lại: Blocker 0 · Major 0 · Minor 0.

---

# Lịch sử – VÒNG 2 (2026-12-05)

Người kiểm: qa-tester · Chrome hệ thống · 6 khung hình 360/375/768/1024/1280/1440 · ảnh và số đo thô trong `sites/may-xanh-travel/qa/qc-r2/` (`*.png`, `layout.jsonl`, `flow.jsonl`, `interact.jsonl`, `axe.jsonl`, `account.jsonl`, `booking.jsonl`, `checkout.jsonl`, `order.jsonl`, `myaccount.jsonl`, `forms.jsonl`, `final.jsonl`, `misc.jsonl`).
Script dùng lại / thêm: `qa/scripts/mxt-qc-{layout,flow,interact,axe,misc,forms}.mjs` (thư mục ra `qc-r2`, bỏ khung 1920 theo yêu cầu; login sai chỉ còn 1 lượt) và mới `mxt-qc-r2-{account,login,booking,hold,checkout,order,myaccount,final}.mjs`. Mật khẩu khách thử #4 do QC sinh ngẫu nhiên, chỉ nằm ở thư mục tạm ngoài repo; không đọc `.env`.

## Tóm tắt vòng 2
- 17/17 bug vòng 1 đã sửa (BUG-013 = MANUAL, không tính là bug); SEC-MXT-01…08 đạt (SEC-05/06 một phần kiểm tĩnh, xem ghi chú).
- Phần vòng 1 chưa kiểm nay đã kiểm thật với **1 đặt chỗ thử** (KHUJ8T) và **1 đơn BACS** (#180): giỏ/checkout có hàng, lỗi validate, coupon sai/đúng, đổi phương thức, order-received → `/xac-nhan/`, quên mật khẩu → `.eml` → đặt lại → đăng nhập → My account → đăng xuất, email xác nhận / hoàn một phần / huỷ.
- Toàn site: 168 lượt trang × khung hình: 0 tràn ngang, 1 H1 mọi trang, "Website demo" đúng 1 lần, axe 0 vi phạm (mọi mức) trên 22 trang × 2 khung + 8 trang My account/checkout, 0 lỗi console (trừ 404 cố ý), 0 chuỗi tiếng Anh ở trang công khai.
- Còn **4 bug Minor mới** (đều ở trang tài khoản WooCommerce, không chạm luồng đặt vé): BUG-018…021. Không có Blocker/Major.

## Kiểm lại BUG-001…017
| Mã | Kết quả | Bằng chứng |
| --- | --- | --- |
| BUG-001 | PASS | `/tim-chuyen/…` (một chiều, khứ hồi, 0 kết quả, lỗi, rỗng) × 6 khung: `scrollWidth` = viewport ở cả 168 lượt (`layout.jsonl`); ảnh `results-360.png`, `results-1280.png` |
| BUG-002 | PASS | `i-fares-360.png`: mở "Chọn hạng vé" → khối hạng vé đủ rộng, giá và nút "Chọn" thấy đủ, "Tổng 4 khách" không đè; 1280 ba cột đều (`results-1280.png`) |
| BUG-003 | PASS | Lighthouse mobile trang kết quả 2 lần: CLS 0,000 (r1 0,554), Perf 86, A11y 100, BP 100, SEO 69 (noindex có chủ đích), LCP 3,45 s (môi trường) |
| BUG-004 | PASS | `/?author=1` 404, `/author/mxt-owner/` 404, `/author/quang-minh/` và `/author/thu-ha/` 200; `mxt-owner` = 0 khớp trong `/`, `/lien-he/`, `/cam-nang-bay/`, bài viết, tác giả, `/feed/`, sitemap + users sitemap, `/wp-json/`, `/wp-json/wp/v2/users` (`?s=mxt-owner` chỉ phản chiếu từ khóa tìm kiếm đã escape) |
| BUG-005 | PASS | `/xac-nhan/` 375/360: bảng xếp chồng, "Người lớn" đủ chữ (`confirm-confirmed-375.png`); axe 0 ở `/xac-nhan/` và `/dieu-kien-ve-hoan-huy/` |
| BUG-006 | PASS | order-pay #113 (đã huỷ) và #180 (tạm giữ) × 6 khung: 1 H1 "Thanh toán đơn đặt chỗ", axe 0, thông báo đúng tiếng Việt (`interact.jsonl`, `myaccount.jsonl`) |
| BUG-007 | PASS | `f-edit-search-360.png`: ô ngày 242×30 đủ "10/12/2026", "Thêm ngày về" 242×30 một hàng; 375: 257×30 (`flow.jsonl`) |
| BUG-008 | PASS | Xem mục "Email" bên dưới: hoàn một phần, huỷ, hoàn toàn phần đều có email tiếng Việt, gửi đúng 1 lần mỗi sự kiện |
| BUG-009 | PASS | 1 lượt login sai: "Lỗi: Tên đăng nhập, email hoặc mật khẩu không đúng." và toast "Còn 3 lần thử." (`f1-login-error-375.png`) |
| BUG-010 | PASS | Cùng ảnh: toast nằm dưới khung (top 738 > đáy form 725), checkbox 22×22, nút hiện mật khẩu 44×44, `scrollWidth` 375 |
| BUG-011 | PASS | H1 = 1 ở lost-password, màn đã gửi, màn đặt mật khẩu mới, order-pay, My account (`account.jsonl`, `layout.jsonl`) |
| BUG-012 | PASS | Kết quả 360: hai nút sắp xếp cùng một hàng, cao 44 px (`results-360.png`) |
| BUG-013 | MANUAL | Home mobile Lighthouse 2 lần: Perf 84 / 84, A11y 100, BP 100, SEO 100, LCP 3,98 s, FCP 2,55 s, CLS 0, TBT 0. Ảnh LCP đúng: `<link rel=preload as=image fetchpriority=high>` WebP, thẻ `<img fetchpriority="high">` không lazy, 32 KB; CSS còn chặn 4 tệp (~0,9–1,35 s mô phỏng) và "không nén văn bản" tiết kiệm 244 KB (HTML 126 KB) vì `php -S`. LCP breakdown: load delay 71%. Đây là giới hạn môi trường; đo lại PageSpeed trên Vercel/hosting (có gzip/brotli, HTTP/2) → MANUAL, không tính bug |
| BUG-014 | PASS | Tra cứu sai (375, 1280): thông báo "Không tìm thấy đặt chỗ phù hợp…", 0 lỗi console (`interact.jsonl`); tra đúng WY9KTB: trả thẻ, không lộ email |
| BUG-015 | PASS | `wp eval-file` đọc bản dịch: `[{site_title}] Đã bật cổng thanh toán "{gateway_title}"`, `Cổng thanh toán "%1$s" vừa được bật…` (không bật lại cổng để tránh sinh email) |
| BUG-016 | PASS (4 mục đã nêu) | `a.wc-backward`, `input.search-submit`, nút "Xong", ô số khách: không còn trong `smallTargets` (số khách 44×44 ở 1280; 44×30 ở 375 là ô hiển thị giữa hai nút ± 44×44). Mục 43 px khác ở My account → BUG-019 |
| BUG-017 | PASS | `/xac-nhan/` của KHUJ8T / QQKMVH / W6SUWB (đã huỷ): không có thanh bước (`f2-confirm-cancelled-375.png`, `misc.jsonl`) |

## Kiểm lại SEC-MXT-01…08
| Mã | Kết quả | Bằng chứng |
| --- | --- | --- |
| SEC-MXT-01 | PASS | = BUG-004 |
| SEC-MXT-02 | PASS | Đọc cấu hình (`wp eval-file`): `pending_ip` 2, `pending_email` 2, `transfer_contact` 0, `transfer_ratio` 0,2, `holds_hour` 3, `mxt_transfer_hold_seconds` 14400 (4 giờ, trong khoảng 2–6 giờ). PHPUnit 69 test / 1235 assertion OK (có `HoldLimitsTest` 27 ca, kịch bản audit). 1 lần thật: đặt chỗ #19 `await_transfer`, giữ ghế đến 11:53 (= lúc chọn chuyển khoản 07:53 + 4 giờ), 1 hold `active` 1 ghế (ghế còn 119/120); sau huỷ → hold `released`, ghế 120. Không spam tạo hàng loạt (chỉ 1 đặt chỗ) |
| SEC-MXT-03 | PASS | Plugin chỉ còn `assets data includes index.php languages templates vendor mxt-booking.php`; `vendor/` chỉ dompdf, masterminds, sabberworm, `autoload.php`; test/composer ở `dev/mxt-booking-tests/`. GET `/tests/PricingTest.php`, `/composer.lock`, `/vendor/autoload.php`, `/vendor/phpunit/…/TestCase.php`, `/phpunit.xml.dist` → 403 (lưu ý: 403 do `scripts/router.php` ở local; luật deny trên hosting ghi ở RELEASE.md – MANUAL khi deploy) |
| SEC-MXT-04 | PASS | Bản tin gửi lại email đã đăng ký (`qc.newsletter.r1@example.com`) → cùng câu "Cảm ơn bạn đã đăng ký!…"; số `mxt_inquiry` chỉ tăng 13 → 14 do 1 tin liên hệ hợp lệ, bản tin không thêm bản ghi |
| SEC-MXT-05 | PASS (tĩnh) / MANUAL (hiển thị che) | Hàm `mxt_confirmation_show_full`: tạo 1 h, 23 h trước → hiện đủ; 25 h, 72 h → che (`k***@example.com`); hạn liên kết WY9KTB = 2027-01-27 23:59 (+07) = chuyến bay cuối + 30 ngày. Không có đặt chỗ nào đủ 24 h tuổi (cũ nhất tạo 04/12 17:17 UTC) nên không thấy màn hình đã che; sai chữ ký → 404 + `no-store`, `noindex`, `Referrer-Policy: same-origin` (curl) |
| SEC-MXT-06 | PASS (tĩnh) | `live_order_of()` được gọi ở `maybe_add_from_link` (dòng 147), `validate_checkout` (482, lỗi `mxt_has_order`), `order_created` (552, meta `_mxt_duplicate_of`); Builder đã chạy động trên #178. QC không tái hiện động vì chỉ được 1 đơn |
| SEC-MXT-07 | PASS | curl: `/hanh-khach/`, `/gio-hang/`, `/thanh-toan/`, `/tai-khoan/`, `/tra-cuu-dat-cho/`, `/tim-chuyen/?…`, `/xac-nhan/…` đều `Cache-Control: no-cache, must-revalidate, max-age=0, no-store, private`, `Referrer-Policy: same-origin`, `X-Robots-Tag: noindex`; không có `X-WP-Super-Cache` |
| SEC-MXT-08 | PASS | `apply_filters('xmlrpc_enabled')` = false, `xmlrpc_methods` rỗng; GET `/xmlrpc.php` 405 "POST only"; không `X-Pingback`, không RSD (POST không thử vì guard chặn). Meta generator: 0 thẻ trên `/` (đã cache), `/lien-he/`, `/gioi-thieu/`, `/author/quang-minh/` và bản `?nocache=`; feed 0 `<generator>` |

## Tiêu chí riêng PLAN (cập nhật)
| Mã | Kết quả | Bằng chứng |
| --- | --- | --- |
| S5-AC1 | PASS (một chiều) / MANUAL (khứ hồi + mã) | HAN→SGN 2 NL + 1 TE + 1 EB: "Tổng 4 khách" 5.534.000 ₫ khớp số tính tay vòng 1 (`results-1280.png`); 1 NL Phổ thông 12/12: 1.450.000 + 450.000 = 1.900.000 ₫; áp `BAYDI50K` → 1.850.000 ₫ (giảm 50.000 ₫) ở checkout, đơn #180, email, My account đều 1.850.000 ₫. Khứ hồi + mã chưa chạy qua checkout (chỉ 1 đặt chỗ) → MANUAL |
| S5-AC2 | PASS (trả ghế) / MANUAL (Hết chỗ) | Huỷ #180: hold `released`, ghế 119 → 120. Đồng hồ giữ chỗ 15 phút hiện "14:52" ở checkout. Ca "Hết chỗ" cần đặt nốt ghế → MANUAL |
| S5-AC3 | PASS | Email xác nhận KHUJ8T tiếng Việt có dấu, VND `1.850.000 ₫`, dòng "Mã BAYDI50K: −50.000 ₫", PDF `ve-may-xanh-KHUJ8T.pdf` 31.670 byte; tra cứu đúng/sai đúng thông báo (hiển thị PDF trên trình đọc = MANUAL) |
| S5-AC4 | PASS | GET search `from=XXX`, `from[]=`, `date=abc`, thiếu tham số → 400 + `code` + message tiếng Việt; tra cứu sai mã/email → 200 `found:false` cùng một câu; 0 PHP warning |
| S5-AC5 | PASS | PHPUnit `dev/mxt-booking-tests`: 69 tests, 1235 assertions OK |
| S5-AC6 | PASS | 375/360: kết quả, hạng vé, hành khách, giỏ/checkout có hàng, My account: `scrollWidth` = viewport, input ≥ 16 px (layout/flow/checkout) |
| X-1…X-6 | PASS | Liên hệ trên trang đã cache: gửi ngay → "Bạn gửi hơi nhanh…" (0 bản ghi); sau 3,5 s → nhận `LH-URSVKA`; 5 lỗi tiếng Việt; bản tin: input và nút lệch y = 0, cùng cao 52 px ở 360/375/768/1280, font 17 px; Back to top ẩn → hiện → về 0 (375, 1280); không bình luận (`/wp-json/wp/v2/comments` rỗng) |

## QC checklist chung (cập nhật)
| Mã | Kết quả | Bằng chứng |
| --- | --- | --- |
| C-1 | PASS | 168 lượt (28 trang × 6 khung) sw = vw; 0 input < 16 px; vùng chạm: xem BUG-019 |
| C-2 | MANUAL | Chỉ Chrome; Firefox/WebKit/Safari iOS chưa chạy |
| C-3 | MANUAL | Home Perf 84/84 (< 85) vì `php -S`, ảnh LCP/CSS đã tối ưu (xem BUG-013); kết quả Perf 86, CLS 0; PageSpeed thật = MANUAL |
| C-4 | PASS | axe (reducedMotion) 22 trang × 375/1280 + checkout, My account, order-pay: 0 vi phạm mọi mức; Tab thủ công = MANUAL |
| C-5 | PASS | 1 H1/trang (kể cả lost-password, order-pay); sitemap 200, robots 200, trang luồng đặt vé noindex |
| C-6 | PASS | Tìm chuyến (hero), hành khách (16 lỗi), checkout (lỗi trống/sai định dạng bằng tiếng Việt), tra cứu, liên hệ, bản tin, quên mật khẩu, đăng nhập sai |
| C-7 | PASS | 44 link nội bộ 0 lỗi; `check-php-log` PASS (cuối vòng: 0 warning/notice/fatal); console 0 (trừ 404 cố ý); `wp eval-file` của QC không ghi lỗi vào `debug.log` |
| C-8 | FAIL | Trang công khai 24 URL: 0 từ tiếng Anh; còn 1 chuỗi Anh ở My account (BUG-018) |
| C-9 | PASS | admin là `mxt-owner` (không lộ qua web), plugin bảo mật bật, XML-RPC tắt |
| C-10 | PASS | "Website demo" đúng 1 lần mọi trang (kể cả checkout có hàng, My account), 404 riêng, favicon, chính sách bảo mật |
| C-11 | PASS | 7 email mới chỉ trong `runtime/mail/may-xanh-travel/`; không gửi ra ngoài |
| P-3 | PASS | Tất cả giá dạng `1.850.000 ₫` ở checkout, email, My account, `/xac-nhan/` |

## Luồng chi tiết (vòng 2)
| Hạng mục | Kết quả | Bằng chứng |
| --- | --- | --- |
| Tìm chuyến từ hero → kết quả | PASS | Combobox "Hà N"/"Hồ Chí", date picker chọn 12/12/2026, "Một chiều" → `/tim-chuyen/?trip=oneway&from=HAN&to=SGN&date=2026-12-12…` (`b1-hero-datepicker-375.png`, `b2-hero-filled-375.png`) |
| Kết quả, lọc/sắp xếp, 0 kết quả, dải ngày | PASS | Sắp xếp "Giờ bay sớm nhất" 06:15, 09:30, 12:45, 16:00, 19:30 ở cả 6 khung; lọc hãng còn 1/5; trang 0 kết quả, trang lỗi, dải ngày không tràn |
| Hành khách | PASS | 4 khối cho 2 NL + 1 TE + 1 EB, hộp "Có 16 mục cần sửa", 1 khách hợp lệ sau bẫy 3 s → vào checkout |
| Giỏ hàng có hàng | PASS | `/gio-hang/` có hàng chuyển thẳng `/thanh-toan/` (thiết kế); H1 "Thanh toán", đồng hồ 14:52, tóm tắt chuyến + thuế phí (`b6-hold-375.png`, `c1-checkout-375.png`) |
| Checkout: coupon | PASS | Mã sai `SAIMA123` → "Không thể áp dụng mã giảm giá "saima123" vì mã này không tồn tại." (`c2-coupon-wrong-375.png`); `BAYDI50K` → "Đã áp dụng mã BAYDI50K: giảm 50.000 ₫. Bỏ mã", tổng 1.850.000 ₫ (`c3-coupon-ok-375.png`); mã sai sau mã đúng không làm mất mã đúng |
| Checkout: validate | PASS | Để trống → "Mục Họ và tên là mục bắt buộc." … ; email sai → "Mục Email nhận vé không phải là địa chỉ email hợp lệ."; SĐT `12345` → "Số điện thoại chưa đúng: cần 10 số bắt đầu bằng 0…" (`c4`, `c5`) |
| Checkout: đổi phương thức | PASS | Sandbox ↔ Chuyển khoản VietQR đổi hộp mô tả đúng; nút luôn "Đặt vé · 1.850.000 ₫"; Stripe "Chưa cấu hình khóa test nên tạm tắt" (`c6-pm-*.png`) |
| Checkout: axe, tràn, vùng chạm | PASS | axe 0, sw 375, 0 overlap, H1 1, "Website demo" 1 (chỉ đo ở 375; 768/1280 của checkout có hàng không đo lại vì chỉ được 1 đặt chỗ → MANUAL nhẹ, Builder đã đo 375/1280) |
| Đặt BACS → xác nhận | PASS | Đơn #180 `on-hold`, `/xac-nhan/?ma=KHUJ8T…`: "Đã giữ chỗ – chờ thanh toán", giữ đến 11:53, hướng dẫn chuyển khoản + QR "MẪU", 1 "Website demo", axe 0 (`d1-after-order-375.png`) |
| Order-pay | PASS | Đơn on-hold #180 và đã huỷ #113: thông báo tiếng Việt "Trạng thái của đơn hàng này là “Tạm giữ”— nó không thể thanh toán được…", 1 H1, axe 0 |
| Quên mật khẩu (email thật) | PASS | Form → màn "Email khôi phục mật khẩu đã được gửi" (H1, tiếng Việt) → `.eml` "Đặt lại mật khẩu của bạn cho Mây Xanh Travel" (To `qa+mxt-r2@example.com`, From "Mây Xanh Travel", HTML `lang="vi"`, có link đặt lại) → form mật khẩu mới; nhập không khớp → "Mật khẩu không khớp."; đặt lại xong → "Mật khẩu của bạn đã được đặt lại thành công."; mở lại link cũ → "Key nhập không đúng hoặc đã được sử dụng…"; tài khoản không tồn tại cũng ra màn "đã gửi" (chống dò) |
| Đăng nhập + My account | PASS | Dashboard, Đơn hàng (2 đơn, nút "Xem"), Xem đơn #180 (Mã đặt chỗ KHUJ8T, giảm giá, hoàn tiền -150.000 ₫), Địa chỉ, Sửa địa chỉ thanh toán, Tài khoản, Tệp tải xuống × 360/375/768/1280 (375: 8 trang): 1 H1, axe 0, sw = vw, "Website demo" 1 |
| Đăng xuất | PASS | Liên kết "Đăng xuất" → form đăng nhập; khách ẩn danh mở `/tai-khoan/view-order/180/` → form đăng nhập, không lộ dữ liệu |
| Email đặt chỗ mới (quản trị) | PASS | `[Mây Xanh Travel] Đặt chỗ mới KHUJ8T`: trạng thái, hành trình, tổng `1.850.000 ₫`, "Chuyển khoản VietQR (mẫu)", link đơn |

## Email (BUG-008)
| `.eml` | Kết quả | Nội dung |
| --- | --- | --- |
| Xác nhận KHUJ8T (chuyển `processing`) | PASS | "[Mây Xanh Travel] Xác nhận đặt chỗ KHUJ8T – Hà Nội → TP. Hồ Chí Minh", From "Mây Xanh Travel", PDF đính kèm, `1.900.000 ₫`, "Mã BAYDI50K: −50.000 ₫", `1.850.000 ₫`, link xem + tra cứu, 0 từ tiếng Anh |
| Hoàn một phần KHUJ8T (refund 150.000 ₫) | PASS | "Hoàn tiền một phần đặt chỗ KHUJ8T – 150.000 ₫", trạng thái "Đã hoàn một phần · Vẫn giữ chỗ", tổng đã hoàn / tổng đơn, đúng 1 email |
| Huỷ #180 | PASS | 1 email khách "Đặt chỗ KHUJ8T đã huỷ" (HTML `lang="vi"`) + 1 email quản trị Woo "Đơn hàng #180 đã bị hủy" (tiếng Việt, có dòng hoàn tiền -150.000 ₫); không gửi trùng email hoàn tiền |
| Hoàn toàn phần QQKMVH (Builder sinh cho #155) | PASS (nội dung) | "Đã hoàn tiền và huỷ đặt chỗ QQKMVH – 13.005.000 ₫", `13.005.000 ₫` ×4, From đúng. Đường kích hoạt hoàn toàn phần không chạy lại (chỉ 1 đơn thử; hook `woocommerce_order_refunded` là cùng hook của hoàn một phần đã chạy thật) |
| Hoàn một phần W6SUWB / huỷ W6SUWB (Builder) | PASS | "Hoàn tiền một phần đặt chỗ W6SUWB – 200.000 ₫", "Đặt chỗ W6SUWB đã huỷ", `1.900.000 ₫`, From đúng |
| Đặt lại mật khẩu | PASS | Tiêu đề, nội dung tiếng Việt, To đúng chủ tài khoản |

## Bug list vòng 2
Mức: Blocker 0 · Major 0 · Minor 4. Ảnh trong `sites/may-xanh-travel/qa/qc-r2/`.

| Mã | Mức | Trang / khung hình | Bước tái hiện | Mong đợi | Thực tế | Ảnh |
| --- | --- | --- | --- | --- | --- | --- |
| BUG-018 | Minor | `/tai-khoan/edit-account/` mọi khung | Đăng nhập khách → Tài khoản → mở form chi tiết tài khoản | Mọi chuỗi tiếng Việt (C-8) | Dòng gợi ý dưới "Tên hiển thị" bằng tiếng Anh: "This will be how your name will be displayed in the account section" (Woo, chưa dịch). Gợi ý: thêm vào `i18n-overrides.php` | `e-edit-account-375.png` |
| BUG-019 | Minor | `/tai-khoan/orders/`, `/tai-khoan/edit-address/billing/`, `/tai-khoan/edit-account/`, `/tai-khoan/downloads/` ở 360–1280 | Đo `getBoundingClientRect` | Vùng chạm ≥ 44 px cao (BUG-016, `plan` C-1) | Nút "Xem" 75×43, "Lưu địa chỉ" 132×43, "Lưu thay đổi" 145×43, ô chọn Quốc gia 43 px cao, nút "Duyệt sản phẩm" 178×43 (43 < 44). Gợi ý: `.woocommerce-account .button { min-height: 44px }`, `select` 44 px | `e-orders-375.png`, `e-edit-billing-375.png`, `myaccount.jsonl` |
| BUG-020 | Minor | `/tai-khoan/…` (đã đăng nhập) 375 và 1280 | Đăng nhập → bất kỳ trang tài khoản | Menu tài khoản gọn, cân đối: dòng tên người dùng thẳng hàng; chỉ có mục dùng được | Dòng "Trần Thị QA" bị thụt khoảng ~70 px (chừa chỗ ảnh đại diện không có) so với các mục dưới; trên desktop menu tài khoản nằm cột phải, nội dung bên trái; có tab "Tệp tải xuống" thừa cho site vé máy bay (trang trống "Chưa có tệp tải xuống nào. Duyệt sản phẩm") | `a7-account-dashboard-375.png`, `e-view-order-1280.png`, `e-downloads-375.png` |
| BUG-021 | Minor | `/tai-khoan/orders/`, `/tai-khoan/view-order/180/` | Đặt BACS rồi mở danh sách đơn | Trạng thái nhất quán với trang xác nhận ("Chờ thanh toán") | Woo hiển thị đơn chuyển khoản là "Tạm giữ" trong khi `/xac-nhan/` và email dùng "Chờ thanh toán" (khách dễ hiểu nhầm). Gợi ý: đổi nhãn `on-hold` bằng `gettext`/`wc_order_statuses` | `e-orders-375.png`, `e-view-order-375.png` |

## Số đo (vòng 2)
| Chỉ số | Kết quả |
| --- | --- |
| Playwright layout | 168 lượt (28 trang × 6 khung); flow 30 lượt; interact 6 khung; My account 8 trang × 3 khung + 375; checkout/đặt chỗ 375 |
| Tràn ngang | 0 ở mọi trang |
| H1 | 1 ở mọi trang (kể cả lost-password, order-pay, form mật khẩu mới, My account, `/xac-nhan/`) |
| "Website demo" | 1 lần/trang (kể cả checkout có hàng, My account) |
| Lighthouse mobile `/` | Perf 84 / 84, A11y 100, BP 100, SEO 100, LCP 3,98 s, FCP 2,55 s, CLS 0, TBT 0 |
| Lighthouse mobile `/tim-chuyen/?…` | Perf 86 / 86, A11y 100, BP 100, SEO 69 (noindex có chủ đích), LCP 3,45 s, CLS 0 (r1: 64, 0,554) |
| axe | 0 vi phạm (mọi mức) 22 trang × 375/1280 + checkout + My account 8 trang × 4 khung |
| Console | 0 lỗi (ngoại trừ 404 cố ý ở `/khong-co-trang-nay/` và `/xac-nhan/` sai chữ ký) |
| Link nội bộ | 44 kiểm, 0 lỗi |
| `check-php-log` | PASS (trước và sau khi chạy mọi script, kể cả `wp eval-file` của QC) |
| `check-mail-log` | Chạy được (chỉ liệt kê); 7 email mới đều tiếng Việt như trên |
| PHPUnit | 69 tests / 1235 assertions OK |
| Perf giới hạn | LCP/Perf trang chủ phụ thuộc môi trường (không nén) → MANUAL |

## MANUAL (không đánh PASS)
- PageSpeed Insights thật trên Vercel/hosting (BUG-013: Perf trang chủ 84 local; kỳ vọng ≥ 85 khi có gzip/brotli – tiết kiệm ~244 KB văn bản), Rich Results Test (JSON-LD trang chủ), Safari iOS, Firefox/WebKit, PDF mở bằng trình đọc, Tab thủ công, thanh toán sandbox qua domain, cài lại máy sạch.
- Ca khứ hồi + `BAYDI50K` qua checkout và ca "Hết chỗ" (cần thêm đặt chỗ ngoài hạn mức vòng này).
- Màn hình `/xac-nhan/` với dữ liệu đã che sau 24 giờ (SEC-MXT-05): logic đã kiểm, chưa có đặt chỗ đủ tuổi; kiểm lại sau 24 giờ.
- Checkout có hàng ở 768/1280 (chỉ đo 375 vì chỉ được 1 đặt chỗ).
- Luật deny `vendor|tests|composer.*|phpunit.xml*` và `xmlrpc.php` trên hosting thật (hiện 403/405 do `scripts/router.php`/WordPress local).

## Ghi chú quy trình
- Khoá Limit Login Attempts: khi QC bắt đầu đăng nhập khách thử, IP local đang bị khoá 11 phút vì lượt login sai tích lũy từ vòng 1 và vòng sửa (và 1 lượt từ script `interact` chạy lúc đang khoá). QC chờ hết khoá rồi đăng nhập đúng; sau đó chỉ cố ý thử sai đúng 1 lần (`f1-login-error-375.png`). Không thử mật khẩu sai quá 1 lần.
- Script `mxt-qc-interact.mjs` mục "Form hành khách" in `skipped` (tìm `a.mxt-btn` thay vì `button[data-sel]`): đã bù bằng `mxt-qc-flow.mjs`/`mxt-qc-r2-hold.mjs`; không đổi ngưỡng, không bỏ test.
- Kỳ vọng `mxt-qc-misc` về quên mật khẩu tài khoản không tồn tại đã đổi sang màn "đã gửi" theo hành vi mới của Builder.
- `wp eval-file` (ngoài repo) chỉ đọc, trừ `life.php` đổi trạng thái đơn #180 như liệt kê bên dưới; `debug.log` không có dòng mới.

## Bản ghi thử đã tạo / đổi (vòng 2)
- Đặt chỗ #19 `KHUJ8T` (booking), hold #38; đơn Woo #180 (BACS, BAYDI50K, khách #4): `on-hold` → `processing` (xác nhận chuyển khoản thử) → hoàn một phần 150.000 ₫ (refund) → `cancelled` (đặt chỗ `cancelled`, ghế trả). Tổng ghế chuyến HAN→SGN 12/12 SM101 Phổ thông về 120.
- Tài khoản khách thử #4 `qa-mxt-r2`: mật khẩu đã đặt lại ngẫu nhiên bằng luồng quên mật khẩu (không lưu trong repo).
- Bản ghi liên hệ `mxt_inquiry` mới: 1 (`LH-URSVKA`, từ `qc.slow@example.com`); bản tin gửi lại email đã có → không tạo bản ghi (tổng `mxt_inquiry` 13 → 14).
- 7 email mới trong `runtime/mail/may-xanh-travel/` (đặt lại mật khẩu, quản trị "Đặt chỗ mới", xác nhận, hoàn một phần, 2 huỷ, liên hệ + chuyển…).
- Đã đổi cách chạy script QC: `qa/scripts/mxt-qc-lib.mjs` (thư mục ra `qc-r2`, 6 khung hình), `mxt-qc-interact.mjs` (login sai 1 lượt).
- Không xoá gì; việc dọn dữ liệu thử vẫn là của người dùng (STATUS.md).

---

# Lịch sử – Vòng 1

Ngày: 2026-12-05 · Người kiểm: qa-tester · Chrome hệ thống (`channel: 'chrome'`), 7 khung hình 360/375/768/1024/1280/1440/1920.
Ảnh chụp (313 tệp) và số đo thô nằm trong `sites/may-xanh-travel/qa/qc-r1/` (`*.png`, `layout.jsonl`, `layout-pre.jsonl`, `interact.jsonl`, `flow.jsonl`, `forms.jsonl`, `axe.jsonl`, `misc.jsonl`).
Script QC mới: `qa/scripts/mxt-qc-lib.mjs`, `mxt-qc-layout.mjs`, `mxt-qc-interact.mjs`, `mxt-qc-flow.mjs`, `mxt-qc-forms.mjs`, `mxt-qc-axe.mjs`, `mxt-qc-misc.mjs`, `mxt-qc-view.mjs`, `mxt-qc-overflow.mjs` (+ `mxt-qc-slice.sh`, `mxt-qc-capture.mjs` không dùng tiếp).

## Tóm tắt
- Luồng nghiệp vụ chạy đúng: tìm chuyến, lọc/sắp xếp, hành khách (lỗi tiếng Việt, hộp tóm tắt), tra cứu, xác nhận có token, form liên hệ + bản tin trên trang ĐÃ cache (gửi ngay bị chặn, sau 3,5 s nhận), email tiếng Việt đúng bố cục, 0 PHP warning, deny file nhạy cảm 403, cache đúng.
- Nhưng còn **17 bug** (8 Major, 9 Minor). Lỗi nặng nhất: trang kết quả `/tim-chuyen/` tràn ngang ở mobile (sw 840 trên viewport 375) và panel "Chọn hạng vé" vỡ bố cục ở 360/375; CLS 0,554 ở trang kết quả; lộ tên đăng nhập quản trị qua `?author=1`; axe có 5 vi phạm serious.
- **Không kiểm được** (theo ràng buộc "không tạo đặt chỗ/đơn mới"): giỏ hàng CÓ HÀNG, checkout CÓ HÀNG (validate lỗi, đổi phương thức, đang xử lý, coupon đúng/sai, xóa hàng), footer demo ở checkout có hàng. Đặt chỗ #17 chỉ giữ chỗ 15 phút và đã hết hạn khi bắt đầu QC; không có cách dựng giỏ từ dữ liệu có sẵn. Ghi MANUAL bên dưới; cần người dùng/orchestrator cho phép đúng 1 đặt chỗ thử mới để hoàn tất vòng 2.
- Tác động lên dữ liệu thử (theo yêu cầu orchestrator, không tạo đơn mới): đổi trạng thái đơn #110, #111, #155 (xem mục "Việc người dùng").

## Tiêu chí riêng (PLAN mục 6)
| Mã | Kết quả | Bằng chứng |
| --- | --- | --- |
| S5-AC1 | MANUAL | Một chiều 2 NL + 1 TE + 1 EB (HAN→SGN, 10/12/2026, Phổ thông): giao diện hiển thị tổng 5.534.000 ₫; QC tính tay độc lập: giá vé từ 1.760.000 ₫ gồm thuế 450.000 ₫ ⇒ nền 1.310.000 ₫ → 2×1.310.000 + 75% (983.000, làm tròn) + 10% (131.000) + 4×450.000 = 5.534.000 ₫, khớp (`f-pax-1280.png`). PHPUnit chạy lại 42 test / 1198 assertion OK. Email xác nhận khứ hồi QQKMVH 13.005.000 ₫ (`email-confirm-return-640.png`). Ca khứ hồi + `BAYDI50K` cần giỏ/checkout nên không chạy lại → MANUAL |
| S5-AC2 | MANUAL | Trả ghế: sau hoàn toàn phần đơn #155, đặt chỗ #16 `cancelled`, hold #34/#35 `released` (`wp eval-file` chỉ đọc). Ca "Hết chỗ" cần đặt nốt ghế (tạo đặt chỗ mới) nên không chạy → MANUAL |
| S5-AC3 | PASS | Tra cứu mã WY9KTB + email đúng → thẻ kết quả tên che "N** V** A", không lộ email (`i-lookup-ok-375.png`, `interact.jsonl`); 27 `.eml`: tiêu đề/thân tiếng Việt có dấu, VND `13.005.000 ₫`, From "Mây Xanh Travel", có PDF đính kèm (`ve-may-xanh-QQKMVH.pdf`); hiển thị PDF trên trình đọc = MANUAL |
| S5-AC4 | PASS | GET search: `from=XXX`, `from[]=`, `date=abc`, thiếu tham số → 400 + `code` + message tiếng Việt; POST lookup không nonce → 403 `mxt_invalid_nonce`; sai mã/sai email cùng thông báo "Không tìm thấy đặt chỗ phù hợp…"; 0 PHP warning |
| S5-AC5 | PASS | `vendor/bin/phpunit` trong `mxt-booking`: OK (42 tests, 1198 assertions) |
| S5-AC6 | FAIL | 375: trang kết quả tràn ngang 840 px, panel hạng vé vỡ, form "Sửa tìm kiếm" cắt chữ – BUG-001/002/007. Form hành khách 375 PASS (sw 375, 4 khối, input ≥ 16 px) |
| X-1 | PASS | `/lien-he/` đang cache (`X-WP-Super-Cache: Served supercache file from PHP`): gửi hợp lệ → "Cảm ơn bạn… LH-D294L8", +1 `mxt_inquiry` (#171), email `[Mây Xanh Travel] Tin nhắn liên hệ mới từ Trần Thu Hà QC` tới admin, Reply-To người gửi; sai trường → 5 lỗi tiếng Việt (`form-contact-errors-360.png`) |
| X-2 | PASS | Bản tin: `boundingBox` input/nút: dy = 0, dh = 0, cao 52 px ở 360/375/768/1280, font input 17 px (`forms.jsonl`) |
| X-3 | PASS | `motion.js` 2.616 B; nút Back to top ẩn ở đầu trang, hiện sau cuộn 1500 px, bấm → scrollY 0 (375 và 1280); axe chạy với `reducedMotion: 'reduce'`; không che chữ footer (0 va chạm trên 196 lượt đo) |
| X-4 | PASS | Hero 1280: ảnh 576 px cao ≈ khối chữ (`home1280-0.png` – xem bằng mắt); 1920 không tràn ngang |
| X-5 | PASS | Mail-log có `[Mây Xanh Travel] Đặt chỗ mới <mã>` cho 5 đặt chỗ (mã tham chiếu + tổng tiền VND); tạo mới không chạy lại |
| X-6 | PASS | Bài `/meo-san-ve-may-bay-re/`: 0 khớp `comment-form|respond`; `default_comment_status` = closed; `/wp-json/wp/v2/comments` = `[]` |

## QC checklist chung
| Mã | Kết quả | Bằng chứng |
| --- | --- | --- |
| C-1 | FAIL | 196 lượt đo trang × khung hình: tràn ngang ở `/tim-chuyen/…` 360/375/768 (BUG-001); mọi trang khác sw = vw ở cả 7 khung hình; 0 input < 16 px |
| C-2 | MANUAL | Chỉ chạy Chrome; Firefox/WebKit/Safari iOS chưa chạy |
| C-3 | FAIL | Lighthouse mobile trang chủ: Perf 84 và 85 (2 lần), A11y 100, SEO 100, BP 100, LCP 3,91 s, CLS 0; trang kết quả `/tim-chuyen/?…`: Perf 64, A11y 100, BP 100, SEO 69 (noindex có chủ đích), LCP 3,46 s, CLS 0,554 (BUG-003, BUG-013) |
| C-4 | FAIL | axe `reducedMotion: 'reduce'` 22 trang × 375/1280: 5 vi phạm serious (BUG-005, BUG-006); 0 critical |
| C-5 | FAIL | 1 H1 + title + sitemap (`wp-sitemap.xml` 5 con, không có `tim-chuyen`/`thanh-toan`) + robots.txt đạt; `lost-password` và `order-pay` 0 H1 (BUG-011) |
| C-6 | PASS | Form liên hệ, bản tin, tra cứu, hành khách (lỗi, hộp tóm tắt "Có 16 mục cần sửa"), đăng nhập sai, quên mật khẩu tài khoản không tồn tại ("Tên người dùng hoặc e-mail không hợp lệ.") chạy đúng; riêng checkout = MANUAL |
| C-7 | FAIL | 44 link nội bộ: 0 lỗi; `check-php-log`: PASS; console: lượt tra cứu sai sinh lỗi 404 (BUG-014) |
| C-8 | FAIL | Không có Lorem ipsum; còn chuỗi tiếng Anh (BUG-009, BUG-015) |
| C-9 | PASS | admin là `mxt-owner` (không phải `admin`); `DISALLOW_FILE_EDIT` = 1; 4 plugin vận hành active; lỗ hổng lộ login qua author xem BUG-004 |
| C-10 | PASS | favicon có, 404 riêng (`404-1280.png`), `/chinh-sach-bao-mat/` 200, "Website demo" đúng 1 lần ở 27 trang × 7 khung hình |
| C-11 | MANUAL | Không có email nào ra ngoài (chỉ `.eml` trong `runtime/mail/may-xanh-travel/`, 27 tệp); cài lại máy sạch = MANUAL |
| P-2 | PASS | Playwright theo dõi request trang chủ/kết quả/khuyến mãi/hành khách: 0 origin ngoài `localhost:8885` |
| P-3 | PASS | Regex giá `^\d{1,3}(\.\d{3})* ₫$` trên kết quả (50 giá), hành khách, trang chủ, khuyến mãi: 0 sai (các khớp "00 đ"/"2 đ" là chữ thường, không phải giá) |

## Kiểm bổ sung theo yêu cầu
| Hạng mục | Kết quả | Bằng chứng |
| --- | --- | --- |
| WP Super Cache | PASS | Trang chủ, `/lien-he/` lượt 2 "Served supercache file from PHP"; `/tim-chuyen/?…`, `/hanh-khach/`, `/gio-hang/`, `/thanh-toan/`, `/tai-khoan/`, `/tra-cuu-dat-cho/`, `/xac-nhan/?…` không có dấu cache (Cache-Control no-cache/no-store, X-Robots-Tag noindex); REST search `no-store` |
| Bản tĩnh | PASS | `curl -H 'X-Static-Export: 1'` trên `/`, `/lien-he/`, `/tra-cuu-dat-cho/`, `/tim-chuyen/`, `/khuyen-mai/`: không có `X-WP-Super-Cache`, 0 chuỗi `form-token`/`wp-json/mxt`/`form-stamp`; trang thường vẫn có `form-token` |
| File nhạy cảm | PASS | 403: `/wp-config.php`, `/.env`, `*.sql`, `debug.log`, `.ht.sqlite`, `*.zip`, `/.git/config` |
| Order-received / order-pay | PASS (layout) | `/thanh-toan/order-received/155/?key=…` hiển thị trang Woo; order-pay đơn hủy: "Trạng thái của đơn hàng này là “Đã hủy”— nó không thể thanh toán được" (có lỗi BUG-006/011) |
| Quên mật khẩu → email | MANUAL | Không có tài khoản khách thử (chỉ admin + 2 tác giả) nên không kiểm luồng gửi email đặt lại; chỉ kiểm màn lỗi và màn "đã gửi" (`?reset-link-sent=true`, tiếng Việt) |
| Vòng đời đơn | FAIL một phần | Xem BUG-008 |
| Form + trang cache (QC-LK-005) | PASS | Liên hệ: gửi ngay → "Bạn gửi hơi nhanh…", 0 bản ghi; sau 3,5 s → nhận (#171); token do JS lấy (`tokenFilledByJs: true`); bản tin hợp lệ → "Cảm ơn bạn đã đăng ký!" (#172). Đúng 2 lượt hợp lệ (tối đa 3), bản ghi 11 → 13, rate limit 5/10 phút không chạm |

## Bug list
Mức: Blocker 0 · Major 8 · Minor 9. Ảnh trong `sites/may-xanh-travel/qa/qc-r1/`.

| Mã | Mức | Trang / khung hình | Bước tái hiện | Mong đợi | Thực tế | Ảnh |
| --- | --- | --- | --- | --- | --- | --- |
| BUG-001 | Major | `/tim-chuyen/?trip=oneway&from=HAN&to=SGN&date=2026-12-10&adults=2&children=1&infants=1&cabin=eco` ở 360, 375, 768; `trip=return` bước 2 (837/849); 0 kết quả (747) | Mở trang ở 375 px, kéo ngang | `scrollWidth` = 375 (PLAN S5-AC6, C-1) | `scrollWidth` 840 (768 → 852). Nguyên nhân: 7 thẻ `span.mxt-sr-only` (position absolute) nằm trong `nav.mxt-dstrip` (overflow auto, không `position: relative`) nên thoát khỏi vùng cuộn và đẩy rộng tài liệu. Gợi ý: `nav.mxt-dstrip { position: relative }` hoặc `.mxt-dstrip a { position: relative }` | `results-375.png`, `f-return-step2-375.png` |
| BUG-002 | Major | `/tim-chuyen/…` 360, 375 | Bấm "Chọn hạng vé" ở thẻ chuyến | Mỗi hạng vé 1 khối đủ rộng, giá và nút "Chọn" thấy được (wireframe `search-results`) | Cột "Phổ thông" rộng ~50 px, chữ xuống dòng từng từ ("Xách / tay 7 / kg"), "Tổng 4 khách: 6.873.000 ₫" đè lên; ở trạng thái đóng, giá "2.230.000 ₫" bị nút "Chọn hạng vé" che chữ "₫" (360) | `i-fares-360.png`, `i-fares-375.png`, `i-filter-360.png` |
| BUG-003 | Major | `/tim-chuyen/?…` mobile (Lighthouse) | `lighthouse` mobile trang kết quả | CLS < 0,1 | CLS 0,554: `section#mxt-results-panel` và `div.mxt-layout` dịch chuyển khi JS dựng kết quả (không có chỗ giữ cao). Gợi ý: đặt `min-height` / khung xương theo số thẻ dự kiến cho `#mxt-results-panel` | `artifacts/may-xanh-travel/lighthouse/route.json` (qa/artifacts) |
| BUG-004 | Major (bảo mật) | `/?author=1`, `/author/mxt-owner/` mọi khung hình | `curl -s -o /dev/null -w '%{http_code}' http://localhost:8885/?author=1` | 404 (không lộ tài khoản quản trị; spec: bài do tác giả hư cấu đứng tên) | 200; thân trang có class `author-mxt-owner` (lộ login quản trị `mxt-owner`); `/?author=2` redirect 301 tới `/author/quang-minh/` (đúng). Gợi ý: làm như `xe-dich-journal/wp-content/plugins/xdj-core/includes/author-privacy.php` (404 cho `?author=N` và tác giả không có bài) đổi prefix thành `mxt_core_` | – (bằng chứng curl) |
| BUG-005 | Major | `/xac-nhan/?ma=…` và `/dieu-kien-ve-hoan-huy/` ở 375 (và 360) | Mở xác nhận đặt chỗ ở 375; chạy axe | Không có chữ bị cắt; axe 0 serious | Bảng hành khách `table.mxt-tbl` min-width 480 px trong thẻ hẹp: cột "Loại" cắt thành "Người lớ"; axe `scrollable-region-focusable` (serious) ở 3 trang. Gợi ý: bọc bảng bằng vùng `tabindex="0" role="region" aria-label` hoặc đổi bảng thành danh sách xếp chồng ở < 480 px | `confirm-confirmed-375.png`, `axe.jsonl` |
| BUG-006 | Major | `/thanh-toan/order-pay/<id>/?pay_for_order=true&key=…` mọi khung hình | Mở order-pay của đơn đã hủy (#113); chạy axe | axe 0 serious; không có vùng trắng lớn | axe `listitem` (serious) và `aria-allowed-role`; khoảng trống ~280 px dưới thông báo; 0 H1 | `i-orderpay-cancelled-1280.png` |
| BUG-007 | Major | `/tim-chuyen/…` bấm "Sửa tìm kiếm", 360 và 375 | Bấm "Sửa tìm kiếm" ở 360 | Ô ngày hiện đủ "10/12/2026"; nút "Thêm ngày về" 1 hàng | Ô "Ngày đi" cắt "10/12/202"; nút "Thêm ngày về" ngắt 3 dòng (91×82 px) cao hơn ô bên cạnh | `f-edit-search-360.png` |
| BUG-008 | Major | Email hoàn tiền / hủy | `wc_create_refund()` toàn phần đơn #155; hoàn một phần #111; hoàn tất #110 | Khách nhận email tiếng Việt báo hoàn tiền/hủy (đơn #113 trước đây có email "đã được hoàn lại toàn bộ tiền") | Cả 3 thao tác: 0 email mới (27 → 27 `.eml`); đặt chỗ #16 đã `cancelled`, ghế đã trả, trang `/xac-nhan/` báo "Đơn đã được hoàn tiền" nhưng khách không được báo. Do T16 tắt email khách của Woo. Gợi ý: gửi email tiếng Việt của plugin khi booking `cancelled` do hoàn tiền/hủy | `m-confirm-refunded-375.png` |
| BUG-009 | Minor | `/tai-khoan/` đăng nhập sai | Nhập sai tên/mật khẩu | Thông báo tiếng Việt | "ERROR: Incorrect username or password." và toast Limit Login Attempts "3 attempts remaining." bằng tiếng Anh | `i-login-error-375.png` |
| BUG-010 | Minor | `/tai-khoan/` 375 | Như trên | Toast không che form; checkbox đủ lớn | Toast đè lên nhãn "Tên tài khoản hoặc địa chỉ email"; checkbox "Ghi nhớ mật khẩu" 13×13 px, lệch dòng nhãn; nút hiện mật khẩu 22×22 px | `i-login-error-375.png` |
| BUG-011 | Minor | `/tai-khoan/lost-password/` (mọi khung hình), `/thanh-toan/order-pay/…` | `h1` đếm bằng Playwright | Đúng 1 H1/trang | 0 H1 (axe `page-has-heading-one`) | `axe.jsonl`, `layout.jsonl` |
| BUG-012 | Minor | `/tim-chuyen/…` 360 | Xem thanh sắp xếp | Hai nút "Giá thấp nhất / Giờ bay sớm nhất" cùng hàng như ở 375 | Xếp chồng 2 hàng, nút thứ nhất nhỏ, nền xanh nhạt không cân | `i-filter-360.png` |
| BUG-013 | Minor | `/` mobile (Lighthouse, local) | `node qa/scripts/lighthouse.mjs may-xanh-travel` 2 lần | Perf ≥ 85, LCP < 2,5 s (PLAN mục 9) | Perf 84/85, LCP 3,91 s, FCP 2,4 s. Ảnh LCP đúng: không lazy, `fetchpriority=high`, preload, `<picture>` WebP. 77% (3,0 s) là "render delay": CSS chặn hiển thị (ước tính tiết kiệm 750–900 ms) + không nén văn bản (237 KiB) vì `php -S`. Phần lớn do môi trường; còn dư địa trong code: tải CSS Kadence/main không chặn. Đo lại bằng PageSpeed thật (MANUAL) | `artifacts/may-xanh-travel/lighthouse/home.json` |
| BUG-014 | Minor | `/tra-cuu-dat-cho/` 375/1280 | Tra cứu mã/email sai | 0 lỗi console | REST trả HTTP 404 nên trình duyệt ghi "Failed to load resource: 404" vào console. Gợi ý: trả 200/422 với `code` lỗi chung | `interact.jsonl` |
| BUG-015 | Minor | Email quản trị Woo | Xem `.eml` | Tiếng Việt | 2 email `[Mây Xanh Travel] Payment gateway "…" enabled` (tiêu đề tiếng Anh, Woo) trong `runtime/mail/` | `20261204-212305-36700.eml`, `20261205-001358-45483.eml` |
| BUG-016 | Minor | Vùng chạm < 44 px | Đo `audit()` ở 375/768/1280 | ≥ 44×44 | `a.wc-backward` 174×43 (giỏ trống), `input.search-submit` 50×43 (tìm kiếm), nút "Xong" 40×48 (kết quả), ô số người lớn 36 px rộng | `layout.jsonl` |
| BUG-017 | Minor | `/xac-nhan/` đặt chỗ đã hủy/hoàn tiền | Mở xác nhận của QQKMVH | Thanh bước không báo "Đã xong" cho bước 4 | Thanh bước hiển thị cả 3 bước trước "Đã xong" và bước 4 "Xác nhận" đang chạy dù đặt chỗ đã hủy | `m-confirm-refunded-375.png` |

## Số đo
| Chỉ số | Kết quả |
| --- | --- |
| Playwright layout | 196 lượt trang × khung hình (27 trang × 7) + 88 lượt trạng thái tương tác + 36 lượt luồng |
| Tràn ngang | 0 trừ `/tim-chuyen/…` (BUG-001) |
| H1 | 1 ở mọi trang trừ `lost-password`, `order-pay` |
| "Website demo" | đúng 1 lần mỗi trang (checkout có hàng chưa kiểm được) |
| Input font | ≥ 16 px mọi trang (hero input 17 px) |
| Lighthouse mobile `/` | Perf 84 / 85, A11y 100, SEO 100, BP 100, LCP 3,91 s, FCP 2,4 s, CLS 0, TBT 0 |
| Lighthouse mobile `/tim-chuyen/?…` | Perf 64, A11y 100, SEO 69 (noindex có chủ đích), BP 100, LCP 3,46 s, CLS 0,554 |
| axe (reduce) 22 trang × 2 | 0 critical; 5 serious (3 × scrollable-region-focusable, 2 × listitem) |
| Console | 0 lỗi trừ BUG-014 và 404 thật (đúng) |
| `check-php-log` | PASS. Log cũ chứa 1 Fatal do script QC của chính tôi (`WC_Order_Refund::get_order_key()` trong `eval-file` thử) đã đổi tên lưu trữ `debug-archived-20261205-qc-r1-script-wc-order-refund-do-qc.log` trước khi test |
| Link nội bộ | 44 kiểm, 0 lỗi |
| PHPUnit | 42 test / 1198 assertion OK |

## MANUAL (không đánh PASS)
- Giỏ hàng CÓ HÀNG, checkout CÓ HÀNG (validate, đổi phương thức, "đang xử lý", coupon đúng/sai, xóa hàng, mini-cart nếu có, footer demo 1 lần) – cần 1 đặt chỗ thử mới (QC không được tạo). Đề xuất vòng 2: cho phép tạo đúng 1 đặt chỗ + đơn nháp, hoặc người dùng tự chạy.
- Ca "Hết chỗ" (S5-AC2) và khứ hồi + `BAYDI50K` (S5-AC1).
- Quên mật khẩu → email `.eml` + link đặt lại (cần tài khoản khách thử), đăng nhập My account bằng tài khoản khách.
- PageSpeed Insights thật, Rich Results Test (JSON-LD trang chủ), Safari iOS, Firefox/WebKit, PDF mở bằng trình đọc, cài lại máy sạch, thanh toán sandbox qua domain.

## Việc người dùng / dọn dữ liệu
- Đơn đã đổi trạng thái bởi QC: #110 `processing` → `completed` (booking WY9KTB `confirmed`); #111 hoàn một phần 500.000 ₫ (refund #173, đơn vẫn `processing`, booking QSTS2F `confirmed`); #155 hoàn toàn phần 13.005.000 ₫ (refund #174, đơn `refunded`, booking QQKMVH `cancelled`, hold #34/#35 `released`).
- Bản ghi thử mới: `mxt_inquiry` #171 (liên hệ LH-D294L8, qc.slow@example.com) và #172 (bản tin qc.newsletter.r1@example.com); 2 email admin tương ứng trong `runtime/mail/may-xanh-travel/`.
- Đã thử đăng nhập sai 2 lần (limit-login còn 3/4 lượt báo ở toast) và 4 lượt tra cứu (4/5 trong 10 phút).
- Log PHP cũ đã đổi tên lưu trữ (không xóa).

(Kết quả vòng 1: FAIL – 17 bug; đã sửa và kiểm lại ở Vòng 2 phía trên.)

(Kết quả vòng 2: FAIL – 4 bug Minor; đã kiểm lại ở Vòng 3 phía trên.)

(Kết quả vòng 3 và kiểm lại BUG-022: PASS, 0 bug.)

GATE: PASS
