#!/usr/bin/env bash
# C-11 / tiêu chí email: liệt kê email site đã tạo. Email được scripts/mail-catcher.sh ghi ra runtime/mail/<slug>/*.eml,
# không email nào rời máy. Dùng: bash scripts/check-mail-log.sh <slug>
set -uo pipefail
SLUG="${1:?Thiếu slug site}"
DIR="$(cd "$(dirname "$0")/../.." && pwd)/runtime/mail/$SLUG"
N=$(ls "$DIR"/*.eml 2>/dev/null | wc -l | tr -d ' ')
echo "Email đã bắt: $N (lưu trên máy, không gửi ra ngoài) – $DIR"
for f in $(ls -t "$DIR"/*.eml 2>/dev/null | head -20); do
  TO=$(grep -m1 -i '^To:' "$f" | cut -c1-80); SUBJ=$(grep -m1 -i '^Subject:' "$f" | cut -c1-100)
  echo "- $(basename "$f") | $TO | $SUBJ"
done
