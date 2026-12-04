import { defineConfig } from '@playwright/test';

/* VISUAL_TARGET=baseline photographs the old static site (tests/fixtures/site);
   without it the Laravel app is photographed and compared with those pictures. */
const baseline = process.env.VISUAL_TARGET === 'baseline';
const port = baseline ? 8791 : 8790;

export default defineConfig({
  testDir: 'tests/visual',
  testMatch: '*.spec.mjs',
  outputDir: 'test-results',
  snapshotPathTemplate: 'tests/visual/baseline/{arg}{ext}',
  fullyParallel: true,
  workers: 2,
  reporter: 'line',
  timeout: 60_000,
  expect: { timeout: 20_000, toHaveScreenshot: { maxDiffPixelRatio: 0.001, animations: 'disabled' } },
  use: {
    baseURL: `http://127.0.0.1:${port}`,
    contextOptions: { reducedMotion: 'reduce' },
  },
  webServer: {
    command: baseline
      ? `php -S 127.0.0.1:${port} -t tests/fixtures/site`
      : `php artisan serve --host=127.0.0.1 --port=${port}`,
    url: `http://127.0.0.1:${port}/work.html`,
    reuseExistingServer: false,
    stderr: 'ignore',
  },
});
