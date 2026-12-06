// QC may-xanh-travel – axe (reducedMotion: reduce) mọi trang + quét link nội bộ + lỗi console. Dùng: node scripts/mxt-qc-axe.mjs
import { chromium } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { BASE, jl } from './mxt-qc-lib.mjs';

const SEARCH = '?trip=oneway&from=HAN&to=SGN&date=2026-12-10&adults=2&children=1&infants=1&cabin=eco';
const PAGES = ['/', '/tim-chuyen/' + SEARCH, '/tim-chuyen/', '/hanh-khach/', '/gio-hang/', '/tai-khoan/', '/tai-khoan/lost-password/',
  '/xac-nhan/?ma=WY9KTB&t=84eed97651c573d7725c4b2662c89e1e', '/xac-nhan/?ma=AVQZZM&t=9cd09987cfbf4b036dc42c4a737e4c4c', '/tra-cuu-dat-cho/', '/khuyen-mai/',
  '/cam-nang-bay/', '/meo-san-ve-may-bay-re/', '/gioi-thieu/', '/lien-he/', '/dieu-kien-ve-hoan-huy/', '/chinh-sach-bao-mat/', '/khong-co-trang-nay/', '/?s=bay', '/?s=zzzzqq',
  '/thanh-toan/order-pay/113/?pay_for_order=true&key=wc_order_aAwYKlJMO37oc', '/thanh-toan/order-received/155/?key=wc_order_M6wTs7pfZG9Vk'];
const browser = await chromium.launch({ channel: 'chrome' });
const links = new Set();
let total = 0;
for (const vw of [375, 1280]) {
  const ctx = await browser.newContext({ viewport: { width: vw, height: 900 }, reducedMotion: 'reduce' });
  for (const u of PAGES) {
    const p = await ctx.newPage(); const errs = [];
    p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 120)); });
    await p.goto(BASE + u, { waitUntil: 'networkidle' });
    const r = await new AxeBuilder({ page: p }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice']).analyze();
    const v = r.violations.map((x) => ({ id: x.id, impact: x.impact, n: x.nodes.length, ex: x.nodes[0]?.target.join(' ').slice(0, 80) }));
    const hard = v.filter((x) => x.impact === 'critical' || x.impact === 'serious');
    total += hard.length;
    (await p.$$eval('a[href]', (as) => as.map((a) => a.href))).forEach((h) => { if (h.startsWith(BASE) && !h.includes('#')) links.add(h); });
    jl('axe', { vw, u: u.slice(0, 50), hard, other: v.filter((x) => !hard.includes(x)), errs });
    console.log(vw, u.slice(0, 55), 'critical/serious:', hard.length, hard.map((x) => x.id).join(','), '| other:', v.filter((x) => !hard.includes(x)).map((x) => x.id + ':' + x.impact).join(','), errs.length ? '| console ' + errs.length : '');
    await p.close();
  }
  await ctx.close();
}
console.log('TOTAL critical/serious', total);
// link nội bộ
const ctx = await browser.newContext();
const bad = [];
for (const l of links) {
  if (/wp-admin|wp-login|\/feed|wp-json|logout|\?s=|add-to-cart|[?&]mxt_|[?&]tai=|[?&]trip=/.test(l)) continue;
  const r = await ctx.request.get(l, { maxRedirects: 5 });
  if (r.status() >= 400) bad.push(r.status() + ' ' + l.replace(BASE, ''));
}
console.log('links kiểm', links.size, 'lỗi', bad.length, bad.slice(0, 10).join(' ; '));
jl('axe', { links: links.size, bad });
await browser.close();
