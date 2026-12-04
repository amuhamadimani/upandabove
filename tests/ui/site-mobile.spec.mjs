import { test, expect } from '@playwright/test';
import { openHome } from './site.mjs';

/* The home page on a phone: the U+A way, Our compound and the services with their pictures. */
test.use({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true });

const box = (locator) => locator.evaluate((el) => {
  const r = el.getBoundingClientRect();
  return { x: r.x, y: r.y, width: r.width, height: r.height, bottom: r.bottom };
});
const shown = (service) => service.locator('.svc-shot img').last().getAttribute('src');
const services = (page) => page.locator('[data-svc]');
const goTo = async (page, selector) => {
  await page.locator(selector).first().evaluate((el) => window.scrollTo(0, el.getBoundingClientRect().top + window.scrollY - 60));
  await page.waitForTimeout(700);
};

test('the U+A way is the laptop design stacked: centred, in the same order, in one screen', async ({ page }) => {
  await openHome(page);
  expect((await box(page.locator('[data-framework]'))).height).toBeLessThan(760);

  for (const stage of await page.locator('.fw-stage').all()) {
    const whole = await box(stage);
    const parts = await Promise.all(['.fw-cap', '.fw-body', '.fw-dot', '.fw-name'].map((part) => box(stage.locator(part))));
    for (const part of parts) expect(Math.abs(part.x + part.width / 2 - (whole.x + whole.width / 2))).toBeLessThan(2);
    const tops = parts.map((part) => part.y);
    expect(tops).toEqual([...tops].sort((a, b) => a - b)); // words, then the dot and the phase under them
  }
  const arrow = page.locator('.fw-go').first();
  await expect(arrow).toHaveCSS('transform', 'none'); // it points on to the next word, as on a laptop
});

test('the compounds look as on a laptop, with their pictures beside the text', async ({ page }) => {
  await openHome(page);
  const clear = 'rgba(0, 0, 0, 0)';

  for (const compound of await page.locator('#compound .cmp').all()) {
    expect(await compound.evaluate((el) => getComputedStyle(el).backgroundColor)).toBe(clear);
    const picture = compound.locator('.cmp-img');
    await expect(picture).toBeVisible();
    await expect(picture).toHaveCSS('clip-path', 'none'); // not waiting for a pointer to rest on it
    const at = await box(picture);
    expect(at.width).toBeGreaterThanOrEqual(90);
    for (const text of ['.cmp-desc', '.cmp-tag']) {
      const words = await box(compound.locator(text));
      expect(words.x + words.width).toBeLessThanOrEqual(at.x);
    }
    expect(at.bottom).toBeLessThanOrEqual((await box(compound)).bottom + 1);
  }
  await expect(page.locator('.cmp-cta')).toHaveCSS('background-color', clear); // a text link, as on a laptop
});

test('the open service shows its picture right under its sub-services', async ({ page }) => {
  await openHome(page);
  const first = services(page).first();

  await expect(page.locator('.home-svc-img')).toBeHidden(); // not at the end of the section any more
  await expect(first.locator('.svc-shot')).toBeVisible();
  const list = await box(first.locator('ul'));
  const shot = await box(first.locator('.svc-shot'));
  expect(shot.y).toBeGreaterThanOrEqual(list.bottom);
  expect(shot.y - list.bottom).toBeLessThan(40);
  expect(shot.width / shot.height).toBeCloseTo(270 / 320, 2); // the shape it has on a laptop: nothing cut off
  expect(shot.width).toBeGreaterThan(200);
  expect(await shown(first)).toContain('brand-consultancy');
});

