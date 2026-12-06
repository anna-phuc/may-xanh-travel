// QC r5 may-xanh-travel – kiểm lại BUG-023: thẻ phương thức thanh toán ở /thanh-toan/ CÓ HÀNG, 6 khung. Không đặt đơn.
import { chromium } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import path from 'node:path';
import { BASE, HEIGHTS, VPS, audit, jl, shot } from './mxt-qc-lib.mjs';

const SECRET = process.env.QC_SECRET_DIR;
const browser = await chromium.launch({ channel: 'chrome' });
for (const vw of VPS) {
  const ctx = await browser.newContext({ viewport: { width: vw, height: HEIGHTS[vw] || 900 }, storageState: path.join(SECRET, 'state.json') });
  const p = await ctx.newPage(); const errs = [];
  p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 120)); });
  await p.goto(BASE + '/thanh-toan/', { waitUntil: 'networkidle' }); await p.waitForTimeout(600);
  const methods = await p.locator('input[name=payment_method]').evaluateAll((els) => els.map((e) => e.value));
  const geo = await p.evaluate(() => [...document.querySelectorAll('input[name=payment_method]')].map((i) => {
    const li = i.closest('li, .wc_payment_method'); const lab = document.querySelector(`label[for="${i.id}"]`);
    const r = (e) => { const x = e.getBoundingClientRect(); return { l: Math.round(x.left), t: Math.round(x.top), w: Math.round(x.width), h: Math.round(x.height) }; };
    const ri = r(i), rl = r(lab), rr = r(li);
    return { v: i.value, input: [ri.w, ri.h], label: [rl.w, rl.h], card: [rr.w, rr.h], dyRadioLabel: +(ri.t + ri.h / 2 - (rl.t + rl.h / 2)).toFixed(1), labelFillsRow: rl.l + rl.w >= rr.l + rr.w - 24 };
  }));
  const res = [];
  for (const m of methods) {
    // đưa phương thức khác ra trước để chắc chắn bấm là ĐỔI
    const other = methods.find((x) => x !== m);
    await p.locator(`input[name=payment_method][value="${other}"]`).check({ force: true }); await p.waitForTimeout(300);
    const card = p.locator(`li.wc_payment_method:has(#payment_method_${m}), .wc_payment_method:has(#payment_method_${m})`).first();
    await card.scrollIntoViewIfNeeded();
    const bb = await card.locator('label').first().boundingBox(); const cb = await card.boundingBox();
    await p.mouse.click(bb.x + bb.width - 24, bb.y + bb.height / 2); // khoảng trống bên phải chữ nhãn, trong thẻ
    await p.waitForTimeout(500);
    const checked = await p.locator(`#payment_method_${m}`).isChecked();
    const boxes = await p.locator('.payment_box:visible').allInnerTexts();
    res.push({ m, clickRightOfLabel: checked, visibleBoxes: boxes.length, box: (boxes[0] || '').replace(/\s+/g, ' ').slice(0, 70), labelRightGapToCard: Math.round(cb.x + cb.width - (bb.x + bb.width)) });
    await shot(p, `pay-${m}-${vw}`, false);
  }
  await p.locator(`input[name=payment_method][value="${methods[0]}"]`).check({ force: true }); await p.waitForTimeout(400);
  const a = await audit(p);
  const ax = await new AxeBuilder({ page: p }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice']).analyze();
  await shot(p, `checkout-full-${vw}`, true);
  const row = { vw, n: 'pay', url: p.url().replace(BASE, ''), geo, res, docH: a.docH, h1: a.h1, demo: a.footerDemo, sw: a.scrollW, vwd: a.vw, over: a.overflowEls, small: a.smallTargets.filter((s) => !/skip-link|^a 1\d?x\d+/.test(s) && !/input#(billing)/.test(s)), axe: ax.violations.map((v) => v.id + ':' + v.impact), errs };
  console.log(JSON.stringify(row).slice(0, 900)); jl('pay', row);
  await ctx.close();
}
await browser.close();
