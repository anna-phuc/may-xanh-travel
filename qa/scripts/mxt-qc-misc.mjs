// QC may-xanh-travel – quên mật khẩu (tài khoản KHÔNG tồn tại → lỗi), trang xác nhận sau hoàn tiền, nút Back to top ở đầu trang. Dùng: node scripts/mxt-qc-misc.mjs
import { chromium } from '@playwright/test';
import { BASE, shot, jl } from './mxt-qc-lib.mjs';

const browser = await chromium.launch({ channel: 'chrome' });
const note = (n, e) => { console.log(n, JSON.stringify(e)); jl('misc', { n, ...e }); };
for (const vw of [375, 1280]) {
  const ctx = await browser.newContext({ viewport: { width: vw, height: 850 } });
  if (vw === 375) {
    const p = await ctx.newPage();
    await p.goto(BASE + '/tai-khoan/lost-password/', { waitUntil: 'networkidle' });
    await p.fill('input[name=user_login]', 'khong.ton.tai.qc@example.com');
    await p.click('button[type=submit]'); await p.waitForLoadState('networkidle');
    await shot(p, 'm-lost-error-375', true);
    note('lost-unknown-user', { msg: (await p.locator('.woocommerce-error, .woocommerce-message').first().innerText().catch(() => '')).slice(0, 120) });
    await p.close();
  }
  const q = await ctx.newPage();
  await q.goto(BASE + '/xac-nhan/?ma=QQKMVH&t=8978bc0daff08756863a978164940ae3', { waitUntil: 'networkidle' });
  await shot(q, `m-confirm-refunded-${vw}`, true);
  note('confirm-after-refund', { vw, text: (await q.locator('main').innerText()).replace(/\s+/g, ' ').slice(0, 200) });
  await q.goto(BASE + '/xac-nhan/?ma=WY9KTB&t=84eed97651c573d7725c4b2662c89e1e', { waitUntil: 'networkidle' });
  await shot(q, `m-confirm-completed-${vw}`, true);
  await q.goto(BASE + '/', { waitUntil: 'networkidle' });
  const topShown = await q.evaluate(() => { const b = document.querySelector('.mxt-btt'); const cs = getComputedStyle(b); return { vis: cs.visibility, op: cs.opacity }; });
  await q.evaluate(() => window.scrollTo(0, 1500)); await q.waitForTimeout(600); // transition CSS
  const mid = await q.evaluate(() => { const b = document.querySelector('.mxt-btt'); const cs = getComputedStyle(b); return { vis: cs.visibility, op: cs.opacity }; });
  await q.click('.mxt-btt'); await q.waitForTimeout(1200);
  const y = await q.evaluate(() => scrollY);
  note('back-to-top', { vw, atTop: topShown, afterScroll: mid, yAfterClick: y });
  await ctx.close();
}
await browser.close();
