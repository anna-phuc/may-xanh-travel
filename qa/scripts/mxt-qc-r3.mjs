// QC r3 may-xanh-travel – My account sau sửa BUG-018…021 (6 khung), nút hiện mật khẩu, nhãn trạng thái, hồi quy nhanh.
// Dùng: QC_DIR=qc-r3 QC_SECRET_DIR=… node scripts/mxt-qc-r3.mjs account|regress [vp,vp] . Không tạo đơn/đặt chỗ; không thử mật khẩu sai.
import { chromium } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import fs from 'node:fs';
import path from 'node:path';
import { BASE, HEIGHTS, VPS, audit, jl, shot } from './mxt-qc-lib.mjs';

const mode = process.argv[2] || 'account';
const vps = process.argv[3] ? process.argv[3].split(',').map(Number) : VPS;
const SECRET = process.env.QC_SECRET_DIR;
const clean = (s) => s.replace(/\s+/g, ' ').replace(/(key|t|reset-token)=[A-Za-z0-9_]+/g, '$1=…');
const EN = /\b(the|and|your|you|please|with|for|this|that|are|not|was|from|read more|sorry|browse|download|downloads|dashboard|orders?|address(es)?|account|logout|log out|view|invalid|error)\b/i;
const browser = await chromium.launch({ channel: 'chrome' });
const note = (vw, n, e) => { console.log(vw, n, JSON.stringify(e).slice(0, 700)); jl(mode, { vw, n, ...e }); };

// Hình học nút hiện mật khẩu so với ô nhập
const eyeGeo = (p) => p.evaluate(() => [...document.querySelectorAll('button.show-password-input')].map((b) => {
  const inp = b.closest('.password-input')?.querySelector('input') || b.parentElement.querySelector('input');
  const rb = b.getBoundingClientRect(); const ri = inp.getBoundingClientRect(); const cs = getComputedStyle(b);
  return { id: inp.id || inp.name, btn: [Math.round(rb.width), Math.round(rb.height)], dy: +((rb.top + rb.height / 2) - (ri.top + ri.height / 2)).toFixed(1), inH: Math.round(ri.height), inside: rb.top >= ri.top - 1 && rb.bottom <= ri.bottom + 1, translate: cs.translate, vis: rb.width > 0 };
}));

async function pageCheck(p, ctxTag, vw, name, url, extra = {}) {
  const errs = []; const h = (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 140)); }; p.on('console', h);
  const r = await p.goto(BASE + url, { waitUntil: 'networkidle' }); await p.waitForTimeout(400);
  const a = await audit(p);
  const ax = await new AxeBuilder({ page: p }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice']).analyze();
  await shot(p, `r3-${name}-${vw}`, true);
  const mainText = clean(await p.locator('main').innerText());
  const nav = await p.evaluate(() => {
    const n = document.querySelector('.woocommerce-MyAccount-navigation'); if (!n) return null;
    const c = document.querySelector('.woocommerce-MyAccount-content'); const rn = n.getBoundingClientRect(); const rc = c ? c.getBoundingClientRect() : null;
    return { items: [...n.querySelectorAll('li')].map((l) => l.textContent.trim().replace(/\s+/g, ' ')), nav: [Math.round(rn.left), Math.round(rn.top + scrollY), Math.round(rn.width)], content: rc ? [Math.round(rc.left), Math.round(rc.top + scrollY), Math.round(rc.width)] : null, hello: (n.querySelector('.mxt-acc-hello, [class*=hello]') || {}).textContent };
  });
  p.off('console', h);
  const row = { url: clean(p.url().replace(BASE, '')), status: r.status(), h1: a.h1, demo: a.footerDemo, sw: a.scrollW, vwd: a.vw, over: a.overflowEls, axe: ax.violations.map((v) => v.id + ':' + v.impact),
    small: a.smallTargets.filter((s) => !/skip-link/.test(s)), enWords: (mainText.match(new RegExp(EN.source, 'gi')) || []).slice(0, 6), nav, errs, ...extra };
  note(vw, name, row); return { row, mainText };
}

if (mode === 'account') {
  for (const vw of vps) {
    const ctx = await browser.newContext({ viewport: { width: vw, height: HEIGHTS[vw] || 900 }, storageState: path.join(SECRET, 'state.json') });
    const p = await ctx.newPage();
    const pay = fs.readFileSync(path.join(SECRET, 'payurl.txt'), 'utf8').trim().replace(BASE, '');
    for (const [name, url] of [['dashboard', '/tai-khoan/'], ['orders', '/tai-khoan/orders/'], ['view-order', '/tai-khoan/view-order/180/'], ['addresses', '/tai-khoan/edit-address/'], ['edit-billing', '/tai-khoan/edit-address/billing/'], ['order-pay', pay]]) {
      const { mainText } = await pageCheck(p, 'acc', vw, name, url);
      if (name === 'orders' || name === 'view-order') note(vw, name + '-labels', { hasTamGiu: /Tạm giữ/.test(mainText), hasDaHuy: /Đã huỷ/.test(mainText), hasDaHuyWoo: /Đã hủy/.test(mainText), status: (mainText.match(/(hiện tại là|Đã huỷ|Đã hủy|Tạm giữ|Chờ thanh toán|Đã xác nhận)[^.]{0,30}/) || [''])[0] });
    }
    // edit-account: nút hiện mật khẩu
    const { row } = await pageCheck(p, 'acc', vw, 'edit-account', '/tai-khoan/edit-account/');
    const eyes = await eyeGeo(p);
    note(vw, 'edit-account-eyes', { eyes, ok: eyes.length === 3 && eyes.every((e) => Math.abs(e.dy) <= 2 && e.btn[0] >= 44 && e.btn[1] >= 44 && e.inside) });
    // downloads → 302
    const resp = await ctx.request.get(BASE + '/tai-khoan/downloads/', { maxRedirects: 0 });
    note(vw, 'downloads-302', { status: resp.status(), location: (resp.headers()['location'] || '').replace(BASE, '') });
    await pageCheck(p, 'acc', vw, 'downloads-followed', '/tai-khoan/downloads/');
    await ctx.close();
  }
}

if (mode === 'login-eyes') {
  for (const vw of vps) {
    const ctx = await browser.newContext({ viewport: { width: vw, height: HEIGHTS[vw] || 900 } });
    const p = await ctx.newPage();
    await pageCheck(p, 'login', vw, 'login', '/tai-khoan/');
    const eyes = await eyeGeo(p);
    note(vw, 'login-eyes', { eyes, ok: eyes.length >= 1 && eyes.every((e) => Math.abs(e.dy) <= 2 && e.btn[0] >= 44 && e.btn[1] >= 44 && e.inside) });
    await ctx.close();
  }
}

if (mode === 'regress') {
  const SEARCH = '/tim-chuyen/?trip=oneway&from=HAN&to=SGN&date=2026-12-10&adults=2&children=1&infants=1&cabin=eco';
  for (const vw of vps) {
    const ctx = await browser.newContext({ viewport: { width: vw, height: HEIGHTS[vw] || 900 }, reducedMotion: 'reduce' });
    for (const [name, url] of [['home', '/'], ['results', SEARCH], ['pax-empty', '/hanh-khach/'], ['checkout-empty', '/thanh-toan/'], ['lookup', '/tra-cuu-dat-cho/']]) {
      const p = await ctx.newPage();
      await pageCheck(p, 'reg', vw, name, url);
      await p.close();
    }
    await ctx.close();
  }
}
await browser.close();
