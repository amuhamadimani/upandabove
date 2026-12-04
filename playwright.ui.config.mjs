import { defineConfig } from '@playwright/test';

/* The CMS screens on their own: the built script in a real browser, with the server's answers
   played back from a sample. No web server or database needed. */
export default defineConfig({
  testDir: 'tests/ui',
  testMatch: '*.spec.mjs',
  outputDir: 'test-results',
  reporter: 'line',
  use: { viewport: { width: 1440, height: 900 } },
});
