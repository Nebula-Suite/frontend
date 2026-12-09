import { expect, test } from './fixtures';

/**
 * A signed-in customer's page cache HIT is restored from the back/forward cache. Store-gated.
 *
 * Needs a full Chrome for Testing in `CHROME`, a store in production mode with the full page
 * cache on, and a customer in `STOREFRONT_CUSTOMER_EMAIL` and `STOREFRONT_CUSTOMER_PASSWORD`, see README.md.
 */
const email = process.env.STOREFRONT_CUSTOMER_EMAIL ?? '';
const password = process.env.STOREFRONT_CUSTOMER_PASSWORD ?? '';

test.skip(!email || !password, 'STOREFRONT_CUSTOMER_EMAIL and STOREFRONT_CUSTOMER_PASSWORD are required');

test.use({
  launchOptions: {
    executablePath: process.env.CHROME,
    ignoreDefaultArgs: ['--disable-back-forward-cache'],
    args: ['--ignore-certificate-errors', '--headless=new'],
  },
});

test('a signed-in page served from the page cache keeps no-store off and restores on Back', async ({ page }) => {
  await page.addInitScript(() => {
    const w = window as unknown as { __pageshows: boolean[] };
    w.__pageshows = [];
    window.addEventListener('pageshow', (event) => w.__pageshows.push(event.persisted));
  });

  await page.goto('/customer/account/login/', { waitUntil: 'load' });
  await page.locator('[name="login[username]"]:visible').fill(email);
  await page.locator('[name="login[password]"]:visible').fill(password);
  await page.locator('[name="login[password]"]:visible').press('Enter');
  await page.waitForURL(/customer\/account\/?$/);

  const cacheControl = async (path: string): Promise<string> => {
    const response = await page.goto(path, { waitUntil: 'load' });
    return (await response?.headerValue('cache-control')) ?? '';
  };

  const first = await cacheControl('/');
  const second = await cacheControl('/');
  const third = await cacheControl('/');
  expect(first, 'MISS').not.toContain('no-store');
  expect(second, 'HIT').not.toContain('no-store');
  expect(third, 'HIT').not.toContain('no-store');

  await page.goto('/customer/account/', { waitUntil: 'load' });
  await page.goBack({ waitUntil: 'commit' });
  await page.waitForURL((url) => url.pathname === '/', { waitUntil: 'commit' });
  await expect
    .poll(() => page.evaluate(() => (window as unknown as { __pageshows: boolean[] }).__pageshows.at(-1)), {
      message: 'Back did not restore the signed-in page from the bfcache',
    })
    .toBe(true);
});
