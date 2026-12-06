// QC may-xanh-travel – trạng thái tương tác (menu, date picker, combobox, lọc, notice Woo, lỗi form, tra cứu) ở nhiều khung hình.
// Không tạo đặt chỗ/đơn: chỉ gửi form lỗi (client chặn) hoặc tra cứu đọc. Dùng: node scripts/mxt-qc-interact.mjs [vp,vp]
import { chromium } from '@playwright/test';
import { BASE, HEIGHTS, audit, jl, shot, scrollAll } from './mxt-qc-lib.mjs';

const vps = process.argv[2] ? process.argv[2].split(',').map(Number) : [360, 375, 768, 1024, 1280, 1440];
const SEARCH = '/tim-chuyen/?trip=oneway&from=HAN&to=SGN&date=2026-12-10&adults=2&children=1&infants=1&cabin=eco';
const browser = await chromium.launch({ channel: 'chrome' });
const note = (vw, n, extra) => { console.log(vw, n, JSON.stringify(extra)); jl('interact', { vw, n, ...extra }); };

async function open(ctx, url) {
  const page = await ctx.newPage();
  const errs = [];
  page.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 140)); });
  page.on('pageerror', (e) => errs.push('pageerror ' + e.message.slice(0, 140)));
  await page.goto(BASE + url, { waitUntil: 'networkidle' });
  page.errs = errs;
  return page;
}
async function ov(page) { return page.evaluate(() => ({ sw: document.documentElement.scrollWidth, vw: document.documentElement.clientWidth })); }

