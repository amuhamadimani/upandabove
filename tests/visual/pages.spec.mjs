import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

const { works } = JSON.parse(readFileSync(new URL('../fixtures/site-content.json', import.meta.url)));
const pages = {
  home: '/',
  works: '/work.html',
  ...Object.fromEntries(works.map((w) => [`work-${w.slug}`, `/works/${w.slug}.html`])),
};

for (const [name, path] of Object.entries(pages)) {
  for (const width of [1440, 768, 390]) {
    test(`${name} at ${width}`, async ({ page }) => {
      await page.setViewportSize({ width, height: 900 });
      await page.route(/\.(mp4|webm)(\?.*)?$/, (route) => route.abort()); // the video stays on its poster
      const response = await page.goto(path);
      expect(response.status()).toBe(200);
      const broken = await page.evaluate(async () => {
        const wait = (ms) => new Promise((done) => setTimeout(done, ms));
        document.querySelectorAll('img[loading="lazy"]').forEach((img) => { img.loading = 'eager'; });
        await document.fonts.ready;
        for (let y = 0; y < document.body.scrollHeight; y += innerHeight / 2) {
          scrollTo(0, y);
          await wait(50);
        }
        scrollTo(0, 0);
        await Promise.all([...document.images].map((img) => img.decode().catch(() => {})));
        return [...document.images].filter((img) => !img.naturalWidth).map((img) => img.getAttribute('src'));
      });
      expect(broken).toEqual([]);
      await page.waitForLoadState('networkidle');
      await expect(page).toHaveScreenshot(`${name}-${width}.png`, { fullPage: true });
    });
  }
}
