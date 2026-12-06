// may-xanh-travel – QC-BACKEND vòng 3, phần 3: chip, ảnh hero, thêm/xóa mục lặp (sửa kịch bản phần 2), link nút. KHÔNG lưu.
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
const errors = [];
page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text().slice(0, 200)); });
page.on('pageerror', (e) => errors.push('pageerror ' + e.message.slice(0, 200)));
page.on('dialog', (d) => d.dismiss());
const out = {};
const step = async (name, fn) => { try { out[name] = await fn(); } catch (e) { out[name] = 'ERR ' + e.message.split('\n')[0].slice(0, 300); } };
await page.goto(`${BASE}/wp-admin/post.php?post=99&action=edit`, { waitUntil: 'load' });
await page.waitForFunction(() => window.wp?.data?.select('core/block-editor')?.getBlocks().length > 0 && document.querySelector('iframe[name="editor-canvas"]'), null, { timeout: 60000 });
await page.evaluate(() => { try { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); } catch (e) {} });
await page.waitForTimeout(3000);
const blocks = () => page.evaluate(() => { const all = []; const walk = (l) => l.forEach((b) => { all.push({ name: b.name, id: b.clientId, a: b.attributes }); walk(b.innerBlocks); }); walk(wp.data.select('core/block-editor').getBlocks()); return all; });
const count = async (n) => (await blocks()).filter((b) => b.name === n).length;
const root = page.frameLocator('iframe[name="editor-canvas"]');

await step('chipType', async () => {
  const loc = root.locator('[data-type="mxt/hero-chip"]').first().locator('[contenteditable="true"]').first();
  await loc.scrollIntoViewIfNeeded(); await loc.click(); await page.keyboard.press('End'); await page.keyboard.type(' QCR3', { delay: 15 });
  const a = (await blocks()).find((b) => b.name === 'mxt/hero-chip').a;
  return String(a.text).includes('QCR3');
});

await step('heroMedia', async () => {
  const b = root.locator('[data-type="mxt/hero"]').first();
  await b.scrollIntoViewIfNeeded();
  const before = (await blocks()).find((x) => x.name === 'mxt/hero').a;
  // 1) bấm thẳng vào ảnh (MediaUpload)
  await b.locator('img.mxt-ed-pick').first().click();
  const modal1 = await page.locator('.media-modal').waitFor({ timeout: 15000 }).then(() => true).catch(() => false);
  let how = 'click-image';
  if (!modal1) {
    how = 'toolbar';
    await page.locator('.block-editor-block-toolbar button').filter({ hasText: /Thay ảnh/ }).first().click();
    const lib = page.getByRole('menuitem', { name: /thư viện/i }).first();
    if (await lib.count()) await lib.click();
    await page.locator('.media-modal').waitFor({ timeout: 15000 });
  }
  await page.waitForSelector('.media-modal li.attachment');
  const items = page.locator('.media-modal li.attachment');
  const n = await items.count();
  await items.nth(Math.min(4, n - 1)).click();
  await page.screenshot({ path: path.join(OUT, 'media-modal.png') });
  await page.locator('.media-modal .media-button-select').first().click();
  await page.waitForTimeout(1500);
  const after = (await blocks()).find((x) => x.name === 'mxt/hero').a;
  await b.scrollIntoViewIfNeeded();
  await page.screenshot({ path: path.join(OUT, 'hero-image-replaced.png') });
  const keys = Object.keys(after).filter((k) => /image/i.test(k));
  return { how, attachments: n, changed: keys.filter((k) => JSON.stringify(before[k]) !== JSON.stringify(after[k])), srcDom: (await b.locator('img.mxt-ed-pick').first().getAttribute('src')).split('/').pop() };
});

// thêm/xóa: dùng nút "+" của lưới (ChildGrid), xóa qua Tùy chọn → Xóa
const addDel = async (label, parentName, childName) => {
  await step('addDel:' + label, async () => {
    const parent = root.locator(`[data-type="${parentName}"]`).first();
    await parent.scrollIntoViewIfNeeded();
    const b0 = await count(childName);
    const app = parent.locator('button.block-editor-button-block-appender').last();
    const hasAppender = await app.count();
    await app.scrollIntoViewIfNeeded();
    await app.click({ timeout: 8000 });
    await page.waitForTimeout(600);
    const popover = page.locator('.block-editor-inserter__menu');
    if (await popover.count()) { const it = popover.locator('.block-editor-block-types-list__item').first(); if (await it.count()) await it.click(); }
    await page.waitForTimeout(800);
    const added = await count(childName);
    await page.screenshot({ path: path.join(OUT, `add-${label}.png`) });
    // chọn con vừa thêm qua store rồi dùng toolbar
    const ids = (await blocks()).filter((b) => b.name === childName).map((b) => b.id);
    await page.evaluate((id) => wp.data.dispatch('core/block-editor').selectBlock(id), ids[ids.length - 1]);
    await page.waitForTimeout(500);
    await page.locator('.block-editor-block-toolbar button[aria-label="Tùy chọn"]').first().click();
    const items = await page.getByRole('menuitem').allInnerTexts();
    await page.getByRole('menuitem', { name: /^Xóa/ }).first().click();
    await page.waitForTimeout(800);
    return { b0, hasAppender, added, afterDelete: await count(childName), menu: items.slice(0, 12) };
  });
};
await addDel('faq', 'mxt/faq', 'mxt/faq-item');
await addDel('promo', 'mxt/promos', 'mxt/promo-card');
await addDel('review', 'mxt/reviews', 'mxt/review');

await step('linkButton', async () => {
  const card = root.locator('[data-type="mxt/promo-card"]').first();
  await card.scrollIntoViewIfNeeded();
  const id = (await blocks()).find((b) => b.name === 'mxt/promo-card').id;
  await page.evaluate((i) => wp.data.dispatch('core/block-editor').selectBlock(i), id);
  await page.waitForTimeout(500);
  const before = (await blocks()).find((b) => b.id === id).a;
  await page.locator('.block-editor-block-toolbar button[aria-label="Liên kết của thẻ"]').click();
  await page.screenshot({ path: path.join(OUT, 'link-control.png') });
  const inp = page.locator('.components-popover input[type="text"], .components-popover input[role="combobox"], .block-editor-link-control input').first();
  await inp.waitFor({ timeout: 6000 });
  await inp.fill('/qcr3-link/');
  await page.keyboard.press('Enter');
  await page.waitForTimeout(600);
  const after = (await blocks()).find((b) => b.id === id).a;
  return { before: Object.entries(before).filter(([k]) => /url|link|href/i.test(k)), after: Object.entries(after).filter(([k]) => /url|link|href/i.test(k)) };
});

out.consoleErrors = errors;
fs.writeFileSync(path.join(OUT, 'editor3.json'), JSON.stringify(out, null, 1));
console.log(JSON.stringify(out, null, 1));
await browser.close();
