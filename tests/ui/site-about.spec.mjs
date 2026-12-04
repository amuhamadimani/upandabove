import { test, expect } from '@playwright/test';
import { openHome } from './site.mjs';

/* The two small pictures inside the "Who we are" text sit in among the words: neither opens a
   line, so they cannot stack up under each other at the left edge. */
test('at every screen width the pictures in the about text follow a word, and neither "+" nor "purpose" opens a line', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' }); // the words stay as written
  await openHome(page);

  for (let width = 320; width <= 2000; width += 40) {
    await page.setViewportSize({ width, height: 900 });
    const found = await page.locator('.home-statement').evaluate((el) => {
      const left = el.getBoundingClientRect().left;
      const [purpose] = [...el.querySelectorAll('.hl')].slice(-1);
      const [plus] = [...el.querySelectorAll('.text-lime')].slice(-1);
      // Is this piece on another line than the word written just before it?
      const parted = (piece) => {
        const before = document.createRange();
        before.selectNodeContents(piece.previousSibling);
        const word = [...before.getClientRects()].filter((r) => r.width > 1).at(-1);
        return Math.abs(word.top - piece.getBoundingClientRect().top) > piece.offsetHeight / 2;
      };
      return {
        openingALine: [...el.querySelectorAll('.home-pill')].filter((pill) => pill.getBoundingClientRect().left - left < pill.offsetWidth).map((pill) => pill.getAttribute('src')),
        purposeAlone: parted(purpose), // from "with"
        plusAlone: parted(plus), // from "connecting"
      };
    });

    expect(found, `${width}px`).toEqual({ openingALine: [], purposeAlone: false, plusAlone: false });
  }
});
