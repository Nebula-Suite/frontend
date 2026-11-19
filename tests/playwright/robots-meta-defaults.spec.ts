import { expect, request as playwrightRequest, test, type Page } from '@playwright/test';
import { readAdminSession } from '../support/admin-secret-key';
import { adminUrl, env } from '../support/env';

/**
 * Nebula_SitemapRobots #4: the category robots default changes category pages only.
 *
 * For each store view it reads the robots meta a guest gets on the home page, a CMS page, a
 * category and a product. It then saves Default Robots Meta > Category Pages = NOINDEX,FOLLOW at
 * that store view's scope, refreshes the full page cache and reads them again: the category must
 * now carry NOINDEX,FOLLOW and the other three must be unchanged. Finally it puts the field back
 * on "Use Website" and refreshes the full page cache again.
 *
 * Needs `nebula_sitemap_robots/general/enabled = 1` on the store views under test, and the
 * category robots default not already NOINDEX,FOLLOW there.
 *
 * Copy into nebula-src/Nebula-Admin/tests/playwright/specs/ and run from there (it uses that
 * suite's support/env and auth/admin.json), for example:
 *   npx playwright test specs/robots-meta-defaults.spec.ts --project=chromium --workers=1
 *
 * Saving writes one store view config row, and the spec removes it again. A failed run can leave
 * it behind: check `core_config_data` for `nebula_sitemap_robots/robots_meta/category`.
 *
 * Environment:
 *   ROBOTS_META_STORES  semicolon list of store_id|base URL|cms path|category path|product path
 *                       (default: the De Gouw and Garnica fixtures of the base URL's host)
 */

type Store = { storeId: number; base: string; pages: Record<'home' | 'cms' | 'category' | 'product', string> };

const NOINDEX = 'NOINDEX,FOLLOW';
const FIELD = '#nebula_sitemap_robots_robots_meta_category';

/** Per host: store view id, CMS page, category and product paths that exist there. */
const FIXTURES: Record<string, Omit<Store, 'base'>> = {
    degouw: { storeId: 1, pages: { home: '', cms: 'over-ons', category: 'producten/multiplex', product: 'eucalyptus-hardboard-48' } },
    garnica: { storeId: 5, pages: { home: '', cms: 'over-ons', category: 'duraply', product: 'rhinoprime-3-0-wbp-15-jaar-garantie-250-x-122-cm-18-mm' } },
};

function stores(): Store[] {
    if (process.env.ROBOTS_META_STORES) {
        return process.env.ROBOTS_META_STORES.split(';').map((entry) => {
            const [id, base, cms, category, product] = entry.split('|');
            return { storeId: Number(id), base: base.replace(/\/$/, ''), pages: { home: '', cms, category, product } };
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
 * has no window.FORM_KEY, and its newer cache grid has no form_key input either, so the key the auth setup
 * recorded is the fallback. A wrong key redirects to the dashboard and fetch follows it with a 200, which is
 * why the final URL is asserted too.
 */
async function refreshFullPageCache(page: Page): Promise<void> {
    await page.goto(adminUrl('admin/cache/'));
    const result = await page.evaluate(async ({ url, recorded }) => {
        const key = document.querySelector<HTMLInputElement>('input[name=form_key]')?.value ?? recorded;
        const body = new URLSearchParams({ form_key: key });
        body.append('types[]', 'full_page');
        const response = await fetch(url, { method: 'POST', body });
        return { status: response.status, url: response.url };
    }, { url: adminUrl('admin/cache/massRefresh/'), recorded: readAdminSession()?.formKey ?? '' });
    expect(result.status).toBeLessThan(400);
    expect(result.url).toContain('/cache/');
}

/**
 * Sets the category field at store view scope. null ticks "Use Website" again, which deletes the row.
 * The Nebula admin theme hides native selects and checkboxes, so they are set in the page.
 */
async function saveCategoryDefault(page: Page, storeId: number, value: string | null): Promise<void> {
    await page.goto(adminUrl(`admin/system_config/edit/section/nebula_sitemap_robots/store/${storeId}/`));
    await page.evaluate(
        ({ field, value }) => {
            const select = document.querySelector<HTMLSelectElement>(field)!;
            const inherit = document.querySelector<HTMLInputElement>(`${field}_inherit`)!;
            inherit.checked = value === null;
            inherit.dispatchEvent(new Event('change', { bubbles: true }));
            inherit.dispatchEvent(new Event('click', { bubbles: true }));
            select.disabled = value === null;
            if (value !== null) {
                select.value = value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
        },
        { field: FIELD, value },
    );
    await Promise.all([page.waitForNavigation(), page.locator('#config-edit-form').evaluate((form: HTMLFormElement) => form.submit())]);
    // The Nebula admin shows saves as a toast, not a .message-success, so read the stored value back.
    const saved = await page.evaluate(
        (field) => ({
            inherit: document.querySelector<HTMLInputElement>(`${field}_inherit`)!.checked,
            value: document.querySelector<HTMLSelectElement>(field)!.value,
        }),
        FIELD,
    );
    expect(saved.inherit).toBe(value === null);
    if (value !== null) {
        expect(saved.value).toBe(value);
    }
}

for (const store of stores()) {
    test(`store ${store.storeId}: the category default changes category pages only`, async ({ page }) => {
        const before = await robots(store);
        expect(before.category, 'the category already has the value under test').not.toBe(NOINDEX);

        try {
            await saveCategoryDefault(page, store.storeId, NOINDEX);
            await refreshFullPageCache(page);

            // The full page cache and the config cache settle a moment after the save returns.
            await expect.poll(() => robots(store), { timeout: 20_000 }).toEqual({ ...before, category: NOINDEX });
        } finally {
            await saveCategoryDefault(page, store.storeId, null);
            await refreshFullPageCache(page);
        }

        await expect.poll(() => robots(store), { timeout: 20_000 }).toEqual(before);
    });
}
