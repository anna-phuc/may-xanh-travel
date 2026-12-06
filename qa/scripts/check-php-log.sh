#!/usr/bin/env bash
# C-07: tìm PHP warning/notice/fatal trong runtime/<slug>/wp-content/debug.log. Dùng: bash scripts/check-php-log.sh <slug>
set -uo pipefail
SLUG="${1:?Thiếu slug site}"
LOG="$(cd "$(dirname "$0")/../.." && pwd)/runtime/$SLUG/wp-content/debug.log"
[ -f "$LOG" ] || { echo "✓ C-07 PASS – chưa có debug.log (không có lỗi nào được ghi)"; exit 0; }
BAD=$(grep -E "PHP (Warning|Notice|Fatal error|Parse error)" "$LOG" | sed -E 's/^\[[^]]*\] //' | sort | uniq -c | sort -rn)
DEP=$(grep -c "PHP Deprecated" "$LOG" || true)
if [ -n "$BAD" ]; then
  echo "✗ C-07 FAIL – có lỗi PHP:"; echo "$BAD" | head -40; exit 1
fi
echo "✓ C-07 PASS – không có PHP warning/notice/fatal (Deprecated: $DEP dòng, chỉ để tham khảo)"
