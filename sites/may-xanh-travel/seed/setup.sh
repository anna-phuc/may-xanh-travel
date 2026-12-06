#!/usr/bin/env bash
# Cấu hình Mây Xanh Travel trên site local. Idempotent: mỗi bước đọc trạng thái hiện tại trước,
# chỉ đổi phần khác. Không xóa gì.
# Dùng (từ bất kỳ đâu): bash sites/may-xanh-travel/seed/setup.sh
# Cần chạy trước: bash scripts/setup-site.sh may-xanh-travel (WordPress đã cài, mxt-child/mxt-booking đã symlink).
set -euo pipefail

SLUG="may-xanh-travel"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"

wp() { bash "$ROOT/scripts/wp.sh" "$SLUG" "$@"; }

# set_opt <name> <value>: cập nhật option khi khác giá trị hiện tại.
set_opt() {
  local current
  current="$(wp option get "$1" 2>/dev/null || true)"
  if [ "$current" != "$2" ]; then
    wp option update "$1" "$2" --quiet
    echo "• option $1 = '$2'"
  fi
}

# set_const <NAME> <giá trị raw> <giá trị như `wp config get` in ra>
set_const() {
  local current
  current="$(wp config get "$1" --type=constant 2>/dev/null || true)"
  if [ "$current" != "$3" ]; then
    wp config set "$1" "$2" --raw --type=constant --quiet
    echo "• wp-config $1 = $2"
  fi
}

# draft_by_slug <post_type> <slug>: chuyển nội dung mẫu mặc định sang draft (không xóa).
draft_by_slug() {
  local id
  id="$(wp post list --post_type="$1" --name="$2" --post_status=publish --format=ids)"
  if [ -n "$id" ]; then
    wp post update "$id" --post_status=draft --quiet
    echo "• $1 '$2' (#$id) -> draft"
  fi
}

# ensure_theme <slug>: cài từ wordpress.org khi chưa có.
ensure_theme() { wp theme is-installed "$1" || wp theme install "$1"; }

echo "== Mây Xanh Travel setup =="

# 1) Plugin: SQLite (đã cài bởi setup-site.sh) + plugin nghiệp vụ tự viết.
wp plugin is-active sqlite-database-integration || wp plugin activate sqlite-database-integration
wp plugin is-active mxt-booking || wp plugin activate mxt-booking

# 2) Theme cha Kadence (wordpress.org, miễn phí) rồi child theme.
ensure_theme kadence
if [ "$(wp theme list --status=active --field=name --skip-update-check)" != "mxt-child" ]; then
  wp theme activate mxt-child
fi

# 3) Ngôn ngữ, giờ, nhận diện site (tiếng Việt).
if [ "$(wp language core list --status=active --field=language)" != "vi" ]; then
  wp language core install vi --activate
fi
set_opt WPLANG "vi"
set_opt timezone_string "Asia/Ho_Chi_Minh"
set_opt date_format "d/m/Y"
set_opt time_format "H:i"
set_opt start_of_week "1"
set_opt blogname "Mây Xanh Travel"
set_opt blogdescription "Vé máy bay nội địa giá rõ ràng"

# 4) Người dùng: không cho đăng ký công khai; tắt avatar (không gọi Gravatar).
set_opt users_can_register "0"
set_opt default_role "subscriber"
set_opt show_avatars "0"

# 4b) Tên hiển thị của quản trị khác tên đăng nhập (tên đăng nhập không lộ ra site).
for uid in $(wp user list --role=administrator --field=ID); do
  login="$(wp user get "$uid" --field=user_login)"
  if [ "$(wp user get "$uid" --field=display_name)" = "$login" ] || [ "$(wp user meta get "$uid" nickname)" = "$login" ]; then
    wp user update "$uid" --display_name="Ban điều hành Mây Xanh" --nickname="Ban điều hành Mây Xanh" --quiet
    echo "• administrator #$uid: đổi tên hiển thị"
  fi
done

# 5) Thảo luận: không bình luận, không ping (cross-site #6).
set_opt default_comment_status "closed"
set_opt default_ping_status "closed"
set_opt default_pingback_flag "0"

# 6) Permalink /%postname%/
if [ "$(wp option get permalink_structure)" != "/%postname%/" ]; then
  wp rewrite structure '/%postname%/' --quiet
  echo "• permalink_structure = /%postname%/"
fi
wp rewrite flush --quiet

# 7) Nội dung mẫu mặc định -> draft (giữ lại, không xóa).
draft_by_slug post hello-world
draft_by_slug post chao-moi-nguoi
draft_by_slug page sample-page
draft_by_slug page trang-mau

# 8) wp-config: chặn sửa file trong admin, bật debug ghi log (giá trị như `wp config get` in ra).
set_const DISALLOW_FILE_EDIT true 1
set_const WP_DEBUG true 1
set_const WP_DEBUG_LOG true 1
set_const WP_DEBUG_DISPLAY false ""

# 9) WooCommerce (nhánh A – spike T02 ĐẠT): chỉ là lớp giỏ + thanh toán.
#    mxt-booking (đã bật ở bước 1) chứa includes/woo-safe-config.php: tắt WooCommerce Admin/Analytics,
#    tracking, gợi ý marketplace, order attribution; HPOS tắt (đơn ở wp_posts). Các option dưới đây
#    được đặt TRƯỚC khi kích hoạt để cài mới không bật chế độ "coming soon".
set_opt woocommerce_coming_soon "no"
set_opt woocommerce_store_pages_only "no"
set_opt woocommerce_enable_reviews "no"
wp plugin is-installed woocommerce || wp plugin install woocommerce
wp plugin is-active woocommerce || wp plugin activate woocommerce
if ! wp language plugin is-installed woocommerce vi 2>/dev/null; then
  wp language plugin install woocommerce vi
