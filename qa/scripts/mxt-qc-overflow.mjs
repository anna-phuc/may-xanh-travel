// QC may-xanh-travel – tìm phần tử gây tràn ngang. Dùng: node scripts/mxt-qc-overflow.mjs <đường-dẫn> <vw>
import { chromium } from '@playwright/test';
import { BASE } from './mxt-qc-lib.mjs';

const [p, vw] = [process.argv[2] || '/', Number(process.argv[3] || 375)];
const b = await chromium.launch({ channel: 'chrome' });
const pg = await (await b.newContext({ viewport: { width: vw, height: 800 } })).newPage();
await pg.goto(BASE + p, { waitUntil: 'networkidle' });
const r = await pg.evaluate(() => {
  const w = document.documentElement.clientWidth;
  const out = [];
  document.querySelectorAll('body *').forEach((e) => {
    const r = e.getBoundingClientRect();
    if (r.right > w + 1 && r.width > 0) {
      let anc = []; let q = e.parentElement;
      while (q && q !== document.body) { const cs = getComputedStyle(q); anc.push(q.tagName.toLowerCase() + '.' + (q.className || '').toString().split(' ')[0] + '[' + cs.overflowX + ']'); q = q.parentElement; }
      out.push({ el: e.tagName.toLowerCase() + '.' + (e.className || '').toString().slice(0, 40), right: Math.round(r.right), w: Math.round(r.width), anc: anc.slice(0, 5).join('<') });
    }
  });
  return { sw: document.documentElement.scrollWidth, bodySw: document.body.scrollWidth, list: out.slice(0, 12) };
});
console.log(JSON.stringify(r, null, 1));
await b.close();
