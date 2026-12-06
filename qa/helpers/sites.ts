import fs from 'node:fs';
import path from 'node:path';

export type SiteConfig = { url: string; footerDemo: string; lang: string; lighthouse: Array<{ path: string; gate?: Record<string, number>; warn?: Record<string, number> }> };

const all: Record<string, SiteConfig> = JSON.parse(fs.readFileSync(path.join(__dirname, '..', 'sites.json'), 'utf8'));

export const SITE = process.env.SITE ?? 'xe-dich-journal';
if (!all[SITE]) throw new Error(`SITE="${SITE}" không có trong qa/sites.json. Chọn một trong: ${Object.keys(all).join(', ')}`);
export const CONFIG = all[SITE];
export const SITE_DIR = path.join(__dirname, '..', '..', 'sites', SITE);

/** Danh sách URL do scripts/collect-urls.mjs tạo; thiếu file thì chỉ test trang chủ. */
export function pageList(): string[] {
  const file = path.join(__dirname, '..', 'urls', `${SITE}.json`);
  if (!fs.existsSync(file)) {
    console.warn(`[qa] Chưa có ${file}. Chạy: SITE=${SITE} npm run urls`);
    return ['/'];
  }
  return JSON.parse(fs.readFileSync(file, 'utf8'));
}

export const slugify = (u: string) => (u.replace(/^https?:\/\/[^/]+/, '').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '') || 'home');
