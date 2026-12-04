import { test, expect } from '@playwright/test';
import { openCms } from './cms.mjs';

/* Required fields of a work, and what an image may be. */
const click = (page, selector) => page.locator(selector).first().evaluate((el) => el.click());
const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 4 4"/>';

test('required fields carry a star and optional ones do not', async ({ page }) => {
  await openCms(page, '#/work/W001');

  for (const label of ['label[for="f-title"]', 'label[for="f-slug"]', 'label[for="f-info"]', 'label[for="f-client"]', '#scope-label', '#cover-title', '#gallery-title']) {
    await expect(page.locator(`${label} .req`)).toHaveText('*');
  }
  for (const id of ['f-year', 'f-result', 'f-link_url', 'f-link_label']) {
    await expect(page.locator(`label[for="${id}"] .req`)).toHaveCount(0);
  }
  await expect(page.locator('#required-note')).toContainText('required');
});

test('saving names what is missing, goes to the first one and sends nothing', async ({ page }) => {
  const saves = await openCms(page, '#/work/new');

  await page.locator('#f-title').fill('Only a title');
  await click(page, '[data-action="save"]');

  await expect(page.locator('#toast')).toContainText('Fill in the required fields: Cover, About the work, Scope, Client, Gallery.');
  await expect(page.locator('[data-action="cover-pick"]')).toBeFocused();
  expect(saves.length).toBe(0);
});

test('a new work saves once the required fields are filled', async ({ page }) => {
  const saves = await openCms(page, '#/work/new');
  const picture = { name: 'drawing.svg', mimeType: 'image/svg+xml', buffer: Buffer.from(SVG) };

  await page.locator('#f-title').fill('Complete');
  await page.locator('#cover-file').setInputFiles(picture);
  await expect(page.locator('#toast')).toContainText('Cover uploaded');
  await page.locator('#gal-file').setInputFiles(picture);
  await expect(page.locator('figure')).toHaveCount(1);
  await page.locator('#f-info').fill('What was done.');
  await page.locator('[data-scope]').first().check();
  await page.locator('#f-client').fill('Acme');
  await click(page, '[data-action="save"]');

  await expect.poll(() => saves.length).toBe(1);
  expect(saves.calls.filter((c) => c.action === 'uploadImage').map((c) => c.args)).toEqual([
    ['work', 'drawing.svg', 'image/svg+xml'], ['work', 'drawing.svg', 'image/svg+xml'],
  ]);
});

test('the picture areas offer SVG and say 5 MB', async ({ page }) => {
  await openCms(page, '#/work/W001');

  await expect(page.locator('#cover-file')).toHaveAttribute('accept', /image\/svg\+xml/);
  await expect(page.locator('#gal-file')).toHaveAttribute('accept', /image\/svg\+xml/);
  await expect(page.locator('#cover-help')).toContainText('JPG, PNG, WebP, SVG, max 5 MB');
  await expect(page.locator('#gallery-help')).toContainText('JPG, PNG, WebP, SVG, max 5 MB');
});

for (const [screen, input] of [['#/work/W001', '#cover-file'], ['#/clients', '#client-file']]) {
  test(`an image over 5 MB is stopped before it is sent (${screen})`, async ({ page }) => {
    const saves = await openCms(page, screen);
    await page.locator(input).waitFor({ state: 'attached' });

    await page.evaluate((selector) => {
      const files = new DataTransfer();
      files.items.add(new File([new Uint8Array(5 * 1024 * 1024 + 1)], 'big.png', { type: 'image/png' }));
      const field = document.querySelector(selector);
      field.files = files.files;
      field.dispatchEvent(new Event('change'));
    }, input);

    await expect(page.locator('#toast')).toContainText('big.png is larger than 5 MB.');
    expect(saves.calls).toEqual([]);
  });
}
