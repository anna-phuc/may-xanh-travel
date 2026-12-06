#!/usr/bin/env bash
# WP-CLI cho một site local (runtime/<slug>/), dùng PHP + wp-cli.phar có sẵn trong LocalWP. Không Docker, không cài PHP.
# Dùng:  bash scripts/wp.sh <slug> <lệnh wp...>      ví dụ: bash scripts/wp.sh xe-dich-journal option get home
# An toàn: lệnh được kiểm bằng chính .claude/hooks/guard.js (dạng "wp <lệnh>"). deny → chặn; ask (xóa/reset/import…) hoặc
# không kiểm được → từ chối, in lệnh để NGƯỜI DÙNG tự chạy. Email luôn bị mail-catcher giữ lại (runtime/mail/<slug>/).
set -euo pipefail
source "$(dirname "$0")/env.sh"
SLUG="${1:?Thiếu slug, ví dụ: xe-dich-journal}"; shift

VERDICT=$(node -e '
  const { decide } = require(process.argv[1]);
  const r = decide(["wp", ...process.argv.slice(2)].map((a) => /\s/.test(a) ? JSON.stringify(a) : a).join(" "));
  console.log(r.decision + "|" + r.reason);
' "$WPP_ROOT/.claude/hooks/guard.js" "$@" || true)
DECISION="${VERDICT%%|*}"
REASON="${VERDICT#*|}"
if [ "$DECISION" = "deny" ]; then echo "✗ Bị chặn: $REASON" >&2; exit 2; fi
if [ "$DECISION" != "pass" ]; then echo "✗ Lệnh này cần người dùng tự chạy ($REASON): wp $*" >&2; exit 3; fi

DOCROOT="$WPP_ROOT/runtime/$SLUG"
[ -f "$DOCROOT/wp-config.php" ] || { echo "Chưa cài site. Chạy: bash scripts/setup-site.sh $SLUG" >&2; exit 1; }
FLAGS=(); while IFS= read -r l; do FLAGS+=("$l"); done < <(wpp_php_flags "$SLUG")
exec "$WPP_PHP" "${FLAGS[@]}" "$WPP_WPCLI" --path="$DOCROOT" "$@"
