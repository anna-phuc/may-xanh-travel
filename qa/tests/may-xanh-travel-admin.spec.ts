import fs from 'node:fs';
import { test, expect, Page } from '@playwright/test';
import { wp } from '../helpers/wp';

// T18 (may-xanh-travel, Builder viết sẵn cho QC) – trang quản trị "Mây Xanh": Đặt chỗ, Lịch bay, Xuất CSV.
// Cần đăng nhập: QC xuất WP_ADMIN_USER / WP_ADMIN_PASSWORD (từ sites/may-xanh-travel/.env, không in ra). Thiếu → bỏ qua.
// Tuỳ chọn:
//   MXT_AUTHOR_USER / MXT_AUTHOR_PASSWORD – tài khoản vai trò author hư cấu (kiểm bị từ chối).
//   MXT_CONFIRM_REF – mã một đặt chỗ CHUYỂN KHOẢN đang "Chờ thanh toán" để bấm "Xác nhận thanh toán" (đổi dữ liệu thật,
//                     gửi email xác nhận vào mail-catcher). Không đặt → bỏ qua ca này.
// Chạy: cd qa && SITE=may-xanh-travel WP_ADMIN_USER=… WP_ADMIN_PASSWORD=… npx playwright test -c playwright.mxt-admin.config.ts
// Ca sửa giá ghi lại giá cũ ngay sau khi kiểm (không để lệch dữ liệu). Truy vấn DB chỉ đọc qua qa/helpers/mxt-query.php.

test.describe.configure({ mode: 'serial' });

const USER = process.env.WP_ADMIN_USER ?? '';
const PASS = process.env.WP_ADMIN_PASSWORD ?? '';
const BAD = /Fatal error|Warning:|Notice:|Deprecated:|SQLSTATE/;
const q = (args: string) => wp(`eval-file qa/helpers/mxt-query.php ${args}`);

async function login(page: Page, user: string, pass: string) {
  await page.goto('/wp-login.php');
  await page.fill('#user_login', user);
  await page.fill('#user_pass', pass);
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
}

