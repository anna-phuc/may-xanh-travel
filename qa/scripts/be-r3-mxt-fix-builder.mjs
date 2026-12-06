// may-xanh-travel – Builder tự kiểm sau khi sửa BE-MXT-R3-01..03 (ô giá trị, bấm ảnh mở Thư viện, panel Cài đặt website).
// Đăng nhập bằng cookie tạm (helper wp-cookie-login.mjs, không đọc .env). KHÔNG bấm Lưu/Cập nhật; tắt autosave trong phiên.
// Ảnh + JSON: qa/artifacts/may-xanh-travel/be-r3-fix/. Chạy: node qa/scripts/be-r3-mxt-fix-builder.mjs [mong-đợi-giữ-chỗ]
import { createRequire } from 'node:module';
import path from 'node:path';
import fs from 'node:fs';
import { fileURLToPath } from 'node:url';
import { cookieLogin } from '../helpers/wp-cookie-login.mjs';

const require = createRequire(import.meta.url);
const __dirname = path.dirname(fileURLToPath(import.meta.url));
const { chromium } = require(path.join(__dirname, '..', 'node_modules', 'playwright-core'));
const BASE = 'http://localhost:8885';
const OUT = path.join(__dirname, '..', 'artifacts', 'may-xanh-travel', 'be-r3-fix');
const EXPECT_HOLD = process.argv[2] || '15 phút';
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
const result = { expectHold: EXPECT_HOLD, pages: {} };
const canvasOf = () => page.frameLocator('iframe[name="editor-canvas"]');
const shot = (name) => page.screenshot({ path: path.join(OUT, name + '.png') });
const safe = async (key, fn) => { try { result[key] = await fn(); } catch (e) { result[key] = 'ERR ' + String(e.message).split('\n')[0].slice(0, 200); } };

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

async function audit(id, name) {
  await open(id);
  const info = await page.evaluate(() => {
    const all = []; const walk = (l) => l.forEach((b) => { all.push(b); walk(b.innerBlocks); });
    walk(wp.data.select('core/block-editor').getBlocks());
    return {
      total: all.length,
      mxt: all.filter((b) => b.name.startsWith('mxt/')).length,
      invalid: all.filter((b) => !b.isValid).map((b) => b.name),
      html: all.filter((b) => b.name === 'core/html' || b.name === 'core/freeform').length,
      format: !!wp.data.select('core/rich-text').getFormatType('mxt/setting-token'),
    };
  });
  const canvas = canvasOf();
  const body = canvas.locator('body');
  const text = await body.innerText();
  const raw = [...new Set(text.match(/\[mxt_[a-z_]+[^\]]*\]/g) || [])];
  const tokens = await body.evaluate(() => [...document.querySelectorAll('.mxt-token')].map((n) => ({ t: n.dataset.mxtToken, code: n.dataset.mxtCode || '', text: n.textContent, bg: getComputedStyle(n).backgroundColor, block: (n.closest('[data-type]') || {}).getAttribute?.('data-type') })));
  const warn = await page.locator('.block-editor-warning').count();
  result.pages[name] = { id, ...info, warn, raw, tokenCount: tokens.length, tokenTypes: [...new Set(tokens.map((t) => t.t + (t.code ? ':' + t.code : '')))], tokenTexts: [...new Set(tokens.map((t) => t.text))], holdShown: tokens.filter((t) => t.t === 'hold').every((t) => t.text === EXPECT_HOLD), tokenBg: tokens[0] ? tokens[0].bg : null, tokenBlocks: [...new Set(tokens.map((t) => t.block))], errors: [...errors] };
  return canvas;
}

// --- Trang chủ #99: ô giá trị, popover, bấm ảnh hero/thẻ khuyến mãi, panel bản tin.
let canvas = await audit(99, 'home');
await canvas.locator('[data-type="mxt/hero"]').first().scrollIntoViewIfNeeded();
await shot('home-editor-top');

await safe('tokenHover', async () => {
  const tok = canvas.locator('[data-type="mxt/hero-chip"] .mxt-token').first();
  await tok.hover();
  await page.waitForTimeout(300);
  const after = await tok.evaluate((n) => getComputedStyle(n, '::after').content);
  await shot('token-hover');
  return { after };
});

await safe('tokenPopover', async () => {
  const tok = canvas.locator('[data-type="mxt/hero-chip"] .mxt-token').first();
  await tok.click();
  await page.waitForTimeout(600);
  const pop = page.locator('.mxt-token-pop');
  const visible = await pop.isVisible();
  const txt = visible ? (await pop.innerText()).replace(/\s+/g, ' ') : '';
  const href = visible ? await pop.locator('a').getAttribute('href') : '';
  const btn = await page.locator('button[aria-label="Chèn giá trị từ Cài đặt website"]').count();
  await shot('token-popover');
  return { visible, txt, href, toolbarButton: btn };
});

