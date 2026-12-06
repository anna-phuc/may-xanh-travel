import base from './playwright.chrome.config';
import { defineConfig } from '@playwright/test';

// T02 SPIKE (may-xanh-travel) – spec riêng của Builder, không thay test của QA.
// Chạy: cd qa && SITE=may-xanh-travel npx playwright test -c playwright.mxt-spike.config.ts
// Một project, một worker: ca đặt đơn (MXT_SPIKE_ORDER=1) chỉ tạo đúng 1 đơn thử mỗi lần chạy.
export default defineConfig({
  ...base,
  testMatch: [/may-xanh-travel-spike-woo\.spec\.ts$/],
  outputDir: './artifacts/may-xanh-travel/spike-results',
  reporter: [['list']],
  workers: 1,
  fullyParallel: false,
  projects: (base.projects ?? []).filter((p) => p.name === 'desktop-1280'),
});
