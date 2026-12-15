import { expect, test } from './fixtures';

/**
 * Desktop header search results across a back/forward cache restore. Store-gated.
 *
 * Needs a full Chrome for Testing in `CHROME` and a store that lets pages into the cache
 * (production mode with the full page cache on), see README.md.
 */
test.use({
  viewport: { width: 1280, height: 800 },
  launchOptions: {
    executablePath: process.env.CHROME,
    ignoreDefaultArgs: ['--disable-back-forward-cache'],
    args: ['--ignore-certificate-errors', '--headless=new'],
  },
});

test('search results are closed after a restore and come back on typing', async ({ page }) => {
  await page.addInitScript(() => {
    const w = window as unknown as { __pageshows: boolean[] };
    w.__pageshows = [];
    window.addEventListener('pageshow', (event) => w.__pageshows.push(event.persisted));
  });
  await page.goto('/', { waitUntil: 'load' });
  const input = page.locator('form[role="search"] input[name="q"]:visible').first();
  const results = page.locator('form[role="search"] .c-search-results:visible');
  await input.pressSequentially('bag', { delay: 40 });
  await expect(results.first()).toBeVisible();

  const url = page.url();
  await page.goto('/customer/account/login/', { waitUntil: 'load' });
  await page.goBack({ waitUntil: 'commit' });
  await page.waitForURL(url, { waitUntil: 'commit' });
  await expect
    .poll(() => page.evaluate(() => (window as unknown as { __pageshows: boolean[] }).__pageshows.at(-1)), {
      message: 'Back did not restore the page from the bfcache',
    })
    .toBe(true);

  await expect(results).toHaveCount(0);
  await expect(input).toHaveAttribute('aria-expanded', 'false');
  await input.press('s');
  await expect(results.first()).toBeVisible();
});
