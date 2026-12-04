import { test, expect } from '@playwright/test';
import { openCms } from './cms.mjs';

/* The CMS is a frame that stays put: only the content inside it scrolls. */
test.use({ viewport: { width: 1440, height: 460 } }); // short, so every screen has more than fits

for (const screen of ['#/', '#/works', '#/work/W001', '#/work/new', '#/scope', '#/clients', '#/publish', '#/publish/history']) {
  test(`${screen} scrolls inside its panel, never the page`, async ({ page }) => {
    await openCms(page, screen);
    await page.locator('#main > *').first().waitFor();

    await page.mouse.move(700, 300);
    await page.mouse.wheel(0, 20000);
    await page.waitForTimeout(400);
    await page.mouse.wheel(0, 20000); // once the panel is at its end, the wheel must not move the page
    await page.waitForTimeout(400);

    const seen = await page.evaluate(() => {
      const main = document.querySelector('#main');
      return {
        page: [document.documentElement.scrollHeight - window.innerHeight, window.scrollY],
        left: Math.round(main.scrollHeight - main.clientHeight - main.scrollTop),
      };
    });
    expect(seen.page).toEqual([0, 0]);
    expect(seen.left).toBeLessThanOrEqual(1); // and the panel itself reached its end
  });
}

test('the home screen no longer explains what is set in the code', async ({ page }) => {
  await openCms(page, '#/');
  await expect(page.getByText('Add something')).toBeVisible();

  await expect(page.locator('#main')).not.toContainText('Everything else on the website');
});