test('tapping a sub-service shows its picture, on screen, and marks it', async ({ page }) => {
  await openHome(page);
  await goTo(page, '[data-services]');
  const first = services(page).first();
  const item = first.locator('li', { hasText: 'Corporate branding' });
  expect((await box(item)).height).toBeGreaterThanOrEqual(44);

  await item.tap();

  await expect.poll(() => shown(first)).toContain('corporate-branding');
  await expect(item).toHaveClass(/is-active/);
  await expect(item).toHaveAttribute('aria-pressed', 'true');
  await expect(first.locator('li.is-active')).toHaveCount(1);
  // Marked as a laptop marks the line under the pointer: it stays and steps in, the others fade.
  await expect(item).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
  await expect(item).toHaveCSS('opacity', '1');
  await expect(item).toHaveCSS('transform', 'matrix(1, 0, 0, 1, 8, 0)');
  await expect(first.locator('li', { hasText: 'Brand audit' })).toHaveCSS('opacity', '0.45');
  await expect.poll(async () => (await box(first.locator('.svc-shot'))).bottom).toBeLessThanOrEqual(845);

  await item.tap(); // again: back to the service's own picture
  await expect.poll(() => shown(first)).toContain('brand-consultancy');
  await expect(first.locator('li.is-active')).toHaveCount(0);
  await expect(first.locator('li', { hasText: 'Brand audit' })).toHaveCSS('opacity', '1');
});

test('opening another service brings it to the top, with its picture', async ({ page }) => {
  await openHome(page);
  await goTo(page, '[data-services]');
  const second = services(page).nth(1);

  await second.locator('[data-svc-trigger]').tap();

  await expect.poll(() => shown(second)).toContain('campaign-experience');
  await expect.poll(async () => Math.round((await box(second)).y), { timeout: 8000 }).toBeLessThanOrEqual(80);
  expect((await box(second)).y).toBeGreaterThanOrEqual(40); // below the header
  await expect.poll(async () => (await box(second.locator('.svc-shot'))).bottom).toBeLessThanOrEqual(845);
});

test('the footer small print sits two by two, in the same columns as the links', async ({ page }) => {
  await openHome(page);

  const items = page.locator('#contact p.t-micro > *');
  const [year, maker, privacy, terms] = await Promise.all([0, 1, 2, 3].map((i) => box(items.nth(i))));
  const contact = await box(page.locator('.home-contact > div').nth(1));

  expect(maker.y).toBeCloseTo(year.y, 0);
  expect(terms.y).toBeCloseTo(privacy.y, 0);
  expect(privacy.y).toBeGreaterThan(year.y);
  expect(privacy.x).toBeCloseTo(year.x, 0);
  expect(terms.x).toBeCloseTo(maker.x, 0);
  expect(maker.x).toBeCloseTo(contact.x, 0);
});

test('the big footer logo keeps the side margins of the text, with room above it', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' }); // the logo stands still
  await openHome(page);

  const logo = await box(page.locator('#contact .home-mask img'));
  const print = await box(page.locator('#contact p.t-micro'));
  const footer = await box(page.locator('#contact'));

  expect(logo.x).toBeCloseTo(24, 0);
  expect(logo.x + logo.width).toBeCloseTo(390 - 24, 0);
  expect(logo.y - print.bottom).toBeCloseTo(96, 0);
  expect(footer.bottom - logo.bottom).toBeCloseTo(24, 0);
});

test('nothing makes the page scroll sideways', async ({ page }) => {
  await openHome(page);

  expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBe(0);
});

test.describe('on a laptop', () => {
  test.use({ viewport: { width: 1470, height: 836 }, hasTouch: false, isMobile: false });

  test('the one picture beside the services stays as it was', async ({ page }) => {
    await openHome(page);

    await expect(page.locator('.home-svc-img')).toBeVisible();
    await expect(page.locator('.svc-shot').first()).toBeHidden();
    await expect(page.locator('[data-svc-panel] li').first()).not.toHaveAttribute('tabindex', '0');
  });

  test('the footer stays as it was: small print in one row, logo almost edge to edge', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await openHome(page);

    const items = page.locator('#contact p.t-micro > *');
    expect((await box(items.nth(3))).y).toBeCloseTo((await box(items.nth(0))).y, 0);
    expect((await box(page.locator('#contact .home-mask img'))).x).toBeCloseTo(1470 * 0.01239, 0);
  });
});
