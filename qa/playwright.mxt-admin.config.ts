import base from './playwright.chrome.config';
import { defineConfig } from '@playwright/test';

// T18 (may-xanh-travel) – spec quản trị viết sẵn cho QC (cần WP_ADMIN_USER / WP_ADMIN_PASSWORD; thiếu thì bỏ qua).
// Chạy: cd qa && SITE=may-xanh-travel WP_ADMIN_USER=… WP_ADMIN_PASSWORD=… npx playwright test -c playwright.mxt-admin.config.ts
export default defineConfig({
  ...base,
  testMatch: [/may-xanh-travel-admin\.spec\.ts$/],
  outputDir: './artifacts/may-xanh-travel/admin-results',
  reporter: [['list']],
  workers: 1,
  fullyParallel: false,
  use: { ...base.use, acceptDownloads: true },
  projects: (base.projects ?? []).filter((p) => p.name === 'desktop-1280'),
});
