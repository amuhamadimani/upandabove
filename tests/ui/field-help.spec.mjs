import { test, expect } from '@playwright/test';
import { openCms } from './cms.mjs';

/* Under every field: what fits in it. */
const click = (page, selector) => page.locator(selector).first().evaluate((el) => el.click());

test('every text field of a work says its maximum and stops there', async ({ page }) => {
  await openCms(page, '#/work/W001');

  for (const [id, max, help] of [
    ['f-title', 60, 'Max 60 characters'], ['f-slug', 80, 'Max 80 characters'], ['f-info', 600, 'Max 600 characters'],
    ['f-client', 60, 'Max 60 characters'], ['f-year', 9, 'Max 9 characters'], ['f-result', 160, 'Max 160 characters'],
  ]) {
    await expect(page.locator(`#${id}`)).toHaveAttribute('maxlength', String(max));
    await expect(page.locator(`#${id}-help`)).toContainText(help);
    await expect(page.locator(`#${id}`)).toHaveAttribute('aria-describedby', `${id}-help`);
  }
  await expect(page.getByLabel('About the work')).toHaveAttribute('id', 'f-info');
});

test('the picture areas say the formats, the file size and the best pixel size', async ({ page }) => {
  await openCms(page, '#/work/W001');

  for (const part of ['JPG, PNG, WebP, SVG, max 5 MB', '1600 × 1550 px']) {
    await expect(page.locator('#cover-help')).toContainText(part);
  }
  for (const part of ['2000 × 1500 px', '1200 × 1500 px', 'JPG, PNG, WebP, SVG, max 5 MB']) {
    await expect(page.locator('#gallery-help')).toContainText(part);
  }
});

test('scope names and logo names have a maximum too', async ({ page }) => {
  await openCms(page, '#/scope');
  await expect(page.locator('#new-scope')).toHaveAttribute('maxlength', '60');
  await expect(page.locator('#new-scope-help')).toContainText('Max 60 characters');
  await click(page, '[data-action="scope-rename"]');
  await expect(page.locator('#dlg-input')).toHaveAttribute('maxlength', '60');
  await expect(page.locator('#dlg-help')).toHaveText('Max 60 characters.');
});

test('the logo screen says what logo file works best', async ({ page }) => {
  await openCms(page, '#/clients');
  for (const part of ['SVG', '80 px tall', 'Max 5 MB']) {
    await expect(page.locator('#logo-help')).toContainText(part);
  }
  await click(page, '[data-action="client-rename"]');
  await expect(page.locator('#dlg-input')).toHaveAttribute('maxlength', '60');

  // A question without a field keeps no leftover help.
  await click(page, '#dlg-cancel');
  await click(page, '[data-action="client-delete"]');
  await expect(page.locator('#dlg-help')).toBeHidden();
});

test('a work can take a website link and button text', async ({ page }) => {
  const saves = await openCms(page, '#/work/W001');
  await expect(page.locator('#f-link_url-help')).toContainText('https://example.com');
  await expect(page.locator('#f-link_label')).toHaveAttribute('maxlength', '40');
  await expect(page.locator('#f-link_label-help')).toContainText('Visit website');

  await page.getByLabel('Website link').fill('example.com');
  await page.getByLabel('Button text').fill('See it');
  await click(page, '[data-action="save"]');

  await expect.poll(() => saves.length).toBe(1);
  expect([saves[0].link_url, saves[0].link_label]).toEqual(['example.com', 'See it']);
});

/* Guides are short: no line of one is longer than a line of text. */
for (const screen of ['#/', '#/works', '#/work/W001', '#/work/new', '#/scope', '#/clients', '#/publish', '#/publish/history']) {
  test(`every guide on ${screen} is short`, async ({ page }) => {
    await openCms(page, screen);
    await page.locator('#main > *').first().waitFor();

    const long = await page.locator('#main p').evaluateAll((all) => all
      .filter((p) => !p.closest('table'))
      .flatMap((p) => p.innerText.split('\n'))
      .filter((line) => line.trim().length > 105));
    expect(long).toEqual([]);
  });
}
