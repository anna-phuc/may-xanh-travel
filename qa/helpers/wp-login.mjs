// Đăng nhập wp-admin bằng Playwright cho các bước kiểm editor (minor-fix brief A4).
// Tài khoản lấy từ biến môi trường WP_ADMIN_USER / WP_ADMIN_PASSWORD do NGƯỜI CHẠY tự đặt trong shell.
// Helper KHÔNG đọc file .env và không bao giờ in tên đăng nhập hay mật khẩu.
//
//   import { hasAdminEnv, wpLogin } from '../helpers/wp-login.mjs';
//   if (!hasAdminEnv()) { console.log('cần QC kiểm giao diện'); } else { await wpLogin(page, 'http://localhost:8884'); }

/** True khi người chạy đã đặt đủ hai biến môi trường. */
export function hasAdminEnv() {
  return Boolean(process.env.WP_ADMIN_USER && process.env.WP_ADMIN_PASSWORD);
}

/**
 * Đăng nhập; trả về true khi vào được wp-admin. Ném lỗi (không kèm giá trị bí mật) nếu thiếu biến môi trường.
 * @param {import('playwright-core').Page} page
 * @param {string} base URL gốc của site, ví dụ http://localhost:8884
 */
export async function wpLogin(page, base) {
  if (!hasAdminEnv()) throw new Error('Thiếu WP_ADMIN_USER / WP_ADMIN_PASSWORD trong môi trường');
  await page.goto(base.replace(/\/$/, '') + '/wp-login.php');
  await page.fill('#user_login', process.env.WP_ADMIN_USER);
  await page.fill('#user_pass', process.env.WP_ADMIN_PASSWORD);
  await Promise.all([page.waitForURL(/wp-admin|two-factor|wp-login\.php\?action=/, { timeout: 30000 }), page.click('#wp-submit')]);
  return page.url().includes('/wp-admin');
}
