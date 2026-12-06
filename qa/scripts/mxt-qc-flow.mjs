// QC may-xanh-travel – luồng chọn chuyến → hành khách (chỉ GET + gửi form LỖI bị client chặn; không tạo đặt chỗ).
// Dùng: node scripts/mxt-qc-flow.mjs [vp,vp]
import { chromium } from '@playwright/test';
import { BASE, HEIGHTS, VPS, audit, jl, shot, scrollAll } from './mxt-qc-lib.mjs';

const vps = process.argv[2] ? process.argv[2].split(',').map(Number) : VPS;
const ONE = '/tim-chuyen/?trip=oneway&from=HAN&to=SGN&date=2026-12-10&adults=2&children=1&infants=1&cabin=eco';
const RET = '/tim-chuyen/?trip=return&from=HAN&to=SGN&date=2026-12-10&return_date=2026-12-14&adults=2&children=1&infants=1&cabin=eco';
const browser = await chromium.launch({ channel: 'chrome' });
const note = (vw, n, extra) => { console.log(vw, n, JSON.stringify(extra).slice(0, 400)); jl('flow', { vw, n, ...extra }); };
const ov = (p) => p.evaluate(() => ({ sw: document.documentElement.scrollWidth, vw: document.documentElement.clientWidth }));

async function pick(p, sel) { // mở hạng vé nếu là mobile rồi bấm Chọn đúng hạng
  const chooser = p.locator('button:has-text("Chọn hạng vé")').first();
  if (await chooser.count() && await chooser.isVisible()) await chooser.click();
  const btn = p.locator(`button[data-sel$=".${sel}"]`).first();
  await btn.scrollIntoViewIfNeeded(); await btn.click();
}

for (const vw of vps) {
  const ctx = await browser.newContext({ viewport: { width: vw, height: HEIGHTS[vw] || 900 } });
  const mk = async (url) => { const p = await ctx.newPage(); p.errs = []; p.on('console', (m) => { if (m.type() === 'error') p.errs.push(m.text().slice(0, 140)); }); await p.goto(BASE + url, { waitUntil: 'networkidle' }); return p; };

  // A) Sửa tìm kiếm (form thu gọn mở)
  { const p = await mk(ONE);
    await p.locator('a:has-text("Sửa tìm kiếm"), button:has-text("Sửa tìm kiếm"), summary:has-text("Sửa tìm kiếm")').first().click();
    await p.waitForTimeout(400); await shot(p, `f-edit-search-${vw}`, true);
    const m = await p.evaluate(() => { const r = (s) => { const e = document.querySelector(s); if (!e) return null; const b = e.getBoundingClientRect(); return [Math.round(b.width), Math.round(b.height)]; }; return { from: r('#mxt-sf1-from'), dep: r('#mxt-sf1-dep'), addret: r('.mxt-add-ret'), pax: r('details.mxt-pax > summary'), btn: r('form button[type=submit]') }; });
    note(vw, 'edit-search', { ...m, ...(await ov(p)) }); await p.close(); }

  // B) Sắp xếp + lọc
  { const p = await mk(ONE);
    await p.locator('button:has-text("Giờ bay sớm nhất"), label:has-text("Giờ bay sớm nhất")').first().click(); await p.waitForTimeout(300);
    const order = await p.locator('article, .mxt-flight').evaluateAll((els) => els.map((e) => (e.textContent.match(/\d\d:\d\d/) || [''])[0]));
    note(vw, 'sort-time', { order: order.slice(0, 5), ...(await ov(p)) }); await p.close(); }

  // C) Một chiều → hành khách (form 4 khối), gửi LỖI
  { const p = await mk(ONE); await pick(p, 'eco'); await p.waitForURL(/hanh-khach/); await p.waitForLoadState('networkidle');
    await shot(p, `f-pax-${vw}`, true);
    const a = await audit(p);
    await p.fill('input[name=name_1]', 'abc'); await p.fill('input[name=dob_1]', '01/01/2020'); // sai: NL 6 tuổi
    await p.locator('button[type=submit]:has-text("Tiếp tục"):visible').first().click(); await p.waitForTimeout(600);
    await shot(p, `f-pax-errors-${vw}`, true);
    const alert = await p.locator('[role=alert]').first().innerText().catch(() => '');
    note(vw, 'pax', { url: p.url().replace(BASE, '').slice(0, 50), blocks: await p.locator('input[name^=name_]').count(), h1: a.h1, demo: a.footerDemo, smallInputs: a.smallInputs, overflow: a.overflowEls, alert: alert.slice(0, 50), ...(await ov(p)), errs: p.errs }); await p.close(); }

  // D) Khứ hồi: bước chọn chiều về
  { const p = await mk(RET); await pick(p, 'eco'); await p.waitForTimeout(800); await shot(p, `f-return-step2-${vw}`, true);
    const h = await p.locator('h1, h2').first().innerText().catch(() => '');
    note(vw, 'return-step2', { heading: h.slice(0, 60), url: p.url().replace(BASE, '').slice(0, 40), ...(await ov(p)), errs: p.errs }); await p.close(); }

  // E) hanh-khach không hợp lệ + hold token sai
  { const p = await mk('/hanh-khach/?mxt_b=17&mxt_t=sai'); await shot(p, `f-pax-badtoken-${vw}`, false);
    const t = await p.locator('main').innerText(); note(vw, 'pax-badtoken', { t: t.slice(0, 100), ...(await ov(p)) }); await p.close(); }
  await ctx.close();
}
await browser.close();