for (const vw of vps) {
  const ctx = await browser.newContext({ viewport: { width: vw, height: HEIGHTS[vw] || 900 } });
  const mobileNav = vw < 1024;

  // 1) Menu mở
  { const p = await open(ctx, '/');
    const sum = p.locator('details.mxt-mnav > summary');
    if (await sum.isVisible()) { await sum.click(); await p.waitForTimeout(300); await shot(p, `i-menu-${vw}`, false); const o = await ov(p); note(vw, 'menu-open', { ...o, panelVisible: await p.locator('.mxt-mnav-panel').isVisible() }); }
    else note(vw, 'menu-open', { skipped: 'menu ngang (không có nút)' });
    await p.close(); }

  // 2) Form tìm chuyến ở trang chủ: combobox, date picker, hành khách, lỗi
  { const p = await open(ctx, '/');
    const to = p.locator('#mxt-sf1-to');
    await to.click(); await to.fill('Đà'); await p.waitForTimeout(300);
    await shot(p, `i-combo-${vw}`, false);
    const opts = await p.locator('[role=option]').count();
    await to.press('ArrowDown'); await to.press('Enter');
    await p.locator('#mxt-sf1-dep').click(); await p.waitForTimeout(400);
    await shot(p, `i-datepicker-${vw}`, false);
    const dp = await p.evaluate(() => { const d = document.querySelector('.mxt-dp, [role=dialog].mxt-dp, .mxt-datepicker'); if (!d) return null; const r = d.getBoundingClientRect(); return { l: Math.round(r.left), r: Math.round(r.right), t: Math.round(r.top), b: Math.round(r.bottom), vw: innerWidth, vh: innerHeight }; });
    await p.keyboard.press('Escape');
    await p.locator('details.mxt-pax > summary').click(); await p.waitForTimeout(300);
    await shot(p, `i-pax-${vw}`, false);
    await p.locator('details.mxt-pax > summary').click();
    // gửi rỗng → lỗi
    await p.locator('#mxt-sf1-to').fill(''); await p.keyboard.press('Escape'); await p.locator('#mxt-sf1-from').click().catch(() => {}); await p.keyboard.press('Escape');
    await p.locator('form.mxt-sf button[type=submit], .mxt-hero button[type=submit]').first().click();
    await p.waitForTimeout(400);
    await shot(p, `i-sf-error-${vw}`, false);
    const err = await p.locator('.mxt-field-error, .mxt-error, [id$=-err]').allInnerTexts().catch(() => []);
    note(vw, 'search-form', { combo: opts, dp, errTexts: err.filter(Boolean).slice(0, 4), errs: p.errs, ...(await ov(p)) });
    await p.close(); }

  // 3) Kết quả: lọc/sắp xếp, mở hạng vé (mobile), zero
  { const p = await open(ctx, SEARCH);
    const filt = p.locator('details.mxt-filters > summary, .mxt-filter-toggle, summary:has-text("Lọc")').first();
    if (await filt.count() && await filt.isVisible()) { await filt.click().catch(() => {}); await p.waitForTimeout(300); }
    await shot(p, `i-filter-${vw}`, true);
    const n0 = await p.locator('.mxt-flight, .mxt-fcard, article').count();
    const cb = p.locator('input[type=checkbox]').first();
    if (await cb.isVisible().catch(() => false)) { await cb.check(); await p.waitForTimeout(300); }
    const n1 = await p.locator('.mxt-flight, .mxt-fcard, article').count();
    await shot(p, `i-filter-applied-${vw}`, true);
    const chooser = p.locator('button:has-text("Chọn hạng vé")').first();
    if (await chooser.count() && await chooser.isVisible()) { await chooser.click(); await p.waitForTimeout(300); await shot(p, `i-fares-${vw}`, false); }
    note(vw, 'results-filter', { n0, n1, errs: p.errs, ...(await ov(p)) });
    await p.close(); }

  // 4) Form hành khách: lỗi (client) – chỉ vào từ nút Chọn (GET), gửi rỗng bị chặn client
  { const p = await open(ctx, SEARCH);
    const btn = p.locator('a:has-text("Chọn"), button:has-text("Chọn")').filter({ hasNotText: 'hạng vé' }).first();
    const chooser = p.locator('button:has-text("Chọn hạng vé")').first();
    if (await chooser.count() && await chooser.isVisible()) await chooser.click();
    const link = p.locator('a.mxt-btn:has-text("Chọn")').first();
    const href = (await link.count()) ? await link.getAttribute('href') : null;
    if (href) {
      await p.goto(href, { waitUntil: 'networkidle' });
      await shot(p, `i-pax-form-${vw}`, true);
      await p.locator('button[type=submit]:has-text("Tiếp tục")').first().click();
      await p.waitForTimeout(500);
      await shot(p, `i-pax-errors-${vw}`, true);
      const sumTxt = await p.locator('[role=alert]').first().innerText().catch(() => '');
      const a = await audit(p);
      note(vw, 'pax', { url: p.url().replace(BASE, '').slice(0, 80), alert: sumTxt.slice(0, 60), h1: a.h1, footerDemo: a.footerDemo, ...(await ov(p)), errs: p.errs });
    } else note(vw, 'pax', { skipped: 'không có link Chọn' });
    await p.close(); }

  // 5) Notice Woo: info (giỏ trống), lỗi đăng nhập, thành công (đặt lại mật khẩu)
  { const p = await open(ctx, '/gio-hang/'); await shot(p, `i-cart-empty-${vw}`, true);
    note(vw, 'cart-empty', { info: await p.locator('.woocommerce-info, .cart-empty').first().innerText().catch(() => ''), ...(await ov(p)), errs: p.errs }); await p.close();
    if (vw === 375 && !process.env.QC_NO_LOGIN_ERR) { // chỉ 1 lượt sai (QC r2: LLAR, không thử sai quá 1 lần) (limit-login-attempts mặc định 4 lần)
      const q = await open(ctx, '/tai-khoan/');
      await q.fill('#username', 'qc-khong-ton-tai'); await q.fill('#password', 'sai-mat-khau-qc');
      await q.click('button[name=login]'); await q.waitForLoadState('networkidle');
      await shot(q, `i-login-error-${vw}`, true);
      note(vw, 'login-error', { err: await q.locator('.woocommerce-error').first().innerText().catch(() => ''), ...(await ov(q)) }); await q.close(); }
    const s = await open(ctx, '/tai-khoan/lost-password/?reset-link-sent=true'); await shot(s, `i-lost-sent-${vw}`, true);
    note(vw, 'lost-sent', { msg: (await s.locator('main, #main').first().innerText().catch(() => '')).slice(0, 120), ...(await ov(s)) }); await s.close(); }

  // 6) Tra cứu: sai + đúng (2 lượt/khung hình; giới hạn 5 lần/10 phút nên chỉ chạy ở 375 và 1280)
  if (vw === 375 || vw === 1280) {
    const p = await open(ctx, '/tra-cuu-dat-cho/');
    await p.waitForTimeout(3300); // bẫy thời gian 3 s (chờ cố định bắt buộc)
    await p.fill('input[name=ref], #mxt-lk-ref, input[type=text]:not([name=website])', 'ZZZZZZ');
    await p.fill('input[type=email]', 'khong.co@example.com');
    await p.click('button[type=submit]'); await p.waitForTimeout(1200);
    await shot(p, `i-lookup-wrong-${vw}`, true);
    const wrong = await p.locator('[role=alert], .mxt-lk-error, .mxt-error').first().innerText().catch(() => '');
    await p.fill('input[name=ref], #mxt-lk-ref, input[type=text]:not([name=website])', 'WY9KTB');
    await p.fill('input[type=email]', 'khach.thu@example.com');
    await p.click('button[type=submit]'); await p.waitForTimeout(1500);
    await shot(p, `i-lookup-ok-${vw}`, true);
    const body = await p.locator('main').innerText();
    note(vw, 'lookup', { wrong: wrong.slice(0, 90), okHasStatus: /xác nhận/i.test(body), emailLeak: body.includes('khach.thu@example.com'), ...(await ov(p)), errs: p.errs });
    await p.close();
  }

  // 7) Order-pay (đơn có sẵn, không thể trả) + order-received → /xac-nhan/
  { const p = await open(ctx, '/thanh-toan/order-pay/113/?pay_for_order=true&key=wc_order_aAwYKlJMO37oc'); await shot(p, `i-orderpay-cancelled-${vw}`, true);
    const a = await audit(p);
    note(vw, 'order-pay-113', { url: p.url().replace(BASE, '').slice(0, 60), h1: a.h1, footerDemo: a.footerDemo, text: (await p.locator('main').innerText()).slice(0, 160), ...(await ov(p)) }); await p.close();
    const r = await open(ctx, '/thanh-toan/order-received/155/?key=wc_order_M6wTs7pfZG9Vk');
    note(vw, 'order-received-155', { final: r.url().replace(BASE, '').slice(0, 40) }); await r.close(); }
  await ctx.close();
}
await browser.close();
