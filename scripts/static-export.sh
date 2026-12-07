#!/usr/bin/env bash
# Xuất BẢN TĨNH của một site WordPress local ra static/<slug>/ để người dùng tự push lên Vercel.
# Dùng (từ gốc dự án): bash scripts/static-export.sh <slug>   (site phải đang Start trong LocalWP)
# Tùy chọn: STATIC_BASE_URL=https://<project>.vercel.app  → link tuyệt đối (canonical, sitemap, og:url) trỏ về domain Vercel.
#           Không đặt → thay bằng đường dẫn tương đối "/".
#           STATIC_OUT=<thư mục>/static/<slug>  → xuất vào thư mục khác (vd thư mục tạm để kiểm), mặc định static/<slug>.
#           Thư mục phải kết thúc bằng static/<slug> (trình mirror Node chỉ ghi vào thư mục có dạng đó).
# Bản tĩnh KHÔNG có: giỏ hàng, checkout, bình luận, tìm kiếm, lọc AJAX, REST API, đăng nhập.
# Form liên hệ/bản tin/báo giá… là form DEMO: kiểm dữ liệu và hiện thông báo thành công như bản thật nhưng không gửi,
# không lưu gì (shared/static-demo/, docs/static-demo-forms.md). Tính năng động chỉ chạy ở bản WordPress đầy đủ (local).
# Có wget thì dùng wget; không có thì dùng trình mirror Node 22 (scripts/lib/static-mirror.mjs, không cần cài gì).
# Chạy được từ bất kỳ thư mục nào (đường dẫn tính theo vị trí script).
# Script chỉ tạo/ghi đè file trong static/<slug>/, không xóa file nào.
set -euo pipefail
SLUG="${1:?Thiếu slug site, ví dụ: xe-dich-journal}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SITE_DIR="$ROOT/sites/$SLUG"
ORIGIN=$(node -e "console.log(require('$ROOT/qa/sites.json')['$SLUG'].url.replace(/\/$/, ''))")   # ví dụ http://xe-dich-journal.local
HOSTNAME_LOCAL="${ORIGIN#http://}"
OUT="${STATIC_OUT:-$ROOT/static/$SLUG}"
OUT="${OUT%/}"
case "$OUT" in
  */static/"$SLUG") ;;
  *) echo "STATIC_OUT phải kết thúc bằng /static/$SLUG (nhận: $OUT)"; exit 1 ;;
esac
BASE="${STATIC_BASE_URL:-}"
BASE="${BASE%/}"
HDR="X-Static-Export: 1"   # mu-plugin static-export-helper.php bỏ ?ver= khỏi CSS/JS khi thấy header này

curl -s -o /dev/null -w '%{http_code}' "$ORIGIN/" | grep -q '^200$' || { echo "Site chưa chạy ở $ORIGIN (bấm Start site trong LocalWP)"; exit 1; }
mkdir -p "$OUT"

# 1) Tải toàn bộ trang công khai (chỉ GET tới localhost).
if command -v wget >/dev/null; then
  wget --mirror --convert-links --adjust-extension --page-requisites --no-parent \
    --no-host-directories -e robots=off --restrict-file-names=windows --quiet --header="$HDR" \
    --reject-regex '(wp-admin|wp-login|xmlrpc|wp-json|/feed/|/comments/feed|\?s=|replytocom|add-to-cart|remove_item|/cart/|/checkout/|/my-account/|/gio-hang/|/thanh-toan/|/tai-khoan/|\?p=|\?page_id=)' \
    -P "$OUT" "$ORIGIN/" || true   # wget trả mã ≠ 0 khi gặp vài link 404; vẫn giữ kết quả
else
  echo "Không có wget → dùng trình mirror Node (scripts/lib/static-mirror.mjs)"
  # Crawl từ / + wp-sitemap.xml, header xuất tĩnh, viết lại link localhost thành root-relative (hoặc STATIC_BASE_URL cho canonical/og/sitemap).
  node "$ROOT/scripts/lib/static-mirror.mjs" "$SLUG" "$ORIGIN" "$OUT" "$BASE"
fi

# 2) Trang 404 riêng (Vercel tự dùng 404.html) + sitemap + robots.
curl -s -H "$HDR" -o "$OUT/404.html" "$ORIGIN/static-export-404-check/" || true
curl -sf -H "$HDR" -o "$OUT/robots.txt" "$ORIGIN/robots.txt" || true
for f in wp-sitemap.xml sitemap_index.xml; do
  curl -sf -H "$HDR" -o "$OUT/$f" "$ORIGIN/$f" || true   # -f: không ghi file khi lỗi HTTP
done

