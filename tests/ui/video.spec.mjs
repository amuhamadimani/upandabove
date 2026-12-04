import { test, expect } from '@playwright/test';
import { openCms } from './cms.mjs';

const ID = 'bbbbbbbbbbbbbbbb'; // what the made-up server calls every video
const clip = (name = 'clip.mp4') => ({ name, mimeType: 'video/mp4', buffer: Buffer.from('not really a video') });
const click = (page, selector) => page.locator(selector).first().evaluate((el) => el.click());
const save = (page) => page.locator('[data-action="save"]');

test('a cover video shows its progress, then plays with its length and size', async ({ page }) => {
  // The made-up server never reports the bytes leaving, so the test says when they have.
  await page.addInitScript(() => {
    const send = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.send = function (body) {
      send.call(this, body);
      if (body instanceof FormData) setTimeout(() => this.upload.onload(), 200);
    };
  });
  const saves = await openCms(page, '#/work/W001');
  await expect(page.locator('#cover-file')).toHaveAttribute('accept', /video\/mp4.*video\/quicktime.*video\/webm/);

  await page.locator('#cover-file').setInputFiles(clip());
  await expect(page.locator('#cover-status')).toContainText('Uploading 0%');
  await expect(page.locator('#cover-status')).toContainText('Making it web-ready…');
  await expect(save(page)).toBeDisabled(); // not until it is ready

  await expect(page.locator('#cover-media video')).toHaveAttribute('src', `/admin/img/${ID}`);
  await expect(page.locator('#cover-media video')).toHaveAttribute('poster', `/admin/img/${ID}?still=1`);
  await expect(page.locator('#cover-media')).toContainText('Video · 0:12 · 3.1 MB');
  await expect(page.locator('#toast')).toContainText('Video ready: 3.1 MB');
  await click(page, '[data-action="save"]');
  await expect.poll(() => saves.length).toBe(1);
  expect(saves[0].cover).toBe(ID);
});

test('a video can join the gallery', async ({ page }) => {
  await openCms(page, '#/work/new');

  await page.locator('#gal-file').setInputFiles(clip());

  await expect(page.locator('figure video')).toHaveAttribute('src', `/admin/img/${ID}`);
  await expect(page.locator('figure')).toContainText('Video 1');
  await expect(page.locator('figure')).toContainText('Video · 0:12 · 3.1 MB');
});

test('the guides say what a video may be', async ({ page }) => {
  await openCms(page, '#/work/W001');

  for (const id of ['#cover-help', '#gallery-help']) {
    for (const part of ['MP4, MOV, WebM', 'max 50 MB and 30 s', 'no sound']) {
      await expect(page.locator(id)).toContainText(part);
    }
  }
  await expect(page.locator('#cover-help')).toContainText('1080 × 1080 px');
  await expect(page.locator('#gallery-help')).toContainText('1920 × 1440 px');
  await expect(page.locator('#gallery-help')).toContainText('1080 × 1350 px');
});

test('a video over 50 MB is stopped before it is sent', async ({ page }) => {
  const saves = await openCms(page, '#/work/W001');
  await page.locator('#cover-file').waitFor({ state: 'attached' });

  await page.evaluate(() => {
    const files = new DataTransfer();
    files.items.add(new File([new Uint8Array(50 * 1024 * 1024 + 1)], 'big.mp4', { type: 'video/mp4' }));
    const input = document.querySelector('#cover-file');
    input.files = files.files;
    input.dispatchEvent(new Event('change'));
  });

  await expect(page.locator('#toast')).toContainText('big.mp4 is larger than 50 MB.');
  expect(saves.calls).toEqual([]);
});

test("the server's reason is shown when a video is refused", async ({ page }) => {
  await openCms(page, '#/work/W001');

  await page.locator('#cover-file').setInputFiles(clip('long.mp4'));

  await expect(page.locator('#toast')).toContainText('Videos can be 30 seconds at most.');
  await expect(page.locator('#cover-media video')).toHaveCount(0);
});

test('a video that finishes after you opened another work is not put there', async ({ page }) => {
  await openCms(page, '#/work/W001');

  await page.locator('#cover-file').setInputFiles(clip());
  await page.evaluate(() => { location.hash = '#/work/W002'; });

  await expect(page.locator('#toast')).toContainText('left that work');
  await expect(page.locator('#cover-media video')).toHaveCount(0);
  await expect(save(page)).toBeDisabled();
});
