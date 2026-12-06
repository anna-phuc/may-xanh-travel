import { test, expect, Page } from '@playwright/test';
import { wp } from '../helpers/wp';

// T02 SPIKE (may-xanh-travel, Builder) – WooCommerce trên SQLite: giỏ, checkout classic, đơn BACS, trang admin.
// Spec riêng của Builder, không thay test của QA.
// Chạy: cd qa && SITE=may-xanh-travel npx playwright test -c playwright.mxt-spike.config.ts
// - Ca đặt đơn tạo 1 ĐƠN THỬ THẬT (không xóa được theo luật) → chỉ chạy khi MXT_SPIKE_ORDER=1.
// - Ca trang admin cần WP_ADMIN_USER / WP_ADMIN_PASSWORD trong môi trường (QC xuất từ .env, không in ra); thiếu thì bỏ qua.
// Sản phẩm thử: SKU MXT-SPIKE-T02, 100.000 ₫, ảo, ẩn khỏi danh mục (tạo bằng WP-CLI trong spike).

test.describe.configure({ mode: 'serial' });

const BAD = /Fatal error|Parse error|Warning:|Notice:|SQLSTATE|syntax error|critical error|lỗi nghiêm trọng/i;

function spikeProductId(): string {
  const id = wp('post list --post_type=product --post_status=publish --meta_key=_sku --meta_value=MXT-SPIKE-T02 --field=ID');
  expect(id, 'cần sản phẩm thử SKU MXT-SPIKE-T02').toMatch(/^\d+$/);
  return id;
}

async function expectClean(page: Page) {
  const html = await page.content();
  expect(html).not.toMatch(BAD);
}

test('thêm vào giỏ 2 lần liên tiếp → 1 dòng, số lượng 2, giá VND', async ({ page }) => {
  const id = spikeProductId();
  for (let i = 0; i < 2; i++) {
    const res = await page.goto(`/?add-to-cart=${id}`);
    expect(res?.status(), 'add-to-cart').toBeLessThan(500);
    await expectClean(page);
  }
  const res = await page.goto('/cart/');
  expect(res?.status()).toBe(200);
  await expectClean(page);
  const rows = page.locator('form.woocommerce-cart-form tr.cart_item');
  await expect(rows).toHaveCount(1);
  await expect(rows.first().locator('input.qty')).toHaveValue('2');
  await expect(page.locator('.cart_totals .order-total')).toContainText('200.000');
  await expect(page.locator('.cart_totals .order-total')).toContainText('₫');
});

test('checkout classic + BACS → trang order-received (tạo 1 đơn thử)', async ({ page }) => {
  test.skip(process.env.MXT_SPIKE_ORDER !== '1', 'chỉ chạy khi MXT_SPIKE_ORDER=1 (tạo đơn thật)');
  const id = spikeProductId();
  await page.goto(`/?add-to-cart=${id}`);
  const statuses: number[] = [];
  page.on('response', (r) => { if (r.request().isNavigationRequest()) statuses.push(r.status()); });

  const res = await page.goto('/checkout/');
  expect(res?.status()).toBe(200);
  await expectClean(page);
  await expect(page.locator('form.checkout.woocommerce-checkout'), 'checkout classic (shortcode)').toHaveCount(1);

  await page.fill('#billing_first_name', 'Spike');
  await page.fill('#billing_last_name', 'Test T02');
  if (await page.locator('#billing_address_1').isVisible()) await page.fill('#billing_address_1', '1 Đường Thử Nghiệm');
  if (await page.locator('#billing_city').isVisible()) await page.fill('#billing_city', 'Hà Nội');
  if (await page.locator('#billing_postcode').isVisible()) await page.fill('#billing_postcode', '100000');
  await page.fill('#billing_phone', '0912345678');
  await page.fill('#billing_email', 'spike-t02@example.test');
  if (await page.locator('#order_comments').isVisible()) {
    await page.fill('#order_comments', 'ĐƠN THỬ SPIKE T02 – website demo, không có giá trị. Sẽ chuyển sang Đã hủy.');
  }
  await page.locator('#payment_method_bacs').check({ force: true });
  await page.waitForTimeout(500); // update_order_review AJAX
  await page.click('#place_order');
  await page.waitForURL(/order-received/, { timeout: 30_000 });

  expect(statuses.every((s) => s < 500), `không có 5xx: ${statuses.join(',')}`).toBeTruthy();
  await expectClean(page);
  const orderNo = (await page.locator('.woocommerce-order-overview__order strong').textContent())?.trim();
  expect(orderNo).toMatch(/^\d+$/);
  console.log(`SPIKE order id: ${orderNo}`);
});

test('wp-admin wc-settings tải 200 khi đăng nhập (QC)', async ({ page }) => {
  const user = process.env.WP_ADMIN_USER;
  const pass = process.env.WP_ADMIN_PASSWORD;
  test.skip(!user || !pass, 'cần WP_ADMIN_USER / WP_ADMIN_PASSWORD (QC)');
  await page.goto('/wp-login.php');
  await page.fill('#user_login', user!);
  await page.fill('#user_pass', pass!);
  await page.click('#wp-submit');
  await page.waitForURL(/wp-admin/);
  const res = await page.goto('/wp-admin/admin.php?page=wc-settings');
  expect(res?.status()).toBe(200);
  await expectClean(page);
  await expect(page.locator('form#mainform')).toHaveCount(1);
});
