import { expect, test, type Page } from '@playwright/test';

/**
 * Nebula_SitemapRobots #8: the HTML sitemap page.
 *
 * Per store: the page answers 200 at its URL key and has two labelled <nav> landmarks (categories,
 * CMS pages) of nested lists with links only; it loads no require.js and adds no script; the
 * direct route /nebula_sitemap is a 404. Contrast: axe-core color-contrast (wcag2aa) on <main>
 * for shop mode light/dark (localStorage nft-color-mode) x OS mode (emulated colorScheme) x both
 * stores at 1280 and 390. Screenshots of every cell go to HTML_SITEMAP_SHOTS when set.
 *
 * Needs `nebula_sitemap_robots/general/enabled = 1` and `html_sitemap/enabled = 1` on the stores.
 * Copy into nebula-src/Nebula-Admin/tests/playwright/specs/ and run from there, for example:
 *   npx playwright test specs/html-sitemap.spec.ts --project=chromium --workers=1
 *
 * Environment:
 *   HTML_SITEMAP_STORES  comma list of name|base URL (default the De Gouw and Garnica QA stores)
 *   HTML_SITEMAP_FLAT    comma list of store names whose category tree has no sub-categories (default garnica)
 *   HTML_SITEMAP_PATH    the URL key (default sitemap)
 *   HTML_SITEMAP_SHOTS   directory for screenshots (default: none taken)
 *   AXE_PATH             axe-core's axe.min.js (default ~/Developer/nebula-dev/nft-scan/node_modules/axe-core/axe.min.js)
 */

const STORES = (process.env.HTML_SITEMAP_STORES ?? 'degouw|https://degouw-nebula-qa.test,garnica|https://garnica-nebula-qa.test')
    .split(',')
    .map((entry) => {
        const [name, base] = entry.split('|');
        return { name, base: base.replace(/\/$/, '') };
    });
const FLAT = (process.env.HTML_SITEMAP_FLAT ?? 'garnica').split(',');
const PATH = process.env.HTML_SITEMAP_PATH ?? 'sitemap';
const SHOTS = process.env.HTML_SITEMAP_SHOTS;
const AXE_PATH = process.env.AXE_PATH ?? `${process.env.HOME}/Developer/nebula-dev/nft-scan/node_modules/axe-core/axe.min.js`;
const WIDTHS = [1280, 390];
const MODES = ['light', 'dark'] as const;

// Storefront only. bypassCSP lets addScriptTag inject axe; the page's own scripts are unaffected.
test.use({ storageState: { cookies: [], origins: [] }, ignoreHTTPSErrors: true, bypassCSP: true });

const navs = (page: Page) => page.locator('main nav[aria-labelledby]');

async function contrastViolations(page: Page): Promise<string[]> {
    await page.addScriptTag({ path: AXE_PATH });
    return page.evaluate(async () => {
        const axe = (window as unknown as { axe: { run: Function } }).axe;
        const result = await axe.run({ include: [['main']] }, { runOnly: { type: 'rule', values: ['color-contrast'] } });
        return result.violations.flatMap((v: { nodes: { target: string[]; any: { message: string }[] }[] }) =>
            v.nodes.map((n) => `${n.target.join(' ')}: ${n.any[0]?.message ?? ''}`),
        );
    });
}

for (const store of STORES) {
    test(`${store.name}: semantic nested lists, links only, no script`, async ({ page }) => {
        const response = await page.goto(`${store.base}/${PATH}`);
        expect(response?.status()).toBe(200);
        await expect(page.locator('main h1')).toHaveCount(1);
        await expect(navs(page)).toHaveCount(2);
        for (const nav of await navs(page).all()) {
            const labelId = await nav.getAttribute('aria-labelledby');
            await expect(nav.locator(`h2#${labelId}`)).toHaveCount(1);
            await expect(nav.locator(':scope > ul > li > a[href]').first()).toBeVisible();
            // Only lists, items, links and the heading inside the landmark.
            expect(await nav.locator(':not(h2, ul, li, a)').count()).toBe(0);
        }
        if (!FLAT.includes(store.name)) {
            expect(await navs(page).first().locator('li > ul').count(), 'nested categories').toBeGreaterThan(0);
        }
        expect((await page.content()).match(/require\.js/g) ?? []).toHaveLength(0);
        expect(await navs(page).locator('script, [style], [x-data]').count()).toBe(0);
    });

    test(`${store.name}: the direct route is a 404`, async ({ page }) => {
        expect((await page.goto(`${store.base}/nebula_sitemap`))?.status()).toBe(404);
    });

    for (const os of MODES) {
        for (const mode of MODES) {
            test.describe(`${store.name}, OS ${os}, shop ${mode}`, () => {
                test.use({ colorScheme: os });
                for (const width of WIDTHS) {
                    test(`${width}: AA contrast`, async ({ page }) => {
                        await page.addInitScript((stored) => localStorage.setItem('nft-color-mode', stored), mode);
                        await page.setViewportSize({ width, height: 900 });
                        await page.goto(`${store.base}/${PATH}`);
                        await page.waitForLoadState('networkidle');
                        if (SHOTS) {
                            await page.screenshot({ path: `${SHOTS}/${store.name}-${width}-os-${os}-shop-${mode}.png`, fullPage: true });
                        }
                        expect(await contrastViolations(page)).toEqual([]);
                    });
                }
            });
        }
    }
}
