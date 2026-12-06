import { defineConfig } from '@playwright/test';
import { SITE, CONFIG } from './helpers/sites';

// Chạy: SITE=xe-dich-journal npx playwright test
export default defineConfig({
  testDir: './tests',
  testMatch: [/common\.spec\.ts$/, new RegExp(`${SITE}\\.spec\\.ts$`)],
  outputDir: `./artifacts/${SITE}/test-results`,
  timeout: 90_000,
  expect: { timeout: 10_000 },
  fullyParallel: true,
  workers: 2,
  retries: 0,
  reporter: [
    ['list'],
    ['json', { outputFile: `./artifacts/${SITE}/results.json` }],
    ['html', { outputFolder: `./artifacts/${SITE}/html-report`, open: 'never' }],
  ],
  use: {
    baseURL: CONFIG.url,
    browserName: 'chromium',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [
    { name: 'mobile-375', use: { viewport: { width: 375, height: 812 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 } },
    { name: 'tablet-768', use: { viewport: { width: 768, height: 1024 }, isMobile: true, hasTouch: true } },
    { name: 'desktop-1280', use: { viewport: { width: 1280, height: 800 } } },
    { name: 'wide-1920', use: { viewport: { width: 1920, height: 1080 } } },
  ],
});
