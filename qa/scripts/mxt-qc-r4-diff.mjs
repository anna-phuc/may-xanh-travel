// QC r4 may-xanh-travel – so ảnh toàn trang giữa hai vòng bằng canvas trong Chrome (kích thước + số điểm ảnh lệch > 24/255 mỗi kênh).
// Dùng: node scripts/mxt-qc-r4-diff.mjs <thư mục A> <thư mục B> <tiền tố A> <tiền tố B>   (thư mục dưới sites/may-xanh-travel/qa/)
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { ROOT, jl } from './mxt-qc-lib.mjs';

const [da, db, pa = '', pb = ''] = process.argv.slice(2);
const A = path.join(ROOT, 'sites', 'may-xanh-travel', 'qa', da);
const B = path.join(ROOT, 'sites', 'may-xanh-travel', 'qa', db);
const names = fs.readdirSync(A).filter((f) => f.endsWith('.png') && f.startsWith(pa)).map((f) => f.slice(pa.length));
const browser = await chromium.launch({ channel: 'chrome' });
const p = await browser.newPage();
await p.goto('about:blank');
let same = 0; const diffs = [];
for (const n of names) {
  const fb = path.join(B, pb + n);
  if (!fs.existsSync(fb)) continue;
  const a64 = fs.readFileSync(path.join(A, pa + n)).toString('base64'); const b64 = fs.readFileSync(fb).toString('base64');
  const r = await p.evaluate(async ([x, y]) => {
    const load = async (s) => { const i = new Image(); i.src = 'data:image/png;base64,' + s; await i.decode(); return i; };
    const [i1, i2] = [await load(x), await load(y)];
    if (i1.width !== i2.width || i1.height !== i2.height) return { dim: [i1.width, i1.height, i2.width, i2.height] };
    const g = (i) => { const c = document.createElement('canvas'); c.width = i.width; c.height = i.height; const t = c.getContext('2d'); t.drawImage(i, 0, 0); return t.getImageData(0, 0, c.width, c.height).data; };
    const d1 = g(i1), d2 = g(i2); let n = 0, minY = 1e9, maxY = 0, minX = 1e9, maxX = 0;
    for (let k = 0; k < d1.length; k += 4) if (Math.abs(d1[k] - d2[k]) > 24 || Math.abs(d1[k + 1] - d2[k + 1]) > 24 || Math.abs(d1[k + 2] - d2[k + 2]) > 24) { n++; const yy = Math.floor(k / 4 / i1.width), xx = (k / 4) % i1.width; if (yy < minY) minY = yy; if (yy > maxY) maxY = yy; if (xx < minX) minX = xx; if (xx > maxX) maxX = xx; }
    return { diff: n, minY: n ? minY : null, maxY: n ? maxY : null, minX: n ? minX : null, maxX: n ? maxX : null, w: i1.width };
  }, [a64, b64]);
  if (r.diff === 0) same++; else diffs.push({ n: n.replace('.png', ''), ...r });
}
console.log(JSON.stringify({ compared: same + diffs.length, identical: same, different: diffs.length }));
for (const d of diffs) console.log(JSON.stringify(d));
jl('diff', { da, db, compared: same + diffs.length, identical: same, diffs });
await browser.close();
