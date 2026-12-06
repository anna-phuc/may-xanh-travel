// QC may-xanh-travel – thư viện dùng chung (đo layout, chụp ảnh). Dựa trên qa/tests/moc-layout-lib.ts.
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
export const ROOT = path.join(here, '..', '..');
export const BASE = 'http://localhost:8885';
export const OUT = path.join(ROOT, 'sites', 'may-xanh-travel', 'qa', process.env.QC_DIR || 'qc-r2');
export const VPS = [360, 375, 768, 1024, 1280, 1440];
export const HEIGHTS = { 360: 800, 375: 812, 768: 1024, 1024: 768, 1280: 800, 1440: 900, 1920: 1080 };

export function ensureOut() { fs.mkdirSync(OUT, { recursive: true }); }
export function jl(name, data) { ensureOut(); fs.appendFileSync(path.join(OUT, name + '.jsonl'), JSON.stringify(data) + '\n'); }
export async function shot(page, name, full = true) { ensureOut(); await page.screenshot({ path: path.join(OUT, name + '.png'), fullPage: full }); }

export async function scrollAll(page) {
  await page.evaluate(async () => {
    const h = document.documentElement.scrollHeight;
    for (let y = 0; y < h; y += 500) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 35)); }
    window.scrollTo(0, 0);
  });
  await page.waitForLoadState('networkidle').catch(() => {});
}

export async function audit(page) {
  return page.evaluate(() => {
    const vw = document.documentElement.clientWidth;
    const sel = (el) => {
      let s = el.tagName.toLowerCase();
      if (el.id) s += '#' + el.id;
      const c = (el.getAttribute('class') || '').trim().split(/\s+/).filter(Boolean).slice(0, 3).join('.');
      if (c) s += '.' + c;
      return s;
    };
    const vis = (el) => {
      const r = el.getBoundingClientRect(); const cs = getComputedStyle(el);
      return r.width > 0 && r.height > 0 && cs.visibility !== 'hidden' && cs.display !== 'none' && cs.opacity !== '0';
    };
    const inScroller = (el) => {
      let p = el.parentElement;
      while (p && p !== document.body) {
        const cs = getComputedStyle(p);
        if (/(auto|scroll|hidden|clip)/.test(cs.overflowX) && p.getBoundingClientRect().width <= vw + 1) return true;
        p = p.parentElement;
      }
      return false;
    };
    const res = { vw, scrollW: document.documentElement.scrollWidth };
    const all = Array.from(document.body.querySelectorAll('*')).filter(vis);
    res.overflowEls = all.filter((e) => {
      const r = e.getBoundingClientRect(); const cs = getComputedStyle(e);
      if (cs.position === 'fixed') return false;
      return (r.right > vw + 1 || r.left < -1) && !inScroller(e);
    }).slice(0, 8).map((e) => sel(e) + ' L' + Math.round(e.getBoundingClientRect().left) + ' R' + Math.round(e.getBoundingClientRect().right));
    const tsel = 'a,button,input:not([type=hidden]),select,textarea,summary,[role=button]';
    res.smallTargets = Array.from(document.querySelectorAll(tsel)).filter((e) => {
      if (!vis(e)) return false;
      const cs = getComputedStyle(e);
      if (e.tagName === 'A' && cs.display === 'inline') return false;
      if (e.tagName === 'INPUT' && /(checkbox|radio)/.test(e.type)) {
        const lab = e.labels && e.labels[0]; if (lab) { const lr = lab.getBoundingClientRect(); if (lr.height >= 44) return false; }
      }
      const r = e.getBoundingClientRect();
      return r.height < 43.5 || r.width < 43.5;
    }).slice(0, 14).map((e) => { const r = e.getBoundingClientRect(); return sel(e) + ' ' + Math.round(r.width) + 'x' + Math.round(r.height) + ' "' + (e.textContent || e.value || e.getAttribute('aria-label') || '').trim().slice(0, 20) + '"'; });
    const small = {};
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    let n;
    while ((n = walker.nextNode())) {
      const t = (n.textContent || '').trim(); if (!t) continue;
      const el = n.parentElement; if (!vis(el) || ['SCRIPT', 'STYLE', 'NOSCRIPT'].includes(el.tagName)) continue;
      const fs = parseFloat(getComputedStyle(el).fontSize);
      if (fs < 15.99) { const k = sel(el) + ' ' + fs + 'px'; small[k] = (small[k] || 0) + 1; }
    }
    res.smallFont = Object.entries(small).slice(0, 10).map(([k, v]) => k + ' x' + v);
    res.smallInputs = Array.from(document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]),select,textarea')).filter(vis).filter((e) => parseFloat(getComputedStyle(e).fontSize) < 15.99).slice(0, 6).map((e) => sel(e) + ' ' + getComputedStyle(e).fontSize);
    res.badImgs = Array.from(document.images).filter((i) => {
      const r = i.getBoundingClientRect(); if (r.width < 2 || !vis(i)) return false;
      if (i.complete && i.naturalWidth === 0) return true;
      if (!i.naturalWidth) return false;
      const of = getComputedStyle(i).objectFit;
      if (of !== 'fill') return false;
      const a = r.width / r.height, b = i.naturalWidth / i.naturalHeight; return Math.abs(a - b) / b > 0.04;
    }).slice(0, 6).map((i) => sel(i) + ' ' + Math.round(i.getBoundingClientRect().width) + 'x' + Math.round(i.getBoundingClientRect().height) + ' nat ' + i.naturalWidth + 'x' + i.naturalHeight);
    res.clipped = all.filter((e) => {
      const cs = getComputedStyle(e);
      return /(hidden|clip)/.test(cs.overflowX) && cs.textOverflow !== 'ellipsis' && e.scrollWidth > e.clientWidth + 2 && e.clientWidth > 0 && (e.textContent || '').trim().length > 0 && !['IMG', 'SVG', 'svg'].includes(e.tagName);
    }).slice(0, 6).map((e) => sel(e) + ' sw' + e.scrollWidth + ' cw' + e.clientWidth);
    const ctr = Array.from(document.querySelectorAll('a,button,input:not([type=hidden]):not([type=checkbox]):not([type=radio]),select,textarea')).filter(vis).filter((e) => getComputedStyle(e).position !== 'fixed');
    const over = [];
    for (let i = 0; i < ctr.length && over.length < 6; i++) for (let j = i + 1; j < ctr.length; j++) {
      const a = ctr[i], b = ctr[j]; if (a.contains(b) || b.contains(a)) continue;
      const ra = a.getBoundingClientRect(), rb = b.getBoundingClientRect();
      const ox = Math.min(ra.right, rb.right) - Math.max(ra.left, rb.left), oy = Math.min(ra.bottom, rb.bottom) - Math.max(ra.top, rb.top);
      if (ox > 4 && oy > 4) { over.push(sel(a) + ' x ' + sel(b) + ' ' + Math.round(ox) + 'x' + Math.round(oy)); if (over.length >= 6) break; }
    }
    res.overlaps = over;
    res.h1 = document.querySelectorAll('h1').length;
    res.title = document.title;
    res.docH = document.documentElement.scrollHeight;
    const txt = document.body.innerText || '';
    res.footerDemo = (txt.match(/Website demo/g) || []).length;
    res.lorem = /lorem ipsum/i.test(txt);
    return res;
  });
}

