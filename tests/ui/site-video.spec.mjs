import { test, expect } from '@playwright/test';
import { openHome } from './site.mjs';

/* The shape of the video under the big logo. */
for (const [device, width, height, shape] of [
  ['phone', 390, 844, 4 / 5],
  ['tablet', 768, 1024, 16 / 9],
  ['laptop', 1470, 836, 16 / 9],
  ['wide screen', 2000, 1000, 16 / 9], // no longer held back to a fixed height
]) {
  test(`on a ${device} the video has its shape across the whole width`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await openHome(page);

    const frame = await page.locator('.home-banner').evaluate((el) => ({ width: el.offsetWidth, height: el.offsetHeight }));

    expect(frame.width).toBe(width);
    expect(frame.width / frame.height).toBeCloseTo(shape, 2);
  });
}