# 2b) Elementor tải một số JS "chunk" lúc trang chạy (webpack, không có trong HTML) → trình mirror không thấy.
#     Nếu bản tĩnh dùng frontend của Elementor thì chép kèm các chunk *.min.js (~0,6 MB) để không có request 404.
EL_SRC="$ROOT/runtime/$SLUG/wp-content/plugins/elementor/assets/js/chunks"
EL_DST="$OUT/wp-content/plugins/elementor/assets/js/chunks"
if [ -f "$OUT/wp-content/plugins/elementor/assets/js/frontend.min.js" ] && [ -d "$EL_SRC" ]; then
  mkdir -p "$EL_DST"
  cp "$EL_SRC"/*.min.js "$EL_DST"/
  echo "  + chép $(ls "$EL_DST"/*.min.js | wc -l | tr -d ' ') chunk JS của Elementor"
fi

# 3) Thay mọi link localhost còn sót (canonical, og:url, JSON-LD, sitemap) bằng domain Vercel hoặc đường dẫn tương đối.
REPL="${BASE:-}"
HOST_ENC=$(node -e "console.log(encodeURIComponent(process.argv[1]||''))" "$REPL")
find "$OUT" -type f \( -name '*.html' -o -name '*.xml' -o -name '*.txt' -o -name '*.css' -o -name '*.js' -o -name '*.json' \) -print0 |
  xargs -0 perl -pi -e "s#\Q$ORIGIN\E/#${REPL}/#g; s#\Q$ORIGIN\E#${REPL:-/}#g; s#http%3A%2F%2F\Q$HOSTNAME_LOCAL\E#${HOST_ENC}#g"

# 4) Dải thông báo trên mọi trang: form ở bản xem là demo (không gửi/lưu), tính năng động chỉ có ở bản đầy đủ.
LANG_CODE=$(node -e "try{console.log(require('$ROOT/qa/sites.json')['$SLUG'].lang)}catch{console.log('en')}")
if [ "$LANG_CODE" = "vi" ]; then
  NOTE="Bản xem tĩnh – form ở đây chỉ là demo, không gửi và không lưu dữ liệu. Tìm chuyến, đặt vé và thanh toán chỉ chạy ở bản WordPress đầy đủ. <a href=\"https://github.com/anna-phuc/$SLUG\" style=\"color:#fff;text-decoration:underline\">Mã nguồn và cách chạy trên GitHub</a>"
  NOTE_LABEL='Thông báo bản xem tĩnh'
elif [ -d "$OUT/wp-content/plugins/woocommerce" ]; then
  NOTE="Static preview – forms here are a demo: nothing is sent or stored. Cart, checkout and search run only in the full WordPress build. <a href=\"https://github.com/anna-phuc/$SLUG\" style=\"color:#fff;text-decoration:underline\">Source code and setup on GitHub</a>"
  NOTE_LABEL='Static preview notice'
else
  NOTE="Static preview – forms here are a demo: nothing is sent or stored. Search runs only in the full WordPress build. <a href=\"https://github.com/anna-phuc/$SLUG\" style=\"color:#fff;text-decoration:underline\">Source code and setup on GitHub</a>"
  NOTE_LABEL='Static preview notice'
fi
# Landmark "region" có tên bọc dải note → nội dung nằm trong landmark (axe best-practice `region`).
BANNER="<div role=\"region\" aria-label=\"$NOTE_LABEL\" data-wpp-static-note><div role=\"note\" style=\"background:#111;color:#fff;font:14px/1.5 system-ui,sans-serif;padding:8px 16px;text-align:center\">$NOTE</div></div>"
# Dấu phân cách {} (không dùng #): BANNER chứa mã màu #111/#fff. Không chèn lần hai (bản cũ chỉ có div role="note").
find "$OUT" -type f -name '*.html' -print0 | xargs -0 perl -0pi -e "s{(<body[^>]*>)(?!<div (?:role=\"note\"|role=\"region\" aria-label=\"[^\"]*\" data-wpp-static-note))}{\$1$BANNER}"

# 4b) Form demo (chỉ bản tĩnh): chép JS/CSS dùng chung và gắn script vào mọi trang. Form liên hệ/bản tin… kiểm dữ liệu
#     và hiện thông báo thành công của site mà không gửi request nào; tìm kiếm, giỏ hàng, lọc AJAX… hiện thông báo
#     "chỉ có ở bản đầy đủ" thay vì lỗi 403/405 của Vercel. Template/chuỗi do site in khi xuất (wpp_is_static_export()).
DEMO_SRC="$ROOT/shared/static-demo"
DEMO_DST="$OUT/wpp-static-demo"
mkdir -p "$DEMO_DST"
cp "$DEMO_SRC/static-demo-forms.js" "$DEMO_SRC/static-demo-forms.css" "$DEMO_DST/"
DEMO_TAG='<script src="/wpp-static-demo/static-demo-forms.js" defer></script>'
find "$OUT" -type f -name '*.html' -print0 | xargs -0 perl -0pi -e "s{</head>}{$DEMO_TAG</head>} unless m{wpp-static-demo/static-demo-forms\.js}"

# 5) Kiểm nhanh.
LEFT=$(grep -rIl -e "$HOSTNAME_LOCAL" -e "localhost:" "$OUT" || true)
PAGES=$(find "$OUT" -name '*.html' | wc -l | tr -d ' ')
cat > "$OUT/EXPORT-INFO.txt" <<INFO
Site: $SLUG · Xuất lúc: $(date '+%Y-%m-%d %H:%M') · Số trang HTML: $PAGES · Base URL: ${BASE:-(tương đối)}
Bản tĩnh để xem giao diện/nội dung. Tính năng động chỉ chạy ở bản WordPress đầy đủ (LocalWP).
Deploy: Vercel → New Project → chọn repo → Root Directory = static/$SLUG → Framework Preset = Other → Deploy.
INFO
if [ -n "$LEFT" ]; then echo "✗ Còn link $HOSTNAME_LOCAL/localhost trong:"; echo "$LEFT" | head -20; exit 1; fi
echo "✓ Đã xuất $PAGES trang vào ${OUT#"$ROOT"/} (base: ${BASE:-tương đối})"
