import { expect, request as playwrightRequest, test, type Page } from '@playwright/test';
import { adminUrl, env } from '../support/env';

/**
 * Nebula_SitemapRobots #3: a robots value on one product, category and CMS page wins over the page type default.
 *
 * For each store view it reads the robots meta a guest gets on the home page and the fixture CMS page, category
 * and product. It then sets Robots on each of the three in its admin form, refreshes the full page cache and reads
 * them again: each must carry its own value and the home page must be unchanged. Finally it sets the three back to
 * "Use the default" and checks that every page is as before.
 *
 * Needs `nebula_sitemap_robots/general/enabled = 1` on the store views under test.
 *
 * Copy into nebula-src/Nebula-Admin/tests/playwright/specs/ and run from there (it uses that suite's support/env
 * and auth/admin.json), for example:
 *   npx playwright test specs/robots-meta-entity.spec.ts --project=chromium --workers=1
 *
 * Products and categories are saved at the default scope, so the reset leaves an empty nebula_robots value
 * (which means "use the default") on the fixture entities. The CMS page column goes back to empty.
 *
 * Environment:
 *   ROBOTS_ENTITY_STORES  semicolon list of
 *                         store_id|base URL|cms path|cms page id|category path|category id|product path|product id
 *                         (default: the De Gouw and Garnica fixtures of the base URL's host)
 */

type Kind = 'cms' | 'category' | 'product';
type Store = { storeId: number; base: string; pages: Record<'home' | Kind, string>; ids: Record<Kind, number> };

/** A different value per entity, so a value read on the wrong page shows. */
const VALUES: Record<Kind, string> = { cms: 'NOINDEX,FOLLOW', category: 'INDEX,NOFOLLOW', product: 'NOINDEX,NOFOLLOW' };

/** Per host: store view id, and a CMS page, category and product that exist there, with their ids. */
const FIXTURES: Record<string, Omit<Store, 'base'>> = {
    degouw: {
        storeId: 1,
        pages: { home: '', cms: 'over-ons', category: 'producten/multiplex', product: 'eucalyptus-hardboard-48' },
        ids: { cms: 9, category: 6, product: 2 },
    },
    garnica: {
        storeId: 5,
        pages: { home: '', cms: 'over-ons', category: 'duraply', product: 'rhinoprime-3-0-wbp-15-jaar-garantie-250-x-122-cm-18-mm' },
        ids: { cms: 9, category: 69, product: 291 },
    },
};

function stores(): Store[] {
    if (process.env.ROBOTS_ENTITY_STORES) {
        return process.env.ROBOTS_ENTITY_STORES.split(';').map((entry) => {
            const [id, base, cms, cmsId, category, categoryId, product, productId] = entry.split('|');
            return {
                storeId: Number(id),
                base: base.replace(/\/$/, ''),
                pages: { home: '', cms, category, product },
                ids: { cms: Number(cmsId), category: Number(categoryId), product: Number(productId) },
            };
        });
    }
    const list: Store[] = [{ ...FIXTURES.degouw, base: env.baseUrl }];
    if (new URL(env.baseUrl).hostname.includes('degouw')) {
        list.push({ ...FIXTURES.garnica, base: env.baseUrl.replace('degouw', 'garnica') });
    }
    return list;
}

/** The robots meta per fixture page, as a guest with no cookies reads it. */
async function robots(store: Store): Promise<Record<string, string | null>> {
    const guest = await playwrightRequest.newContext({ ignoreHTTPSErrors: true });
    const found: Record<string, string | null> = {};
    for (const [type, path] of Object.entries(store.pages)) {
        const response = await guest.get(`${store.base}/${path}`);
        expect(response.status(), `${type} ${path}`).toBe(200);
        const tag = (await response.text()).match(/<meta[^>]+name="robots"[^>]*>/i)?.[0] ?? '';
        found[type] = tag.match(/content="([^"]*)"/i)?.[1]?.toUpperCase().replace(/\s/g, '') ?? null;
    }
    await guest.dispose();

    return found;
}

