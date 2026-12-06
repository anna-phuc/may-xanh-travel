// may-xanh-travel – QC-BACKEND vòng 3, phần 2: gõ trực tiếp, MediaUpload, link nút, thêm/xóa mục lặp, thanh bên bản tin, trình chèn. KHÔNG lưu.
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
const open = async (id) => {
  await page.goto(`${BASE}/wp-admin/post.php?post=${id}&action=edit`, { waitUntil: 'load' });
  await page.waitForFunction(() => window.wp?.data?.select('core/block-editor')?.getBlocks().length > 0 && document.querySelector('iframe[name="editor-canvas"]'), null, { timeout: 60000 });
  await page.evaluate(() => { try { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); } catch (e) {} });
  await page.waitForTimeout(3000);
};
const blocks = () => page.evaluate(() => { const all = []; const walk = (l) => l.forEach((b) => { all.push({ name: b.name, id: b.clientId, a: b.attributes }); walk(b.innerBlocks); }); walk(wp.data.select('core/block-editor').getBlocks()); return all; });
const count = async (n) => (await blocks()).filter((b) => b.name === n).length;

await open(99);
const root = page.frameLocator('iframe[name="editor-canvas"]');

// Gõ trực tiếp vào chữ trên canvas cho từng loại khối
const typeIn = async (label, blockName, selector, attr) => {
  await step('type:' + label, async () => {
    const before = (await blocks()).find((b) => b.name === blockName);
    const loc = root.locator(`[data-type="${blockName}"]`).first().locator(selector).first();
    await loc.scrollIntoViewIfNeeded();
    await loc.click();
    await page.keyboard.press('End');
    await page.keyboard.type(' QCR3', { delay: 15 });
    await page.waitForTimeout(300);
    const after = (await blocks()).find((b) => b.name === blockName);
    return { attr, ok: String(after.a[attr]).includes('QCR3') && !String(before.a[attr]).includes('QCR3') };
  });
};
await typeIn('hero.heading', 'mxt/hero', 'h1', 'heading');
await typeIn('hero.lead', 'mxt/hero', 'p.mxt-lead', 'lead');
await typeIn('hero-chip', 'mxt/hero-chip', '[contenteditable="true"]', 'label');
await typeIn('promos.heading', 'mxt/promos', '.mxt-section-head h2', 'heading');
await typeIn('promo-card.title', 'mxt/promo-card', 'h3, h2', 'title');
await typeIn('why.heading', 'mxt/why', '.mxt-section-head h2', 'heading');
await typeIn('why-item', 'mxt/why-item', '[contenteditable="true"]', 'title');
await typeIn('reviews.heading', 'mxt/reviews', '.mxt-section-head h2', 'heading');
await typeIn('review.quote', 'mxt/review', '[contenteditable="true"]', 'quote');
await typeIn('faq.heading', 'mxt/faq', '.mxt-section-head h2', 'heading');
await typeIn('faq-item.answer', 'mxt/faq-item', 'p.mxt-faq-a', 'answer');
await typeIn('faq-item.question', 'mxt/faq-item', 'summary [contenteditable="true"]', 'question');
await page.screenshot({ path: path.join(OUT, 'typed.png') });

