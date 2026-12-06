// QC may-xanh-travel – layout mọi trang công khai/Woo ở 360/375/768/1024/1280/1440/1920.
// Dùng: node scripts/mxt-qc-layout.mjs [lọc-tên] [vp,vp]   (chạy từ thư mục qa/)
import { chromium } from '@playwright/test';
import { BASE, VPS, HEIGHTS, audit, bttCheck, jl, scrollAll, shot, OUT } from './mxt-qc-lib.mjs';
import fs from 'node:fs';
import path from 'node:path';

const SEARCH = '?trip=oneway&from=HAN&to=SGN&date=2026-12-10&adults=2&children=1&infants=1&cabin=eco';
const PAGES = [
  ['home', '/'],
  ['results', '/tim-chuyen/' + SEARCH],
  ['results-empty', '/tim-chuyen/'],
  ['results-return', '/tim-chuyen/?trip=return&from=HAN&to=SGN&date=2026-12-10&return_date=2026-12-14&adults=2&children=1&infants=1&cabin=eco'],
  ['results-zero', '/tim-chuyen/?trip=oneway&from=HAN&to=SGN&date=2027-08-10&adults=1&children=0&infants=0&cabin=eco'],
  ['results-err', '/tim-chuyen/?trip=oneway&from=HAN&to=HAN&date=01/12/2026&adults=1&children=0&infants=0&cabin=eco'],
  ['pax-empty', '/hanh-khach/'],
  ['cart-empty', '/gio-hang/'],
  ['account-login', '/tai-khoan/'],
  ['account-lost', '/tai-khoan/lost-password/'],
  ['confirm-confirmed', '/xac-nhan/?ma=WY9KTB&t=84eed97651c573d7725c4b2662c89e1e'],
  ['confirm-confirmed2', '/xac-nhan/?ma=89WGSQ&t=4e16f66dbf987256afad47b9cb50a205'],
  ['confirm-roundtrip', '/xac-nhan/?ma=QQKMVH&t=8978bc0daff08756863a978164940ae3'],
  ['confirm-cancelled', '/xac-nhan/?ma=95RBDH&t=42a9cfd58e61392e9e6760790c77a193'],
  ['confirm-pending', '/xac-nhan/?ma=AVQZZM&t=9cd09987cfbf4b036dc42c4a737e4c4c'],
  ['confirm-invalid', '/xac-nhan/?ma=WY9KTB&t=84eed97651c573d7725c4b2662c89e1f'],
  ['lookup', '/tra-cuu-dat-cho/'],
  ['promo', '/khuyen-mai/'],
  ['guide', '/cam-nang-bay/'],
  ['guide-post', '/meo-san-ve-may-bay-re/'],
  ['guide-post2', '/giay-to-di-may-bay-noi-dia/'],
  ['about', '/gioi-thieu/'],
  ['contact', '/lien-he/'],
  ['terms', '/dieu-kien-ve-hoan-huy/'],
  ['privacy', '/chinh-sach-bao-mat/'],
  ['404', '/khong-co-trang-nay/'],
  ['search-hit', '/?s=bay'],
  ['search-none', '/?s=zzzzqq'],
];

const filter = process.argv[2] && process.argv[2] !== 'all' ? process.argv[2] : '';
const vps = process.argv[3] ? process.argv[3].split(',').map(Number) : VPS;
const browser = await chromium.launch({ channel: 'chrome' });
const summary = [];
for (const vw of vps) {
  const ctx = await browser.newContext({ viewport: { width: vw, height: HEIGHTS[vw] || 900 }, reducedMotion: 'no-preference' });
  for (const [name, url] of PAGES) {
    if (filter && !name.includes(filter)) continue;
    const page = await ctx.newPage();
    const errs = [];
    page.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 160)); });
    page.on('pageerror', (e) => errs.push('pageerror ' + e.message.slice(0, 160)));
    const bad = [];
    page.on('response', (r) => { if (r.status() >= 400 && new URL(r.url()).origin === BASE) bad.push(r.status() + ' ' + r.url().replace(BASE, '').slice(0, 90)); });
    let status = 0;
    try {
      const res = await page.goto(BASE + url, { waitUntil: 'load' });
      status = res ? res.status() : 0;
      await page.waitForLoadState('networkidle').catch(() => {});
      await scrollAll(page);
      const a = await audit(page);
      const b = await bttCheck(page);
      await page.evaluate(() => window.scrollTo(0, 0));
      await shot(page, `${name}-${vw}`);
      const row = { name, vw, status, ...a, btt: b, errs, bad };
      jl('layout', row);
      const issues = [];
      if (a.scrollW > a.vw) issues.push('overflowX ' + a.scrollW);
      if (a.overflowEls.length) issues.push('overflowEls ' + a.overflowEls.length);
      if (a.h1 !== 1) issues.push('h1=' + a.h1);
      if (a.footerDemo !== 1) issues.push('footerDemo=' + a.footerDemo);
      if (a.smallTargets.length) issues.push('smallTargets ' + a.smallTargets.length);
      if (a.smallInputs.length) issues.push('smallInputs ' + a.smallInputs.length);
      if (a.badImgs.length) issues.push('badImgs ' + a.badImgs.length);
      if (a.clipped.length) issues.push('clipped ' + a.clipped.length);
      if (a.overlaps.length) issues.push('overlaps ' + a.overlaps.length);
      if (b.exists && b.shown && b.hits.length) issues.push('bttHits ' + b.hits.join('|'));
      if (errs.length) issues.push('console ' + errs.length);
      console.log(vw, name, status, issues.join('; ') || 'ok');
    } catch (e) {
      console.log(vw, name, 'ERROR', e.message.slice(0, 120));
    }
    await page.close();
  }
  await ctx.close();
}
await browser.close();
