// QC r2 may-xanh-travel – My account của khách thử #4 (đã đăng nhập): đơn hàng, xem đơn, địa chỉ, chi tiết tài khoản, order-pay đơn on-hold, đăng xuất.
// Dùng: QC_SECRET_DIR=… node scripts/mxt-qc-r2-myaccount.mjs [vp]. Không đổi dữ liệu (chỉ mở form, KHÔNG lưu).
import { chromium } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import fs from 'node:fs';
import path from 'node:path';
import { BASE, HEIGHTS, audit, jl, shot } from './mxt-qc-lib.mjs';

const SECRET = process.env.QC_SECRET_DIR;
const vw = Number(process.argv[2] || 375);
const note = (n, e) => { console.log(n, JSON.stringify(e).slice(0, 1000)); jl('myaccount', { vw, n, ...e }); };
const browser = await chromium.launch({ channel: 'chrome' });
const ctx = await browser.newContext({ viewport: { width: vw, height: HEIGHTS[vw] || 900 }, storageState: path.join(SECRET, 'state.json') });
const p = await ctx.newPage();
const errs = [];
p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 140)); });
p.on('pageerror', (e) => errs.push('pageerror ' + e.message.slice(0, 140)));
const clean = (s) => s.replace(/\s+/g, ' ').replace(/(key|t)=[A-Za-z0-9_]+/g, '$1=…');
async function check(name, url) {
  const r = await p.goto(BASE + url, { waitUntil: 'networkidle' });
  await p.waitForTimeout(500);
  const a = await audit(p);
  const ax = await new AxeBuilder({ page: p }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice']).analyze();
  await shot(p, `e-${name}-${vw}`, true);
  note(name, { url: clean(p.url().replace(BASE, '')), status: r.status(), h1: a.h1, demo: a.footerDemo, axe: ax.violations.map((v) => v.id + ':' + v.impact), small: a.smallTargets.filter((s) => !/skip-link|^a 1\d?x\d+/.test(s)), over: a.overflowEls, sw: a.scrollW, vw: a.vw, text: clean(await p.locator('main').innerText()).slice(0, 600), errs: errs.splice(0) });
  return a;
}
await check('dashboard', '/tai-khoan/');
await check('orders', '/tai-khoan/orders/');
const viewHref = await p.locator('a[href*="view-order"]').first().getAttribute('href').catch(() => null);
note('orders-link', { viewHref: viewHref ? clean(viewHref.replace(BASE, '')) : null, rows: await p.locator('table tbody tr, .woocommerce-orders-table__row').count() });
await check('view-order', '/tai-khoan/view-order/180/');
await check('addresses', '/tai-khoan/edit-address/');
await check('edit-billing', '/tai-khoan/edit-address/billing/');
await check('edit-account', '/tai-khoan/edit-account/');
await check('downloads', '/tai-khoan/downloads/');
const pay = fs.readFileSync(path.join(SECRET, 'payurl.txt'), 'utf8').trim().replace(BASE, '');
await check('order-pay-onhold', pay);
if (process.env.QC_NO_LOGOUT) { await browser.close(); process.exit(0); }
// đăng xuất qua liên kết trên trang tài khoản
await p.goto(BASE + '/tai-khoan/', { waitUntil: 'networkidle' });
await p.locator('a[href*="customer-logout"]').first().click();
await p.waitForLoadState('networkidle');
note('logout-confirm', { url: clean(p.url().replace(BASE, '')), text: clean(await p.locator('main').innerText()).slice(0, 200) });
await shot(p, `e-logout-confirm-${vw}`, false);
const yes = p.locator('a:has-text("Đăng xuất"), button:has-text("Đăng xuất")').last();
if (/customer-logout|confirm/.test(p.url()) || await yes.count()) { await yes.click().catch(() => {}); await p.waitForLoadState('networkidle'); }
await shot(p, `e-logged-out-${vw}`, false);
note('after-logout', { url: clean(p.url().replace(BASE, '')), loginForm: await p.locator('#username').count() });
const guest = await ctx.newPage();
await guest.goto(BASE + '/tai-khoan/view-order/180/', { waitUntil: 'networkidle' });
note('guest-view-order', { url: clean(guest.url().replace(BASE, '')), hasLogin: await guest.locator('#username').count(), leaks: /KHUJ8T|1\.850\.000/.test(await guest.locator('main').innerText()) });
await browser.close();