// Thay ảnh hero bằng MediaUpload
await step('heroMedia', async () => {
  const b = root.locator('[data-type="mxt/hero"]').first();
  await b.scrollIntoViewIfNeeded();
  await b.locator('.mxt-hero-media').click({ position: { x: 5, y: 5 } });
  const before = (await blocks()).find((x) => x.name === 'mxt/hero').a;
  const tbtn = page.locator('.block-editor-block-toolbar button, .block-editor-block-contextual-toolbar button').filter({ hasText: /replace|thay|đổi|ảnh|image/i }).first();
  const toolbarTexts = await page.locator('.block-editor-block-toolbar button').allInnerTexts();
  const ariaTexts = await page.locator('.block-editor-block-toolbar button').evaluateAll((l) => l.map((x) => x.getAttribute('aria-label')));
  await page.screenshot({ path: path.join(OUT, 'hero-selected.png') });
  if (!(await tbtn.count())) return { noToolbarReplace: true, toolbarTexts, ariaTexts, attrs: before };
  await tbtn.click();
  const lib = page.getByRole('menuitem', { name: /thư viện|media library|open media/i }).first();
  if (await lib.count()) await lib.click();
  await page.locator('.media-modal').waitFor({ timeout: 20000 });
  await page.waitForSelector('.media-modal li.attachment');
  const items = page.locator('.media-modal li.attachment');
  const n = await items.count();
  await items.nth(Math.min(3, n - 1)).click();
  await page.screenshot({ path: path.join(OUT, 'media-modal.png') });
  await page.locator('.media-modal .media-button-select').first().click();
  await page.waitForTimeout(1500);
  const after = (await blocks()).find((x) => x.name === 'mxt/hero').a;
  await page.screenshot({ path: path.join(OUT, 'hero-image-replaced.png') });
  const keys = Object.keys(after).filter((k) => /image|img|media/i.test(k));
  return { attachments: n, changed: keys.filter((k) => JSON.stringify(before[k]) !== JSON.stringify(after[k])), toolbarTexts };
});

// Thêm / xóa mục lặp
const addDel = async (label, parentName, childName) => {
  await step('addDel:' + label, async () => {
    const b0 = await count(childName);
    const parent = root.locator(`[data-type="${parentName}"]`).first();
    await parent.scrollIntoViewIfNeeded();
    await parent.click({ position: { x: 3, y: 3 } });
    const app = parent.locator('button.block-editor-button-block-appender, .block-list-appender button, button[aria-label*="Thêm khối"], button[aria-label*="Add block"]').last();
    const hasAppender = await app.count();
    if (hasAppender) {
      await app.click();
      await page.waitForTimeout(500);
      const item = page.locator('.block-editor-inserter__menu .block-editor-block-types-list__item').first();
      if (await item.count()) await item.click();
      else await page.keyboard.press('Enter');
    }
    await page.waitForTimeout(700);
    const added = await count(childName);
    await page.screenshot({ path: path.join(OUT, `add-${label}.png`) });
    const child = root.locator(`[data-type="${childName}"]`).last();
    await child.scrollIntoViewIfNeeded();
    await child.click({ position: { x: 3, y: 3 } });
    // chọn khối cha-con: dùng nút "Tùy chọn"
    const opt = page.locator('.block-editor-block-toolbar button[aria-label="Tùy chọn"], .block-editor-block-toolbar button[aria-label="Options"]').first();
    await opt.click();
    await page.getByRole('menuitem', { name: /Xóa|Delete|Remove/ }).first().click();
    await page.waitForTimeout(700);
    const removed = await count(childName);
    return { b0, hasAppender, added, afterDelete: removed };
  });
};
await addDel('faq', 'mxt/faq', 'mxt/faq-item');
await addDel('promo', 'mxt/promos', 'mxt/promo-card');
await addDel('review', 'mxt/reviews', 'mxt/review');

// Link nút: promo-card hoặc hero-chip / nút trong card
await step('linkButton', async () => {
  const card = root.locator('[data-type="mxt/promo-card"]').first();
  await card.scrollIntoViewIfNeeded();
  const btnInfo = await card.locator('a, .wp-block-button, [class*="more"]').evaluateAll((l) => l.map((x) => x.className + '|' + x.tagName));
  await card.click({ position: { x: 3, y: 3 } });
  const labels = await page.locator('.block-editor-block-toolbar button').evaluateAll((l) => l.map((x) => x.getAttribute('aria-label') || x.innerText));
  const linkBtn = page.locator('.block-editor-block-toolbar button').filter({ has: page.locator('svg') }).locator('xpath=.').and(page.locator('[aria-label*="iên kết"], [aria-label*="ink"]')).first();
  let res = { btnInfo, labels };
  if (await linkBtn.count()) {
    await linkBtn.click();
    const inp = page.locator('.block-editor-link-control input[type="text"], .block-editor-url-input input').first();
    await inp.waitFor({ timeout: 5000 });
    const old = await inp.inputValue();
    await inp.fill('/qcr3-link/');
    await page.keyboard.press('Enter');
    await page.waitForTimeout(500);
    const a = (await blocks()).find((b) => b.name === 'mxt/promo-card').a;
    res = { ...res, old, attrs: Object.entries(a).filter(([k]) => /url|link|href/i.test(k)) };
    await page.screenshot({ path: path.join(OUT, 'link-control.png') });
  } else res.noLinkBtn = true;
  return res;
});

