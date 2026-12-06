// may-xanh-travel – QC-BACKEND vòng 4, phần 1: audit editor mọi trang có khối mxt/*, ô giá trị, chèn/xóa ô giá trị. KHÔNG lưu.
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
const EXPECT = process.argv[2] || '15 phút';
fs.mkdirSync(OUT, { recursive: true });
let browser;
try { browser = await chromium.launch({ channel: 'chrome' }); } catch { browser = await chromium.launch(); }
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
await cookieLogin(ctx, 'may-xanh-travel');
const page = await ctx.newPage();
let errors = [];
page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text().slice(0, 220)); });
page.on('pageerror', (e) => errors.push('pageerror ' + e.message.slice(0, 220)));
page.on('dialog', (d) => (d.type() === 'beforeunload' ? d.accept() : d.dismiss()));
const result = { expect: EXPECT, pages: {} };
const cv = () => page.frameLocator('iframe[name="editor-canvas"]');
const shot = (n) => page.screenshot({ path: path.join(OUT, n + '.png') });
const safe = async (k, fn) => { try { result[k] = await fn(); } catch (e) { result[k] = 'ERR ' + String(e.message).split('\n')[0].slice(0, 250); } };
const blocks = () => page.evaluate(() => { const all = []; const walk = (l) => l.forEach((b) => { all.push({ name: b.name, id: b.clientId, valid: b.isValid, a: b.attributes }); walk(b.innerBlocks); }); walk(wp.data.select('core/block-editor').getBlocks()); return all; });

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

const IDS = process.env.SKIP_AUDIT ? [] : [99, 123, 124, 133, 189, 127, 117, 118, 115, 103, 100, 101, 128, 130, 132];
for (const id of IDS) {
  try {
    await open(id);
    const bl = await blocks();
    const body = cv().locator('body');
    const text = await body.innerText();
    const raw = [...new Set(text.match(/\[mxt_[a-z_]+[^\]]*\]/g) || [])];
    const toks = await body.evaluate(() => [...document.querySelectorAll('.mxt-token')].map((n) => ({ t: n.dataset.mxtToken, text: n.textContent, bg: getComputedStyle(n).backgroundColor, bb: getComputedStyle(n).borderBottomStyle + '/' + getComputedStyle(n).textDecorationLine })));
    result.pages[id] = {
      total: bl.length, mxt: bl.filter((b) => b.name.startsWith('mxt/')).length, invalid: bl.filter((b) => !b.valid).map((b) => b.name),
      html: bl.filter((b) => ['core/html', 'core/freeform'].includes(b.name)).length,
      warn: await page.locator('.block-editor-warning').count(), raw, tokens: toks.length,
      tokTexts: [...new Set(toks.map((t) => t.t + '=' + t.text))], bgs: [...new Set(toks.map((t) => t.bg))], deco: [...new Set(toks.map((t) => t.bb))],
      holdOk: toks.filter((t) => t.t === 'hold').every((t) => t.text === EXPECT), errors: [...errors],
    };
  } catch (e) { result.pages[id] = 'ERR ' + String(e.message).split('\n')[0].slice(0, 200); }
}

// --- #99: tooltip, popover.
await open(99);
let canvas = cv();
await safe('tooltip', async () => {
  const tok = canvas.locator('[data-type="mxt/hero-chip"] .mxt-token').first();
  await tok.scrollIntoViewIfNeeded();
  await tok.hover();
  await page.waitForTimeout(300);
  const after = await tok.evaluate((n) => getComputedStyle(n, '::after').content + '|' + (n.getAttribute('title') || '') + '|' + (n.getAttribute('aria-label') || '') + '|' + (n.getAttribute('data-tip') || ''));
  await shot('token-hover');
  return { after };
});
await safe('popover', async () => {
  const tok = canvas.locator('[data-type="mxt/hero-chip"] .mxt-token').first();
  await tok.click();
  await page.waitForTimeout(600);
  const pop = page.locator('.mxt-token-pop');
  const visible = await pop.first().isVisible();
  const txt = visible ? (await pop.first().innerText()).replace(/\s+/g, ' ') : '';
  const hrefs = visible ? await pop.first().locator('a').evaluateAll((l) => l.map((a) => a.getAttribute('href') + '|' + a.textContent)) : [];
  const btns = await pop.first().locator('button').evaluateAll((l) => l.map((a) => a.getAttribute('aria-label') || a.textContent));
  await shot('token-popover');
  return { visible, txt, hrefs, btns };
});

// --- Chèn/xóa ô giá trị ở 4 ngữ cảnh (không lưu).
const insertRemove = async (label, id, selector, maxItemText, nth = 0) => {
  await safe('insert:' + label, async () => {
    await open(id);
    const c = cv();
    const target = c.locator(selector).nth(nth);
    await target.scrollIntoViewIfNeeded();
    await target.click();
    await page.keyboard.press('End');
    const getHtml = () => page.evaluate(() => JSON.stringify(wp.data.select('core/block-editor').getSelectedBlock()?.attributes || {}));
    const cnt = (h) => h.match(/data-mxt-token/g)?.length || 0;
    const before = cnt(await getHtml());
    const btn = page.locator('button[aria-label="Chèn giá trị từ Cài đặt website"]').first();
    const btnCount = await page.locator('button[aria-label="Chèn giá trị từ Cài đặt website"]').count();
    await btn.click();
    const items = (await page.locator('.components-dropdown-menu__menu [role="menuitem"]').allInnerTexts()).map((s) => s.replace(/\s+/g, ' '));
    await page.locator('[role="menuitem"]', { hasText: maxItemText }).first().click();
    await page.waitForTimeout(500);
    const inserted = cnt(await getHtml()) - before;
    const valid = await page.evaluate(() => wp.data.select('core/block-editor').getSelectedBlock()?.isValid);
    await shot('insert-' + label);
    // xóa: bấm vào ô vừa chèn trên canvas, End, Backspace tới khi số ô về như cũ
    await target.locator('.mxt-token').last().click();
    await page.keyboard.press('End');
    let n = cnt(await getHtml());
    for (let i = 0; i < 40 && n > before; i++) { await page.keyboard.press('Backspace'); n = cnt(await getHtml()); }
    const finalValid = await page.evaluate(() => wp.data.select('core/block-editor').getSelectedBlock()?.isValid);
    return { btnCount, items: items.slice(0, 10), inserted, validAfterInsert: valid, removedTo: n - before, validAfterRemove: finalValid, errors: [...errors] };
  });
};
await insertRemove('paragraph', 124, '[data-type="core/paragraph"]', 'Số khách tối đa');
await insertRemove('heading', 124, '[data-type="core/heading"]', 'Giữ chỗ', 1);
await insertRemove('list-item', 123, '[data-type="core/list-item"]', 'Giữ chỗ');
await insertRemove('mxt-faq-answer', 99, '[data-type="mxt/faq-item"] p.mxt-faq-a', 'Giữ chỗ');
await insertRemove('mxt-hero-lead', 99, '[data-type="mxt/hero"] p.mxt-lead', 'Thuế');

result.errorsAtEnd = [...errors];
fs.writeFileSync(path.join(OUT, 'editor1.json'), JSON.stringify(result, null, 1));
console.log(JSON.stringify(result, null, 1));
await browser.close();
