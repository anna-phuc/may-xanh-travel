// may-xanh-travel – QC-BACKEND vòng 3, phần 5: chẩn đoán menu "Thay ảnh" và popover liên kết. KHÔNG lưu.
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
let browser;
try { browser = await chromium.launch({ channel: 'chrome' }); } catch { browser = await chromium.launch(); }
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
await cookieLogin(ctx, 'may-xanh-travel');
const page = await ctx.newPage();
page.on('dialog', (d) => d.dismiss());
await page.goto(`${BASE}/wp-admin/post.php?post=99&action=edit`, { waitUntil: 'load' });
await page.waitForFunction(() => window.wp?.data?.select('core/block-editor')?.getBlocks().length > 0 && document.querySelector('iframe[name="editor-canvas"]'), null, { timeout: 60000 });
await page.evaluate(() => { try { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); } catch (e) {} });
await page.waitForTimeout(3000);
const root = page.frameLocator('iframe[name="editor-canvas"]');
const select = async (name, idx = 0) => { await page.evaluate(([n, i]) => { const all = []; const walk = (l) => l.forEach((b) => { all.push(b); walk(b.innerBlocks); }); walk(wp.data.select('core/block-editor').getBlocks()); wp.data.dispatch('core/block-editor').selectBlock(all.filter((b) => b.name === n)[i].clientId); }, [name, idx]); await page.waitForTimeout(600); };
const r = {};
for (const id of [99, 123]) {
  if (id !== 99) { await page.goto(`${BASE}/wp-admin/post.php?post=${id}&action=edit`, { waitUntil: 'load' }); await page.waitForFunction(() => document.querySelector('iframe[name="editor-canvas"]') && wp.data.select('core/block-editor').getBlocks().length > 0); await page.waitForTimeout(3000); }
  r[id] = await root.locator('img.mxt-ed-pick').evaluateAll((l) => l.map((img) => { const b = img.getBoundingClientRect(); const hit = img.ownerDocument.elementFromPoint(b.left + b.width / 2, Math.min(b.top + b.height / 2, innerHeight - 5)); return [img.closest('[data-type]')?.getAttribute('data-type'), hit === img || img.contains(hit) ? 'clickable' : 'covered by ' + hit.tagName + '.' + String(hit.className).slice(0, 40), getComputedStyle(img).pointerEvents]; }));
}
console.log(JSON.stringify(r));
await browser.close();
