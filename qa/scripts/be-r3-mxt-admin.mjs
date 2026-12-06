// may-xanh-travel – QC-BACKEND vòng 3: Cài đặt website (Giá & chính sách), Sân bay, Sinh lịch, SEO, Customizer. Khôi phục dữ liệu sau khi thử.
import { createRequire } from 'node:module';
import path from 'node:path';
import fs from 'node:fs';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';
import { cookieLogin } from '../helpers/wp-cookie-login.mjs';

const require = createRequire(import.meta.url);
const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.join(__dirname, '..', '..');
const { chromium } = require(path.join(__dirname, '..', 'node_modules', 'playwright-core'));
const BASE = 'http://localhost:8885';
const OUT = path.join(__dirname, '..', 'artifacts', 'may-xanh-travel', 'be-r3');
const wp = (...a) => execFileSync('bash', ['scripts/wp.sh', 'may-xanh-travel', ...a], { cwd: ROOT, encoding: 'utf8' }).trim();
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
const step = async (name, fn) => { try { out[name] = await fn(); } catch (e) { out[name] = 'ERR ' + e.message.split('\n').slice(0, 4).join(' | ').slice(0, 500); } };
const mode = process.argv[2] || 'settings';

if (mode === 'dump') {
  await page.goto(`${BASE}/wp-admin/admin.php?page=mxt-settings`);
  out.fields = await page.locator('form input, form textarea, form select').evaluateAll((l) => l.map((x) => [x.name, x.type, x.value.slice(0, 40)]).filter((x) => x[0]));
  out.headings = await page.locator('h2, h3, legend').allInnerTexts();
  await page.screenshot({ path: path.join(OUT, 'settings-page.png'), fullPage: true });
  console.log(JSON.stringify(out, null, 1));
}
if (mode === 'dump-airports') {
  await page.goto(`${BASE}/wp-admin/admin.php?page=mxt-airports`);
  out.fields = await page.locator('form input, form textarea, form select, form button, a.button').evaluateAll((l) => l.map((x) => [x.tagName, x.name, x.type, (x.value || x.innerText || '').slice(0, 40)]));
  out.rows = await page.locator('table tr').count();
  await page.screenshot({ path: path.join(OUT, 'airports-page.png'), fullPage: true });
  console.log(JSON.stringify(out, null, 1));
}

