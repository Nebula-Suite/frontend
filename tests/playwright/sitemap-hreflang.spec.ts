import { expect, request as playwrightRequest, test, type APIRequestContext } from '@playwright/test';
import { adminUrl, env } from '../support/env';

/**
 * Nebula_SitemapRobots #2: the hreflang alternates in the XML sitemap match the page head.
 *
 * The spec generates the sitemap of two store views through the admin Generate action. For each
 * fixture page (the home page, a CMS page, a category, a product), it then compares the
 * `xhtml:link` set of that page's `<url>` with the `<link rel="alternate">` set in the head a guest
 * gets. A sample of every sitemap is compared the same way, so an empty set on both sides counts
 * as agreement there. The fixtures must carry at least two alternates, so the test can't pass on
 * two empty sets.
 *
 * Needs `nebula_sitemap_robots/general/enabled = 1` on the stores under test. With Nebula
 * Canonical & Hreflang installed, the head comes from Pro, so this proves the bridge
 * (Nebula_SitemapRobotsProBridge); without Pro there is no head to compare against.
 *
 * Copy into nebula-src/Nebula-Admin/tests/playwright/specs/ and run from there (it uses that
 * suite's support/env and auth/admin.json), for example:
 *   npx playwright test specs/sitemap-hreflang.spec.ts --project=chromium --workers=1
 *
 * Generating rewrites the sitemap files of the stores under test on that install.
 *
 * Environment:
 *   SITEMAP_HREFLANG_STORES  comma list of sitemap_id|sitemap file URL|store view base URL
 *                            (default: the De Gouw nl and de store views of the base URL's website)
 *   SITEMAP_HREFLANG_PAGES   comma list of fixture paths, relative to each store's base URL
 *                            (default: the website's fixture)
 *   SITEMAP_HREFLANG_SAMPLE  sitemap entries compared per store besides the fixtures (default 25)
 */

type Store = { sitemapId: number; file: string; base: string };

/** Per website: the sitemap rows of two store views and the pages that have translations there. */
const FIXTURES: Record<string, { stores: (base: string) => Store[]; pages: Record<string, string[]> }> = {
    degouw: {
        stores: (base) => [
            { sitemapId: 1, file: `${base}/sitemap.xml`, base: `${base}/` },
            { sitemapId: 3, file: `${base}/sitemap_de.xml`, base: `${base}/de/` },
        ],
        // Per store: home, a CMS page linked through the Translate registry, a category, a product.
        pages: {
            '1': ['', 'over-ons', 'producten/multiplex', 'eucalyptus-hardboard-48'],
            '3': [''],
        },
    },
};

const fixture = Object.entries(FIXTURES).find(([key]) => new URL(env.baseUrl).hostname.includes(key))?.[1];
const STORES: Store[] = process.env.SITEMAP_HREFLANG_STORES
    ? process.env.SITEMAP_HREFLANG_STORES.split(',').map((entry) => {
          const [id, file, base] = entry.split('|');
          return { sitemapId: Number(id), file, base };
      })
    : (fixture?.stores(env.baseUrl) ?? []);
if (STORES.length < 2) {
    throw new Error(`No sitemap-hreflang fixture for ${env.baseUrl}: set SITEMAP_HREFLANG_STORES`);
}
const SAMPLE = Number(process.env.SITEMAP_HREFLANG_SAMPLE || '25');

function fixturePages(store: Store): string[] {
    if (process.env.SITEMAP_HREFLANG_PAGES !== undefined) {
        return process.env.SITEMAP_HREFLANG_PAGES.split(',').map((path) => path.trim());
    }

    return fixture?.pages[String(store.sitemapId)] ?? [''];
}

