// QC r2 may-xanh-travel – đăng nhập khách thử #4 bằng mật khẩu lưu ngoài repo (QC_SECRET_DIR/pw.txt), ghi lại state.json. 1 lần đăng nhập đúng.
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { BASE, jl, shot } from './mxt-qc-lib.mjs';

const SECRET = process.env.QC_SECRET_DIR;
const pw = fs.readFileSync(path.join(SECRET, 'pw.txt'), 'utf8');
const browser = await chromium.launch({ channel: 'chrome' });
const ctx = await browser.newContext({ viewport: { width: 375, height: 812 } });
const p = await ctx.newPage();
await p.goto(BASE + '/tai-khoan/', { waitUntil: 'networkidle' });
await p.fill('#username', 'qa-mxt-r2'); await p.fill('#password', pw);
await Promise.all([p.waitForLoadState('networkidle'), p.click('button[name=login]')]);
await shot(p, 'a7-account-dashboard-375');
const text = (await p.locator('main').innerText()).replace(/\s+/g, ' ').slice(0, 300);
const row = { n: 'login', url: p.url().replace(BASE, ''), h1: await p.locator('h1').count(), text, loggedIn: await p.locator('a[href*="customer-logout"]').count() > 0 };
console.log(JSON.stringify(row)); jl('account', row);
if (row.loggedIn) await ctx.storageState({ path: path.join(SECRET, 'state.json') });
await browser.close();