/** Nút Back to top có che nội dung footer không (cuộn xuống đáy). */
export async function bttCheck(page) {
  await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
  await page.waitForTimeout(500); // chờ transition hiện nút (chờ cố định bắt buộc: hiệu ứng CSS)
  return page.evaluate(() => {
    const b = document.querySelector('.mxt-btt');
    if (!b) return { exists: false };
    const cs = getComputedStyle(b);
    const r = b.getBoundingClientRect();
    const shown = cs.visibility !== 'hidden' && cs.opacity !== '0' && r.width > 0;
    const hits = [];
    document.querySelectorAll('footer a, footer p, footer li, footer h2, footer h3, footer small, footer span, footer button, footer input').forEach((e) => {
      if (b.contains(e)) return;
      const er = e.getBoundingClientRect();
      if (er.width === 0 || er.height === 0) return;
      const ox = Math.min(r.right, er.right) - Math.max(r.left, er.left), oy = Math.min(r.bottom, er.bottom) - Math.max(r.top, er.top);
      if (ox > 2 && oy > 2) hits.push((e.tagName + ' ' + (e.textContent || '').trim().slice(0, 30)));
    });
    return { exists: true, shown, rect: [Math.round(r.left), Math.round(r.top), Math.round(r.width), Math.round(r.height)], vw: innerWidth, vh: innerHeight, hits: hits.slice(0, 5) };
  });
}
