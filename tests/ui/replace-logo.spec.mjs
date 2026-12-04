import { test, expect } from '@playwright/test';
import { openCms } from './cms.mjs';

test('a logo card can take a new file and keep its name and place', async ({ page }) => {
  const saves = await openCms(page, '#/clients');
  const first = page.locator('[data-action="client-replace"]').first();
  await expect(first).toHaveAttribute('aria-label', /Replace the file of /);
  const id = await first.getAttribute('data-id');
  await first.evaluate((el) => el.click());
  await page.locator('#client-replace-file').setInputFiles({ name: 'new.svg', mimeType: 'image/svg+xml', buffer: Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"/>') });

  await expect.poll(() => saves.calls).toEqual([
    { action: 'uploadImage', args: ['client', 'new.svg', 'image/svg+xml'] },
    { action: 'replaceClientLogo', args: [id, 'aaaaaaaaaaaaaaaa'] },
  ]);
  await expect(page.locator('#toast')).toContainText('Logo replaced');
});
