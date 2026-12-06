#!/usr/bin/env bash
# Nội dung/dữ liệu mẫu của Mây Xanh Travel. Idempotent: chạy lại nhiều lần không nhân đôi
# (mỗi bước kiểm tồn tại theo slug / khóa seed trước khi tạo). Không xóa gì.
# Dùng (từ bất kỳ đâu): bash sites/may-xanh-travel/seed/seed.sh
# Cần chạy trước: bash sites/may-xanh-travel/seed/setup.sh (plugin mxt-booking đang bật).
set -euo pipefail

SLUG="may-xanh-travel"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"

wp() { bash "$ROOT/scripts/wp.sh" "$SLUG" "$@"; }

echo "== Mây Xanh Travel seed =="

# 1) Hãng bay hư cấu (taxonomy mxt_airline) + term meta mã/màu. Không dùng tên/logo hãng thật.
#    slug|tên|mã|màu
AIRLINES=(
  "sao-mai-air|Sao Mai Air|SM|#3A3FA8"
  "lam-son-airlines|Lam Sơn Airlines|LS|#0E7C6B"
  "bien-xanh-jet|Biển Xanh Jet|BX|#0A6BA8"
)
for row in "${AIRLINES[@]}"; do
  IFS='|' read -r a_slug a_name a_code a_color <<< "$row"
  term_id="$(wp term list mxt_airline --slug="$a_slug" --field=term_id --hide_empty=0)"
  if [ -z "$term_id" ]; then
    term_id="$(wp term create mxt_airline "$a_name" --slug="$a_slug" --porcelain)"
    echo "• hãng $a_name (#$term_id) đã tạo"
  fi
  if [ "$(wp term meta get "$term_id" mxt_code 2>/dev/null || true)" != "$a_code" ]; then
    wp term meta update "$term_id" mxt_code "$a_code" --quiet
  fi
  if [ "$(wp term meta get "$term_id" mxt_color 2>/dev/null || true)" != "$a_color" ]; then
    wp term meta update "$term_id" mxt_color "$a_color" --quiet
  fi
done

# 2) Chuyến bay mẫu (CPT mxt_flight): 10 tuyến × 2 chiều, 3–5 chuyến/chiều/ngày (lịch tuần).
#    Idempotent theo meta mxt_seed_key = số hiệu; mẫu đã có không bị ghi đè.
wp mxt seed-flights "$ROOT/sites/$SLUG/seed/data/routes.json"

# 3) Lịch bay theo ngày (bảng mxt_flight_days) cho 60 ngày từ hôm nay. Chỉ thêm ngày còn thiếu,
#    không ghi đè giá/ghế đã sửa hoặc đã bán. Cron hằng ngày mxt_extend_schedule giữ đủ 60 ngày.
wp mxt generate-schedule --days=60

# 4) Trang luồng đặt vé (T09–T11): trang chủ khung + /tim-chuyen/ + /hanh-khach/, tác giả hư cấu "Quang Minh".
#    Idempotent theo meta mxt_seed_key; trang chủ tĩnh = trang "Trang chủ".
wp eval-file "$ROOT/sites/$SLUG/seed/pages.php"

# 5) Lớp WooCommerce (T12–T14, nhánh A): trang Woo slug tiếng Việt (thanh-toan, gio-hang, tai-khoan; cửa hàng
#    → draft), 1 sản phẩm ảo ẩn dùng chung, mã baydi50k, cổng "Thanh toán thử (sandbox)" + "Chuyển khoản VietQR
#    (mẫu)", chỉ bán cho VN. Idempotent (chỉ ghi khi lệch). Option tiền tệ/checkout ở seed/setup.sh bước 9.
wp eval-file "$ROOT/sites/$SLUG/seed/woo.php"

# 6) Nội dung (T21): tác giả hư cấu thu.ha + quang.minh, ảnh seed/images → Media, trang Giới thiệu / Liên hệ /
#    Khuyến mãi / Điều kiện vé & hoàn huỷ / Chính sách bảo mật / Cẩm nang bay (trang bài viết), 4 bài Cẩm nang
#    (seed/content/), menu chính + footer. Idempotent theo mxt_seed_key; không ghi đè nội dung đã sửa tay.
wp eval-file "$ROOT/sites/$SLUG/seed/content.php"

# 7) BE-MXT-R3-01: nội dung đã có (kể cả trang sửa tay mà bước 6 giữ nguyên) còn mã số liệu cũ [mxt_hold], [mxt_tax]…
#    → ô giá trị <span class="mxt-token" …> (trình soạn thảo hiện giá trị, trang công khai luôn lấy giá trị mới nhất).
#    Chỉ cập nhật post_content, không xóa gì; hết mã cũ thì không ghi gì (idempotent).
wp eval-file "$ROOT/sites/$SLUG/seed/migrate-tokens.php"

echo "✓ Seed xong"
