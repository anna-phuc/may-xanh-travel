// QC r2 may-xanh-travel – đặt ĐÚNG 1 đơn chuyển khoản (BACS) từ giỏ đã có (đã áp BAYDI50K ở bước checkout), rồi duyệt My account.
// Dùng: QC_SECRET_DIR=… node scripts/mxt-qc-r2-order.mjs [vp]
import { chromium } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import path from 'node:path';
import { BASE, HEIGHTS, audit, jl, shot } from './mxt-qc-lib.mjs';

const SECRET = process.env.QC_SECRET_DIR;
const vw = Number(process.argv[2] || 375);
const note = (n, e) => { console.log(n, JSON.stringify(e).slice(0, 1100)); jl('order', { vw, n, ...e }); };
const browser = await chromium.launch({ channel: 'chrome' });
const ctx = await browser.newContext({ viewport: { width: vw, height: HEIGHTS[vw] || 900 }, storageState: path.join(SECRET, 'state.json') });
const p = await ctx.newPage();
const errs = [];
p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 140)); });
p.on('pageerror', (e) => errs.push('pageerror ' + e.message.slice(0, 140)));
const ov = () => p.evaluate(() => ({ sw: document.documentElement.scrollWidth, vw: document.documentElement.clientWidth }));
const clean = (s) => s.replace(/\s+/g, ' ').replace(/(key|t)=[A-Za-z0-9_]+/g, '$1=…');

await p.goto(BASE + '/thanh-toan/', { waitUntil: 'networkidle' });
// thông báo mã sai đầy đủ
const code = p.locator('.mxt-coupon input[type=text]:visible').first();
const apply = p.locator('.mxt-coupon button:has-text("Áp dụng"):visible').first();
await code.fill('SAIMA123'); await apply.click(); await p.waitForTimeout(1500);
note('coupon-wrong-text', { text: clean(await p.locator('.mxt-coupon').innerText()) });
const state = clean(await p.locator('.mxt-coupon-applied').innerText().catch(() => ''));
note('coupon-state-after-wrong', { applied: state });
if (!/BAYDI50K/.test(state)) { await code.fill('BAYDI50K'); await apply.click(); await p.waitForTimeout(1800); }
await p.fill('#billing_first_name', 'Trần Thị QA'); await p.fill('#billing_phone', '0901234567'); await p.fill('#billing_email', 'qa+mxt-r2@example.com');
await p.locator('input[name=payment_method][value=bacs]').check({ force: true }); await p.waitForTimeout(600);
note('before-order', { btn: clean(await p.locator('#place_order').innerText()), timer: clean(await p.locator('main').innerText()).slice(0, 80) });
await Promise.all([p.waitForURL(/order-received|xac-nhan/, { timeout: 60000 }), p.locator('#place_order').click()]);
await p.waitForLoadState('networkidle');
const a = await audit(p);
const ax = await new AxeBuilder({ page: p }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice']).analyze();
await shot(p, `d1-after-order-${vw}`, true);
note('after-order', { url: clean(p.url().replace(BASE, '')), h1: a.h1, demo: a.footerDemo, axe: ax.violations.map((v) => v.id + ':' + v.impact), small: a.smallTargets.length, text: clean(await p.locator('main').innerText()).slice(0, 900), errs, ...(await ov()) });
await ctx.storageState({ path: path.join(SECRET, 'state.json') });
await browser.close();
