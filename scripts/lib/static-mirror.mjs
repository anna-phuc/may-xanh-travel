#!/usr/bin/env node
// Trình mirror tĩnh dự phòng khi máy không có wget (Node 22, không thư viện ngoài: chỉ fetch + fs).
// Dùng: node scripts/lib/static-mirror.mjs <slug> <origin> <out> [--max-pages=2000] [--concurrency=4]
//   ví dụ: node scripts/lib/static-mirror.mjs xe-dich-journal http://localhost:8883 static/xe-dich-journal
// Thường được gọi từ scripts/static-export.sh (nhánh không có wget).
//
// Hành vi:
// - Chỉ GET tới <origin> (cùng origin), gửi header "X-Static-Export: 1" như static-export.sh.
// - Crawl từ "/" + mọi <loc> trong /wp-sitemap.xml (đệ quy sitemap con) + trang 404.
// - Tải trang HTML và tài nguyên (src, href của link stylesheet/icon/preload…, srcset, imagesrcset, url() trong CSS,
//   @import, <source>, poster, og:image, icon trong manifest JSON).
// - Ghi ra <out>/ theo cấu trúc path/index.html; tài nguyên giữ nguyên đường dẫn, bỏ ?ver=;
//   query khác của tài nguyên → tên file có hậu tố băm (giữ bảng ánh xạ trong <out>/.mirror-map.json, chỉ đường dẫn).
// - Viết lại URL tuyệt đối của origin (thường, JSON-escape "http:\/\/…", URL-encode "http%3A%2F%2F…") thành đường dẫn
//   root-relative. Nếu có STATIC_BASE_URL thì canonical/shortlink/og:*/twitter:*/JSON-LD và sitemap XML dùng domain đó.
// - Bỏ qua wp-admin, wp-login.php, wp-json, xmlrpc.php, feed, admin-ajax, URL thay đổi trạng thái (add-to-cart, nonce,
//   logout, action=…), trang có query string.
// - Chỉ tạo/ghi đè file trong <out>/ (out phải là static/<slug>). KHÔNG xóa file nào.
// - In tóm tắt: số trang, số tài nguyên, dung lượng, link nội bộ lỗi (404…).

import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';

const args = process.argv.slice(2);
const opts = Object.fromEntries(args.filter((a) => a.startsWith('--')).map((a) => {
  const [k, v] = a.slice(2).split('=');
  return [k, v ?? '1'];
}));
const [SLUG, ORIGIN_ARG, OUT_ARG, BASE_ARG] = args.filter((a) => !a.startsWith('--'));
if (!SLUG || !ORIGIN_ARG || !OUT_ARG) {
  console.error('Dùng: node scripts/lib/static-mirror.mjs <slug> <origin> <out> [base-url] [--max-pages=2000] [--concurrency=4]');
  process.exit(2);
}

const ORIGIN = new URL(ORIGIN_ARG).origin; // http://localhost:8883
const HOST = new URL(ORIGIN).host; // localhost:8883
const OUT = path.resolve(OUT_ARG);
const BASE = String(BASE_ARG ?? process.env.STATIC_BASE_URL ?? '').replace(/\/+$/, '');
const MAX_PAGES = Number(opts['max-pages'] || 2000);
const MAX_RESOURCES = Number(opts['max-resources'] || 20000);
const CONCURRENCY = Math.max(1, Number(opts.concurrency || 4));
const TIMEOUT_MS = 60000;
const HEADERS = { 'X-Static-Export': '1', 'User-Agent': 'static-mirror/1.0 (local export)', Accept: '*/*' };

// An toàn: chỉ ghi vào static/<slug>.
if (path.basename(OUT) !== SLUG || path.basename(path.dirname(OUT)) !== 'static') {
  console.error(`Thư mục ra phải là static/${SLUG} (nhận: ${OUT_ARG})`);
  process.exit(2);
}
if (!/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$|\.(localhost|test|local)(:\d+)?$/.test(HOST)) {
  console.error(`Chỉ mirror site local (nhận host: ${HOST})`);
  process.exit(2);
}