test.describe('quản trị Mây Xanh (đăng nhập quản trị)', () => {
  test.skip(!USER || !PASS, 'cần WP_ADMIN_USER / WP_ADMIN_PASSWORD');

  test.beforeEach(async ({ page }) => {
    await login(page, USER, PASS);
  });

  test('danh sách đúng số đặt chỗ, lọc trạng thái, tìm theo mã, chi tiết', async ({ page }) => {
    const res = await page.goto('/wp-admin/admin.php?page=mxt-bookings');
    expect(res?.status()).toBe(200);
    expect(await page.content()).not.toMatch(BAD);
    await expect(page.locator('.subsubsub .all .count')).toHaveText(`(${q('count')})`);
    for (const st of ['pending', 'confirmed', 'cancelled']) {
      await page.goto(`/wp-admin/admin.php?page=mxt-bookings&status=${st}`);
      const n = Number(q(`count ${st}`));
      await expect(page.locator(`.subsubsub .${st} .count`)).toHaveText(`(${n})`);
      if (n > 0 && n <= 20) await expect(page.locator('tbody#the-list tr')).toHaveCount(n);
    }
    const ref = q('latest-ref');
    await page.goto(`/wp-admin/admin.php?page=mxt-bookings&s=${ref}`);
    await expect(page.locator('tbody#the-list tr')).toHaveCount(1);
    await expect(page.locator('tbody#the-list')).toContainText(ref);
    await page.locator('tbody#the-list a.row-title').click();
    await expect(page.locator('h1')).toContainText(ref);
    await expect(page.locator('.mxt-adm-kv')).toContainText('₫');
    expect(await page.content()).not.toMatch(BAD);
  });

  test('nonce sai bị từ chối (403), không đổi trạng thái', async ({ page }) => {
    const id = q('active-id');
    test.skip(id === '0', 'không có đặt chỗ pending/confirmed');
    const before = q(`status ${id}`);
    const res = await page.goto(`/wp-admin/admin-post.php?action=mxt_booking_action&do=cancel&booking=${id}&_wpnonce=sai123`);
    expect(res?.status()).toBe(403);
    expect(q(`status ${id}`)).toBe(before);
  });

  test('sửa giá chuyến-ngày → /wp-json/mxt/v1/search phản ánh; ghế âm bị từ chối', async ({ page, request }) => {
    const day = JSON.parse(q('day')) as { id: string; flight_date: string; price_eco: string; seats_eco: string; flight_no: string };
    const newPrice = Number(day.price_eco) + 7000;
    await page.goto(`/wp-admin/admin.php?page=mxt-flight-days&edit=${day.id}`);
    await page.fill('#mxt-price-eco', String(newPrice));
    await Promise.all([page.waitForNavigation(), page.click('#submit')]);
    await expect(page.locator('.notice-success')).toBeVisible();
    const s = await (await request.get(`/wp-json/mxt/v1/search?from=HAN&to=SGN&date=${day.flight_date}&adults=1`)).json();
    const hit = (s.results as Array<Record<string, unknown>>).find((r) => r.flight_no === day.flight_no);
    expect(JSON.stringify(hit)).toContain(String(newPrice + 450000));
    // ghế âm → từ chối, không lưu
    await page.goto(`/wp-admin/admin.php?page=mxt-flight-days&edit=${day.id}`);
    await page.locator('#mxt-seats-eco').evaluate((el: HTMLInputElement) => { el.removeAttribute('min'); el.value = '-5'; });
    await Promise.all([page.waitForNavigation(), page.click('#submit')]);
    await expect(page.locator('.notice-error')).toBeVisible();
    expect(q(`day-col ${day.id} seats_eco`)).toBe(String(Number(day.seats_eco)));
    // trả giá cũ
    await page.goto(`/wp-admin/admin.php?page=mxt-flight-days&edit=${day.id}`);
    await page.fill('#mxt-price-eco', String(Number(day.price_eco)));
    await Promise.all([page.waitForNavigation(), page.click('#submit')]);
    expect(q(`day-col ${day.id} price_eco`)).toBe(String(Number(day.price_eco)));
  });

  test('tải CSV: BOM UTF-8, đúng cột, "Hà Nội" đúng dấu, chống CSV injection', async ({ page }) => {
    await page.goto('/wp-admin/admin.php?page=mxt-export');
    const [dl] = await Promise.all([page.waitForEvent('download'), page.click('#submit')]);
    const buf = fs.readFileSync(await dl.path());
    expect(buf.subarray(0, 3).toString('hex')).toBe('efbbbf');
    const text = buf.toString('utf8');
    expect(text.split('\n')[0]).toContain('Mã đặt chỗ');
    expect(text).toContain('Hà Nội');
    expect(text.trim().split('\n').length - 1).toBe(Number(q('count')));
    expect(q('csv-cell')).toBe("'=SUM(A1)|'+1|'-2|'@x|Hà Nội");
  });

  test('xác nhận thanh toán chuyển khoản → confirmed (MXT_CONFIRM_REF)', async ({ page }) => {
    const ref = process.env.MXT_CONFIRM_REF ?? '';
    test.skip(!ref, 'đặt MXT_CONFIRM_REF=<mã đặt chỗ chuyển khoản đang chờ>');
    await page.goto(`/wp-admin/admin.php?page=mxt-bookings&s=${ref}`);
    page.on('dialog', (d) => d.accept());
    await Promise.all([page.waitForNavigation(), page.locator('tbody#the-list .row-actions .confirm a').click()]);
    await expect(page.locator('.notice-success')).toBeVisible();
    expect(q(`status ${ref}`)).toBe('confirmed');
  });
});

test.describe('quản trị Mây Xanh – không quyền', () => {
  test('chưa đăng nhập → trang đăng nhập; admin-post → 400', async ({ page }) => {
    await page.goto('/wp-admin/admin.php?page=mxt-bookings');
    expect(page.url()).toContain('wp-login.php');
    const r = await page.request.get('/wp-admin/admin-post.php?action=mxt_export_csv');
    expect(r.status()).toBe(400);
  });

  test('vai trò author bị từ chối', async ({ page }) => {
    const u = process.env.MXT_AUTHOR_USER ?? '';
    const p = process.env.MXT_AUTHOR_PASSWORD ?? '';
    test.skip(!u || !p, 'cần MXT_AUTHOR_USER / MXT_AUTHOR_PASSWORD');
    await login(page, u, p);
    const res = await page.goto('/wp-admin/admin.php?page=mxt-bookings');
    expect(res?.status()).toBe(403);
    const r2 = await page.goto('/wp-admin/admin-post.php?action=mxt_booking_action&do=cancel&booking=1&_wpnonce=x');
    expect(r2?.status()).toBe(403);
  });
});
