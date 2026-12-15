import type { Locator, Page } from '@playwright/test';
import { expect, test } from './fixtures';

/**
 * Open panels across a back/forward cache restore. Store-gated.
 *
 * Each case opens a panel, leaves the page, comes back through the bfcache and expects the
 * panel closed, no scroll lock and the trigger working again. The witness that the page came
 * from the cache is `pageshow.persisted`: a navigation that reloaded proves nothing.
 *
 * The bundled headless shell never uses the cache, so run this against a full Chrome for
 * Testing (`CHROME=...`, see README.md). The launch below keeps bfcache on and uses the new
 * headless mode. `test.use` replaces the config's launch options, so it repeats `CHROME` and the
 * certificate flag.
 */
test.use({
  launchOptions: {
    executablePath: process.env.CHROME,
    ignoreDefaultArgs: ['--disable-back-forward-cache'],
    args: ['--ignore-certificate-errors', '--headless=new'],
  },
});

const PHONE = { width: 390, height: 844 };
const DESKTOP = { width: 1280, height: 800 };
const LISTING = '/catalogsearch/result/?q=bag';
/** A category with products, for the filter drawer; `STOREFRONT_BFCACHE_CATEGORY` points it at one. */
const CATEGORY = process.env.STOREFRONT_BFCACHE_CATEGORY ?? LISTING;

test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => {
    const w = window as unknown as { __pageshows: boolean[] };
    w.__pageshows = [];
    window.addEventListener('pageshow', (event) => w.__pageshows.push(event.persisted));
  });
});

/** Leave the page, come back, and require the page to be the cached one. */
async function leaveAndReturn(page: Page): Promise<void> {
  const url = page.url();
  await page.goto('/customer/account/login/', { waitUntil: 'load' });
  await page.goBack({ waitUntil: 'commit' });
  await page.waitForURL(url, { waitUntil: 'commit' });
  await expect
    .poll(() => page.evaluate(() => (window as unknown as { __pageshows: boolean[] }).__pageshows.at(-1)), {
      message: 'Back did not restore the page from the bfcache',
    })
    .toBe(true);
}

/** What a visitor would notice of an open panel. */
function panelsOpen(page: Page): Promise<{ dialogs: number; popovers: number; locked: boolean }> {
  return page.evaluate(() => ({
    dialogs: document.querySelectorAll('dialog[open]').length,
    popovers: [...document.querySelectorAll('[popover]')].filter((el) => el.matches(':popover-open')).length,
    locked: [document.documentElement, document.body].some((el) => getComputedStyle(el).overflow === 'hidden'),
  }));
}

/** The panel is gone after the restore, and its trigger opens it again. */
async function expectClosedAndReopenable(page: Page, trigger: Locator, panel: Locator): Promise<void> {
  await leaveAndReturn(page);
  expect(await panelsOpen(page)).toEqual({ dialogs: 0, popovers: 0, locked: false });
  await expect(panel).toBeHidden();
  await trigger.click();
  await expect(panel).toBeVisible();
}

for (const [name, viewport] of [['phone', PHONE], ['desktop', DESKTOP]] as const) {
  test.describe(name, () => {
    test.use({ viewport });

    for (const id of ['nft-minicart-panel', 'nft-account-panel']) {
      test(`${id} is closed after a restore and opens again`, async ({ page }) => {
        await page.goto('/', { waitUntil: 'load' });
        const trigger = page.locator(`[popovertarget="${id}"], [commandfor="${id}"]`).first();
        await trigger.click();
        await expect(page.locator(`#${id}`)).toBeVisible();
        await expectClosedAndReopenable(page, trigger, page.locator(`#${id}`));
      });
    }

    test('the search disclosure and its results are closed after a restore', async ({ page }) => {
      await page.goto('/', { waitUntil: 'load' });
      const toggle = page.locator('.c-search-toggle > summary').first();
      await toggle.click();
      const input = page.locator('.c-search-toggle input[name="q"]').first();
      await input.fill('bag');
      await expect(page.locator('.c-search-toggle .c-search-results').first()).toBeVisible();
      await leaveAndReturn(page);
      await expect(page.locator('.c-search-toggle')).not.toHaveAttribute('open', '');
      await expect(page.locator('.c-search-toggle .c-search-results').first()).toBeHidden();
      await expect(input).not.toHaveAttribute('aria-expanded', 'true');
      await toggle.click();
      await expect(input).toBeVisible();
    });

    test('the product lightbox is closed after a restore and opens again', async ({ page }) => {
      await page.goto(LISTING, { waitUntil: 'load' });
      await Promise.all([page.waitForURL(/\.html/), page.locator('main a[href$=".html"]:has(img)').first().click()]);
      const frame = page.locator('.gallery-frame').first();
      await frame.scrollIntoViewIfNeeded();
      await frame.locator('img, button').first().click();
      await expect(page.locator('dialog.lightbox[open]')).toBeVisible();
      await leaveAndReturn(page);
      expect(await panelsOpen(page)).toEqual({ dialogs: 0, popovers: 0, locked: false });
      await frame.locator('img, button').first().click();
      await expect(page.locator('dialog.lightbox[open]')).toBeVisible();
    });

    test('the MSRP popup is closed after a restore and opens again', async ({ page }) => {
      await page.goto(LISTING, { waitUntil: 'load' });
      const open = page.locator('[data-nft-msrp-open]').first();
      test.skip((await open.count()) === 0, 'No listed product shows an MSRP "Click for price" button.');
      await open.click();
      await expect(page.locator('dialog[open]')).toBeVisible();
      await leaveAndReturn(page);
      expect(await panelsOpen(page)).toEqual({ dialogs: 0, popovers: 0, locked: false });
      await open.click();
      await expect(page.locator('dialog[open]')).toBeVisible();
    });
  });
}

test.describe('phone only', () => {
  test.use({ viewport: PHONE });

  test('the menu panel is closed after a restore and its toggle works', async ({ page }) => {
    await page.goto('/', { waitUntil: 'load' });
    const toggle = page.locator('button[popovertarget="nft-nav-mobile"]:visible').first();
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expectClosedAndReopenable(page, toggle, page.locator('#nft-nav-mobile'));
  });

  test('the filter drawer is closed after a restore and opens again', async ({ page }) => {
    await page.goto(CATEGORY, { waitUntil: 'load' });
    const toggle = page.locator('button[popovertarget="nft-filters"]:visible').first();
    test.skip((await toggle.count()) === 0, 'This listing has no filter drawer.');
    await toggle.click();
    await expect(page.locator('#nft-filters')).toBeVisible();
    await expectClosedAndReopenable(page, toggle, page.locator('#nft-filters'));
  });
});
