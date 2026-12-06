#!/usr/bin/env bash
# Backup một site để tải về: source code + database (.sql tương thích MySQL + bản SQLite gốc) + media uploads.
# Dùng: bash scripts/backup-site.sh <slug>      → backups/<slug>-<YYYYmmdd-HHMM>.zip (thư mục backups/ không commit)
# Chỉ ĐỌC site đang chạy, không sửa/xóa gì. Không gửi gì ra ngoài.
# Loại trừ: sites/<slug>/.env (mật khẩu quản trị), vendor/ (gốc site và dev/*/vendor), node_modules/, ảnh chụp QA (sites/<slug>/qa/, design/shots/).
set -euo pipefail
source "$(dirname "$0")/env.sh"
SLUG="${1:?Thiếu slug}"
SRC="$WPP_ROOT/sites/$SLUG"
DOCROOT="$WPP_ROOT/runtime/$SLUG"
[ -d "$SRC" ] && [ -f "$DOCROOT/wp-config.php" ] || { echo "Site $SLUG chưa cài (thiếu sites/$SLUG hoặc runtime/$SLUG)." >&2; exit 1; }

STAMP=$(date +%Y%m%d-%H%M)
NAME="$SLUG-$STAMP"
OUTDIR="$WPP_ROOT/backups/$NAME"
[ -e "$OUTDIR" ] && { echo "Đã có $OUTDIR – chờ 1 phút rồi chạy lại." >&2; exit 1; }
mkdir -p "$OUTDIR"

echo "• Database → .sql (MySQL/MariaDB)…"
bash "$WPP_ROOT/scripts/wp.sh" "$SLUG" eval-file "$WPP_ROOT/scripts/lib/export-mysql.php" "$OUTDIR/database-mysql.sql"

echo "• Database → bản SQLite gốc (sqlite3 .backup, nhất quán khi đang chạy)…"
DB=$(ls "$DOCROOT"/wp-content/database/.ht.*/.ht.sqlite 2>/dev/null | head -1 || true)
[ -z "$DB" ] && DB=$(ls "$DOCROOT"/wp-content/database/.ht.sqlite 2>/dev/null | head -1 || true)
if [ -n "$DB" ]; then sqlite3 "$DB" ".backup '$OUTDIR/database.sqlite'"; else echo "  (không tìm thấy file SQLite – bỏ qua)"; fi

echo "• Source code (sites/$SLUG, không kèm .env/vendor/node_modules)…"
( cd "$WPP_ROOT/sites" && zip -qr "$OUTDIR/source-$SLUG.zip" "$SLUG" \
    -x "$SLUG/.env" "$SLUG/vendor/*" "*/node_modules/*" "$SLUG/design/shots/*" "$SLUG/qa/*" "$SLUG/dev/*/vendor/*" "*.DS_Store" )

echo "• Media uploads (runtime/$SLUG/wp-content/uploads)…"
if [ -d "$DOCROOT/wp-content/uploads" ]; then
  ( cd "$DOCROOT/wp-content" && zip -qr "$OUTDIR/uploads.zip" uploads -x "*.DS_Store" )
fi

cat > "$OUTDIR/RESTORE.md" <<EOF
# Backup $SLUG – $STAMP

| File | Nội dung |
| --- | --- |
| \`source-$SLUG.zip\` | Toàn bộ thư mục \`sites/$SLUG\`: child theme, plugin tự viết, seed, handoff, design (không có \`.env\`). |
| \`database-mysql.sql\` | Database xuất dạng MySQL/MariaDB (import được bằng phpMyAdmin hoặc \`wp db import\` trên hosting). |
| \`database.sqlite\` | Bản sao nguyên trạng database SQLite của bản local. |
| \`uploads.zip\` | Ảnh/media trong \`wp-content/uploads\`. |

## Khôi phục lên hosting MySQL
1. Cài WordPress mới, cài theme cha + plugin miễn phí như README của site.
2. Giải nén \`source-$SLUG.zip\`: chép \`wp-content/themes/*\` và \`wp-content/plugins/*\` vào \`wp-content/\` của hosting; giải nén \`uploads.zip\` vào \`wp-content/\`.
3. Import \`database-mysql.sql\`, rồi đổi URL: \`wp search-replace 'http://localhost:PORT' 'https://domain-cua-ban' --all-tables\`.
4. Đổi mật khẩu quản trị ngay sau khi import (database chứa hash mật khẩu bản local).

Lưu ý: database có các bản ghi form thử (Inquiries) do QC tạo – dọn trong admin nếu không cần. File .sql chứa hash mật khẩu, đừng đưa lên repo công khai.
EOF

( cd "$WPP_ROOT/backups" && zip -qr "$NAME.zip" "$NAME" )
echo "✓ Backup: backups/$NAME.zip ($(du -h "$WPP_ROOT/backups/$NAME.zip" | cut -f1))"
