// QC r2 may-xanh-travel – (1) đúng 1 lượt đăng nhập SAI ở 375 (BUG-009/010), (2) /xac-nhan/ của đặt chỗ thử sau khi huỷ (BUG-017), (3) tra cứu đặt chỗ thử bằng mã + email.
// Dùng: node scripts/mxt-qc-r2-final.mjs <đường-dẫn-xac-nhan-từ-email> (đối số nằm ngoài repo).
import { chromium } from '@playwright/test';
import { BASE, jl, shot } from './mxt-qc-lib.mjs';

const confirmPath = process.argv[2];
const note = (n, e) => { console.log(n, JSON.stringify(e).slice(0, 900)); jl('final', { n, ...e }); };
const browser = await chromium.launch({ channel: 'chrome' });
const ctx = await browser.newContext({ viewport: { width: 375, height: 812 } });
const p = await ctx.newPage();
const errs = [];
p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 140)); });

await p.goto(BASE + '/tai-khoan/', { waitUntil: 'networkidle' });
await p.fill('#username', 'qc-khong-ton-tai'); await p.fill('#password', 'sai-mat-khau-qc');
await p.click('button[name=login]'); await p.waitForLoadState('networkidle');
await shot(p, 'f1-login-error-375', true);
const geo = await p.evaluate(() => {
  const r = (s) => { const e = document.querySelector(s); if (!e) return null; const b = e.getBoundingClientRect(); return [Math.round(b.top + scrollY), Math.round(b.bottom + scrollY), Math.round(b.width), Math.round(b.height)]; };
  return { form: r('form.woocommerce-form-login'), toast: r('.llar-login-page-notice, #llar-toast, [class*=llar]'), cb: r('input#rememberme'), eye: r('button.show-password-input'), user: r('label[for=username]') };
});
note('login-wrong', { err: (await p.locator('.woocommerce-error').first().innerText().catch(() => '')).replace(/\s+/g, ' '), toastText: (await p.locator('[class*=llar]').allInnerTexts().catch(() => [])).join(' | ').replace(/\s+/g, ' ').slice(0, 200), geo, sw: await p.evaluate(() => document.documentElement.scrollWidth), errs });

const q = await ctx.newPage();
const r = await q.goto(BASE + confirmPath, { waitUntil: 'networkidle' });
await shot(q, 'f2-confirm-cancelled-375', true);
note('confirm-cancelled', { status: r.status(), steps: await q.locator('.mxt-stepper, nav[aria-label*="bước"]').count(), text: (await q.locator('main').innerText()).replace(/\s+/g, ' ').slice(0, 260) });
await browser.close();