// URL không bao giờ tải (admin, API, feed, thao tác thay đổi trạng thái).
const EXCLUDE = new RegExp([
  '/wp-admin(/|$)', '/wp-login\\.php', '/wp-json(/|$)', '[?&]rest_route=', '/xmlrpc\\.php', '/wp-cron\\.php',
  'admin-ajax\\.php', '/wp-signup\\.php', '/wp-activate\\.php', '/wp-trackback\\.php',
  '/feed(/|$)', '/comments/feed', '/trackback(/|$)', '/embed(/|$)', '[?&]feed=',
  'replytocom', '[?&]add-to-cart=', 'remove_item', 'removed_item', 'undo_item', '_wpnonce', '[?&]nonce=', '[?&]_nonce',
  'logout', 'loggedout', '[?&]action=', 'wc-ajax', 'wc-api',
  '/cart(/|$)', '/checkout(/|$)', '/my-account(/|$)', '/gio-hang(/|$)', '/thanh-toan(/|$)', '/tai-khoan(/|$)',
  '[?&]s=', '[?&]p=', '[?&]page_id=', '[?&]preview=', '[?&]customize_',
  '/mail-log/', '/wp-content/updraft/', '/wp-content/cache/', '\\.php($|\\?)',
].join('|'), 'i');
const IGNORABLE_PARAMS = /^(ver|utm_[a-z]+|fbclid|gclid)$/i;

// ---------- trạng thái ----------
const queue = []; // { key, url, kind, from }
const seen = new Set(); // key đã xếp hàng
const records = new Map(); // key -> { type:'page'|'resource', file, link, text?, ctype, url }
const redirects = new Map(); // key -> key đích
const broken = new Map(); // key -> { status, from:Set }
const referrers = new Map(); // key -> Set(from)
const fileOwner = new Map(); // file -> key (chống trùng)
const skippedDynamic = new Set();
const skippedExcluded = new Set();
const warnings = [];
let pages = 0;
let resources = 0;
let bytes = 0;

