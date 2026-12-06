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
await root.locator('[data-type="mxt/hero"]').first().scrollIntoViewIfNeeded();
await select('mxt/hero');
await page.locator('.block-editor-block-toolbar button').filter({ hasText: /Thay ảnh/ }).first().click();
await page.waitForTimeout(800);
r.menu = await page.locator('.components-popover [role="menuitem"], .components-popover button').allInnerTexts();
await page.screenshot({ path: path.join(OUT, 'dbg-replace-menu.png') });
const lib = page.getByRole('menuitem', { name: /tập tin|thư viện/i }).first();
r.libItems = await lib.count();
if (r.libItems) { await lib.click(); await page.waitForTimeout(2500); }
r.modal = await page.locator('.media-modal:visible').count();
await page.screenshot({ path: path.join(OUT, 'dbg-after-lib.png') });
if (r.modal) {
  await page.screenshot({ path: path.join(OUT, 'dbg-modal.png') });
  await page.locator('.media-modal .media-menu-item', { hasText: /Tất cả tập tin/ }).click().catch(() => {});
  await page.waitForSelector('.media-modal li.attachment', { timeout: 15000 }).catch(() => {});
  const items = page.locator('.media-modal li.attachment');
  r.n = await items.count();
  await items.nth(Math.min(4, r.n - 1)).click();
  await page.screenshot({ path: path.join(OUT, 'media-modal.png') });
  await page.locator('.media-modal .media-button-select').first().click();
  await page.waitForTimeout(1500);
  r.after = await page.evaluate(() => { const all = []; const walk = (l) => l.forEach((b) => { all.push(b); walk(b.innerBlocks); }); walk(wp.data.select('core/block-editor').getBlocks()); const h = all.find((b) => b.name === 'mxt/hero').attributes; return { id: h.imageId, url: h.imageUrl && h.imageUrl.split('/').pop() }; });
  await root.locator('[data-type="mxt/hero"]').first().scrollIntoViewIfNeeded();
  await page.screenshot({ path: path.join(OUT, 'hero-image-replaced.png') });
}
// liên kết
await root.locator('[data-type="mxt/promo-card"]').first().scrollIntoViewIfNeeded();
await select('mxt/promo-card');
await page.locator('.block-editor-block-toolbar button[aria-label="Liên kết của thẻ"]').click();
await page.waitForTimeout(1500);
const ed = page.locator('.components-popover button[aria-label="Sửa liên kết"], .components-popover button[aria-label="Chỉnh sửa"], .components-popover button[aria-label="Edit"]').first();
r.popBtns0 = await page.locator('.components-popover button').evaluateAll((l) => l.map((x) => x.getAttribute('aria-label') || x.innerText)); r.editBtn = await ed.count();
if (r.editBtn) { await ed.click(); await page.waitForTimeout(800); const inp = page.locator('.block-editor-link-control input').first(); await inp.fill('/qcr3-link/'); await page.screenshot({ path: path.join(OUT, 'link-control.png') }); await page.keyboard.press('Enter'); await page.waitForTimeout(700); r.linkAttr = await page.evaluate(() => { const all = []; const walk = (l) => l.forEach((b) => { all.push(b); walk(b.innerBlocks); }); walk(wp.data.select('core/block-editor').getBlocks()); return Object.entries(all.find((b) => b.name === 'mxt/promo-card').attributes).filter(([k]) => /url|link|href/i.test(k)); }); }
r.popoverInputs = await page.locator('.components-popover input, .components-popover [contenteditable]').evaluateAll((l) => l.map((x) => x.tagName + '.' + x.className + '|' + (x.getAttribute('placeholder') || x.getAttribute('aria-label') || '')));
r.popoverText = (await page.locator('.components-popover').allInnerTexts()).join(' // ').slice(0, 300);
await page.screenshot({ path: path.join(OUT, 'dbg-link.png') });
console.log(JSON.stringify(r, null, 1));
await browser.close();
