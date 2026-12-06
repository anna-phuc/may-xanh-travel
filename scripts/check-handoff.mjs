#!/usr/bin/env node
// Kiểm tra cấu trúc đầu ra của từng Agent (không dùng AI – kết quả lặp lại được).
// Dùng:  node scripts/check-handoff.mjs <slug> <plan|design|build|qc|review>
//        node scripts/check-handoff.mjs <slug>            (kiểm mọi giai đoạn đã có file)
//        node scripts/check-handoff.mjs --all             (bảng tóm tắt 5 site)
// Mã thoát: 0 = đạt, 1 = có lỗi. Chỉ đọc file, không sửa gì.
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';

const ROOT = path.resolve(path.dirname(new URL(import.meta.url).pathname), '..');
const read = (p) => (fs.existsSync(p) ? fs.readFileSync(p, 'utf8') : null);
const lastGate = (txt) => {
  const lines = (txt || '').trim().split('\n').map((l) => l.trim()).filter(Boolean);
  const last = lines[lines.length - 1] || '';
  return last.startsWith('GATE:') ? last.slice(5).trim() : null;
};
const rows = (txt, re) => (txt.match(re) || []).length;
const codes = (txt, re) => [...new Set(txt.match(re) || [])];

function stage(slug, name) {
  const dir = path.join(ROOT, 'sites', slug);
  const h = (f) => path.join(dir, 'handoff', f);
  const errs = [];
  const warn = [];
  const need = (cond, msg) => { if (!cond) errs.push(msg); };
  const gateOk = (txt, file, allowed) => {
    const g = lastGate(txt);
    need(g !== null, `${file}: dòng cuối phải là "GATE: …"`);
    if (g && /\(|\|/.test(g)) errs.push(`${file}: GATE vẫn là chữ mẫu "${g}"`);
    if (g && !allowed.some((a) => g.startsWith(a))) errs.push(`${file}: GATE "${g}" không hợp lệ (${allowed.join(' / ')})`);
    return g;
  };

  if (name === 'plan') {
    const t = read(h('PLAN.md'));
    if (!t) return { errs: ['Thiếu handoff/PLAN.md'], warn };
    gateOk(t, 'PLAN.md', ['PASS', 'BLOCKED']);
    const tasks = [...new Set(t.split('\n').map((l) => (l.match(/^\|\s*(T\d{2})\s*\|/) || [])[1]).filter(Boolean))];
    need(tasks.length >= 3, `PLAN.md: cần ≥ 3 task dạng T01 trong bảng (có ${tasks.length})`);
    const acs = codes(t, /\bS\d-AC\d+\b/g);
    need(acs.length >= 3, `PLAN.md: cần ≥ 3 tiêu chí riêng dạng S3-AC1 (có ${acs.length})`);
    const cs = codes(t, /\bC-\d{1,2}\b/g);
    need(cs.length >= 10, `PLAN.md: cần chép QC checklist chung C-01…C-11 (có ${cs.length})`);
    need(!/lorem ipsum dolor/i.test(t), 'PLAN.md: có Lorem ipsum');
    // mỗi dòng tiêu chí phải trỏ tới ít nhất 1 task có thật
    for (const line of t.split('\n').filter((l) => /^\|\s*(S\d-AC\d+|C-\d{1,2})\s*\|/.test(l))) {
      const refs = line.match(/\bT\d{2}\b/g) || [];
      const code = line.match(/(S\d-AC\d+|C-\d{1,2})/)[1];
      if (!refs.length) warn.push(`PLAN.md: tiêu chí ${code} chưa gắn task`);
      for (const r of refs) if (!tasks.includes(r)) errs.push(`PLAN.md: ${code} trỏ tới ${r} không có trong bảng task`);
    }
  }

  if (name === 'design') {
    const t = read(h('design.md'));
    if (!t) return { errs: ['Thiếu handoff/design.md'], warn };
    gateOk(t, 'design.md', ['PASS', 'BLOCKED']);
    const d = path.join(dir, 'design');
    try { JSON.parse(read(path.join(d, 'tokens.json')) || 'x'); } catch { errs.push('design/tokens.json thiếu hoặc không phải JSON hợp lệ'); }
    const wf = fs.existsSync(path.join(d, 'wireframes')) ? fs.readdirSync(path.join(d, 'wireframes')).filter((f) => f.endsWith('.html')) : [];
    need(wf.length >= 2, `design/wireframes: cần ≥ 2 file .html (có ${wf.length})`);
    for (const f of wf) {
      const html = read(path.join(d, 'wireframes', f));
      if (/lorem ipsum dolor/i.test(html)) errs.push(`wireframes/${f}: có Lorem ipsum`);
      if (!/<meta[^>]+viewport/i.test(html)) warn.push(`wireframes/${f}: thiếu meta viewport`);
    }
    need(fs.existsSync(path.join(d, 'logo.svg')), 'Thiếu design/logo.svg');
    need(fs.existsSync(path.join(d, 'favicon.svg')), 'Thiếu design/favicon.svg');
    const assets = fs.existsSync(path.join(d, 'assets')) ? fs.readdirSync(path.join(d, 'assets')).filter((f) => /\.(jpe?g|png|webp|avif)$/i.test(f)) : [];
    if (assets.length) {
      const credits = read(path.join(d, 'assets', 'CREDITS.md')) || '';
      for (const a of assets) if (!credits.includes(a)) errs.push(`assets/${a}: chưa ghi nguồn trong CREDITS.md`);
    }
    need(/\d+(\.\d+)?\s*:\s*1/.test(t), 'design.md: chưa ghi tỷ lệ tương phản (ví dụ 7.1:1)');
  }

  if (name === 'build') {
    const t = read(h('BUILD-LOG.md'));
    if (!t) return { errs: ['Thiếu handoff/BUILD-LOG.md'], warn };
    gateOk(t, 'BUILD-LOG.md', ['PASS', 'BLOCKED']);
    for (const sha of codes(t, /\b[0-9a-f]{7,40}\b/g)) {
      try { execFileSync('git', ['cat-file', '-e', `${sha}^{commit}`], { cwd: ROOT, stdio: 'ignore' }); }
      catch { if (/[a-f]/.test(sha) && /\d/.test(sha)) errs.push(`BUILD-LOG.md: commit ${sha} không tồn tại trong git`); }
    }
    // quét bí mật trong code tự viết
    const scan = (p) => {
      if (!fs.existsSync(p)) return;
      for (const e of fs.readdirSync(p, { withFileTypes: true })) {
        const f = path.join(p, e.name);
        if (e.isDirectory()) { if (!['node_modules', 'vendor', 'uploads'].includes(e.name)) scan(f); continue; }
        if (!/\.(php|js|json|sh|ts|css|html|md)$/.test(e.name)) continue;
        const s = read(f);
        if (/\b(sk|rk|pk)_(live|test)_[A-Za-z0-9]{12,}/.test(s)) errs.push(`Có khóa API trong ${path.relative(ROOT, f)}`);
        if (/(password|passwd|pwd)\s*[=:]\s*['"][^'"\s$]{6,}['"]/i.test(s)) warn.push(`Có thể có mật khẩu viết cứng: ${path.relative(ROOT, f)}`);
        if (/\b(var_dump|print_r)\s*\(/.test(s) && e.name.endsWith('.php')) warn.push(`Còn debug code: ${path.relative(ROOT, f)}`);
      }
    };
    scan(path.join(dir, 'wp-content'));
    scan(path.join(dir, 'seed'));
  }

  if (name === 'qc') {
    const t = read(h('QC-REPORT.md'));
    if (!t) return { errs: ['Thiếu handoff/QC-REPORT.md'], warn };
    gateOk(t, 'QC-REPORT.md', ['PASS', 'FAIL']);
    const plan = read(h('PLAN.md')) || '';
    for (const c of codes(plan, /\bS\d-AC\d+\b/g)) if (!t.includes(c)) errs.push(`QC-REPORT.md: thiếu kết quả cho ${c}`);
    for (const line of t.split('\n').filter((l) => /\|\s*PASS\s*\|/.test(l))) {
      const cells = line.split('|').map((c) => c.trim());
      const ev = cells[cells.length - 2];
      if (!ev) errs.push(`QC-REPORT.md: dòng PASS không có bằng chứng → ${cells[1]}`);
    }
    if (lastGate(t) === 'PASS' && /\|\s*(Blocker|Major)\s*\|/.test(t.split('## Bug list')[1] || '')) {
      errs.push('QC-REPORT.md: GATE PASS nhưng Bug list còn Blocker/Major');
    }
  }

  if (name === 'review') {
    const t = read(h('REVIEW.md'));
    if (!t) return { errs: ['Thiếu handoff/REVIEW.md'], warn };
    const g = gateOk(t, 'REVIEW.md', ['APPROVED', 'CHANGES_REQUESTED']);
    if (g === 'APPROVED') {
      need(fs.existsSync(path.join(dir, 'README.md')), 'APPROVED nhưng thiếu sites/<slug>/README.md');
      const rel = read(h('RELEASE.md')) || '';
      need(/Việc của bạn/.test(rel), 'APPROVED nhưng RELEASE.md thiếu mục "Việc của bạn"');
      if (/\|\s*(Blocker|Major)\s*\|/.test(t.split('## Yêu cầu sửa')[1] || '')) errs.push('REVIEW.md: APPROVED nhưng còn mục Blocker/Major');
      // Bản tĩnh cho Vercel
      const st = path.join(ROOT, 'static', slug);
      need(fs.existsSync(path.join(st, 'index.html')), `APPROVED nhưng chưa có bản tĩnh static/${slug}/index.html`);
      need(fs.existsSync(path.join(st, '404.html')), `Bản tĩnh thiếu static/${slug}/404.html`);
      if (fs.existsSync(st)) {
        const walk = (p) => fs.readdirSync(p, { withFileTypes: true }).flatMap((e) =>
          e.isDirectory() ? walk(path.join(p, e.name)) : [path.join(p, e.name)]);
        const files = walk(st).filter((f) => /\.(html|xml|txt|css|js|json)$/.test(f));
        // Host .local chỉ tính khi là URL (sau "//"): tránh báo nhầm chuỗi như "lighting-color.local" trong JS của Elementor.
        const leaks = files.filter((f) => /localhost:\d{2,5}|\/\/[a-z0-9-]+\.local\b|wp-login\.php/.test(read(f)));
        for (const f of leaks.slice(0, 10)) errs.push(`Bản tĩnh còn link localhost hoặc wp-login: ${path.relative(ROOT, f)}`);
        const admin = files.filter((f) => /wp-admin\//.test(read(f)));
        if (admin.length) warn.push(`${admin.length} file tĩnh nhắc tới /wp-admin/ (thường là admin-ajax.php – vô hại nhưng không chạy trên Vercel)`);
        const html = files.filter((f) => f.endsWith('.html'));
        const noBanner = html.filter((f) => !/role="note"/.test(read(f)));
        if (noBanner.length) warn.push(`${noBanner.length} trang tĩnh chưa có dải thông báo bản tĩnh`);
      }
    }
  }
  return { errs, warn };
}

const STAGES = { plan: 'PLAN.md', design: 'design.md', build: 'BUILD-LOG.md', qc: 'QC-REPORT.md', review: 'REVIEW.md' };
const [a, b] = process.argv.slice(2);

if (a === '--all' || !a) {
  const sites = fs.readdirSync(path.join(ROOT, 'sites')).filter((s) => fs.existsSync(path.join(ROOT, 'sites', s, 'handoff')));
  console.log('| Site | ' + Object.keys(STAGES).join(' | ') + ' | Duyệt |');
  console.log('| --- |' + ' --- |'.repeat(Object.keys(STAGES).length + 1));
  for (const s of sites) {
    const cells = Object.values(STAGES).map((f) => lastGate(read(path.join(ROOT, 'sites', s, 'handoff', f))) || '—');
    const st = read(path.join(ROOT, 'sites', s, 'handoff', 'STATUS.md')) || '';
    const ok = ['PLAN', 'DESIGN'].filter((k) => new RegExp(`${k} đã duyệt`).test(st)).join('+') || '—';
    console.log(`| ${s} | ${cells.map((c) => (/\(|\|/.test(c) ? 'chưa chạy' : c)).join(' | ')} | ${ok} |`);
  }
  process.exit(0);
}

const slug = a;
if (!fs.existsSync(path.join(ROOT, 'sites', slug))) { console.error(`Không có sites/${slug}`); process.exit(1); }
const list = b ? [b] : Object.keys(STAGES).filter((k) => {
  const g = lastGate(read(path.join(ROOT, 'sites', slug, 'handoff', STAGES[k])));
  return g && !/\(|\|/.test(g);
});
if (b && !STAGES[b]) { console.error(`Giai đoạn "${b}" không hợp lệ: ${Object.keys(STAGES).join(', ')}`); process.exit(1); }
let bad = 0;
for (const s of list) {
  const { errs, warn } = stage(slug, s);
  console.log(`${errs.length ? '✗' : '✓'} ${slug} · ${s}`);
  for (const e of errs) console.log(`   lỗi: ${e}`);
  for (const w of warn) console.log(`   lưu ý: ${w}`);
  bad += errs.length;
}
if (!list.length) console.log(`${slug}: chưa có giai đoạn nào hoàn thành.`);
process.exit(bad ? 1 : 0);
