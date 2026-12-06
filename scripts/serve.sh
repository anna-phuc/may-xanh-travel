#!/usr/bin/env bash
# Chạy site WordPress local: bash scripts/serve.sh <slug>   → http://localhost:<cổng trong qa/sites.json>
# Dừng: Ctrl-C trong tab terminal đang chạy.
set -euo pipefail
source "$(dirname "$0")/env.sh"
SLUG="${1:?Thiếu slug, ví dụ: xe-dich-journal}"
DOCROOT="$WPP_ROOT/runtime/$SLUG"
[ -f "$DOCROOT/wp-config.php" ] || { echo "Chưa cài site. Chạy: bash scripts/setup-site.sh $SLUG"; exit 1; }
PORT=$(wpp_port "$SLUG")
FLAGS=(); while IFS= read -r l; do FLAGS+=("$l"); done < <(wpp_php_flags "$SLUG")
echo "▶ $SLUG: http://localhost:$PORT  (Ctrl-C để dừng)"
PHP_CLI_SERVER_WORKERS=4 exec "$WPP_PHP" "${FLAGS[@]}" -S "localhost:$PORT" -t "$DOCROOT" "$WPP_ROOT/scripts/router.php"
