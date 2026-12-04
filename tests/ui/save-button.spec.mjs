import { test, expect } from '@playwright/test';
import { openCms } from './cms.mjs';

const save = (page) => page.locator('[data-action="save"]');
const click = (page, selector) => page.locator(selector).evaluate((el) => el.click());

test('Save is off until something changes, and off again when the change is undone', async ({ page }) => {
  await openCms(page, '#/work/W001');
  await expect(save(page)).toBeDisabled();

  const title = page.locator('#f-title');
  const before = await title.inputValue();
  await title.fill(`${before} again`);
  await expect(save(page)).toBeEnabled();
  await title.fill(before);
  await expect(save(page)).toBeDisabled();
});

test('a tick box, a switch and a picture button all count as changes', async ({ page }) => {
  await openCms(page, '#/work/W001');

  await click(page, 'input[name="featured"]');
  await expect(save(page)).toBeEnabled();
  await click(page, 'input[name="featured"]');
  await expect(save(page)).toBeDisabled();

  await click(page, '[data-action="status"][data-value="Draft"]');
  await expect(save(page)).toBeEnabled();
  await click(page, '[data-action="status"][data-value="Visible"]');
  await expect(save(page)).toBeDisabled();

  await click(page, '[data-action="gal-width"][data-i="0"][data-value="Narrow"]');
  await expect(save(page)).toBeEnabled();
  await click(page, '[data-action="gal-width"][data-i="0"][data-value="Wide"]');
  await expect(save(page)).toBeDisabled();

  await click(page, '[data-action="cover-remove"]');
  await expect(save(page)).toBeEnabled();
});

test('after saving, Save is off again', async ({ page }) => {
  const saves = await openCms(page, '#/work/W001');
  await page.locator('#f-title').fill('A new title');

  await save(page).click();

  await expect(page.getByText('Saved. Publish to update the website.')).toBeVisible();
  await expect(save(page)).toBeDisabled();
  expect(saves.map((s) => s.title)).toEqual(['A new title']);
});

test('a new work can be created only once something is filled in', async ({ page }) => {
  await openCms(page, '#/work/new');
  await expect(save(page)).toHaveText('Create work');
  await expect(save(page)).toBeDisabled();

  await page.locator('#f-title').fill('Fresh');
  await expect(save(page)).toBeEnabled();
  await page.locator('#f-title').fill('');
  await expect(save(page)).toBeDisabled();
});

test('leaving asks only when there is something to lose', async ({ page }) => {
  await openCms(page, '#/work/W001');
  const title = page.locator('#f-title');
  const before = await title.inputValue();
  const back = page.getByRole('link', { name: 'Works' }).first();
  const question = page.getByText('Leave without saving?');

  await title.fill('Changed');
  await back.click();
  await expect(question).toBeVisible();
  await page.getByRole('button', { name: 'Cancel' }).click();

  await title.fill(before);
  await back.click();
  await expect(question).toBeHidden();
  await expect(page).toHaveURL(/#\/works$/);
});
