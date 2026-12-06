import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { SITE, CONFIG, pageList, slugify } from '../helpers/sites';

// Kiểm tra chung C-01…C-07 cho MỌI trang trong qa/urls/<site>.json, ở cả 3 khung hình.
// C-08 (PHP log), C-09 (mail log), C-10 (Lighthouse) chạy bằng script riêng trong qa/scripts/.

const PAGES = pageList();

for (const url of PAGES) {
  test(`C | ${url}`, async ({ page }, testInfo) => {
    const consoleErrors: string[] = [];
    page.on('console', (m) => { if (m.type() === 'error') consoleErrors.push(m.text()); });
    page.on('pageerror', (e) => consoleErrors.push(e.message));

    const res = await page.goto(url, { waitUntil: 'load' });
    await page.waitForLoadState('networkidle', { timeout: 8_000 }).catch(() => {});

    expect(res?.status() ?? 0, 'HTTP status của trang').toBeLessThan(400);

    // C-01 Không tràn ngang
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect.soft(overflow, 'C-01 số px tràn ngang').toBeLessThanOrEqual(1);

    // C-02 Không lỗi console
    expect.soft(consoleErrors, 'C-02 lỗi console JS').toEqual([]);

    // C-04 Mọi ảnh có alt (alt="" chấp nhận cho ảnh trang trí)
    const noAlt = await page.$$eval('img', (imgs) => imgs.filter((i) => !i.hasAttribute('alt')).map((i) => (i as HTMLImageElement).currentSrc || (i as HTMLImageElement).src));
    expect.soft(noAlt, 'C-04 ảnh thiếu thuộc tính alt').toEqual([]);

    // C-05 Title + meta description
    await expect.soft(page, 'C-05 thẻ title').toHaveTitle(/\S/);
    const desc = await page.locator('meta[name="description"]').first().getAttribute('content', { timeout: 1_000 }).catch(() => null);
    expect.soft((desc ?? '').trim().length, 'C-05 meta description').toBeGreaterThan(0);

    // C-06 Dòng demo ở footer (regex trong qa/sites.json)
    await expect.soft(page.locator('body'), 'C-06 dòng demo ở footer').toContainText(new RegExp(CONFIG.footerDemo, 'i'));

    // C-07 Accessibility (axe) – chỉ chạy ở desktop để tiết kiệm thời gian
    if (testInfo.project.name === 'desktop-1280') {
      // Chờ các transition/animation hữu hạn (vd. hiện dần khi cuộn) kết thúc: axe đo tương phản trên màu đã trộn alpha nên
      // đo giữa chừng cho kết quả sai (QC vòng 2: 1,0:1 giả ở thẻ đang fade-in). Giới hạn 3 giây.
      await page.evaluate(() => Promise.race([
        Promise.all(document.getAnimations().filter((a) => a.effect?.getTiming().iterations !== Infinity).map((a) => a.finished.catch(() => undefined))),
        new Promise((r) => setTimeout(r, 3000)),
      ]));
      const axe = await new AxeBuilder({ page }).analyze();
      const bad = axe.violations
        .filter((v) => v.impact === 'serious' || v.impact === 'critical')
        .map((v) => `${v.impact}: ${v.id} (${v.nodes.length} phần tử) – ${v.help}`);
      expect.soft(bad, 'C-07 lỗi axe serious/critical').toEqual([]);
    }

    // Ảnh chụp toàn trang để QA so với wireframe
    await page.screenshot({ path: `artifacts/${SITE}/${testInfo.project.name}/${slugify(url)}.png`, fullPage: true });
  });
}

// C-03 Link nội bộ không hỏng – chạy 1 lần ở desktop
test('C-03 | link nội bộ không hỏng', async ({ page, request, baseURL }, testInfo) => {
  test.skip(testInfo.project.name !== 'desktop-1280', 'chỉ chạy ở desktop');
  test.setTimeout(300_000);
  const origin = new URL(baseURL!).origin;
  const skip = /(wp-admin|wp-login|logout|add-to-cart|remove_item|\/feed\/?$|xmlrpc|wp-json|#|mailto:|tel:|zalo)/i;
  const links = new Set<string>();

  for (const url of PAGES) {
    await page.goto(url, { waitUntil: 'domcontentloaded' });
    const hrefs = await page.$$eval('a[href]', (as) => as.map((a) => (a as HTMLAnchorElement).href));
    for (const h of hrefs) if (h.startsWith(origin) && !skip.test(h)) links.add(h.split('#')[0]);
    if (links.size > 300) break;
  }

  const broken: string[] = [];
  for (const link of links) {
    const r = await request.get(link, { maxRedirects: 5 }).catch(() => null);
    if (!r || r.status() >= 400) broken.push(`${r?.status() ?? 'ERR'} ${link}`);
  }
  expect(broken, `C-03 link hỏng (đã kiểm ${links.size} link)`).toEqual([]);
});
