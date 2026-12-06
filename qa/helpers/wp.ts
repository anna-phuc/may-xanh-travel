import { execSync } from 'node:child_process';
import path from 'node:path';
import { SITE } from './sites';

const ROOT = path.join(__dirname, '..', '..');

/** Chạy WP-CLI cho site LocalWP đang test (qua scripts/wp.sh, đã có kiểm an toàn). Chỉ dùng lệnh ĐỌC hoặc tạo dữ liệu test, không xóa. */
export function wp(args: string): string {
  return execSync(`bash scripts/wp.sh ${SITE} ${args}`, { cwd: ROOT, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
}

/** Chạy một đoạn PHP (không lo dấu nháy) và trả về stdout. */
export function wpEval(php: string): string {
  const b64 = Buffer.from(php, 'utf8').toString('base64');
  return wp(`eval "eval(base64_decode('${b64}'));"`);
}

/** Email bị mu-plugin no-outbound-mail chặn và ghi log: trả về danh sách {time,to,subject,message}. */
export function mailLog(): Array<{ time: string; to: string | string[]; subject: string; message: string }> {
  const out = wpEval(`
    $dir = wp_upload_dir()['basedir'] . '/mail-log';
    $rows = array();
    foreach ( glob( $dir . '/*.json' ) ?: array() as $f ) { $rows[] = json_decode( file_get_contents( $f ), true ); }
    echo wp_json_encode( $rows );
  `);
  const start = out.indexOf('[');
  return start >= 0 ? JSON.parse(out.slice(start)) : [];
}
