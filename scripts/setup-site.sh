#!/usr/bin/env bash
# Cài (hoặc kiểm lại) một site WordPress local trong runtime/<slug>/ – chạy lại nhiều lần không hỏng gì, không xóa gì.
# Dùng: bash scripts/setup-site.sh <slug>
# - WordPress core + plugin SQLite Database Integration tải từ wordpress.org (chỉ GET).
# - User quản trị <prefix>-owner (không phải "admin"), mật khẩu ngẫu nhiên lưu ở sites/<slug>/.env (không in ra màn hình).
# - Theme con / plugin tự viết trong sites/<slug>/wp-content/ và mu-plugin trong shared/mu-plugins được nối vào bằng symlink.
set -euo pipefail
source "$(dirname "$0")/env.sh"
SLUG="${1:?Thiếu slug}"
SITE_SRC="$WPP_ROOT/sites/$SLUG"
DOCROOT="$WPP_ROOT/runtime/$SLUG"
CACHE="$WPP_ROOT/runtime/_cache"
PORT=$(wpp_port "$SLUG")
URL="http://localhost:$PORT"
case "$SLUG" in
  xe-dich-journal) PREFIX=xdj; TITLE="Xê Dịch Journal" ;;
  an-khang-dental) PREFIX=akd; TITLE="An Khang Dental" ;;
  moc-roastery) PREFIX=moc; TITLE="Mộc Roastery" ;;
  may-xanh-travel) PREFIX=mxt; TITLE="Mây Xanh Travel" ;;
  lans-kitchen) PREFIX=lk; TITLE="Lan's Kitchen" ;;
  *) echo "Slug lạ: $SLUG"; exit 1 ;;
esac
LANG_CODE=$(node -e "console.log(require('$WPP_ROOT/qa/sites.json')['$SLUG'].lang)")
LOCALE=en_US; [ "$LANG_CODE" = "vi" ] && LOCALE=vi
FLAGS=(); while IFS= read -r l; do FLAGS+=("$l"); done < <(wpp_php_flags "$SLUG")
wp() { "$WPP_PHP" "${FLAGS[@]}" "$WPP_WPCLI" --path="$DOCROOT" "$@"; }

mkdir -p "$DOCROOT" "$CACHE"

# 1) Core
if [ ! -f "$DOCROOT/wp-load.php" ]; then
  echo "• Tải WordPress ($LOCALE)…"; wp core download --locale="$LOCALE" --quiet
fi

# 2) SQLite drop-in
PLUG="$DOCROOT/wp-content/plugins/sqlite-database-integration"
if [ ! -f "$PLUG/load.php" ]; then
  echo "• Tải plugin SQLite Database Integration (wordpress.org)…"
  curl -sfL -o "$CACHE/sqlite.zip" "https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip"
  unzip -q -o "$CACHE/sqlite.zip" -d "$DOCROOT/wp-content/plugins"
fi
if [ ! -f "$DOCROOT/wp-content/db.php" ]; then
  sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$PLUG#g" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#g" \
    "$PLUG/db.copy" > "$DOCROOT/wp-content/db.php"
fi

# 3) wp-config.php
if [ ! -f "$DOCROOT/wp-config.php" ]; then
  wp config create --dbname=wordpress --dbuser=unused --dbpass=unused --dbhost=localhost --skip-check --quiet
  for c in "WP_DEBUG true" "WP_DEBUG_LOG true" "WP_DEBUG_DISPLAY false" "SCRIPT_DEBUG false" "DISALLOW_FILE_EDIT true" "WP_POST_REVISIONS 5"; do
    wp config set ${c% *} ${c#* } --raw --quiet
  done
  wp config set WP_ENVIRONMENT_TYPE local --quiet
  wp config set WP_HOME "$URL" --quiet
  wp config set WP_SITEURL "$URL" --quiet
fi

# 4) Cài đặt
if ! wp core is-installed 2>/dev/null; then
  ENVF="$SITE_SRC/.env"; touch "$ENVF"; chmod 600 "$ENVF"
  PASS=$(openssl rand -base64 18 | tr -d '/+=' | cut -c1-20)
  grep -q '^WP_ADMIN_USER=' "$ENVF" || printf 'WP_ADMIN_USER=%s-owner\nWP_ADMIN_PASSWORD=%s\nWP_URL=%s/wp-admin/\n' "$PREFIX" "$PASS" "$URL" >> "$ENVF"
  USER_LINE=$(grep '^WP_ADMIN_USER=' "$ENVF" | cut -d= -f2); PASS_LINE=$(grep '^WP_ADMIN_PASSWORD=' "$ENVF" | cut -d= -f2)
  wp core install --url="$URL" --title="$TITLE" --admin_user="$USER_LINE" --admin_password="$PASS_LINE" \
    --admin_email="owner@$SLUG.test" --skip-email --quiet
  wp rewrite structure '/%postname%/' --quiet
  echo "• Đã cài. Tài khoản quản trị lưu trong sites/$SLUG/.env"
fi

# 5) Symlink code tự viết + mu-plugin dùng chung (chỉ tạo khi chưa có, không ghi đè thư mục thật)
link() { [ -e "$2" ] || [ -L "$2" ] || { ln -s "$1" "$2"; echo "• Nối $(basename "$2")"; }; }
mkdir -p "$DOCROOT/wp-content/mu-plugins"
for f in "$WPP_ROOT"/shared/mu-plugins/*.php; do [ -f "$f" ] && link "$f" "$DOCROOT/wp-content/mu-plugins/$(basename "$f")"; done
for d in "$SITE_SRC"/wp-content/themes/*/;  do [ -d "$d" ] && link "${d%/}" "$DOCROOT/wp-content/themes/$(basename "$d")"; done
for d in "$SITE_SRC"/wp-content/plugins/*/; do [ -d "$d" ] && link "${d%/}" "$DOCROOT/wp-content/plugins/$(basename "$d")"; done

echo "✓ $SLUG sẵn sàng: $URL  (chạy server: bash scripts/serve.sh $SLUG)"
