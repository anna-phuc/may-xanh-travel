// QC r2 may-xanh-travel – ĐÚNG 1 đặt chỗ thử: tìm chuyến từ hero → kết quả → chọn hạng vé → hành khách → giữ chỗ → giỏ → checkout.
// Chạy bằng phiên đã đăng nhập (storageState ngoài repo). Dừng TRƯỚC khi đặt hàng. Dùng: QC_SECRET_DIR=… node scripts/mxt-qc-r2-booking.mjs [vp]
import { chromium } from '@playwright/test';
import path from 'node:path';
import { BASE, HEIGHTS, audit, jl, shot } from './mxt-qc-lib.mjs';

const SECRET = process.env.QC_SECRET_DIR;
const vw = Number(process.argv[2] || 375);
const note = (n, e) => { console.log(n, JSON.stringify(e).slice(0, 700)); jl('booking', { vw, n, ...e }); };
const browser = await chromium.launch({ channel: 'chrome' });
const ctx = await browser.newContext({ viewport: { width: vw, height: HEIGHTS[vw] || 900 }, storageState: path.join(SECRET, 'state.json') });
const p = await ctx.newPage();
const errs = [];
p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 140)); });
p.on('pageerror', (e) => errs.push('pageerror ' + e.message.slice(0, 140)));
const ov = () => p.evaluate(() => ({ sw: document.documentElement.scrollWidth, vw: document.documentElement.clientWidth }));

// 1) Hero trang chủ
await p.goto(BASE + '/', { waitUntil: 'networkidle' });
await p.locator('label:has-text("Một chiều"):visible').first().click();
await p.locator('#mxt-sf1-from').click(); await p.locator('#mxt-sf1-from').fill('Hà N'); await p.locator('[role=option]:visible').first().click();
await p.locator('#mxt-sf1-to').click(); await p.locator('#mxt-sf1-to').fill('Hồ Chí'); await p.locator('[role=option]:visible').first().click();
await p.locator('#mxt-sf1-dep').click();
await shot(p, `b1-hero-datepicker-${vw}`, false);
await p.locator('button[data-v="2026-12-12"]').first().click();
const done = p.locator('.mxt-dp-foot [data-x]');
if (await done.isVisible().catch(() => false)) await done.click();
note('hero', { dep: await p.locator('#mxt-sf1-dep').inputValue(), from: await p.locator('#mxt-sf1-from').inputValue(), to: await p.locator('#mxt-sf1-to').inputValue() });
await shot(p, `b2-hero-filled-${vw}`, false);
await Promise.all([p.waitForURL(/tim-chuyen/), p.locator('form.mxt-sf button[type=submit], .mxt-hero button[type=submit]').first().click()]);
await p.waitForLoadState('networkidle');
note('results-url', { url: p.url().replace(BASE, '') });
await shot(p, `b3-results-${vw}`, true);
await browser.close();