// Dải bản tin: thanh bên có link tới Cài đặt website
await step('newsletterSidebar', async () => {
  const b = root.locator('[data-type="mxt/newsletter"]').first();
  await b.scrollIntoViewIfNeeded();
  await b.click({ position: { x: 3, y: 3 } });
  await page.waitForTimeout(500);
  const sb = page.locator('.interface-complementary-area');
  if (!(await sb.count())) { await page.locator('button[aria-label="Settings"], button[aria-label="Cài đặt"]').first().click(); }
  await page.locator('.block-editor-block-inspector').first().waitFor({ timeout: 5000 });
  const links = await page.locator('.block-editor-block-inspector a, .mxt-ed-notice a, .interface-complementary-area a').evaluateAll((l) => l.map((x) => [x.innerText, x.getAttribute('href')]));
  const canvasLinks = await b.locator('a').evaluateAll((l) => l.map((x) => [x.innerText, x.getAttribute('href')]));
  await page.screenshot({ path: path.join(OUT, 'newsletter-sidebar.png') });
  return { links, canvasLinks };
});

// Trình chèn
await step('inserter', async () => {
  await page.locator('button[aria-label="Thêm khối"], button[aria-label="Toggle block inserter"], button[aria-label="Chuyển đổi trình chèn khối"], .editor-document-tools__inserter-toggle').first().click();
  await page.locator('.block-editor-inserter__menu').waitFor();
  await page.waitForTimeout(500);
  const cats = await page.locator('.block-editor-inserter__panel-title').allInnerTexts();
  const blocksTab = await page.locator('.block-editor-inserter__block-list').count();
  // tab Mẫu
  const tabs = await page.locator('.block-editor-inserter__tabs [role="tab"]').allInnerTexts();
  await page.screenshot({ path: path.join(OUT, 'inserter-blocks.png') });
  const patTab = page.locator('.block-editor-inserter__tabs [role="tab"]').filter({ hasText: /Mẫu|Pattern/i }).first();
  let patCats = [];
  if (await patTab.count()) {
    await patTab.click(); await page.waitForTimeout(800);
    patCats = await page.locator('.block-editor-inserter__patterns-category, .block-editor-block-patterns-explorer__sidebar__categories-list__item, .block-editor-inserter__panel-content button').allInnerTexts();
    await page.screenshot({ path: path.join(OUT, 'inserter-patterns.png') });
  }
  const patNames = await page.evaluate(() => wp.data.select('core/block-editor').getSettings().__experimentalBlockPatterns?.map((p) => p.name) || wp.data.select('core/block-editor').getSettings().blockPatterns?.map((p) => p.name) || []);
  const mxtPatterns = await page.evaluate(async () => {
    const r = await fetch('/wp-json/wp/v2/block-patterns/patterns', { headers: { 'X-WP-Nonce': wpApiSettings.nonce } }).then((x) => x.json()).catch(() => []);
    return Array.isArray(r) ? r.filter((p) => /mxt|Mây Xanh/i.test(p.name + JSON.stringify(p.categories))).map((p) => p.name) : 'rest-err';
  });
  const cats2 = await page.evaluate(() => wp.blocks.getCategories().map((c) => c.slug + ':' + c.title));
  const mxtBlocks = await page.evaluate(() => wp.blocks.getBlockTypes().filter((b) => b.category === 'mxt').map((b) => b.name + (b.parent ? '(child)' : '')));
  return { cats, tabs, patCats, patNamesMxt: patNames.filter((n) => /mxt/i.test(n)), mxtPatterns, cats2, mxtBlocks };
});

out.consoleErrors = errors;
fs.writeFileSync(path.join(OUT, 'editor2.json'), JSON.stringify(out, null, 1));
console.log(JSON.stringify(out, null, 1));
await browser.close();
