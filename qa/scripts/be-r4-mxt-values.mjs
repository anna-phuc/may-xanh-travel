// may-xanh-travel – QC vòng 4: đọc giá trị trên front (ẩn danh, URL thường) và trên canvas editor #99/#123. Không lưu.
// Dùng: node be-r4-mxt-values.mjs <tag>   → ghi be-r4/values-<tag>.json
import { createRequire } from 'node:module';
import path from 'node:path';
import fs from 'node:fs';
import { fileURLToPath } from 'node:url';
import { cookieLogin } from '../helpers/wp-cookie-login.mjs';
const require = createRequire(import.meta.url);
const __dirname = path.dirname(fileURLToPath(import.meta.url));
const { chromium } = require(path.join(__dirname, '..', 'node_modules', 'playwright-core'));
const BASE = 'http://localhost:8885';
const OUT = path.join(__dirname, '..', 'artifacts', 'may-xanh-travel', 'be-r4');
const TAG = process.argv[2] || 'x';
let browser;
try { browser = await chromium.launch({ channel: 'chrome' }); } catch { browser = await chromium.launch(); }
const res = { tag: TAG, front: {}, editor: {} };
// front ẩn danh
const anon = await browser.newContext({ viewport: { width: 1280, height: 900 } });
const fp = await anon.newPage();
for (const u of ['/', '/khuyen-mai/', '/dieu-kien-ve-hoan-huy/']) {
  await fp.goto(BASE + u, { waitUntil: 'load' });
  const t = await fp.locator('body').innerText();
  const c = (re) => (t.match(re) || []).length;
  res.front[u] = { hold: [...new Set(t.match(/Giữ chỗ \d+ phút|giữ chỗ \d+ phút|\d+ phút/g) || [])], tax: [...new Set(t.match(/\d{3}\.\d{3} ₫/g) || [])], pct: [...new Set(t.match(/\d+% giá vé/g) || [])], raw: c(/\[mxt_/g), baydi: [...new Set(t.match(/Giảm \d[\d.]* ₫|\d[\d.]* ₫ cho/g) || [])] };
}
await anon.close();
// editor
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
await cookieLogin(ctx, 'may-xanh-travel');
const page = await ctx.newPage();
page.on('dialog', (d) => d.accept());
for (const id of [99, 123, 124]) {
  await page.goto(`${BASE}/wp-admin/post.php?post=${id}&action=edit`, { waitUntil: 'load' });
  await page.waitForFunction(() => window.wp?.data?.select('core/block-editor')?.getBlocks().length > 0 && document.querySelector('iframe[name="editor-canvas"]'), null, { timeout: 60000 });
  await page.evaluate(() => { try { wp.data.dispatch('core/editor').updateEditorSettings({ autosaveInterval: 100000, localAutosaveInterval: 100000 }); } catch (e) {} });
  await page.waitForTimeout(3000);
  const toks = await page.frameLocator('iframe[name="editor-canvas"]').locator('body').evaluate(() => [...document.querySelectorAll('.mxt-token')].map((n) => n.dataset.mxtToken + (n.dataset.mxtCode ? ':' + n.dataset.mxtCode : '') + '=' + n.textContent));
  res.editor[id] = [...new Set(toks)];
}
fs.writeFileSync(path.join(OUT, `values-${TAG}.json`), JSON.stringify(res, null, 1));
console.log(JSON.stringify(res, null, 1));
await browser.close();
