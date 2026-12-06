// QC r4 may-xanh-travel – giỏ + thanh toán CÓ HÀNG ở 6 khung (không thao tác, không đặt đơn). Dùng phiên khách #4 có giữ chỗ.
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
  for (const [name, url] of [['cart-full', '/gio-hang/'], ['checkout-full', '/thanh-toan/']]) {
    await p.goto(BASE + url, { waitUntil: 'networkidle' }); await p.waitForTimeout(600);
    const a = await audit(p);
    const ax = await new AxeBuilder({ page: p }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice']).analyze();
    await shot(p, `${name}-${vw}`, true);
    const row = { vw, n: name, url: p.url().replace(BASE, ''), h1: a.h1, demo: a.footerDemo, sw: a.scrollW, vwd: a.vw, over: a.overflowEls, small: a.smallTargets.filter((s) => !/skip-link|^a 1\d?x\d+/.test(s) && !/input#(mxt-sf1|billing)/.test(s)), overlaps: a.overlaps, axe: ax.violations.map((v) => v.id + ':' + v.impact), place: await p.locator('#place_order').count(), timer: (await p.locator('main').innerText()).match(/giữ trong\s+(\d+:\d+)/)?.[1] || '', errs: errs.splice(0) };
    console.log(JSON.stringify(row).slice(0, 600)); jl('checkout', row);
  }
  await ctx.close();
}
await browser.close();
