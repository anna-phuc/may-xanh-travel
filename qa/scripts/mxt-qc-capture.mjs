// QC may-xanh-travel: chụp HTML thô của giỏ + checkout KHI ĐANG CÓ HÀNG (đặt chỗ thử #17 còn giữ chỗ),
// để dựng lại bằng page.route ở các khung hình khác mà KHÔNG tạo đặt chỗ/đơn mới.
// Dùng: node scripts/mxt-qc-capture.mjs <url-thanh-toan-co-chu-ky> <thư-mục-ra>
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const [url, out] = process.argv.slice(2);
fs.mkdirSync(out, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
const page = await ctx.newPage();
const res = await page.goto(url, { waitUntil: 'domcontentloaded' });
console.log('checkout final', page.url(), res.status());
fs.writeFileSync(path.join(out, 'checkout.html'), await res.text());
const cart = await page.goto('http://localhost:8885/gio-hang/', { waitUntil: 'domcontentloaded' });
console.log('cart', cart.status());
fs.writeFileSync(path.join(out, 'cart.html'), await cart.text());
await page.screenshot({ path: path.join(out, 'cart-live.png'), fullPage: true });
const co = await page.goto('http://localhost:8885/thanh-toan/', { waitUntil: 'domcontentloaded' });
fs.writeFileSync(path.join(out, 'checkout2.html'), await co.text());
await page.screenshot({ path: path.join(out, 'checkout-live.png'), fullPage: true });
await browser.close();
