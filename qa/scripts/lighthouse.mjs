// Đo Lighthouse (mobile) cho các trang khai báo trong qa/sites.json: node scripts/lighthouse.mjs <slug>
// Lưu ý: đây là điểm LOCAL, chỉ để so sánh giữa các lần build. Điểm PageSpeed Insights thật đo sau khi lên hosting (mục MANUAL).
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const site = process.env.SITE ?? process.argv[2];
const sites = JSON.parse(fs.readFileSync(path.join(here, '..', 'sites.json'), 'utf8'));
const cfg = sites[site];
if (!cfg) { console.error(`Không biết site "${site}"`); process.exit(1); }

if (!process.env.CHROME_PATH) {
  try {
    const { chromium } = await import('@playwright/test');
    process.env.CHROME_PATH = chromium.executablePath();
  } catch { /* dùng Chrome cài sẵn trên máy */ }
}

const outDir = path.join(here, '..', 'artifacts', site, 'lighthouse');
fs.mkdirSync(outDir, { recursive: true });
let failed = 0;
const summary = [];

for (const item of cfg.lighthouse) {
  if (item.path.includes('TODO')) {
    console.error(`✗ Chưa điền đường dẫn thật cho ${item.source} trong qa/sites.json (${item.path})`);
    failed++;
    continue;
  }
  const url = cfg.url + item.path;
  const file = path.join(outDir, `${item.path.replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '') || 'home'}.json`);
  execFileSync('npx', ['lighthouse', url, '--quiet', '--output=json', `--output-path=${file}`,
    '--only-categories=performance,accessibility,seo,best-practices', '--form-factor=mobile', '--chrome-flags=--headless=new'],
    { stdio: 'inherit', shell: process.platform === 'win32' });
  const report = JSON.parse(fs.readFileSync(file, 'utf8'));
  const score = (k) => Math.round((report.categories[k]?.score ?? 0) * 100);
  const row = { source: item.source, url, performance: score('performance'), accessibility: score('accessibility'), seo: score('seo'), 'best-practices': score('best-practices'),
    lcp_s: +(report.audits['largest-contentful-paint']?.numericValue / 1000).toFixed(2),
    cls: +(report.audits['cumulative-layout-shift']?.numericValue ?? 0).toFixed(3) };
  for (const [k, min] of Object.entries(item.gate ?? {})) {
    const ok = row[k] >= min;
    if (!ok) failed++;
    console.log(`${ok ? '✓' : '✗'} GATE ${item.source} ${k} = ${row[k]} (cần ≥ ${min})  ${url}`);
  }
  for (const [k, min] of Object.entries(item.warn ?? {})) {
    console.log(`${row[k] >= min ? '✓' : '!'} warn ${k} = ${row[k]} (khuyến nghị ≥ ${min})  ${url}`);
  }
  summary.push(row);
}

fs.writeFileSync(path.join(outDir, 'summary.json'), JSON.stringify(summary, null, 2));
process.exit(failed ? 1 : 0);
