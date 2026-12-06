// QC r2 may-xanh-travel – quên mật khẩu → .eml → đặt lại → đăng nhập (khách thử #4). Mật khẩu mới sinh ngẫu nhiên,
// lưu CHỈ trong QC_SECRET_DIR (ngoài repo) cùng storageState. Dùng: QC_SECRET_DIR=<thư mục ngoài repo> node scripts/mxt-qc-r2-account.mjs
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { BASE, ROOT, jl, shot } from './mxt-qc-lib.mjs';

const SECRET = process.env.QC_SECRET_DIR;
if (!SECRET) throw new Error('Thiếu QC_SECRET_DIR');
const MAIL = path.join(ROOT, 'runtime', 'mail', 'may-xanh-travel');
const EMAIL = 'qa+mxt-r2@example.com';
const LOGIN = 'qa-mxt-r2';
const note = (n, e) => { console.log(n, JSON.stringify(e)); jl('account', { n, ...e }); };
const decodeQP = (s) => s.replace(/=\r?\n/g, '').replace(/=([0-9A-F]{2})/g, (_, h) => String.fromCharCode(parseInt(h, 16)));

const before = new Set(fs.readdirSync(MAIL));
const pw = crypto.randomBytes(9).toString('base64url') + 'aZ9!' + crypto.randomBytes(4).toString('hex');
const browser = await chromium.launch({ channel: 'chrome' });
const ctx = await browser.newContext({ viewport: { width: 375, height: 812 } });
const p = await ctx.newPage();
const errs = [];
p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 140)); });
const h1 = () => p.locator('h1').count();

// 1) Form quên mật khẩu
await p.goto(BASE + '/tai-khoan/lost-password/', { waitUntil: 'networkidle' });
await shot(p, 'a1-lost-form-375');
note('lost-form', { h1: await h1(), title: await p.title() });
await p.fill('input[name=user_login]', EMAIL);
await Promise.all([p.waitForLoadState('networkidle'), p.click('button[type=submit]')]);
await shot(p, 'a2-lost-sent-375');
note('lost-sent', { url: p.url().replace(BASE, ''), h1: await h1(), text: (await p.locator('main').innerText()).replace(/\s+/g, ' ').slice(0, 200) });

// 2) Email
let eml = null;
for (let i = 0; i < 20 && !eml; i++) {
  const fresh = fs.readdirSync(MAIL).filter((f) => !before.has(f));
  for (const f of fresh) { const t = fs.readFileSync(path.join(MAIL, f), 'utf8'); if (/qa\+mxt-r2@example\.com/.test(t) && /lost-password/.test(decodeQP(t))) eml = f; }
  if (!eml) await p.waitForTimeout(500);
}
if (!eml) { note('email', { found: false }); await browser.close(); process.exit(1); }
const raw = decodeQP(fs.readFileSync(path.join(MAIL, eml), 'utf8'));
const link = (raw.match(/http:\/\/localhost:8885\/tai-khoan\/lost-password\/\?[^\s"'<>]+/) || [])[0];
note('email', { found: true, file: eml, hasLink: !!link, newMails: fs.readdirSync(MAIL).filter((f) => !before.has(f)).length });

// 3) Đặt mật khẩu mới
await p.goto(link.replace(/&amp;/g, '&'), { waitUntil: 'networkidle' });
await shot(p, 'a3-reset-form-375');
note('reset-form', { url: p.url().replace(BASE, '').replace(/key=[^&]+/, 'key=…'), h1: await h1(), fields: await p.locator('input[type=password]').count() });
// mật khẩu yếu bị từ chối? (chỉ 1 thử: không khớp)
await p.fill('input[name=password_1]', pw); await p.fill('input[name=password_2]', pw + 'x');
await p.click('button[type=submit]'); await p.waitForLoadState('networkidle');
note('reset-mismatch', { msg: (await p.locator('.woocommerce-error').first().innerText().catch(() => '')).slice(0, 120) });
await shot(p, 'a4-reset-mismatch-375');
await p.fill('input[name=password_1]', pw); await p.fill('input[name=password_2]', pw);
await p.click('button[type=submit]'); await p.waitForLoadState('networkidle');
await shot(p, 'a5-reset-done-375');
note('reset-done', { h1: await h1(), text: (await p.locator('main').innerText()).replace(/\s+/g, ' ').slice(0, 200) });
// link dùng lại
const p2 = await ctx.newPage();
await p2.goto(link.replace(/&amp;/g, '&'), { waitUntil: 'networkidle' });
note('reset-link-reuse', { url: p2.url().replace(BASE, '').replace(/key=[^&]+/, 'key=…'), text: (await p2.locator('main').innerText()).replace(/\s+/g, ' ').slice(0, 160) });
await shot(p2, 'a6-reset-reuse-375');
await p2.close();

// 4) Đăng nhập (đúng, 1 lần)
await p.goto(BASE + '/tai-khoan/', { waitUntil: 'networkidle' });
await p.fill('#username', LOGIN); await p.fill('#password', pw);
await Promise.all([p.waitForLoadState('networkidle'), p.click('button[name=login]')]);
await shot(p, 'a7-account-dashboard-375');
note('login', { url: p.url().replace(BASE, ''), h1: await h1(), text: (await p.locator('main').innerText()).replace(/\s+/g, ' ').slice(0, 220), errs });
fs.writeFileSync(path.join(SECRET, 'pw.txt'), pw, { mode: 0o600 });
await ctx.storageState({ path: path.join(SECRET, 'state.json') });
await browser.close();
