// may-xanh-travel – QC-BACKEND vòng 4: hồi quy front 375/1280 (trang chủ, Khuyến mãi, Liên hệ, Tìm chuyến -> Hành khách). Không thanh toán, không đặt vé.
import { createRequire } from 'node:module';
import path from 'node:path';
import fs from 'node:fs';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const __dirname = path.dirname(fileURLToPath(import.meta.url));
const { chromium } = require(path.join(__dirname, '..', 'node_modules', 'playwright-core'));
const BASE = 'http://localhost:8885';
const OUT = path.join(__dirname, '..', 'artifacts', 'may-xanh-travel', 'be-r4');
let browser;
try { browser = await chromium.launch({ channel: 'chrome' }); } catch { browser = await chromium.launch(); }
const rows = [];
const ONE = '/tim-chuyen/?trip=oneway&from=HAN&to=SGN&date=2026-12-10&adults=2&children=1&infants=1&cabin=eco';
for (const vw of [375, 1280]) {
  const ctx = await browser.newContext({ viewport: { width: vw, height: vw === 375 ? 812 : 800 } });
  const check = async (name, url, flow) => {
    const p = await ctx.newPage();
    const errs = []; const reqs = [];
    p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 140)); });
    p.on('pageerror', (e) => errs.push('pageerror ' + e.message.slice(0, 140)));
    p.on('requestfailed', (r) => reqs.push('FAIL ' + r.url().slice(0, 100)));
    p.on('response', (r) => { if (r.status() >= 400) reqs.push(r.status() + ' ' + r.url().slice(0, 100)); if (!r.url().startsWith(BASE)) reqs.push('EXT ' + r.url().slice(0, 80)); });
    const res = await p.goto(BASE + url, { waitUntil: 'networkidle' });
    let status = res.status();
    if (flow) await flow(p);
    await p.waitForTimeout(300);
    const m = await p.evaluate(() => {
      const vwd = document.documentElement.clientWidth;
      const hero = document.querySelector('img.mxt-hero-img, .mxt-hero img');
      return { h1: document.querySelectorAll('h1').length, sw: document.documentElement.scrollWidth, vwd, demo: (document.body.innerText.match(/Website demo/g) || []).length, money: [...document.querySelectorAll('[class*=summary] *, [class*=price] *, [class*=total] *')].filter((e) => e.children.length === 0 && /₫/.test(e.textContent)).map((e) => e.textContent.trim().replace(/\s+/g, ' ')).slice(0, 40), raw: (document.body.innerText.match(/\[mxt_[a-z_]+/g) || []).length, heroFp: hero ? hero.getAttribute('fetchpriority') : null, heroLoading: hero ? hero.getAttribute('loading') : null, path: location.pathname };
    });
    await p.screenshot({ path: path.join(OUT, `front-${name}-${vw}.png`), fullPage: false });
    rows.push({ vw, name, status, ...m, over: m.sw > m.vwd, errs, reqs: [...new Set(reqs)] });
    await p.close();
  };
  await check('home', '/');
  await check('khuyen-mai', '/khuyen-mai/');
  await check('lien-he', '/lien-he/');
  await check('tim-chuyen-hanh-khach', ONE, async (p) => {
    const chooser = p.locator('button:has-text("Chọn hạng vé")').first();
    if (await chooser.count() && await chooser.isVisible()) await chooser.click();
    const btn = p.locator('button[data-sel$=".eco"]').first();
    await btn.scrollIntoViewIfNeeded(); await btn.click();
    await p.waitForURL(/hanh-khach/, { timeout: 20000 });
    await p.waitForLoadState('networkidle');
  });
  await ctx.close();
}
fs.writeFileSync(path.join(OUT, 'regress.json'), JSON.stringify(rows, null, 1));
for (const r of rows) console.log(JSON.stringify(r));
await browser.close();
