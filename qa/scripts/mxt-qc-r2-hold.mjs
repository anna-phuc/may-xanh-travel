// QC r2 may-xanh-travel – tạo ĐÚNG 1 đặt chỗ giữ chỗ (khách thử #4, 1 người lớn, Phổ thông): kết quả → hạng vé → hành khách → màn giữ chỗ.
// Lưu storageState (giỏ) ngoài repo. Dùng: QC_SECRET_DIR=… node scripts/mxt-qc-r2-hold.mjs [vp]
import { chromium } from '@playwright/test';
import path from 'node:path';
import { BASE, HEIGHTS, audit, jl, shot } from './mxt-qc-lib.mjs';

const SECRET = process.env.QC_SECRET_DIR;
const vw = Number(process.argv[2] || 375);
const note = (n, e) => { console.log(n, JSON.stringify(e).slice(0, 900)); jl('booking', { vw, n, ...e }); };
const browser = await chromium.launch({ channel: 'chrome' });
const ctx = await browser.newContext({ viewport: { width: vw, height: HEIGHTS[vw] || 900 }, storageState: path.join(SECRET, 'state.json') });
const p = await ctx.newPage();
const errs = [];
p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 140)); });
p.on('pageerror', (e) => errs.push('pageerror ' + e.message.slice(0, 140)));
const ov = () => p.evaluate(() => ({ sw: document.documentElement.scrollWidth, vw: document.documentElement.clientWidth }));

await p.goto(BASE + '/tim-chuyen/?trip=oneway&from=HAN&to=SGN&date=2026-12-12&adults=1&children=0&infants=0&cabin=eco', { waitUntil: 'networkidle' });
const chooser = p.locator('button:has-text("Chọn hạng vé")').first();
if (await chooser.isVisible().catch(() => false)) await chooser.click();
const btn = p.locator('button[data-sel$=".eco"]').first();
await btn.scrollIntoViewIfNeeded(); await btn.click();
await p.waitForURL(/hanh-khach/); await p.waitForLoadState('networkidle');
note('pax-url', { url: p.url().replace(BASE, '') });
await shot(p, `b4-pax-${vw}`, true);
await p.fill('input[name=contact_name]', 'Trần Thị QA');
await p.fill('input[name=contact_phone]', '0901234567');
await p.fill('input[name=contact_email]', 'qa+mxt-r2@example.com');
await p.fill('input[name=name_1]', 'TRAN THI QA');
await p.fill('input[name=dob_1]', '15/05/1990');
await p.locator('input[name=gender_1]').first().check({ force: true });
await p.locator('input[name=agree]').check({ force: true });
await p.waitForFunction(() => !!document.querySelector('input[name=mxt_token], input[name=mxt_ts], input[name*=token]')?.value || true);
await p.waitForTimeout(3600); // bẫy thời gian 3 s: chờ cố định bắt buộc
await shot(p, `b5-pax-filled-${vw}`, true);
await Promise.all([p.waitForLoadState('networkidle'), p.locator('button[type=submit]:has-text("Tiếp tục"):visible').first().click()]);
await p.waitForTimeout(800);
const a = await audit(p);
await shot(p, `b6-hold-${vw}`, true);
const links = await p.locator('main a, main button').evaluateAll((els) => els.map((e) => (e.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 40) + ' -> ' + (e.getAttribute('href') || e.type || '').replace(/(t|key|mxt_t)=[^&]+/g, '$1=…').slice(0, 90)));
note('hold', { url: p.url().replace(BASE, '').replace(/(t|key|mxt_t)=[^&]+/g, '$1=…'), h1: a.h1, demo: a.footerDemo, text: (await p.locator('main').innerText()).replace(/\s+/g, ' ').slice(0, 500), links, errs, ...(await ov()) });
await ctx.storageState({ path: path.join(SECRET, 'state.json') });
await browser.close();
