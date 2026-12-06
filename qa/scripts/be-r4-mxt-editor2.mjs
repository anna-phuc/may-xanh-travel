// may-xanh-travel – QC-BACKEND vòng 4, phần 2: bấm ảnh mở Thư viện, Tab+Enter, nút Thay ảnh, panel thanh bên 5 khối,
// thêm/xóa FAQ-thẻ-nhận xét, gõ trực tiếp 13 ô. KHÔNG lưu.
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
let browser;
try { browser = await chromium.launch({ channel: 'chrome' }); } catch { browser = await chromium.launch(); }
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
await cookieLogin(ctx, 'may-xanh-travel');
const page = await ctx.newPage();
let errors = [];
page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text().slice(0, 220)); });
page.on('pageerror', (e) => errors.push('pageerror[' + phase + '] ' + e.message.slice(0, 220) + ' @ ' + String(e.stack).split('\n').slice(1, 3).join('|').slice(0, 300)));
page.on('dialog', (d) => (d.type() === 'beforeunload' ? d.accept() : d.dismiss()));
const out = {}; let phase = 'init';
const cv = () => page.frameLocator('iframe[name="editor-canvas"]');
const shot = (n) => page.screenshot({ path: path.join(OUT, n + '.png') });
const step = async (k, fn) => { phase = k; try { out[k] = await fn(); } catch (e) { out[k] = 'ERR ' + String(e.message).split('\n')[0].slice(0, 250); } };
const blocks = () => page.evaluate(() => { const all = []; const walk = (l) => l.forEach((b) => { all.push({ name: b.name, id: b.clientId, a: b.attributes }); walk(b.innerBlocks); }); walk(wp.data.select('core/block-editor').getBlocks()); return all; });
const count = async (n) => (await blocks()).filter((b) => b.name === n).length;
async function open(id) {
  errors = [];
  await page.goto(`${BASE}/wp-admin/post.php?post=${id}&action=edit`, { waitUntil: 'load' });
  await page.waitForFunction(() => window.wp?.data?.select('core/block-editor')?.getBlocks().length > 0 && document.querySelector('iframe[name="editor-canvas"]'), null, { timeout: 60000 });
  await page.evaluate(() => {
    try { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); } catch (e) {}
    try { wp.data.dispatch('core/editor').updateEditorSettings({ autosaveInterval: 100000, localAutosaveInterval: 100000 }); } catch (e) {}
  });
  await page.waitForTimeout(3000);
}
const closeModal = async () => { await page.keyboard.press('Escape'); await page.locator('.media-modal').waitFor({ state: 'hidden', timeout: 10000 }); };

await open(99);
let root = cv();

// --- 3. Bấm ảnh
await step('heroClick', async () => {
  const img = root.locator('[data-type="mxt/hero"] .mxt-hero-media img').first();
  await img.scrollIntoViewIfNeeded();
  const aria = await root.locator('[data-type="mxt/hero"] button.mxt-ed-pick').first().getAttribute('aria-label');
  await img.click();
  await page.locator('.media-modal').waitFor({ state: 'visible', timeout: 15000 });
  await shot('hero-click-media');
  await closeModal();
  return { opened: true, aria };
});
await step('heroKeyboard', async () => {
  await page.evaluate(() => wp.data.dispatch('core/block-editor').clearSelectedBlock());
  const btn = root.locator('[data-type="mxt/hero"] button.mxt-ed-pick').first();
  await btn.scrollIntoViewIfNeeded();
  // Tab thật: focus vào phần tử trước nút rồi nhấn Tab cho tới khi tới nút (tối đa 15 lần)
  const tabbable = await btn.evaluate((n) => n.tabIndex);
  await btn.focus();
  await page.keyboard.press('Shift+Tab');
  let reached = false;
  for (let i = 0; i < 15 && !reached; i++) {
    await page.keyboard.press('Tab');
    reached = await page.evaluate(() => { const d = document.querySelector('iframe[name="editor-canvas"]').contentDocument; return !!(d.activeElement && d.activeElement.classList.contains('mxt-ed-pick') && d.activeElement.closest('[data-type="mxt/hero"]')); });
  }
  await page.keyboard.press('Enter');
  await page.locator('.media-modal').waitFor({ state: 'visible', timeout: 15000 });
  await closeModal();
  return { opened: true, tabbable, reachedByTab: reached };
});
await step('promoClick', async () => {
  const img = root.locator('[data-type="mxt/promo-card"] .mxt-zoom img').first();
  await img.scrollIntoViewIfNeeded();
  await img.click();
  await page.locator('.media-modal').waitFor({ state: 'visible', timeout: 15000 });
  await shot('promo-click-media');
  await closeModal();
  return { opened: true };
});
await step('replaceToolbar', async () => {
  const id = (await blocks()).find((b) => b.name === 'mxt/hero').id;
  await page.evaluate((i) => wp.data.dispatch('core/block-editor').selectBlock(i), id);
  await page.waitForTimeout(500);
  const heroBtn = page.locator('.block-editor-block-toolbar button').filter({ hasText: /Thay ảnh/ });
  const heroN = await heroBtn.count();
  const pid = (await blocks()).find((b) => b.name === 'mxt/promo-card').id;
  await page.evaluate((i) => wp.data.dispatch('core/block-editor').selectBlock(i), pid);
  await page.waitForTimeout(500);
  const promoN = await page.locator('.block-editor-block-toolbar button').filter({ hasText: /Thay ảnh/ }).count();
  await shot('toolbar-replace');
  return { hero: heroN, promo: promoN };
});

