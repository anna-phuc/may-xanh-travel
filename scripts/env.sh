#!/usr/bin/env bash
# Biến môi trường dùng chung cho các script local (source file này, không chạy trực tiếp).
# WordPress chạy bằng PHP 8.2 có sẵn trong ứng dụng LocalWP + SQLite. Không Docker, không MySQL, không Git.
WPP_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WPP_PHP="$(ls -d "$HOME/Library/Application Support/Local/lightning-services"/php-8.2*/bin/darwin-*/bin/php 2>/dev/null | tail -1)"
WPP_WPCLI="/Applications/Local.app/Contents/Resources/extraResources/bin/wp-cli/wp-cli.phar"
[ -x "$WPP_PHP" ] || { echo "Không thấy PHP 8.2 của LocalWP" >&2; return 1 2>/dev/null || exit 1; }
[ -f "$WPP_WPCLI" ] || { echo "Không thấy wp-cli.phar của LocalWP" >&2; return 1 2>/dev/null || exit 1; }

# wpp_port <slug> → cổng local của site (đọc từ qa/sites.json)
wpp_port() { node -e "const u=new URL(require('$WPP_ROOT/qa/sites.json')['$1'].url);console.log(u.port||80)"; }
# wpp_php_flags <slug> → cờ -d cho PHP: email ghi ra file (không gửi ra ngoài), giới hạn bộ nhớ, log lỗi
wpp_php_flags() {
  local slug="$1"
  printf '%s\n' "-d" "sendmail_path=$WPP_ROOT/scripts/mail-catcher.sh $slug" \
    "-d" "memory_limit=512M" "-d" "upload_max_filesize=32M" "-d" "post_max_size=32M" "-d" "max_execution_time=120"
}