function decodeEntities(s) {
  return s
    .replace(/&#0*38;|&amp;/gi, '&')
    .replace(/&#x26;/gi, '&')
    .replace(/&quot;|&#0*34;/gi, '"')
    .replace(/&#0*39;|&apos;/gi, "'")
    .replace(/&#x2F;|&#0*47;/gi, '/');
}

/** Chuẩn hóa URL: bỏ hash, bỏ ?ver= và tham số theo dõi. Trả về URL hoặc null nếu khác origin / không http. */
function normalize(raw, baseUrl) {
  if (!raw) return null;
  const v = decodeEntities(String(raw).trim());
  if (!v || /^(data:|mailto:|tel:|javascript:|about:|blob:|#)/i.test(v)) return null;
  let u;
  try { u = new URL(v, baseUrl); } catch { return null; }
  if (u.protocol !== 'http:' && u.protocol !== 'https:') return null;
  if (u.host !== HOST) return null;
  u.hash = '';
  for (const k of [...u.searchParams.keys()]) if (IGNORABLE_PARAMS.test(k)) u.searchParams.delete(k);
  u.search = u.searchParams.toString() ? `?${u.searchParams.toString()}` : '';
  u.protocol = new URL(ORIGIN).protocol;
  return u;
}
const keyOf = (u) => u.pathname + u.search;

function enqueue(raw, baseUrl, kind, from) {
  const u = normalize(raw, baseUrl);
  if (!u) return;
  const key = keyOf(u);
  if (from) {
    if (!referrers.has(key)) referrers.set(key, new Set());
    const r = referrers.get(key);
    if (r.size < 3) r.add(from);
  }
  if (seen.has(key)) return;
  if (EXCLUDE.test(key)) { skippedExcluded.add(key); return; }
  // Trang (link điều hướng) có query = nội dung động (lọc, tìm kiếm…) → không tải.
  if (kind === 'page' && u.search) { skippedDynamic.add(key); return; }
  seen.add(key);
  queue.push({ key, url: u.href, kind, from });
}

// ---------- đặt tên file ----------
const EXT_BY_TYPE = {
  'text/css': '.css', 'text/javascript': '.js', 'application/javascript': '.js', 'application/json': '.json',
  'application/xml': '.xml', 'text/xml': '.xml', 'text/xsl': '.xsl', 'image/svg+xml': '.svg', 'image/png': '.png',
  'image/jpeg': '.jpg', 'image/webp': '.webp', 'image/avif': '.avif', 'image/gif': '.gif', 'font/woff2': '.woff2',
  'font/woff': '.woff', 'text/plain': '.txt', 'application/manifest+json': '.webmanifest', 'image/x-icon': '.ico',
};
function safeDecode(p) { try { return decodeURIComponent(p); } catch { return p; } }

function pagePaths(u) {
  let p = u.pathname;
  if (/\.html?$/i.test(p)) return { file: safeDecode(p), link: p };
  if (!p.endsWith('/')) p += '/';
  return { file: `${safeDecode(p)}index.html`, link: p };
}
function resourcePaths(u, ctype) {
  let p = u.pathname;
  let ext = path.posix.extname(p);
  const typeExt = EXT_BY_TYPE[(ctype || '').split(';')[0].trim().toLowerCase()] || '';
  if (p.endsWith('/')) { p += `index${typeExt || '.bin'}`; ext = typeExt || '.bin'; }
  if (!ext && typeExt) { p += typeExt; ext = typeExt; }
  if (u.search) {
    const h = crypto.createHash('sha1').update(u.search).digest('hex').slice(0, 8);
    p = `${p.slice(0, p.length - ext.length)}-q${h}${ext}`;
  }
  return { file: safeDecode(p), link: p };
}
function outFile(rel) {
  const abs = path.resolve(OUT, `.${rel.startsWith('/') ? rel : `/${rel}`}`);
  if (abs !== OUT && !abs.startsWith(OUT + path.sep)) throw new Error(`Đường dẫn ra ngoài ${OUT}: ${rel}`);
  return abs;
}
function writeOut(rel, data) {
  const abs = outFile(rel);
  fs.mkdirSync(path.dirname(abs), { recursive: true });
  fs.writeFileSync(abs, data);
  return Buffer.byteLength(data);
}

// ---------- trích link ----------
const TAG_RE = /<([a-zA-Z][\w:-]*)((?:\s+[^\s=>/]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?)*)\s*\/?>/g;
const ATTR_RE = /([^\s=>/]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?/g;
const CSS_URL_RE = /url\(\s*(['"]?)([^'")]+?)\1\s*\)/gi;
const CSS_IMPORT_RE = /@import\s+(['"])([^'"]+)\1/gi;
const RESOURCE_RELS = /(^|\s)(stylesheet|icon|shortcut|apple-touch-icon|apple-touch-icon-precomposed|mask-icon|preload|modulepreload|prefetch|manifest)(\s|$)/i;
const PAGE_RELS = /(^|\s)(next|prev)(\s|$)/i;

function parseAttrs(s) {
  const out = {};
  for (const m of (s || '').matchAll(ATTR_RE)) out[m[1].toLowerCase()] = m[2] ?? m[3] ?? m[4] ?? '';
  return out;
}
function srcsetUrls(v) {
  return decodeEntities(v).split(',').map((p) => p.trim().split(/\s+/)[0]).filter((x) => x && !x.startsWith('data:'));
}
function extractCss(css, baseUrl, from) {
  for (const m of css.matchAll(CSS_URL_RE)) enqueue(m[2], baseUrl, 'resource', from);
  for (const m of css.matchAll(CSS_IMPORT_RE)) enqueue(m[2], baseUrl, 'resource', from);
}
function extractHtml(html, pageUrl, from) {
  const body = html.replace(/<!--[\s\S]*?-->/g, '').replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, (s) => {
    // Giữ thẻ mở (có thể có src), bỏ nội dung script inline.
    const open = s.match(/^<script\b[^>]*>/i);
    return open ? open[0] : '';
  });
  for (const m of body.matchAll(TAG_RE)) {
    const tag = m[1].toLowerCase();
    const a = parseAttrs(m[2]);
    if ((tag === 'a' || tag === 'area') && a.href) enqueue(a.href, pageUrl, 'page', from);
    if (tag === 'link' && a.href) {
      if (RESOURCE_RELS.test(a.rel || '')) enqueue(a.href, pageUrl, 'resource', from);
      else if (PAGE_RELS.test(a.rel || '')) enqueue(a.href, pageUrl, 'page', from);
    }
    if (tag === 'link' && a.imagesrcset) srcsetUrls(a.imagesrcset).forEach((x) => enqueue(x, pageUrl, 'resource', from));
    if (tag === 'iframe' && a.src) enqueue(a.src, pageUrl, 'page', from);
    else for (const k of ['src', 'data-src', 'poster', 'data-bg', 'data-background', 'data-thumb', 'data-large_image']) if (a[k]) enqueue(a[k], pageUrl, 'resource', from);
    for (const k of ['srcset', 'data-srcset', 'data-thumb-srcset']) if (a[k]) srcsetUrls(a[k]).forEach((x) => enqueue(x, pageUrl, 'resource', from));
    if (a['data-product_variations']) { // WooCommerce: ảnh biến thể nằm trong JSON (đổi ảnh khi chọn biến thể)
      const j = decodeEntities(a['data-product_variations']).replace(/\\\//g, '/');
      for (const m of j.matchAll(/"(?:src|full_src|gallery_thumbnail_src|url)"\s*:\s*"([^"]+)"/g)) enqueue(m[1], pageUrl, 'resource', from);
      for (const m of j.matchAll(/"srcset"\s*:\s*"([^"]+)"/g)) srcsetUrls(m[1]).forEach((x) => enqueue(x, pageUrl, 'resource', from));
    }
    if ((tag === 'image' || tag === 'use') && (a.href || a['xlink:href']) && !String(a.href || a['xlink:href']).startsWith('#')) {
      enqueue(a.href || a['xlink:href'], pageUrl, 'resource', from);
    }
    if (tag === 'meta' && a.content && /^(og:image|og:image:url|og:image:secure_url|twitter:image|msapplication-tileimage)$/i.test(a.property || a.name || '')) {
      enqueue(a.content, pageUrl, 'resource', from);
    }
  }
  extractCss(body, pageUrl, from); // <style> và style="…"
}
function extractXml(xml, url, from) {
  for (const m of xml.matchAll(/<loc>\s*([^<\s]+)\s*<\/loc>/gi)) {
    const loc = decodeEntities(m[1]);
    enqueue(loc, url, /\.xml(\?|$)/i.test(loc) ? 'resource' : 'page', from);
  }
  for (const m of xml.matchAll(/<\?xml-stylesheet[^>]*href=["']([^"']+)["']/gi)) enqueue(m[1], url, 'resource', from);
}
function extractManifest(json, url, from) {
  for (const m of json.matchAll(/"src"\s*:\s*"([^"]+)"/g)) enqueue(m[1].replace(/\\\//g, '/'), url, 'resource', from);
}

// ---------- tải ----------
const isText = (ct) => /^(text\/|application\/(javascript|json|xml|ld\+json|manifest\+json|xhtml)|image\/svg\+xml)/i.test(ct);

async function fetchOne(item) {
  const { key, url, kind } = item;
  if (kind === 'page' && pages >= MAX_PAGES) { warnings.push(`Vượt giới hạn ${MAX_PAGES} trang, bỏ: ${key}`); return; }
  if (kind !== 'page' && resources >= MAX_RESOURCES) { warnings.push(`Vượt giới hạn tài nguyên, bỏ: ${key}`); return; }
  let res;
  try {
    res = await fetch(url, { method: 'GET', headers: HEADERS, redirect: 'manual', signal: AbortSignal.timeout(TIMEOUT_MS) });
  } catch (e) {
    broken.set(key, { status: `lỗi mạng: ${e.message}`, from: referrers.get(key) || new Set() });
    return;
  }
  if (res.status >= 300 && res.status < 400) {
    const loc = res.headers.get('location');
    await res.arrayBuffer().catch(() => {});
    const target = loc ? normalize(loc, url) : null;
    if (target) {
      redirects.set(key, keyOf(target));
      enqueue(target.href, url, kind, key);
    } else {
      warnings.push(`Chuyển hướng ra ngoài/không rõ: ${key} → ${loc}`);
    }
    return;
  }
  const buf = Buffer.from(await res.arrayBuffer());
  if (res.status !== 200) {
    broken.set(key, { status: res.status, from: referrers.get(key) || new Set() });
    return;
  }
  const ctype = (res.headers.get('content-type') || '').toLowerCase();
  const u = new URL(url);
  if (ctype.includes('text/html')) {
    if (u.search) { skippedDynamic.add(key); return; } // HTML có query: không ghi (tránh trang động)
    if (pages >= MAX_PAGES) { warnings.push(`Vượt giới hạn ${MAX_PAGES} trang, bỏ: ${key}`); return; }
    pages += 1;
    const { file, link } = pagePaths(u);
    const text = buf.toString('utf8');
    claim(file, key);
    records.set(key, { type: 'page', file, link, text, ctype, url });
    extractHtml(text, url, key);
    return;
  }
  resources += 1;
  const { file, link } = resourcePaths(u, ctype);
  claim(file, key);
  if (isText(ctype) || /\.(css|js|xml|xsl|json|webmanifest|svg|txt)$/i.test(file)) {
    const text = buf.toString('utf8');
    records.set(key, { type: 'resource', file, link, text, ctype, url });
    if (ctype.includes('css') || file.endsWith('.css')) extractCss(text, url, key);
    else if (ctype.includes('xml') || /\.(xml|xsl)$/i.test(file)) extractXml(text, url, key);
    else if (/manifest|json/.test(ctype) || /\.(webmanifest|json)$/i.test(file)) extractManifest(text, url, key);
  } else {
    records.set(key, { type: 'resource', file, link, ctype, url });
    bytes += writeOut(file, buf);
  }
}
function claim(file, key) {
  const prev = fileOwner.get(file);
  if (prev && prev !== key) warnings.push(`Trùng tên file ${file}: ${prev} và ${key} (giữ bản sau)`);
  fileOwner.set(file, key);
}

async function crawl() {
  let active = 0;
  await new Promise((resolve) => {
    const pump = () => {
      while (active < CONCURRENCY && queue.length) {
        const item = queue.shift();
        active += 1;
        fetchOne(item)
          .catch((e) => warnings.push(`Lỗi xử lý ${item.key}: ${e.message}`))
          .finally(() => { active -= 1; pump(); });
      }
      if (active === 0 && queue.length === 0) resolve();
    };
    pump();
  });
}

// ---------- viết lại URL ----------
function resolveKey(key) {
  let k = key;
  for (let i = 0; i < 10 && redirects.has(k); i += 1) k = redirects.get(k);
  return k;
}
/** rest = phần sau origin (đường dẫn + query + hash, có thể còn entity HTML). Trả về đường dẫn root-relative. */
function mapRest(rest) {
  const raw = rest || '/';
  const hashIdx = raw.indexOf('#');
  const hash = hashIdx >= 0 ? raw.slice(hashIdx) : '';
  const u = normalize(raw.slice(0, hashIdx >= 0 ? hashIdx : undefined) || '/', `${ORIGIN}/`);
  if (!u) return raw.startsWith('/') ? raw : `/${raw}`;
  const rec = records.get(resolveKey(keyOf(u)));
  if (rec) return rec.link + hash;
  return raw.startsWith('/') ? raw : `/${raw}`;
}
const esc = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const HOST_RE = esc(HOST);
const PLAIN_RE = new RegExp(`(?:https?:)?//${HOST_RE}(?![\\w.-])((?:(?!&quot;|&#0?39;)[^\\s"'<>()\\\\\`])*)`, 'g');
const JSON_RE = new RegExp(`(?:https?:)?\\\\/\\\\/${HOST_RE}(?![\\w.-])((?:\\\\/|(?!&quot;|&#0?39;)[^\\s"'<>()\\\\\`])*)`, 'g');
const ENC_RE = new RegExp(`(?:https?%3A)?%2F%2F${esc(encodeURIComponent(HOST))}((?:%[0-9A-Fa-f]{2}|[A-Za-z0-9\\-._~])*)`, 'gi');

function replaceOrigins(text, prefix) {
  return text
    .replace(PLAIN_RE, (_m, rest, offset, str) => {
      let r = rest;
      let tail = '';
      while (r.endsWith(',')) { tail += ','; r = r.slice(0, -1); }
      // URL làm giá trị query (vd. sharer.php?u=http://…) cần tuyệt đối → dùng BASE nếu có.
      const p = str[offset - 1] === '=' ? (BASE || prefix) : prefix;
      return p + mapRest(r) + tail;
    })
    .replace(JSON_RE, (_m, rest) => (prefix + mapRest(rest.replace(/\\\//g, '/'))).replace(/\//g, '\\/'))
    // Dạng URL-encode (link chia sẻ ?u=…) cần URL tuyệt đối → luôn dùng BASE nếu có.
    .replace(ENC_RE, (_m, rest) => encodeURIComponent((BASE || prefix) + mapRest(safeDecode(rest))));
}
/** URL tương đối/root-relative có query → đường dẫn file đã lưu (chỉ đổi khi tài nguyên đã tải). */
function mapRelative(v, baseUrl) {
  if (!v.includes('?') || /^(https?:|\/\/|data:|#|mailto:|tel:)/i.test(v)) return v;
  const u = normalize(v, baseUrl);
  if (!u) return v;
  const rec = records.get(resolveKey(keyOf(u)));
  if (!rec) return v;
  const h = decodeEntities(v).indexOf('#');
  return rec.link + (h >= 0 ? decodeEntities(v).slice(h) : '');
}
function rewriteHtml(html, pageUrl) {
  let out = html;
  if (BASE) {
    // Siêu dữ liệu (canonical, shortlink, og:*, twitter:*, JSON-LD) trỏ về domain thật.
    out = out
      .replace(/<link\b[^>]*\brel=["'](?:canonical|shortlink)["'][^>]*>/gi, (s) => replaceOrigins(s, BASE))
      .replace(/<meta\b[^>]*\b(?:property|name)=["'](?:og:|twitter:)[^"']*["'][^>]*>/gi, (s) => replaceOrigins(s, BASE))
      .replace(/<script\b[^>]*type=["']application\/ld\+json["'][^>]*>[\s\S]*?<\/script>/gi, (s) => replaceOrigins(s, BASE));
  }
  out = replaceOrigins(out, '');
  out = out.replace(/(\s(?:src|href|data-src|poster)\s*=\s*)(["'])([^"']*)\2/gi,
    (_m, pre, q, v) => pre + q + mapRelative(v, pageUrl) + q);
  out = out.replace(/(\s(?:srcset|imagesrcset|data-srcset)\s*=\s*)(["'])([^"']*)\2/gi,
    (_m, pre, q, v) => pre + q + v.split(',').map((part) => part.replace(/^(\s*)(\S+)/, (_x, sp, url) => sp + mapRelative(url, pageUrl))).join(',') + q);
  return rewriteCssUrls(out, pageUrl);
}
function rewriteCssUrls(css, baseUrl) {
  return css.replace(CSS_URL_RE, (m, q, v) => {
    const nv = mapRelative(v, baseUrl);
    return nv === v ? m : `url(${q}${nv}${q})`;
  });
}

function finalize() {
  for (const rec of records.values()) {
    if (rec.text === undefined) continue;
    let text = rec.text;
    const isHtml = rec.type === 'page';
    if (isHtml) text = rewriteHtml(text, rec.url);
    else if (/css/.test(rec.ctype) || rec.file.endsWith('.css')) text = rewriteCssUrls(replaceOrigins(text, ''), rec.url);
    else if (/xml|xsl/.test(rec.ctype) || /\.(xml|xsl)$/i.test(rec.file)) text = replaceOrigins(text, BASE);
    else text = replaceOrigins(text, '');
    bytes += writeOut(rec.file, text);
  }
}

// ---------- chạy ----------
async function main() {
  const t0 = Date.now();
  const home = await fetch(`${ORIGIN}/`, { headers: HEADERS, redirect: 'manual' }).catch(() => null);
  if (!home || home.status !== 200) {
    console.error(`Không mở được ${ORIGIN}/ (site chưa chạy?)`);
    process.exit(2);
  }
  await home.arrayBuffer();
  fs.mkdirSync(OUT, { recursive: true });

  enqueue(`${ORIGIN}/`, ORIGIN, 'page', null);
  enqueue(`${ORIGIN}/wp-sitemap.xml`, ORIGIN, 'resource', null);
  enqueue(`${ORIGIN}/sitemap_index.xml`, ORIGIN, 'resource', null);
  await crawl();

  // Trang 404 riêng (Vercel dùng 404.html): lấy HTML + tài nguyên của nó. static-export.sh có thể ghi đè sau đó.
  const r404 = await fetch(`${ORIGIN}/static-export-404-check/`, { headers: HEADERS, redirect: 'manual' }).catch(() => null);
  if (r404 && (r404.headers.get('content-type') || '').includes('text/html')) {
    const text = await r404.text();
    claim('/404.html', '#404');
    records.set('#404', { type: 'page', file: '/404.html', link: '/404.html', text, ctype: 'text/html', url: `${ORIGIN}/static-export-404-check/` });
    extractHtml(text, `${ORIGIN}/static-export-404-check/`, '404.html');
    await crawl();
  }
  // sitemap_index.xml không tồn tại trên WP thuần (không phải link nội bộ) → không tính là lỗi.
  broken.delete('/sitemap_index.xml');

  finalize();

  // Bảng ánh xạ (chỉ đường dẫn, không chứa origin).
  const map = {};
  for (const [k, rec] of records) if (!k.startsWith('#')) map[k] = rec.file;
  for (const [k, v] of redirects) map[k] = `→ ${v}`;
  writeOut('/.mirror-map.json', `${JSON.stringify(map, null, 1)}\n`);

  const secs = ((Date.now() - t0) / 1000).toFixed(1);
  console.log(`static-mirror: ${pages} trang HTML, ${resources} tài nguyên, ${(bytes / 1048576).toFixed(1)} MB, ${redirects.size} chuyển hướng, ${secs}s`);
  console.log(`  bỏ qua: ${skippedExcluded.size} URL loại trừ (admin/feed/API…), ${skippedDynamic.size} trang có query`);
  if (broken.size) {
    console.log(`  ✗ ${broken.size} link nội bộ lỗi:`);
    for (const [k, b] of [...broken].slice(0, 50)) console.log(`    ${b.status} ${k}  ← ${[...(b.from || [])].join(', ') || '(gốc)'}`);
  } else {
    console.log('  ✓ 0 link nội bộ lỗi');
  }
  for (const w of warnings.slice(0, 20)) console.log(`  ! ${w}`);
}

main().catch((e) => { console.error(e); process.exit(1); });
