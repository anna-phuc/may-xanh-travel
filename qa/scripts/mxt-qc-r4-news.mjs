// QC r4 may-xanh-travel – form bản tin: 1 email MỚI @example.com + 1 email ĐÃ CÓ (không tạo bản ghi): thông báo phải giống hệt nhau.
import { chromium } from '@playwright/test';
import { BASE, jl, shot } from './mxt-qc-lib.mjs';

const browser = await chromium.launch({ channel: 'chrome' });
async function submit(email, tag) {
  const ctx = await browser.newContext({ viewport: { width: 375, height: 812 } });
  const p = await ctx.newPage(); const errs = [];
  p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 120)); });
  await p.goto(BASE + '/', { waitUntil: 'networkidle' });
  await p.fill('#mxt-newsletter-email', email);
  await p.waitForTimeout(3500); // bẫy thời gian 3 s: chờ cố định bắt buộc
  await p.click('.mxt-nl-f button[type=submit]');
  await p.waitForURL(/mxt_status=/, { timeout: 15000 }).catch(() => {});
  await p.waitForLoadState('networkidle');
  await shot(p, `n-${tag}-375`, false);
  const msg = (await p.locator('[role=status], [role=alert]').allInnerTexts()).join(' | ').replace(/\s+/g, ' ');
  const row = { n: tag, url: p.url().replace(BASE, ''), msg, errs };
  console.log(JSON.stringify(row)); jl('news', row);
  await ctx.close();
  return row;
}
const a = await submit('qc.r4.news@example.com', 'new');
const b = await submit('qc.newsletter.r1@example.com', 'existing');
const row = { n: 'compare', sameMsg: a.msg === b.msg, sameUrl: a.url === b.url };
console.log(JSON.stringify(row)); jl('news', row);
await browser.close();
