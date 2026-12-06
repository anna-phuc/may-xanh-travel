// QC r4 may-xanh-travel – header dính, nút "Tra cứu đặt chỗ", menu ngang/di động mở-đóng, footer cột (6 khung).
import { chromium } from '@playwright/test';
import { BASE, HEIGHTS, VPS, jl, shot } from './mxt-qc-lib.mjs';

const browser = await chromium.launch({ channel: 'chrome' });
for (const vw of VPS) {
  const ctx = await browser.newContext({ viewport: { width: vw, height: HEIGHTS[vw] || 900 }, reducedMotion: 'reduce' });
  const p = await ctx.newPage(); const errs = [];
  p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 120)); });
  await p.goto(BASE + '/lien-he/', { waitUntil: 'networkidle' });
  const hdr = '.mxt-hdr, header.mxt-hdr, header';
  const top0 = await p.evaluate((s) => { const h = document.querySelector(s); const r = h.getBoundingClientRect(); return { top: Math.round(r.top), h: Math.round(r.height), pos: getComputedStyle(h).position }; }, hdr);
  await p.evaluate(() => window.scrollTo(0, 900)); await p.waitForTimeout(300);
  const top1 = await p.evaluate((s) => { const h = document.querySelector(s); const r = h.getBoundingClientRect(); return { top: Math.round(r.top), h: Math.round(r.height) }; }, hdr);
  await shot(p, `h-scrolled-${vw}`, false);
  const cta = await p.evaluate(() => { const a = [...document.querySelectorAll('header a')].find((x) => /Tra cứu đặt chỗ/.test(x.textContent)); if (!a) return null; const r = a.getBoundingClientRect(); const cs = getComputedStyle(a); return { w: Math.round(r.width), h: Math.round(r.height), visible: r.width > 0 && cs.visibility !== 'hidden' && cs.display !== 'none', href: a.getAttribute('href') }; });
  const nav = await p.evaluate(() => { const l = [...document.querySelectorAll('header nav a, header .mxt-nav a')].filter((a) => a.getBoundingClientRect().width > 0); return { visibleLinks: l.length, labels: l.map((a) => a.textContent.trim()).slice(0, 6) }; });
  let menu = null;
  const sum = p.locator('details.mxt-mnav > summary');
  if (await sum.isVisible()) {
    await p.evaluate(() => window.scrollTo(0, 0));
    await sum.click(); await p.waitForTimeout(300);
    const open = await p.locator('details.mxt-mnav').evaluate((d) => d.open);
    const links = await p.locator('.mxt-mnav-panel a:visible').allInnerTexts();
    const sw = await p.evaluate(() => document.documentElement.scrollWidth);
    await shot(p, `h-menu-open-${vw}`, false);
    await sum.click(); await p.waitForTimeout(300);
    menu = { open, links: links.map((s) => s.trim()).slice(0, 7), swOpen: sw, closedAfter: !(await p.locator('details.mxt-mnav').evaluate((d) => d.open)) };
  }
  await p.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight)); await p.waitForTimeout(300);
  const foot = await p.evaluate(() => { const f = document.querySelector('footer'); const cols = [...f.querySelectorAll('h2, h3')].map((h) => { const r = h.getBoundingClientRect(); return [h.textContent.trim(), Math.round(r.left), Math.round(r.top + scrollY)]; }); const lefts = [...new Set(cols.map((c) => c[1]))]; return { headings: cols.map((c) => c[0]), distinctLefts: lefts.length, demo: (f.innerText.match(/Website demo/g) || []).length }; });
  const row = { vw, n: 'chrome', header: { top0, top1 }, cta, nav, menu, foot, errs };
  console.log(JSON.stringify(row).slice(0, 700)); jl('chrome', row);
  await ctx.close();
}
await browser.close();
