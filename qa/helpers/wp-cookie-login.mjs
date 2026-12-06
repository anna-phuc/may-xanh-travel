// Đăng nhập wp-admin bằng cookie tạm (user ID 1, hết hạn sau 1 giờ), KHÔNG dùng mật khẩu, KHÔNG đọc .env.
// Cookie sinh bằng WP-CLI: bash scripts/wp.sh <slug> eval '...' (chạy từ thư mục gốc dự án).
// Giá trị cookie chỉ nằm trong bộ nhớ của tiến trình Node: không in, không ghi file.
//
//   import { cookieLogin } from '../helpers/wp-cookie-login.mjs';
//   await cookieLogin(context, 'lans-kitchen');
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');

const PHP = [
  '$u = 1; $exp = time() + HOUR_IN_SECONDS;',
  'echo wp_json_encode( array(',
  "'auth' => array( 'name' => AUTH_COOKIE, 'value' => wp_generate_auth_cookie( $u, $exp, 'auth' ) ),",
  "'logged_in' => array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( $u, $exp, 'logged_in' ) ),",
  "'expires' => $exp ) );",
].join(' ');

/** Trả về mảng cookie cho Playwright (domain localhost). */
export function wpCookies(slug) {
  const out = execFileSync('bash', ['scripts/wp.sh', slug, 'eval', PHP], { cwd: ROOT, encoding: 'utf8' });
  const line = out.split('\n').reverse().find((l) => l.trim().startsWith('{'));
  const j = JSON.parse(line);
  const mk = (c, p) => ({ name: c.name, value: c.value, domain: 'localhost', path: p, httpOnly: true, secure: false, sameSite: 'Lax', expires: j.expires });
  return [
    mk(j.auth, '/wp-admin'),
    mk(j.auth, '/wp-content/plugins'),
    mk(j.logged_in, '/'),
  ];
}

/** Thêm cookie vào context Playwright. */
export async function cookieLogin(context, slug) {
  await context.addCookies(wpCookies(slug));
}
