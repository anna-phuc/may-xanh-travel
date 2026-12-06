import base from './playwright.config';
import { defineConfig } from '@playwright/test';

// Dùng Google Chrome cài sẵn trên máy khi bản Chromium của Playwright (1255) chưa được tải. Chạy: SITE=<slug> npx playwright test -c playwright.chrome.config.ts
export default defineConfig({
  ...base,
  use: { ...base.use, channel: 'chrome' },
});
