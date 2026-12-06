// QC may-xanh-travel (QC-LK-005): form liên hệ + bản tin trên trang ĐÃ cache. Tối đa 3 lượt gửi HỢP LỆ.
// Lượt: (1) liên hệ gửi ngay → bị chặn; (2) liên hệ sau 3,5 s → nhận; (3) bản tin hợp lệ → nhận. Thêm: lỗi trường, đo bố cục bản tin.
// Dùng: node scripts/mxt-qc-forms.mjs
import { chromium } from '@playwright/test';
import { BASE, jl, shot } from './mxt-qc-lib.mjs';

const browser = await chromium.launch({ channel: 'chrome' });
const note = (n, extra) => { console.log(n, JSON.stringify(extra)); jl('forms', { n, ...extra }); };

// làm nóng cache bằng 2 lượt GET
{ const api = await browser.contexts()[0]?.request ?? (await (await browser.newContext()).request);
  for (const u of ['/lien-he/', '/']) for (let i = 0; i < 2; i++) await api.get(BASE + u);
  for (const u of ['/lien-he/', '/']) { const r = await api.get(BASE + u); note('cache-header ' + u, { h: r.headers()['x-wp-super-cache'] }); } }

async function fillContact(p, tag) {
  await p.fill('#mxt-contact-name', 'Trần Thu Hà QC');
  await p.fill('#mxt-contact-email', `qc.${tag}@example.com`);
  await p.fill('#mxt-contact-phone', '0912345678');
  await p.selectOption('#mxt-contact-topic', { index: 1 });
  await p.fill('#mxt-contact-message', 'Đây là tin nhắn kiểm thử QC vòng 1, xin bỏ qua. Cảm ơn bạn rất nhiều.');
  await p.check('#mxt-contact-consent');
}
const flash = (p) => p.locator('[role=status], [role=alert]').allInnerTexts().then((a) => a.join(' | ').slice(0, 160));

{ // (1) gửi ngay
  const ctx = await browser.newContext({ viewport: { width: 375, height: 812 } });
  const p = await ctx.newPage(); const errs = []; p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 120)); });
  await p.goto(BASE + '/lien-he/', { waitUntil: 'domcontentloaded' });
  await fillContact(p, 'fast');
  await p.click('form.mxt-contact-f button[type=submit]');
  await p.waitForURL(/mxt_status=|mxt_form=/, { timeout: 15000 }).catch(() => {});
  await p.waitForLoadState('networkidle');
  await shot(p, 'form-contact-fast-375', true);
  note('contact-immediate', { url: p.url().replace(BASE, '').slice(0, 90), msg: await flash(p), errs });
  // lỗi trường: gửi rỗng (server)
  await ctx.close();
}
{ // (2) gửi sau 3,5 s
  const ctx = await browser.newContext({ viewport: { width: 375, height: 812 } });
  const p = await ctx.newPage(); const errs = []; p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 120)); });
  await p.goto(BASE + '/lien-he/', { waitUntil: 'networkidle' });
  const tt = await p.evaluate(() => document.querySelector('[data-mxt-tt]').value);
  await fillContact(p, 'slow');
  await p.waitForTimeout(3500); // bẫy thời gian 3 s: chờ cố định là yêu cầu của kịch bản
  await p.click('form.mxt-contact-f button[type=submit]');
  await p.waitForURL(/mxt_status=/, { timeout: 15000 }).catch(() => {});
  await p.waitForLoadState('networkidle');
  await shot(p, 'form-contact-ok-375', true);
  note('contact-after-3.5s', { tokenFilledByJs: tt.length > 10, url: p.url().replace(BASE, '').slice(0, 90), msg: await flash(p), errs });
  await ctx.close();
}
{ // (3) bản tin hợp lệ + đo bố cục
  for (const vw of [360, 375, 768, 1280]) {
    const ctx = await browser.newContext({ viewport: { width: vw, height: 800 } });
    const p = await ctx.newPage();
    await p.goto(BASE + '/', { waitUntil: 'networkidle' });
    const m = await p.evaluate(() => { const i = document.querySelector('#mxt-newsletter-email').getBoundingClientRect(); const b = document.querySelector('.mxt-nl-f button[type=submit]').getBoundingClientRect(); return { inY: Math.round(i.y + scrollY), btnY: Math.round(b.y + scrollY), inH: Math.round(i.height), btnH: Math.round(b.height), inFs: getComputedStyle(document.querySelector('#mxt-newsletter-email')).fontSize }; });
    note('newsletter-layout-' + vw, { ...m, dy: Math.abs(m.inY - m.btnY), dh: Math.abs(m.inH - m.btnH) });
    await ctx.close();
  }
  const ctx = await browser.newContext({ viewport: { width: 375, height: 812 } });
  const p = await ctx.newPage(); const errs = []; p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 120)); });
  await p.goto(BASE + '/', { waitUntil: 'networkidle' });
  await p.fill('#mxt-newsletter-email', 'qc.newsletter.r1@example.com');
  await p.waitForTimeout(3500); // bẫy thời gian
  await p.click('.mxt-nl-f button[type=submit]');
  await p.waitForURL(/mxt_status=/, { timeout: 15000 }).catch(() => {});
  await p.waitForLoadState('networkidle');
  await shot(p, 'form-newsletter-ok-375', false);
  note('newsletter-valid', { url: p.url().replace(BASE, '').slice(0, 90), msg: await flash(p), errs });
  await ctx.close();
}
{ // lỗi trường (liên hệ): gửi trường sai email, đủ 3,5 s → lỗi tiếng Việt (không phải lượt hợp lệ)
  const ctx = await browser.newContext({ viewport: { width: 360, height: 800 } });
  const p = await ctx.newPage();
  await p.goto(BASE + '/lien-he/', { waitUntil: 'networkidle' });
  await p.fill('#mxt-contact-name', 'A'); await p.fill('#mxt-contact-email', 'khong-phai-email'); await p.fill('#mxt-contact-message', 'ngắn');
  await p.waitForTimeout(3500);
  await p.click('form.mxt-contact-f button[type=submit]');
  await p.waitForURL(/mxt_status=|mxt_form=/, { timeout: 15000 }).catch(() => {});
  await p.waitForLoadState('networkidle');
  await shot(p, 'form-contact-errors-360', true);
  const errs = await p.locator('.mxt-field-error, [id$=-err]').allInnerTexts();
  note('contact-field-errors', { errs: errs.filter(Boolean).slice(0, 6) });
  await ctx.close();
}
await browser.close();
