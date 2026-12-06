#!/usr/bin/env bash
# "sendmail" giả cho PHP: mọi email WordPress được ghi thành file .eml trong runtime/mail/<slug>/, KHÔNG gửi đi đâu.
# PHP gọi: mail-catcher.sh <slug> (nội dung email qua stdin).
SLUG="${1:-unknown}"
DIR="$(cd "$(dirname "$0")/.." && pwd)/runtime/mail/$SLUG"
mkdir -p "$DIR"
cat > "$DIR/$(date +%Y%m%d-%H%M%S)-$$.eml"
exit 0