const decode = (value: string): string =>
    value.replace(/&amp;/g, '&').replace(/&quot;/g, '"').replace(/&#039;|&#39;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>');

function attribute(tag: string, name: string): string | null {
    const match = tag.match(new RegExp(`\\s${name}="([^"]*)"`));

    return match ? decode(match[1]) : null;
}

/** A link set as sorted "hreflang href" lines, so two sets compare with one toEqual. */
function linkSet(tags: string[]): string[] {
    return tags
        .map((tag) => `${attribute(tag, 'hreflang')} ${attribute(tag, 'href')}`)
        .sort();
}

/** loc => its xhtml:link set, for every `<url>` of a sitemap file. */
function parseSitemap(xml: string): Map<string, string[]> {
    const entries = new Map<string, string[]>();
    for (const [, body] of xml.matchAll(/<url>([\s\S]*?)<\/url>/g)) {
        const loc = body.match(/<loc>([^<]*)<\/loc>/);
        if (loc) {
            entries.set(decode(loc[1]), linkSet(body.match(/<xhtml:link\b[^>]*\/>/g) ?? []));
        }
    }

    return entries;
}

/** The head's hreflang alternates, x-default included. */
function headSet(html: string): string[] {
    const head = html.split(/<\/head>/i)[0];
    const tags = (head.match(/<link\b[^>]*>/gi) ?? []).filter(
        (tag) => attribute(tag, 'rel') === 'alternate' && attribute(tag, 'hreflang') !== null
    );

    return linkSet(tags);
}

/** A guest: its own request context, no admin session, no customer cookie. */
let guest: APIRequestContext;
const sitemaps = new Map<number, Map<string, string[]>>();

test.beforeAll(async () => {
    guest = await playwrightRequest.newContext({ ignoreHTTPSErrors: true });
});

test.afterAll(async () => {
    await guest.dispose();
});

test.describe.serial('XML sitemap hreflang matches the page head', () => {
    test('generates the sitemap of each store view with xhtml alternates', async ({ page }) => {
        for (const store of STORES) {
            await page.goto(adminUrl(`admin/sitemap/generate/sitemap_id/${store.sitemapId}/`));
            await expect(page.locator('body'), `generate sitemap ${store.sitemapId}`).not.toContainText(
                /can't generate|can't find a sitemap|exception/i
            );

            const response = await guest.get(store.file);
            expect(response.status(), `${store.file} status`).toBe(200);
            const xml = await response.text();
            expect(xml, 'xhtml namespace on the urlset').toContain('xmlns:xhtml="http://www.w3.org/1999/xhtml"');
            sitemaps.set(store.sitemapId, parseSitemap(xml));
        }
    });

    for (const store of STORES) {
        test(`fixture pages of sitemap ${store.sitemapId} agree with their head`, async () => {
            const entries = sitemaps.get(store.sitemapId);
            expect(entries, 'sitemap generated').toBeDefined();

            for (const path of fixturePages(store)) {
                const loc = store.base + path;
                const sitemapLinks = entries!.get(loc);
                expect(sitemapLinks, `${loc} is in the sitemap`).toBeDefined();
                expect(sitemapLinks!.length, `${loc} has alternates in the sitemap`).toBeGreaterThanOrEqual(2);
                expect(sitemapLinks!.some((line) => line.startsWith('x-default ')), `${loc} has x-default`).toBe(true);

                const response = await guest.get(loc);
                expect(response.status(), `${loc} status`).toBe(200);
                expect(sitemapLinks, `${loc}: sitemap and head alternates`).toEqual(headSet(await response.text()));
            }
        });

        test(`a sample of sitemap ${store.sitemapId} agrees with the head`, async () => {
            const entries = [...sitemaps.get(store.sitemapId)!.entries()];
            const step = Math.max(1, Math.floor(entries.length / SAMPLE));
            const mismatches: string[] = [];

            for (let index = 0; index < entries.length && index / step < SAMPLE; index += step) {
                const [loc, sitemapLinks] = entries[index];
                const response = await guest.get(loc);
                if (response.status() !== 200) {
                    mismatches.push(`${loc}: status ${response.status()}`);
                    continue;
                }
                const head = headSet(await response.text());
                if (JSON.stringify(head) !== JSON.stringify(sitemapLinks)) {
                    mismatches.push(`${loc}\n  sitemap: ${sitemapLinks.join(' | ')}\n  head:    ${head.join(' | ')}`);
                }
            }

            expect(mismatches, 'sitemap entries whose alternates differ from the head').toEqual([]);
        });
    }
});