const flightDays = () => wp('eval', "global $wpdb; echo (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'mxt_flight_days' );");
const front = async (u) => (await (await fetch(BASE + u + (u.includes('?') ? '&' : '?') + 'qcr3=' + Date.now())).text());
const settingsSave = async (vals) => {
  await page.goto(`${BASE}/wp-admin/admin.php?page=mxt-settings`);
  for (const [k, v] of Object.entries(vals)) await page.fill(`[name="mxt_site_settings[${k}]"]`, String(v));
  await page.evaluate(() => { document.querySelectorAll('form').forEach((f) => { f.noValidate = true; }); });
  await Promise.all([page.waitForNavigation(), page.click('#submit, input[name="submit"]')]);
  const notices = await page.locator('.notice, .settings-error').allInnerTexts();
  const cur = {}; for (const k of Object.keys(vals)) cur[k] = await page.inputValue(`[name="mxt_site_settings[${k}]"]`);
  return { notices: notices.map((t) => t.replace(/\s+/g, ' ').slice(0, 160)), cur };
};
if (mode === 'settings') {
  await step('groupPresent', async () => { await page.goto(`${BASE}/wp-admin/admin.php?page=mxt-settings`); return (await page.locator('h2, h3, legend, .title').allInnerTexts()).filter((t) => /Giá|chính sách/i.test(t)); });
  await step('saveValid', async () => {
    const r = await settingsSave({ hold_minutes: 20, tax_per_pax: 500000, child_percent: 80 });
    await page.screenshot({ path: path.join(OUT, 'settings-saved.png'), fullPage: true });
    const home = await front('/');
    const fq = await front('/khuyen-mai/');
    await new Promise((r) => setTimeout(r, 4000));
    const plain = await (await fetch(BASE + '/')).text();
    return { ...r, home20: (home.match(/Giữ chỗ 20 phút/g) || []).length, home15: (home.match(/Giữ chỗ 15 phút/g) || []).length, tax500: (home.match(/500\.000 ₫/g) || []).length, child80: (home.match(/80% giá vé/g) || []).length, plainHomeIs20: (plain.match(/Giữ chỗ 20 phút/g) || []).length, promoRaw: /\[mxt_/.test(fq) || /\[mxt_/.test(home) };
  });
  await step('invalid', async () => {
    const r1 = await settingsSave({ hold_minutes: 99 });
    const r2 = await settingsSave({ max_pax: 99, child_percent: 150, tax_per_pax: -5 });
    const home = await front('/');
    return { hold99: r1, multi: r2, homeStill20: (home.match(/Giữ chỗ 20 phút/g) || []).length };
  });
  // khôi phục: đặt lại option gốc
  out.restore = wp('option', 'update', 'mxt_site_settings', fs.readFileSync(process.argv[3], 'utf8').trim(), '--format=json');
  await step('afterRestore', async () => { const home = await front('/'); return { home15: (home.match(/Giữ chỗ 15 phút/g) || []).length, home20: (home.match(/Giữ chỗ 20 phút/g) || []).length, optionEqual: wp('option', 'get', 'mxt_site_settings', '--format=json') === fs.readFileSync(process.argv[3], 'utf8').trim() }; });
  console.log(JSON.stringify(out, null, 1));
}
if (mode === 'airports') {
  const rowFor = async (code) => page.locator('table tr', { has: page.locator(`input[name="code"][value="${code}"]`) }).first();
  await step('add', async () => {
    await page.goto(`${BASE}/wp-admin/admin.php?page=mxt-airports`);
    const form = page.locator('form', { has: page.locator('input[name="original"]') });
    await form.locator('[name="code"]').fill('VCL'); await form.locator('[name="city"]').fill('Tam Kỳ'); await form.locator('[name="name"]').fill('Sân bay Chu Lai (QC thử)');
    await Promise.all([page.waitForNavigation(), form.locator('button[type="submit"], input[type="submit"]').last().click()]);
    const notices = (await page.locator('.notice').allInnerTexts()).map((t) => t.replace(/\s+/g, ' ').slice(0, 160));
    await page.screenshot({ path: path.join(OUT, 'airports-added.png'), fullPage: true });
    const html = await front('/');
    const tk = await front('/tim-chuyen/');
    return { notices, inHome: /Tam Kỳ \(VCL\)/.test(html), inFinder: /VCL/.test(tk) };
  });
  if (false) {}
  await step('deleteWithFlights', async () => {
    await page.goto(`${BASE}/wp-admin/admin.php?page=mxt-airports`);
    const before = wp('option', 'get', 'mxt_airports', '--format=json');
    const form = page.locator('form', { has: page.locator('input[name="code"][value="HAN"]') }).filter({ has: page.locator('input[name="do"][value="delete"]') });
    page.removeAllListeners('dialog'); page.on('dialog', (d) => d.accept());
    await Promise.all([page.waitForNavigation(), form.locator('button[type="submit"]').click()]);
    const notices = (await page.locator('.notice').allInnerTexts()).map((t) => t.replace(/\s+/g, ' ').slice(0, 200));
    await page.screenshot({ path: path.join(OUT, 'airports-delete-blocked.png'), fullPage: true });
    page.removeAllListeners('dialog'); page.on('dialog', (d) => d.dismiss());
    return { notices, stillThere: wp('option', 'get', 'mxt_airports', '--format=json').includes('"HAN"') };
  });
  await step('disable', async () => {
    await page.goto(`${BASE}/wp-admin/admin.php?page=mxt-airports`);
    const form = page.locator('form', { has: page.locator('input[name="code"][value="VCL"]') }).filter({ has: page.locator('input[name="do"][value="toggle"]') });
    await Promise.all([page.waitForNavigation(), form.locator('button[type="submit"]').click()]);
    const opt = JSON.parse(wp('option', 'get', 'mxt_airports', '--format=json'));
    const tk = await front('/tim-chuyen/');
    return { VCL: opt.VCL, inFinderAfterDisable: /VCL/.test(tk) };
  });
  console.log(JSON.stringify(out, null, 1));
}
if (mode === 'airports-dup') {
  await step('dupBad', async () => {
    const res = {};
    for (const [code, key] of [['VCL', 'dup'], ['vn1', 'lower'], ['AB', 'short']]) {
      await page.goto(`${BASE}/wp-admin/admin.php?page=mxt-airports`);
      const form = page.locator('form', { has: page.locator('input[name="original"]') });
      await page.evaluate(() => document.querySelectorAll('form').forEach((f) => { f.noValidate = true; })); await form.locator('[name="code"]').fill(code); await form.locator('[name="city"]').fill('X'); await form.locator('[name="name"]').fill('Y');
      await Promise.all([page.waitForNavigation(), form.locator('button[type="submit"], input[type="submit"]').last().click()]);
      res[key] = (await page.locator('.notice').allInnerTexts()).map((t) => t.replace(/\s+/g, ' ').slice(0, 160));
    }
    return res;
  });
  console.log(JSON.stringify(out, null, 1));
}
if (mode === 'schedule') {
  await step('generate', async () => {
    const before = flightDays();
    await page.goto(`${BASE}/wp-admin/admin.php?page=mxt-flight-days`);
    await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'Sinh lịch ngay' }).click()]);
    const n1 = (await page.locator('.notice').allInnerTexts()).map((t) => t.replace(/\s+/g, ' ').slice(0, 200));
    const mid = flightDays();
    await page.screenshot({ path: path.join(OUT, 'schedule-generated.png') });
    await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'Sinh lịch ngay' }).click()]);
    const n2 = (await page.locator('.notice').allInnerTexts()).map((t) => t.replace(/\s+/g, ' ').slice(0, 200));
    return { before, mid, after: flightDays(), n1, n2 };
  });
  console.log(JSON.stringify(out, null, 1));
}
if (mode === 'seo') {
  await step('seoBox', async () => {
    const res = {};
    for (const [id, t] of [[99, 'page'], [117, 'page']]) {
      await page.goto(`${BASE}/wp-admin/post.php?post=${id}&action=edit`, { waitUntil: 'load' });
      await page.waitForFunction(() => window.wp?.data?.select('core/block-editor')?.getBlocks().length > 0, null, { timeout: 60000 });
      await page.waitForTimeout(2000);
      res[id] = { box: await page.locator('#mxt-seo, [id*="mxt-seo"], [id*="seo"]').count(), text: (await page.locator('[id*="mxt-seo"], #mxt_seo_box').first().innerText().catch(() => '')).replace(/\s+/g, ' ').slice(0, 200) };
      await page.screenshot({ path: path.join(OUT, `seo-box-${id}.png`) });
    }
    await page.goto(`${BASE}/wp-admin/post-new.php`, { waitUntil: 'load' });
    await page.waitForTimeout(4000);
    res.post = { box: await page.locator('[id*="mxt-seo"]').count() };
    return res;
  });
  await step('customizer', async () => {
    await page.goto(`${BASE}/wp-admin/customize.php`, { waitUntil: 'load' });
    await page.waitForSelector('#customize-controls', { timeout: 30000 });
    await page.waitForTimeout(3000);
    const sec = await page.locator('#customize-theme-controls .accordion-section-title').allInnerTexts();
    await page.locator('#accordion-section-title_tagline .accordion-section-title, #accordion-section-title_tagline h3').first().click().catch(() => {});
    await page.waitForTimeout(1000);
    const logo = await page.locator('#customize-control-custom_logo').count();
    await page.screenshot({ path: path.join(OUT, 'customizer-logo.png') });
    return { sections: sec.map((t) => t.replace(/\s+/g, ' ').trim()), logoControl: logo };
  });
  console.log(JSON.stringify(out, null, 1));
}

fs.writeFileSync(path.join(OUT, `admin-${mode}.json`), JSON.stringify({ ...out, errors }, null, 1));
await browser.close();