// --- 5. gõ 13 ô
const typeIn = async (label, blockName, selector, attr) => {
  await step('type:' + label, async () => {
    const before = (await blocks()).find((b) => b.name === blockName);
    const loc = root.locator(`[data-type="${blockName}"]`).first().locator(selector).first();
    await loc.scrollIntoViewIfNeeded();
    await loc.click();
    await page.keyboard.press('End');
    await page.keyboard.type(' QCR4', { delay: 15 });
    await page.waitForTimeout(300);
    const after = (await blocks()).find((b) => b.name === blockName);
    return { attr, ok: String(after.a[attr]).includes('QCR4') && !String(before.a[attr]).includes('QCR4') };
  });
};
await typeIn('hero.heading', 'mxt/hero', 'h1', 'heading');
await typeIn('hero.lead', 'mxt/hero', 'p.mxt-lead', 'lead');
await typeIn('hero-chip', 'mxt/hero-chip', '[contenteditable="true"]', 'text');
await typeIn('promos.heading', 'mxt/promos', '.mxt-section-head h2', 'heading');
await typeIn('promo-card.title', 'mxt/promo-card', 'h3, h2', 'title');
await typeIn('why.heading', 'mxt/why', '.mxt-section-head h2', 'heading');
await typeIn('why-item', 'mxt/why-item', '[contenteditable="true"]', 'title');
await typeIn('reviews.heading', 'mxt/reviews', '.mxt-section-head h2', 'heading');
await typeIn('review.quote', 'mxt/review', '[contenteditable="true"]', 'quote');
await typeIn('faq.heading', 'mxt/faq', '.mxt-section-head h2', 'heading');
await typeIn('faq-item.answer', 'mxt/faq-item', 'p.mxt-faq-a', 'answer');
await typeIn('faq-item.question', 'mxt/faq-item', 'summary [contenteditable="true"]', 'question');
await shot('typed');
out.typedErrors = [...errors];

// --- 5. thêm/xóa (trang mới mở lại để sạch)
await open(99);
root = cv();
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
    await shot('add-' + label);
    const ids = (await blocks()).filter((b) => b.name === childName).map((b) => b.id);
    await page.evaluate((id) => wp.data.dispatch('core/block-editor').selectBlock(id), ids[ids.length - 1]);
    await page.waitForTimeout(500);
    await page.locator('.block-editor-block-toolbar button[aria-label="Tùy chọn"]').first().click();
    await page.getByRole('menuitem', { name: /^Xóa/ }).first().click();
    await page.waitForTimeout(800);
    const invalid = (await page.evaluate(() => { const r = []; const w = (l) => l.forEach((b) => { if (!b.isValid) r.push(b.name); w(b.innerBlocks); }); w(wp.data.select('core/block-editor').getBlocks()); return r; }));
    return { b0, hasAppender, added, afterDelete: await count(childName), invalid };
  });
};
await addDel('faq', 'mxt/faq', 'mxt/faq-item');
await addDel('promo', 'mxt/promos', 'mxt/promo-card');
await addDel('review', 'mxt/reviews', 'mxt/review');
out.addDelErrors = [...errors];

// --- 4. thanh bên 5 khối
const panelCheck = async (label, name) => {
  await step('panel:' + label, async () => {
    let id = (await blocks()).find((b) => b.name === name)?.id;
    let inserted = false;
    if (!id) {
      id = await page.evaluate((n) => { const b = wp.blocks.createBlock(n); wp.data.dispatch('core/block-editor').insertBlocks(b); return b.clientId; }, name);
      inserted = true;
    }
    await page.evaluate((i) => { wp.data.dispatch('core/block-editor').selectBlock(i); }, id);
    await page.evaluate(() => { try { wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/block'); } catch (e) {} });
    await page.waitForTimeout(900);
    const panel = page.locator('.mxt-ed-settings-panel');
    await panel.first().waitFor({ state: 'visible', timeout: 10000 });
    const title = await page.locator('.interface-complementary-area .components-panel__body-title button').allInnerTexts();
    const link = panel.first().locator('a').first();
    const href = await link.getAttribute('href');
    const lt = (await link.innerText()).trim();
    await shot('panel-' + label);
    let navigated = null;
    if (label === 'newsletter') {
      const [pg] = await Promise.all([ctx.waitForEvent('page', { timeout: 10000 }), link.click()]);
      await pg.waitForLoadState('load');
      navigated = { url: pg.url(), title: await pg.title(), h1: await pg.locator('h1').first().innerText().catch(() => '') };
      await pg.close();
    }
    return { name, inserted, title: title.map((s) => s.trim()), href, linkText: lt, navigated, valid: await page.evaluate((i) => wp.data.select('core/block-editor').getBlock(i)?.isValid, id) };
  });
};
await open(99);
await panelCheck('newsletter', 'mxt/newsletter');
await panelCheck('newsletter-form', 'mxt/newsletter-form');
await open(118);
await panelCheck('contact', 'mxt/contact');
await panelCheck('contact-info', 'mxt/contact-info');
await panelCheck('contact-form', 'mxt/contact-form');
out.panelErrors = [...errors];
fs.writeFileSync(path.join(OUT, 'editor2.json'), JSON.stringify(out, null, 1));
console.log(JSON.stringify(out, null, 1));
await browser.close();
