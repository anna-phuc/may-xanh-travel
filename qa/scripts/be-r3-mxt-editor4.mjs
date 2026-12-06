// may-xanh-travel – QC-BACKEND vòng 3, phần 4: ảnh hero qua toolbar, FAQ "+"/xóa, liên kết thẻ. KHÔNG lưu.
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
const out = {};
const step = async (name, fn) => { try { out[name] = await fn(); } catch (e) { out[name] = 'ERR ' + e.message.split('\n').slice(0, 6).join(' | ').slice(0, 600); } };
await page.goto(`${BASE}/wp-admin/post.php?post=99&action=edit`, { waitUntil: 'load' });
await page.waitForFunction(() => window.wp?.data?.select('core/block-editor')?.getBlocks().length > 0 && document.querySelector('iframe[name="editor-canvas"]'), null, { timeout: 60000 });
await page.evaluate(() => { try { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); } catch (e) {} });
await page.waitForTimeout(3000);
const blocks = () => page.evaluate(() => { const all = []; const walk = (l) => l.forEach((b) => { all.push({ name: b.name, id: b.clientId, a: b.attributes }); walk(b.innerBlocks); }); walk(wp.data.select('core/block-editor').getBlocks()); return all; });
const count = async (n) => (await blocks()).filter((b) => b.name === n).length;
const select = async (name, idx = 0) => { const id = (await blocks()).filter((b) => b.name === name)[idx].id; await page.evaluate((i) => wp.data.dispatch('core/block-editor').selectBlock(i), id); await page.waitForTimeout(500); return id; };
const root = page.frameLocator('iframe[name="editor-canvas"]');

await step('heroMediaToolbar', async () => {
  const b = root.locator('[data-type="mxt/hero"]').first();
  await b.scrollIntoViewIfNeeded();
  const id = await select('mxt/hero');
  const before = (await blocks()).find((x) => x.id === id).a;
  await page.locator('.block-editor-block-toolbar button').filter({ hasText: /Thay ảnh/ }).first().click();
  const lib = page.getByRole('menuitem', { name: /thư viện/i }).first();
  if (await lib.count()) await lib.click();
  await page.locator('.media-modal').waitFor({ timeout: 15000 });
  await page.waitForSelector('.media-modal li.attachment');
  const items = page.locator('.media-modal li.attachment');
  const n = await items.count();
  await items.nth(Math.min(4, n - 1)).click();
  await page.screenshot({ path: path.join(OUT, 'media-modal.png') });
  await page.locator('.media-modal .media-button-select').first().click();
  await page.waitForTimeout(1500);
  const after = (await blocks()).find((x) => x.id === id).a;
  await b.scrollIntoViewIfNeeded();
  await page.screenshot({ path: path.join(OUT, 'hero-image-replaced.png') });
  return { attachments: n, changed: Object.keys(after).filter((k) => /image/i.test(k) && JSON.stringify(before[k]) !== JSON.stringify(after[k])) };
});

await step('heroImgClickIntercept', async () => {
  const b = root.locator('[data-type="mxt/hero"]').first();
  await b.scrollIntoViewIfNeeded();
  const info = await b.locator('img.mxt-ed-pick').first().evaluate((img) => {
    const r = img.getBoundingClientRect();
    const hit = img.ownerDocument.elementFromPoint(r.left + r.width / 2, r.top + Math.min(r.height / 2, 200));
    const media = img.closest('.mxt-hero-media');
    const cs = getComputedStyle(media, '::after'); const cb = getComputedStyle(media, '::before');
    return { hit: hit.tagName + '.' + hit.className, afterContent: cs.content, afterPE: cs.pointerEvents, afterPos: cs.position, beforeContent: cb.content, imgPE: getComputedStyle(img).pointerEvents, imgPos: getComputedStyle(img).position };
  });
  return info;
});

await step('faqAddDel', async () => {
  const parent = root.locator('[data-type="mxt/faq"]').first();
  await parent.scrollIntoViewIfNeeded();
  const b0 = await count('mxt/faq-item');
  const app = parent.locator('button.block-editor-button-block-appender').last();
  await app.click({ timeout: 8000 });
  await page.waitForTimeout(600);
  const it = page.locator('.block-editor-inserter__menu .block-editor-block-types-list__item').first();
  if (await it.count()) await it.click();
  await page.waitForTimeout(800);
  const added = await count('mxt/faq-item');
  await page.screenshot({ path: path.join(OUT, 'add-faq.png') });
  const idx = added - 1;
  await select('mxt/faq-item', idx);
  await page.locator('.block-editor-block-toolbar button[aria-label="Tùy chọn"]').first().click();
  await page.getByRole('menuitem', { name: /^Xóa/ }).first().click();
  await page.waitForTimeout(800);
  return { b0, added, afterDelete: await count('mxt/faq-item') };
});

await step('linkButton', async () => {
  const card = root.locator('[data-type="mxt/promo-card"]').first();
  await card.scrollIntoViewIfNeeded();
  const id = await select('mxt/promo-card');
  const keysOf = (a) => Object.entries(a).filter(([k]) => /url|link|href/i.test(k));
  const before = keysOf((await blocks()).find((b) => b.id === id).a);
  await page.locator('.block-editor-block-toolbar button[aria-label="Liên kết của thẻ"]').click();
  await page.waitForTimeout(1200);
  const inp = page.locator('.block-editor-link-control input').first();
  await inp.waitFor({ timeout: 6000 });
  await inp.fill('/qcr3-link/');
  await page.waitForTimeout(800);
  await page.screenshot({ path: path.join(OUT, 'link-control.png') });
  await page.keyboard.press('Enter');
  await page.waitForTimeout(600);
  return { before, after: keysOf((await blocks()).find((b) => b.id === id).a) };
});

fs.writeFileSync(path.join(OUT, 'editor4.json'), JSON.stringify(out, null, 1));
console.log(JSON.stringify(out, null, 1));
await browser.close();