/**
 * Refreshes only the full page cache through Cache Management so a guest sees the new value. The Nebula admin
 * has no window.FORM_KEY, so the key is read from the form input. A wrong key redirects to the dashboard and
 * fetch follows it with a 200, which is why the final URL is asserted too.
 */
async function refreshFullPageCache(page: Page): Promise<void> {
    await page.goto(adminUrl('admin/cache/'));
    const result = await page.evaluate(async (url) => {
        const key = document.querySelector<HTMLInputElement>('input[name=form_key]')!.value;
        const body = new URLSearchParams({ form_key: key });
        body.append('types[]', 'full_page');
        const response = await fetch(url, { method: 'POST', body });
        return { status: response.status, url: response.url };
    }, adminUrl('admin/cache/massRefresh/'));
    expect(result.status).toBeLessThan(400);
    expect(result.url).toContain('/cache/');
}

const EDIT: Record<Kind, (id: number) => string> = {
    cms: (id) => `cms/page/edit/page_id/${id}/`,
    category: (id) => `catalog/category/edit/id/${id}/`,
    product: (id) => `catalog/product/edit/id/${id}/`,
};

/** The Robots select of the form overlay. Nebula form fields carry an id, not a name: `nebula-field-` on CMS pages, `nebula-eav-` on products and categories. */
const SELECT = '#nebula-field-nebula_robots, #nebula-eav-nebula_robots';

/**
 * Sets Robots in the entity's admin form and saves it; '' is "Use the default". The Nebula admin theme restyles
 * native selects, so the value is set on the native select, and the save is read back from a fresh edit page.
 */
async function saveRobots(page: Page, kind: Kind, id: number, value: string): Promise<void> {
    const open = async (): Promise<void> => {
        await page.goto(adminUrl(EDIT[kind](id)));
        // The field sits on the SEO tab of each form.
        const seoTab = page.getByRole('button', { name: /^SEO$/ }).first();
        if (await seoTab.count()) {
            await seoTab.click();
        }
    };
    await open();
    const select = page.locator(SELECT);
    await expect(select, `${kind} ${id} has the Robots field`).toBeAttached();
    // Product and category forms keep the field in a collapsed panel.
    await select.evaluate((element) => element.closest('details')?.setAttribute('open', ''));
    await select.selectOption(value);
    await Promise.all([
        page.waitForResponse((response) => response.request().method() === 'POST' && /\/save\//.test(response.url())),
        page.getByRole('button', { name: 'Save', exact: true }).first().click(),
    ]);
    // The save response is enough: the admin keeps background requests open, so networkidle may never come.
    await open();
    await expect(page.locator(SELECT)).toHaveValue(value);
}

// Three admin saves, a cache refresh and three resets per store; the Nebula admin needs well over a minute for that.
test.setTimeout(180_000);

for (const store of stores()) {
    test(`store ${store.storeId}: a product, category and CMS page robots value wins over the default`, async ({ page }) => {
        const before = await robots(store);
        for (const kind of Object.keys(VALUES) as Kind[]) {
            expect(before[kind], `${kind} already has the value under test`).not.toBe(VALUES[kind]);
        }

        try {
            for (const kind of Object.keys(VALUES) as Kind[]) {
                await saveRobots(page, kind, store.ids[kind], VALUES[kind]);
            }
            await refreshFullPageCache(page);

            await expect.poll(() => robots(store), { timeout: 20_000 }).toEqual({ ...before, ...VALUES });
        } finally {
            for (const kind of Object.keys(VALUES) as Kind[]) {
                await saveRobots(page, kind, store.ids[kind], '');
            }
            await refreshFullPageCache(page);
        }

        await expect.poll(() => robots(store), { timeout: 20_000 }).toEqual(before);
    });
}
