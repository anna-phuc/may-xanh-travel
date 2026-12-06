// Gom danh sách trang cần test từ sitemap của site: SITE=<slug> node scripts/collect-urls.mjs
// Ghi ra qa/urls/<slug>.json. Lấy tối đa PER_MAP trang mỗi sitemap con để đủ loại template mà không quá dài.
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const site = process.env.SITE ?? process.argv[2];
const sites = JSON.parse(fs.readFileSync(path.join(here, '..', 'sites.json'), 'utf8'));
if (!sites[site]) { console.error(`Không biết site "${site}". Dùng: ${Object.keys(sites).join(', ')}`); process.exit(1); }
const base = sites[site].url;
const PER_MAP = Number(process.env.PER_MAP ?? 8);
const MAX = Number(process.env.MAX_PAGES ?? 60);

async function get(url) {
  const r = await fetch(url, { redirect: 'follow' }).catch(() => null);
  return r && r.ok ? r.text() : null;
}
const locs = (xml) => [...xml.matchAll(/<loc>\s*([^<\s]+)\s*<\/loc>/g)].map((m) => m[1].replace(/&amp;/g, '&'));

let index = (await get(`${base}/sitemap_index.xml`)) ?? (await get(`${base}/wp-sitemap.xml`));
const pages = new Set(['/']);
if (!index) {
  console.warn('Không tìm thấy sitemap – chỉ test trang chủ. Kiểm tra Settings > Reading và plugin SEO.');
} else {
  const entries = locs(index);
  const maps = entries.filter((u) => u.endsWith('.xml'));
  const direct = entries.filter((u) => !u.endsWith('.xml'));
  for (const u of direct.slice(0, PER_MAP)) pages.add(new URL(u).pathname);
  for (const m of maps) {
    const xml = await get(m);
    if (!xml) continue;
    const limit = /users?|author/i.test(m) ? 1 : PER_MAP; // 1 trang tác giả là đủ đại diện
    for (const u of locs(xml).slice(0, limit)) pages.add(new URL(u).pathname);
    if (pages.size >= MAX) break;
  }
}

// Trang thêm tay (giỏ hàng, checkout, tìm kiếm...) – QA sửa file urls/<slug>.extra.json nếu cần
const extraFile = path.join(here, '..', 'urls', `${site}.extra.json`);
if (fs.existsSync(extraFile)) for (const p of JSON.parse(fs.readFileSync(extraFile, 'utf8'))) pages.add(p);

fs.mkdirSync(path.join(here, '..', 'urls'), { recursive: true });
const out = path.join(here, '..', 'urls', `${site}.json`);
fs.writeFileSync(out, JSON.stringify([...pages].slice(0, MAX), null, 2));
console.log(`Đã ghi ${Math.min(pages.size, MAX)} URL vào ${out}`);
