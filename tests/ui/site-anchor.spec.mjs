import { test, expect } from '@playwright/test';
import { openHome } from './site.mjs';

/* The home page reached at one of its sections, as from the menu on another page. */
test.use({ viewport: { width: 1470, height: 836 } }); // a 13" laptop

const flowTop = (page) => page.locator('[data-framework]').evaluate((el) => el.getBoundingClientRect().top / window.innerHeight);

test('opening the About section does not leave the U+A flow empty', async ({ page }) => {
  await openHome(page, '/#about');
  await expect.poll(() => flowTop(page)).toBeLessThan(0.8); // on screen, but below the line that starts it while scrolling
  expect(await flowTop(page)).toBeGreaterThan(0.55);

  await expect(page.locator('[data-framework]')).toHaveClass(/is-done/, { timeout: 8000 });
});

test('so does gliding there from the menu', async ({ page }) => {
  await openHome(page, '/');
  await page.waitForTimeout(800);

  await page.locator('header a[href="#about"]').first().click();

  await expect(page.locator('[data-framework]')).toHaveClass(/is-done/, { timeout: 8000 });
});

test('at the top of the page the flow waits to be reached', async ({ page }) => {
  await openHome(page, '/');
  await page.waitForTimeout(2000);

  await expect(page.locator('[data-framework]')).not.toHaveClass(/is-in/);
});
