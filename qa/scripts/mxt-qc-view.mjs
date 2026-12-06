// QC may-xanh-travel – chụp trang thành các lát (clip) để xem bằng mắt. Dùng: node scripts/mxt-qc-view.mjs <đường-dẫn> <vw> <thư-mục-ra> <tên> [cao-lát]
import { chromium } from '@playwright/test';
import { BASE, scrollAll } from './mxt-qc-lib.mjs';
import fs from 'node:fs';
import path from 'node:path';

const [p, vwS, out, name, stepS] = process.argv.slice(2);
const vw = Number(vwS); const step = Number(stepS || 1400);
fs.mkdirSync(out, { recursive: true });
const b = await chromium.launch({ channel: 'chrome' });
const pg = await (await b.newContext({ viewport: { width: vw, height: 900 } })).newPage();
await pg.goto(BASE + p, { waitUntil: 'networkidle' });
await scrollAll(pg);
const h = await pg.evaluate(() => document.documentElement.scrollHeight);
let i = 0;
for (let y = 0; y < h; y += step) {
  await pg.screenshot({ path: path.join(out, `${name}-${i}.png`), fullPage: true, clip: { x: 0, y, width: vw, height: Math.min(step, h - y) } });
  i++;
}
console.log(name, vw, 'h=' + h, i + ' lát');
await b.close();
