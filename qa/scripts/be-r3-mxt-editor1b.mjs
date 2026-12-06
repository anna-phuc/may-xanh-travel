// may-xanh-travel – QC-BACKEND vòng 3, phần 1: mở #99/#123/#118 trong editor: khối invalid, lỗi console, mã thô, ảnh. KHÔNG lưu.
import { createRequire } from 'node:module';
import path from 'node:path';
import fs from 'node:fs';
import { fileURLToPath } from 'node:url';
import { cookieLogin } from '../helpers/wp-cookie-login.mjs';

const require = createRequire(import.meta.url);
const __dirname = path.dirname(fileURLToPath(import.meta.url));
const { chromium } = require(path.join(__dirname, '..', 'node_modules', 'playwright-core'));
const BASE = 'http://localhost:8885';
const OUT = path.join(__dirname, '..', 'artifacts', 'may-xanh-travel', 'be-r3');
fs.mkdirSync(OUT, { recursive: true });
let browser;
try { browser = await chromium.launch({ channel: 'chrome' }); } catch { browser = await chromium.launch(); }
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
await cookieLogin(ctx, 'may-xanh-travel');
const page = await ctx.newPage();
let errors = [];
page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text().slice(0, 220)); });
page.on('pageerror', (e) => errors.push('pageerror ' + e.message.slice(0, 220)));
page.on('dialog', (d) => d.dismiss());
const result = {};
for (const [id, name] of [[99, 'home'], [123, 'khuyen-mai'], [118, 'lien-he']]) {
  errors = [];
  await page.goto(`${BASE}/wp-admin/post.php?post=${id}&action=edit`, { waitUntil: 'load' });
  await page.waitForFunction(() => window.wp?.data?.select('core/block-editor')?.getBlocks().length > 0 && document.querySelector('iframe[name="editor-canvas"]'), null, { timeout: 60000 });
  await page.evaluate(() => { try { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); } catch (e) {} });
  await page.waitForTimeout(3500);
  const info = await page.evaluate(() => {
    const all = []; const walk = (l) => l.forEach((b) => { all.push(b); walk(b.innerBlocks); });
    walk(wp.data.select('core/block-editor').getBlocks());
    return {
      total: all.length,
      invalid: all.filter((b) => !b.isValid).map((b) => b.name),
      html: all.filter((b) => b.name === 'core/html' || b.name === 'core/freeform').length,
      names: [...new Set(all.map((b) => b.name))],
      mxt: all.filter((b) => b.name.startsWith('mxt/')).length,
    };
  });
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  const text = await canvas.locator('body').innerText();
  const raw = [...new Set(text.match(/\[mxt_[a-z_]+[^\]]*\]/g) || [])];
  const cssOk = await canvas.locator('body').evaluate(() => ({ font: getComputedStyle(document.querySelector('.mxt-site, .wp-block-mxt-hero, h1') || document.body).fontFamily.slice(0, 40), sheets: document.styleSheets.length }));
  const rawBlocks = await canvas.locator('body').evaluate(() => { const o = {}; const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT); let n; while ((n = w.nextNode())) { const m = n.textContent.match(/\[mxt_[a-z_]+[^\]]*\]/g); if (m) { const b = n.parentElement.closest('[data-type]'); const k = (b ? b.getAttribute('data-type') : '?') + ' <' + n.parentElement.tagName.toLowerCase() + '>'; o[k] = (o[k] || []).concat(m); } } return o; });
  const warn = await page.locator('.block-editor-warning').count();
  // chụp toàn trang: cuộn canvas
  
  const h = await canvas.locator('body').evaluate(() => document.documentElement.scrollHeight);
  const step = 800; let i = 1;
  for (let y = step; y < Math.min(h, 4800); y += step) {
    await canvas.locator('body').evaluate((_, yy) => window.scrollTo(0, yy), y);
    await page.waitForTimeout(500);
    
  }
  result[name] = { rawBlocks, info: { total: info.total, invalid: info.invalid }, raw, cssOk, warn, errors: [...errors], canvasHeight: h };
}
fs.writeFileSync(path.join(OUT, 'editor1b.json'), JSON.stringify(result, null, 1));
console.log(JSON.stringify(result, null, 1));
await browser.close();
