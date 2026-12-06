// QC r2 may-xanh-travel – checkout CÓ HÀNG (chưa đặt hàng): giỏ → thanh toán, axe, coupon sai/đúng, validate lỗi, đổi phương thức.
// Dùng: QC_SECRET_DIR=… node scripts/mxt-qc-r2-checkout.mjs [vp]
import { chromium } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import path from 'node:path';
import { BASE, HEIGHTS, audit, jl, shot } from './mxt-qc-lib.mjs';

const SECRET = process.env.QC_SECRET_DIR;
const vw = Number(process.argv[2] || 375);
const note = (n, e) => { console.log(n, JSON.stringify(e).slice(0, 900)); jl('checkout', { vw, n, ...e }); };
const browser = await chromium.launch({ channel: 'chrome' });
const ctx = await browser.newContext({ viewport: { width: vw, height: HEIGHTS[vw] || 900 }, storageState: path.join(SECRET, 'state.json') });
const p = await ctx.newPage();
const errs = [];
p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 140)); });
p.on('pageerror', (e) => errs.push('pageerror ' + e.message.slice(0, 140)));
const ov = () => p.evaluate(() => ({ sw: document.documentElement.scrollWidth, vw: document.documentElement.clientWidth }));
const total = async () => (await p.locator('.mxt-buybar, .order-total, [class*=total]').first().innerText().catch(() => '')).replace(/\s+/g, ' ').slice(0, 120);
const main = async () => (await p.locator('main').innerText()).replace(/\s+/g, ' ');

// 1) /gio-hang/ có hàng
const r = await p.goto(BASE + '/gio-hang/', { waitUntil: 'networkidle' });
note('cart-with-item', { url: p.url().replace(BASE, ''), status: r.status() });
await p.waitForTimeout(600);
let a = await audit(p);
const ax = await new AxeBuilder({ page: p }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice']).analyze();
note('checkout-audit', { h1: a.h1, demo: a.footerDemo, small: a.smallTargets, overlaps: a.overlaps, clipped: a.clipped.slice(0, 3), axe: ax.violations.map((v) => v.id + ':' + v.impact), ...(await ov()) });
await shot(p, `c1-checkout-${vw}`, true);

// 2) Coupon sai
const code = p.locator('.mxt-coupon input[type=text]:visible').first();
const apply = p.locator('.mxt-coupon button:has-text("Áp dụng"):visible').first();
await code.fill('SAIMA123'); await apply.click(); await p.waitForTimeout(1500);
await shot(p, `c2-coupon-wrong-${vw}`, false);
note('coupon-wrong', { notice: (await p.locator('.woocommerce-error, .woocommerce-message, .woocommerce-notices-wrapper').first().innerText().catch(() => '')).replace(/\s+/g, ' ').slice(0, 160), applied: (await p.locator('.mxt-coupon-applied').innerText().catch(() => '')).slice(0, 80) });
// 3) Coupon đúng
await code.fill('BAYDI50K'); await apply.click(); await p.waitForTimeout(2000);
await shot(p, `c3-coupon-ok-${vw}`, false);
const m1 = await main();
note('coupon-ok', { totals: (m1.match(/\d{1,3}(?:\.\d{3})+ ₫/g) || []).slice(0, 12), applied: (await p.locator('.mxt-coupon-applied').innerText().catch(() => '')).replace(/\s+/g, ' ').slice(0, 120), snippet: m1.slice(m1.indexOf('Tóm tắt'), m1.indexOf('Tóm tắt') + 420) });

// 4) Validate: để trống / sai
for (const sel of ['#billing_first_name', '#billing_phone', '#billing_email']) await p.fill(sel, '');
await p.locator('#place_order').click(); await p.waitForTimeout(2000);
await shot(p, `c4-validate-empty-${vw}`, true);
note('validate-empty', { errors: (await p.locator('.woocommerce-error li, .woocommerce-error').allInnerTexts()).map((s) => s.replace(/\s+/g, ' ')).slice(0, 5), url: p.url().replace(BASE, ''), ...(await ov()) });
await p.fill('#billing_first_name', 'Trần Thị QA'); await p.fill('#billing_phone', '12345'); await p.fill('#billing_email', 'khong-phai-email');
await p.locator('#place_order').click(); await p.waitForTimeout(2000);
await shot(p, `c5-validate-bad-${vw}`, true);
note('validate-bad', { errors: (await p.locator('.woocommerce-error li').allInnerTexts()).map((s) => s.replace(/\s+/g, ' ')).slice(0, 5) });
await p.fill('#billing_phone', '0901234567'); await p.fill('#billing_email', 'qa+mxt-r2@example.com');

// 5) Đổi phương thức
const methods = await p.locator('input[name=payment_method]').evaluateAll((els) => els.map((e) => e.value));
for (const mth of methods) {
  await p.locator(`input[name=payment_method][value="${mth}"]`).check({ force: true }); await p.waitForTimeout(700);
  await shot(p, `c6-pm-${mth}-${vw}`, false);
  note('payment-method', { mth, box: (await p.locator('.payment_box:visible').allInnerTexts()).map((s) => s.replace(/\s+/g, ' ').slice(0, 220)), btn: (await p.locator('#place_order').innerText()).replace(/\s+/g, ' ') });
}
// chọn BACS để bước đặt hàng
await p.locator('input[name=payment_method][value=bacs]').check({ force: true }); await p.waitForTimeout(700);
note('final-state', { timer: (await p.locator('[aria-live], .mxt-hold-timer').first().innerText().catch(() => '')).replace(/\s+/g, ' ').slice(0, 60), errs });
await ctx.storageState({ path: path.join(SECRET, 'state.json') });
await browser.close();
