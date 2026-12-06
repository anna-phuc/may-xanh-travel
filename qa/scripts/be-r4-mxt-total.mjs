// QC vòng 4: tìm chuyến -> chọn hạng -> trang Hành khách; in tóm tắt giá để đối chiếu công thức (không đặt vé).
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
const require = createRequire(import.meta.url);
const __dirname = path.dirname(fileURLToPath(import.meta.url));
const { chromium } = require(path.join(__dirname, '..', 'node_modules', 'playwright-core'));
const BASE = 'http://localhost:8885';
let browser;
try { browser = await chromium.launch({ channel: 'chrome' }); } catch { browser = await chromium.launch(); }
const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
const p = await ctx.newPage();
await p.goto(BASE + '/tim-chuyen/?trip=oneway&from=HAN&to=SGN&date=2026-12-10&adults=2&children=1&infants=1&cabin=eco', { waitUntil: 'networkidle' });
const first = p.locator('button[data-sel$=".eco"]').first();
const card = await first.evaluate((b) => (b.closest('li, article, .mxt-flight, [class*=flight]') || b.parentElement).innerText.replace(/\s+/g, ' ').slice(0, 300));
await first.scrollIntoViewIfNeeded(); await first.click();
await p.waitForURL(/hanh-khach/, { timeout: 20000 });
await p.waitForLoadState('networkidle');
const sum = await p.evaluate(() => { const e = document.querySelector('[class*=summary]'); return e ? e.innerText.replace(/\s+/g, ' ').slice(0, 900) : document.body.innerText.replace(/\s+/g, ' ').slice(0, 900); });
console.log(JSON.stringify({ card, sum }, null, 1));
await browser.close();