fi
#    Tiền tệ VND không thập phân: 1.250.000 ₫ (T12 bổ sung phần còn lại của cấu hình checkout).
set_opt woocommerce_currency "VND"
set_opt woocommerce_currency_pos "right_space"
set_opt woocommerce_price_num_decimals "0"
set_opt woocommerce_price_thousand_sep "."
set_opt woocommerce_price_decimal_sep ","
set_opt woocommerce_default_country "VN"
set_opt woocommerce_calc_taxes "no"
set_opt woocommerce_enable_guest_checkout "yes"
#    T12: checkout chỉ họ tên + SĐT + email (trường do mxt-booking/includes/woo-config.php lọc), không vận chuyển,
#    không tồn kho, không tạo tài khoản/đăng nhập ở checkout, mã giảm giá bật (baydi50k tạo ở seed/woo.php).
set_opt woocommerce_ship_to_countries "disabled"
set_opt woocommerce_manage_stock "no"
set_opt woocommerce_enable_coupons "yes"
set_opt woocommerce_calc_discounts_sequentially "no"
set_opt woocommerce_checkout_phone_field "required"
set_opt woocommerce_checkout_company_field "hidden"
set_opt woocommerce_checkout_address_2_field "hidden"
set_opt woocommerce_enable_signup_and_login_from_checkout "no"
set_opt woocommerce_enable_checkout_login_reminder "no"
set_opt woocommerce_enable_myaccount_registration "no"
set_opt woocommerce_cart_redirect_after_add "no"
set_opt woocommerce_enable_ajax_add_to_cart "no"
set_opt woocommerce_email_from_name "Mây Xanh Travel"
#    Không định vị khách bằng IP (geolocation tải cơ sở dữ liệu từ dịch vụ ngoài), không email marketing cho chủ shop.
set_opt woocommerce_default_customer_address "base"
set_opt woocommerce_merchant_email_notifications "no"

# 10) Plugin vận hành được phép (plan/cross-site-requirements.md mục 7): chỉ BẬT + cấu hình, KHÔNG cài.
#     Orchestrator/người dùng đã cài sẵn từ wordpress.org; máy sạch thì người dùng tự cài trước
#     (wp plugin install <slug>) – script này không tải gì. Không đăng ký tài khoản, không bản Premium/cloud,
#     không lưu trữ từ xa, không email ra ngoài.
activate_if_installed() {
  if ! wp plugin is-installed "$1"; then
    echo "! Chưa cài plugin $1 – người dùng cài từ wordpress.org rồi chạy lại (script không tự cài)"
    return 1
  fi
  if ! wp plugin is-active "$1"; then
    wp plugin activate "$1"
  fi
}
# add_opt <name> <value>: chỉ thêm khi option chưa tồn tại (giữ thiết lập người dùng đã đổi).
add_opt() {
  if ! wp option get "$1" >/dev/null 2>&1; then
    wp option add "$1" "$2" --quiet
    echo "• option $1 = '$2' (thêm mới)"
  fi
}
#  10a) UpdraftPlus (T27): sao lưu thủ công, lưu CỤC BỘ trong wp-content/updraft, không remote, không email báo cáo.
#       Đặt option TRƯỚC khi bật để không mở trình hướng dẫn; updraftplus_start_onboarding = 0 tắt wizard đã xếp hàng.
set_opt updraft_interval "manual"
set_opt updraft_interval_database "manual"
set_opt updraft_retain "2"
set_opt updraft_retain_db "2"
set_opt updraft_service "none"
add_opt updraft_email ""
if wp option get updraftplus_start_onboarding >/dev/null 2>&1; then
  set_opt updraftplus_start_onboarding "0"
fi
activate_if_installed updraftplus || true
#  10b) Two Factor (T27): bật plugin, KHÔNG bắt buộc cho ai (chưa user nào có phương thức → không ai bị chặn,
#       kể cả user QC dùng để đăng nhập). Chủ site tự bật 2FA cho tài khoản của mình trong Hồ sơ.
activate_if_installed two-factor || true
#  10c) Limit Login Attempts Reloaded (T27): ứng dụng LOCAL (không cloud app), ngưỡng mặc định, khóa chỉ ghi log –
#       không email khóa/tổng hợp. QC chỉ đăng nhập bằng thông tin đúng; bị khóa thì chờ hết hạn, không xóa option.
activate_if_installed limit-login-attempts-reloaded || true
set_opt limit_login_active_app "local"
set_opt limit_login_lockout_notify "log"
set_opt limit_login_digest_daily "0"
set_opt limit_login_digest_weekly "0"
set_opt limit_login_digest_monthly "0"
#  10d) WP Super Cache (T25): chế độ PHP/simple, trang sống 1800 s, loại trừ trang luồng đặt vé/Woo/REST/URL có query,
#       add-on bỏ qua cache khi xuất tĩnh. Thiết lập nằm trong wp-content/wp-cache-config.php → PHP đặt (idempotent).
if activate_if_installed wp-super-cache; then
  wp eval-file "$ROOT/sites/$SLUG/seed/plugins-config.php"
fi

echo "✓ Setup xong: $(wp option get home)"