await safe('heroImageClick', async () => {
  await page.evaluate(() => wp.data.dispatch('core/block-editor').clearSelectedBlock());
  await page.waitForTimeout(300);
  const img = canvas.locator('[data-type="mxt/hero"] .mxt-hero-media img').first();
  await img.scrollIntoViewIfNeeded();
  await img.hover();
  await page.waitForTimeout(300);
  await shot('hero-image-hover');
  const btn = canvas.locator('[data-type="mxt/hero"] button.mxt-ed-pick').first();
  const aria = await btn.getAttribute('aria-label');
  await img.click(); // bấm thẳng vào ảnh (không force)
  await page.locator('.media-modal').waitFor({ state: 'visible', timeout: 15000 });
  await shot('hero-image-click-media');
  await page.keyboard.press('Escape');
  await page.locator('.media-modal').waitFor({ state: 'hidden', timeout: 10000 });
  return { opened: true, aria };
});

await safe('heroImageKeyboard', async () => {
  const btn = canvas.locator('[data-type="mxt/hero"] button.mxt-ed-pick').first();
  await btn.focus();
  await page.keyboard.press('Enter');
  await page.locator('.media-modal').waitFor({ state: 'visible', timeout: 15000 });
  await page.keyboard.press('Escape');
  await page.locator('.media-modal').waitFor({ state: 'hidden', timeout: 10000 });
  return { opened: true };
});

await safe('promoImageClick', async () => {
  const img = canvas.locator('[data-type="mxt/promo-card"] .mxt-zoom img').first();
  await img.scrollIntoViewIfNeeded();
  await img.click();
  await page.locator('.media-modal').waitFor({ state: 'visible', timeout: 15000 });
  await shot('promo-image-click-media');
  await page.keyboard.press('Escape');
  await page.locator('.media-modal').waitFor({ state: 'hidden', timeout: 10000 });
  return { opened: true };
});

await safe('newsletterSidebar', async () => {
  const clientId = await page.evaluate(() => {
    const all = []; const walk = (l) => l.forEach((b) => { all.push(b); walk(b.innerBlocks); });
    walk(wp.data.select('core/block-editor').getBlocks());
    const b = all.find((x) => x.name === 'mxt/newsletter');
    wp.data.dispatch('core/block-editor').selectBlock(b.clientId);
    try { wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/block'); } catch (e) {}
    try { wp.data.dispatch('core/editor').openGeneralSidebar && wp.data.dispatch('core/editor').openGeneralSidebar('edit-post/block'); } catch (e) {}
    return b.clientId;
  });
  await page.waitForTimeout(800);
  const panel = page.locator('.mxt-ed-settings-panel');
  await panel.first().waitFor({ state: 'visible', timeout: 10000 });
  const txt = (await panel.first().innerText()).replace(/\s+/g, ' ');
  const href = await panel.first().locator('a').first().getAttribute('href');
  await canvas.locator('[data-type="mxt/newsletter"]').first().scrollIntoViewIfNeeded();
  await shot('newsletter-sidebar');
  return { clientId: !!clientId, txt, href };
});

// --- Khuyến mãi #123 (thẻ + mục danh sách + đoạn văn lõi).
canvas = await audit(123, 'khuyen-mai');
await canvas.locator('#dieu-kien-baydi50k, [data-type="core/group"]').first().scrollIntoViewIfNeeded();
await shot('khuyen-mai-editor-conditions');
await canvas.locator('[data-type="mxt/promos"]').first().scrollIntoViewIfNeeded();
await shot('khuyen-mai-editor-top');

// --- Điều kiện vé #124 (khối lõi): chèn ô giá trị bằng nút thanh công cụ (không lưu).
canvas = await audit(124, 'dieu-kien');
await safe('insertToken', async () => {
  const para = canvas.locator('[data-type="core/paragraph"]').first();
  await para.click();
  await page.keyboard.press('End');
  await page.locator('button[aria-label="Chèn giá trị từ Cài đặt website"]').first().click();
  const items = await page.locator('.components-dropdown-menu__menu [role="menuitem"]').allInnerTexts();
  await shot('insert-token-menu');
  await page.locator('[role="menuitem"]', { hasText: 'Số khách tối đa' }).first().click();
  await page.waitForTimeout(400);
  const html = await page.evaluate(() => String(wp.data.select('core/block-editor').getSelectedBlock().attributes.content));
  const valid = await page.evaluate(() => wp.data.select('core/block-editor').getSelectedBlock().isValid);
  await shot('insert-token-done');
  return { items: items.map((s) => s.replace(/\s+/g, ' ')), inserted: /data-mxt-token="max_pax"/.test(html), tail: html.slice(-160), valid };
});

// Bài viết #133 (chỉ khối lõi).
await audit(133, 'post-133');

result.errorsAtEnd = [...errors];
fs.writeFileSync(path.join(OUT, 'editor-fix.json'), JSON.stringify(result, null, 1));
console.log(JSON.stringify(result, null, 1));
await browser.close();
