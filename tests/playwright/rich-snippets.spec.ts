import { expect, request as playwrightRequest, test, type APIRequestContext } from '@playwright/test';
import { adminUrl, env } from '../support/env';

/**
 * Nebula_RichSnippets (ported from Siteation_RichSnippets, DGN-42): the JSON-LD a guest gets on the home page, a category page and a
 * product page, plus the admin settings form.
 *
 * Copy into nebula-src/Nebula-Admin/tests/playwright/specs/ and run from there (it uses that
 * suite's support/env and auth/admin.json), for example:
 *   npx playwright test specs/rich-snippets.spec.ts --project=chromium --workers=1
 *
 * Run it once per store (the base URL of each store comes from the suite's env), the logo test included.
 * The category and product paths come from a per-store fixture picked by the base URL host (a path that
 * exists on one store 404s on the other); an unknown host must set RICH_SNIPPETS_PLP and RICH_SNIPPETS_PDP.
 *
 * Environment:
 *   RICH_SNIPPETS_PLP          category path (default: the store's fixture)
 *   RICH_SNIPPETS_PDP          product path (default: the store's fixture)
 *   RICH_SNIPPETS_CMS          CMS page path (default: the store's fixture)
 *   RICH_SNIPPETS_EXPECT_OFFER 1 when guests see prices or offer mode is "always", 0 otherwise
 *                              (default 0: De Gouw hides guest prices and the mode is "auto")
 *   RICH_SNIPPETS_ADMIN_WRITE  1 runs the save round trips on store view RICH_SNIPPETS_STORE_ID: Item
 *                              condition to Used and back to inherit, and two contact points that are
 *                              checked in the guest JSON-LD and then removed again (both delete their
 *                              rows, so the store view inherits as before)
 *   RICH_SNIPPETS_STORE_ID     the store view behind the base URL (default 1)
 *   RICH_SNIPPETS_FAQ          path of a CMS page built in the block editor with one FAQ component of at
 *                              least two questions (default /rich-snippets-faq-test); create it per store
 *                              before the run and delete it after
 *   AXE_PATH                   axe-core's axe.min.js (default ~/Developer/nebula-dev/nft-scan/node_modules/axe-core/axe.min.js)
 *
 * Locations (Marketing > Rich Snippet Locations): the grid and the form render, and a location with a
 * closing time before its opening time is refused. With RICH_SNIPPETS_ADMIN_WRITE=1 a location for all
 * store views is created, must show up in the Organization's `location` on the plain (cached) home page
 * with grouped opening hours and geo, and is deleted again, after which it must be gone from that page.
 */

/** A category and a product that exist on each website; the host of the base URL picks the entry. */
const FIXTURES: Record<string, { plp: string; pdp: string; cms: string }> = {
    degouw: { plp: '/producten/multiplex', pdp: '/eucalyptus-hardboard-48', cms: '/levering' },
    garnica: { plp: '/europrime', pdp: '/dego-paint-light-80-mu-poplar-wit-1363090p', cms: '/disclaimer' },
};
const fixture = Object.entries(FIXTURES).find(([key]) => new URL(env.baseUrl).hostname.includes(key))?.[1];
const PLP = process.env.RICH_SNIPPETS_PLP || fixture?.plp;
const PDP = process.env.RICH_SNIPPETS_PDP || fixture?.pdp;
const CMS = process.env.RICH_SNIPPETS_CMS || fixture?.cms;
if (!PLP || !PDP || !CMS) {
    throw new Error(`No rich-snippets fixture for ${env.baseUrl}: set RICH_SNIPPETS_PLP, RICH_SNIPPETS_PDP and RICH_SNIPPETS_CMS`);
}
const EXPECT_OFFER = (process.env.RICH_SNIPPETS_EXPECT_OFFER || '0') === '1';
const ORGANIZATION_TYPES = ['Organization', 'LocalBusiness', 'HardwareStore', 'WholesaleStore', 'Store'];
const STORE_ID = process.env.RICH_SNIPPETS_STORE_ID || '1';
const FAQ_PAGE = process.env.RICH_SNIPPETS_FAQ || '/rich-snippets-faq-test';
const AXE_PATH = process.env.AXE_PATH ?? `${process.env.HOME}/Developer/nebula-dev/nft-scan/node_modules/axe-core/axe.min.js`;

/** Every contactPoint of an Organization is a ContactPoint with a type and a phone or e-mail. */
function expectContactPoints(organization: Node): Node[] {
    const points = (organization.contactPoint ?? []) as Node[];
    expect(Array.isArray(points), 'contactPoint is a list').toBe(true);
    for (const point of points) {
        expect(point['@type']).toBe('ContactPoint');
        expect(String(point.contactType ?? ''), 'contactType').not.toBe('');
        expect(String(point.telephone ?? point.email ?? ''), 'telephone or email').not.toBe('');
    }

    return points;
}

type Node = Record<string, unknown> & { '@type'?: string };

/** A guest: its own request context, no admin session, no customer cookie. */
let guest: APIRequestContext;

test.beforeAll(async () => {
    guest = await playwrightRequest.newContext({ baseURL: env.baseUrl, ignoreHTTPSErrors: true });
});

test.afterAll(async () => {
    await guest.dispose();
});

async function fetchPage(path: string): Promise<string> {
    const response = await guest.get(path);
    expect(response.status(), `${path} status`).toBe(200);

    return response.text();
}

/** Every ld+json script on the page, parsed; a script that is not valid JSON fails the test. */
function jsonLd(html: string, path: string): Node[] {
    const scripts = [...html.matchAll(/<script[^>]*type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/g)];

    return scripts.map((match, index) => {
        let parsed: unknown;
        expect(() => { parsed = JSON.parse(match[1]); }, `${path} ld+json #${index + 1} is valid JSON`).not.toThrow();
        expect(typeof parsed, `${path} ld+json #${index + 1} is an object`).toBe('object');
        expect((parsed as Node)['@context'], `${path} ld+json #${index + 1} @context`).toBe('https://schema.org');

        return parsed as Node;
    });
}

function ofType(nodes: Node[], ...types: string[]): Node[] {
    return nodes.filter((node) => types.includes(String(node['@type'])));
}

function expectSequentialBreadcrumbs(nodes: Node[], path: string): void {
    const lists = ofType(nodes, 'BreadcrumbList');
    expect(lists, `${path} has exactly one BreadcrumbList`).toHaveLength(1);
    const items = lists[0].itemListElement as Array<Record<string, unknown>>;
    expect(items.length, `${path} breadcrumb length`).toBeGreaterThanOrEqual(2);
    expect(items.map((item) => item.position)).toEqual(items.map((_, index) => index + 1));
    for (const item of items) {
        expect(String(item.name ?? '').trim(), `${path} breadcrumb name`).not.toBe('');
    }
    console.log(`[rich-snippets] ${path} breadcrumbs:`, items.map((item) => item.name).join(' > '));
}

test.describe('guest JSON-LD', () => {
    test('home page: WebSite with SearchAction and Organization', async () => {
        const html = await fetchPage('/');
        expect(html, 'no RequireJS on NFT').not.toContain('require.js');
        const nodes = jsonLd(html, '/');
        console.log('[rich-snippets] / types:', nodes.map((node) => node['@type']).join(', '));

        const websites = ofType(nodes, 'WebSite');
        expect(websites).toHaveLength(1);
        const action = websites[0].potentialAction as Record<string, unknown> | undefined;
        expect(action?.['@type']).toBe('SearchAction');
        expect(String((action?.target as Record<string, unknown>)?.urlTemplate))
            .toContain('catalogsearch/result/?q={search_term_string}');

        const organizations = ofType(nodes, ...ORGANIZATION_TYPES);
        expect(organizations).toHaveLength(1);
        expect(String(organizations[0].name ?? '')).not.toBe('');
        expectContactPoints(organizations[0]);
        expect(ofType(nodes, 'Product')).toHaveLength(0);
    });

    test('home page: the Organization logo URL answers 200 as an image', async () => {
        const organizations = ofType(jsonLd(await fetchPage('/'), '/'), ...ORGANIZATION_TYPES);
        expect(organizations).toHaveLength(1);
        const logo = String(organizations[0].logo ?? '');
        expect(logo, 'Organization has a logo').not.toBe('');
        expect(logo, 'logo lives under media/logo').toContain('/media/logo/');

        const response = await guest.get(logo);
        expect(response.status(), `${logo} status`).toBe(200);
        expect(response.headers()['content-type'] ?? '', `${logo} content type`).toMatch(/^image\//);
    });

    test('category page: BreadcrumbList and a CollectionPage listing the grid', async () => {
        const html = await fetchPage(PLP);
        expect(html, 'no RequireJS on NFT').not.toContain('require.js');
        const nodes = jsonLd(html, PLP);
        console.log(`[rich-snippets] ${PLP} types:`, nodes.map((node) => node['@type']).join(', '));
        expectSequentialBreadcrumbs(nodes, PLP);
        expect(ofType(nodes, 'WebSite', 'Product', ...ORGANIZATION_TYPES)).toHaveLength(0);

        const pages = ofType(nodes, 'CollectionPage');
        expect(pages, 'exactly one CollectionPage').toHaveLength(1);
        expect(String(pages[0].name ?? '')).not.toBe('');
        const list = pages[0].mainEntity as Node;
        expect(list['@type']).toBe('ItemList');
        const items = list.itemListElement as Array<Record<string, unknown>>;
        expect(items.length, 'listed products').toBeGreaterThan(0);
        expect(list.numberOfItems).toBe(items.length);
        expect(items.map((item) => item.position)).toEqual(items.map((_, index) => index + 1));
        for (const item of items) {
            expect(Object.keys(item).sort(), 'url and position only').toEqual(['@type', 'position', 'url']);
            expect(String(item.url)).toMatch(/^https?:\/\//);
        }
        // Same products, same order as the grid: every listed URL is linked from the page, in order.
        const offsets = items.map((item) => html.indexOf(`href="${item.url}"`));
        expect(offsets.every((offset) => offset >= 0), 'every ItemList URL is a link on the page').toBe(true);
        expect([...offsets].sort((a, b) => a - b)).toEqual(offsets);
        console.log(`[rich-snippets] ${PLP} ItemList: ${items.length} products`);

        const second = jsonLd(await fetchPage(`${PLP}?p=2`), `${PLP}?p=2`);
        const secondItems = ((ofType(second, 'CollectionPage')[0]?.mainEntity as Node | undefined)?.itemListElement ?? []) as Array<Record<string, unknown>>;
        if (secondItems.length > 0) {
            expect(secondItems[0].position, 'page 2 counts on from page 1').toBe(items.length + 1);
        }
    });

    test('product page: one Product and a BreadcrumbList', async () => {
        const html = await fetchPage(PDP);
        expect(html, 'no RequireJS on NFT').not.toContain('require.js');
        const nodes = jsonLd(html, PDP);
        console.log(`[rich-snippets] ${PDP} types:`, nodes.map((node) => node['@type']).join(', '));
        expectSequentialBreadcrumbs(nodes, PDP);

        const products = ofType(nodes, 'Product');
        expect(products, 'exactly one Product').toHaveLength(1);
        expect(html.match(/itemtype=["']?[^\s"'>]*Product/gi) ?? [], 'no theme Product microdata').toHaveLength(0);
        const product = products[0];
        expect(String(product.name ?? '')).not.toBe('');
        expect(String(product.sku ?? '')).not.toBe('');
        expect(String(product.url ?? '')).toMatch(/^https?:\/\//);

        if (EXPECT_OFFER) {
            const offer = product.offers as Record<string, unknown> | undefined;
            expect(offer?.['@type']).toBe('Offer');
            expect(String(offer?.price)).toMatch(/^\d+\.\d{2}$/);
            expect(String(offer?.priceCurrency)).toMatch(/^[A-Z]{3}$/);
        } else {
            expect(product.offers, 'no Offer while guest prices are hidden').toBeUndefined();
            expect(html, 'no price in any ld+json').not.toMatch(/application\/ld\+json[^<]*"price"/);
        }
    });
});

test.describe('FAQ page', () => {
    test('one FAQPage whose Questions match the rendered FAQ', async () => {
        const html = await fetchPage(FAQ_PAGE);
        expect(html, 'no RequireJS on NFT').not.toContain('require.js');
        const pages = ofType(jsonLd(html, FAQ_PAGE), 'FAQPage');
        expect(pages, 'exactly one FAQPage').toHaveLength(1);
        const questions = pages[0].mainEntity as Node[];
        expect(questions.length, 'at least two questions').toBeGreaterThanOrEqual(2);
        for (const question of questions) {
            expect(question['@type']).toBe('Question');
            expect(String(question.name ?? '').trim(), 'question name').not.toBe('');
            const answer = question.acceptedAnswer as Node | undefined;
            expect(answer?.['@type']).toBe('Answer');
            expect(String(answer?.text ?? '').trim(), 'answer text').not.toBe('');
        }
        console.log(`[rich-snippets] ${FAQ_PAGE} questions:`, questions.map((question) => question.name).join(' | '));
    });

    test('no FAQPage on a page without an FAQ component', async () => {
        expect(ofType(jsonLd(await fetchPage('/'), '/'), 'FAQPage')).toHaveLength(0);
    });

    // Retro rule 4 (Siteation/degouw#153): axe color-contrast on OS mode x shop mode; the store comes from the
    // base URL. The shop mode is the visitor's stored nft-color-mode, read by the theme's pre-paint script;
    // changing data-color-mode after load does not switch the skin.
    for (const os of ['light', 'dark'] as const) {
        for (const shop of ['light', 'dark'] as const) {
            for (const width of [1280, 390]) {
                test.describe(`OS ${os}, shop ${shop}, ${width}`, () => {
                    test.use({ colorScheme: os, ignoreHTTPSErrors: true, bypassCSP: true, viewport: { width, height: 900 } });

                    test('FAQ passes axe color-contrast and opens from the keyboard', async ({ page }) => {
                        await page.addInitScript((stored) => localStorage.setItem('nft-color-mode', stored), shop);
                        await page.goto(FAQ_PAGE, { waitUntil: 'networkidle' });
                        expect(await page.evaluate(() => document.documentElement.classList.contains('dark')), 'shop mode applied')
                            .toBe(shop === 'dark');

                        const item = page.locator('.nebula-faq .nebula-faq-item').first();
                        const summary = item.locator('summary');
                        await summary.focus();
                        await page.keyboard.press('Enter');
                        await expect(item).toHaveJSProperty('open', true);
                        await page.keyboard.press('Space');
                        await expect(item).toHaveJSProperty('open', false);
                        await page.keyboard.press('Enter');

                        await page.addScriptTag({ path: AXE_PATH });
                        const violations = await page.evaluate(async () => {
                            const axe = (window as unknown as { axe: { run: Function } }).axe;
                            const result = await axe.run(document, { runOnly: { type: 'rule', values: ['color-contrast'] } });
                            return result.violations.flatMap((v: { nodes: { target: string[]; any: { message: string }[] }[] }) =>
                                v.nodes.map((n) => `${n.target.join(' ')}: ${n.any[0]?.message ?? ''}`));
                        });
                        expect(violations).toEqual([]);
                    });
                });
            }
        }
    }
});

/** Every og:, twitter: and product:price: meta tag on the page, by name; a name printed twice fails the test. product:price: must be a `property`, as Facebook reads it. */
function socialMeta(html: string, path: string): Record<string, string> {
    const head = html.split('</head>')[0];
    const tags: Record<string, string> = {};
    for (const match of head.matchAll(/<meta\s+(?:property="((?:og|twitter|product:price):[^"]+)"|name="((?:og|twitter):[^"]+)")\s+content="([^"]*)"/g)) {
        const name = match[1] ?? match[2];
        expect(tags[name], `${path} prints ${name} once`).toBeUndefined();
        tags[name] = match[3];
    }

    return tags;
}

test.describe('guest Open Graph and X card tags', () => {
    for (const [label, path, type] of [
        ['home page', '/', 'website'],
        ['CMS page', CMS, 'website'],
        ['category page', PLP, 'website'],
        ['product page', PDP, 'product'],
    ] as const) {
        test(`${label}: og and twitter tags, once each, the card mirroring og`, async () => {
            const tags = socialMeta(await fetchPage(path), path);
            console.log(`[rich-snippets] ${path} social:`, JSON.stringify(tags));

            expect(tags['og:type']).toBe(type);
            for (const name of ['og:title', 'og:url', 'og:site_name', 'og:locale', 'twitter:title']) {
                expect(tags[name] ?? '', `${path} ${name}`).not.toBe('');
            }
            expect(tags['og:url']).toMatch(/^https:\/\//);
            expect(tags['twitter:title']).toBe(tags['og:title']);
            expect(tags['twitter:description']).toBe(tags['og:description']);
            expect(tags['twitter:image']).toBe(tags['og:image']);
            expect(tags['twitter:card']).toBe(tags['og:image'] ? 'summary_large_image' : 'summary');
            // Guest price only, and only on the product page; a shop that hides guest prices prints none.
            const hasAmount = 'product:price:amount' in tags;
            expect(hasAmount, `${path} price amount and currency come together`).toBe('product:price:currency' in tags);
            if (hasAmount) {
                expect(type, 'price tags only on a product page').toBe('product');
                expect(tags['product:price:amount']).toMatch(/^\d+\.\d{2}$/);
                expect(tags['product:price:currency']).toMatch(/^[A-Z]{3}$/);
            }
        });
    }
});

test.describe('admin settings form', () => {
    test.use({ storageState: 'auth/admin.json', ignoreHTTPSErrors: true });

    test('renders on the default scope and a store view', async ({ page }) => {
        const errors: string[] = [];
        page.on('pageerror', (error) => errors.push(String(error)));

        await page.goto(adminUrl('nebula_richsnippets/settings/edit/'), { waitUntil: 'networkidle' });
        await expect(page.locator('#nebula-field-product_offer_mode')).toHaveCount(1);
        await expect(page.locator('#nebula-field-organization_type')).toHaveCount(1);
        await expect(page.locator('#nebula-field-product_description_attribute option[value="short_description"]'))
            .toHaveCount(1);

        await page.goto(adminUrl('nebula_richsnippets/settings/edit/store/1/'), { waitUntil: 'networkidle' });
        await expect(page.locator('#nebula-field-product_condition')).toHaveCount(1);
        expect(errors).toEqual([]);
    });

    test('saves a store view value and inherits again', async ({ page }) => {
        test.skip(process.env.RICH_SNIPPETS_ADMIN_WRITE !== '1', 'writes config; set RICH_SNIPPETS_ADMIN_WRITE=1');
        const condition = page.locator('#nebula-field-product_condition');
        // The message is printed twice (toast and page message), and the page copy can be hidden.
        const saved = page.getByText('The rich snippets settings were saved.').first();
        const save = async (value: string): Promise<void> => {
            await condition.selectOption(value);
            await Promise.all([
                page.waitForURL(/settings\/edit/, { waitUntil: 'networkidle' }),
                page.getByRole('button', { name: 'Save', exact: true }).first().click(),
            ]);
            await expect(saved).toBeAttached();
            await expect(condition).toHaveValue(value);
        };

        await page.goto(adminUrl(`nebula_richsnippets/settings/edit/store/${STORE_ID}/`), { waitUntil: 'networkidle' });
        try {
            await save('UsedCondition');
        } finally {
            // Back to "Use the value one level up", which deletes the store view row.
            await save('');
        }
    });

    test('a contact point with an invalid phone and no e-mail is refused in the form', async ({ page }) => {
        await page.goto(adminUrl(`nebula_richsnippets/settings/edit/store/${STORE_ID}/`), { waitUntil: 'networkidle' });
        const section = page.locator('details').filter({ has: page.getByRole('button', { name: 'Add contact point' }) }).first();
        await section.getByRole('button', { name: 'Add contact point' }).click();
        const point = section.getByRole('group', { name: 'Contact point 1' });
        await point.getByLabel('Contact type').fill('customer service');
        await point.getByLabel('Phone').fill('abc');
        const url = page.url();
        await page.getByRole('button', { name: 'Save', exact: true }).first().click();
        await expect(section.getByRole('alert').filter({ hasText: 'not valid' })).toBeVisible();
        expect(page.url(), 'nothing was posted').toBe(url);
    });

    test('two contact points reach the Organization JSON-LD, then inherit again', async ({ page }) => {
        test.skip(process.env.RICH_SNIPPETS_ADMIN_WRITE !== '1', 'writes config; set RICH_SNIPPETS_ADMIN_WRITE=1');
        const section = page.locator('details').filter({ has: page.getByRole('button', { name: 'Add contact point' }) }).first();
        const saved = page.getByText('The rich snippets settings were saved.').first();
        const save = async (): Promise<void> => {
            await Promise.all([
                page.waitForURL(/settings\/edit/, { waitUntil: 'networkidle' }),
                page.getByRole('button', { name: 'Save', exact: true }).first().click(),
            ]);
            await expect(saved).toBeAttached();
        };
        const rows = [
            { type: 'customer service', phone: '+31 10 123 45 67', email: '', area: 'NL, BE', language: 'Dutch, English' },
            { type: 'sales', phone: '', email: 'sales@example.com', area: 'NL', language: 'Dutch' },
        ];

        await page.goto(adminUrl(`nebula_richsnippets/settings/edit/store/${STORE_ID}/`), { waitUntil: 'networkidle' });
        await expect(section.getByRole('button', { name: /^Remove contact point/ }), 'store view starts without its own rows')
            .toHaveCount(0);
        try {
            for (const [index, row] of rows.entries()) {
                await section.getByRole('button', { name: 'Add contact point' }).click();
                const point = section.getByRole('group', { name: `Contact point ${index + 1}` });
                await point.getByLabel('Contact type').fill(row.type);
                await point.getByLabel('Phone').fill(row.phone);
                await point.getByLabel('E-mail').fill(row.email);
                await point.getByLabel('Areas served').fill(row.area);
                await point.getByLabel('Languages').fill(row.language);
            }
            await save();
            await expect(section.getByRole('group', { name: /^Contact point \d/ })).toHaveCount(2);

            // A query string of its own, so the full page cache cannot answer with the page from before.
            const path = `/?rich-snippets-contact-points=${Date.now()}`;
            const organizations = ofType(jsonLd(await fetchPage(path), path), ...ORGANIZATION_TYPES);
            expect(organizations).toHaveLength(1);
            const points = expectContactPoints(organizations[0]);
            expect(points).toEqual([
                {
                    '@type': 'ContactPoint',
                    contactType: 'customer service',
                    telephone: '+31 10 123 45 67',
                    areaServed: ['NL', 'BE'],
                    availableLanguage: ['Dutch', 'English'],
                },
                {
                    '@type': 'ContactPoint',
                    contactType: 'sales',
                    email: 'sales@example.com',
                    areaServed: 'NL',
                    availableLanguage: 'Dutch',
                },
            ]);
        } finally {
            // No rows left deletes the store view row, so it inherits again.
            await page.goto(adminUrl(`nebula_richsnippets/settings/edit/store/${STORE_ID}/`), { waitUntil: 'networkidle' });
            const remove = section.getByRole('button', { name: /^Remove contact point/ });
            while (await remove.count() > 0) {
                await remove.first().click();
            }
            await save();
            await expect(remove).toHaveCount(0);
        }
    });
});

test.describe('admin locations', () => {
    test.use({ storageState: 'auth/admin.json', ignoreHTTPSErrors: true });

    test('the grid and the new location form render', async ({ page }) => {
        const errors: string[] = [];
        page.on('pageerror', (error) => errors.push(String(error)));

        await page.goto(adminUrl('nebula_richsnippets/location/index/'), { waitUntil: 'networkidle' });
        await expect(page.getByRole('columnheader', { name: 'City' }).first()).toBeVisible();

        await page.goto(adminUrl('nebula_richsnippets/location/new/'), { waitUntil: 'networkidle' });
        for (const field of ['name', 'street', 'city', 'country_id', 'latitude', 'longitude', 'hours_mo_opens', 'hours_su_closes']) {
            await expect(page.locator(`#nebula-field-${field}`), field).toHaveCount(1);
        }
        await expect(page.locator('#nebula-field-country_id option[value="NL"]')).toHaveCount(1);
        expect(errors).toEqual([]);
    });

    test('closing before opening is refused and nothing is saved', async ({ page }) => {
        await page.goto(adminUrl('nebula_richsnippets/location/new/'), { waitUntil: 'networkidle' });
        await page.locator('#nebula-field-name').fill('Playwright refused location');
        await page.locator('#nebula-field-street').fill('Teststraat 1');
        await page.locator('#nebula-field-city').fill('Utrecht');
        await page.locator('#nebula-field-country_id').selectOption('NL');
        await page.locator('#nebula-field-hours_mo_opens').fill('17:00');
        await page.locator('#nebula-field-hours_mo_closes').fill('08:00');
        await Promise.all([
            page.waitForURL(/location\/(new|edit)/, { waitUntil: 'networkidle' }),
            page.getByRole('button', { name: 'Save', exact: true }).first().click(),
        ]);
        await expect(page.getByText(/Opening hours on Monday/).first()).toBeAttached();
        await expect(page.locator('#nebula-field-name'), 'the form keeps what was typed')
            .toHaveValue('Playwright refused location');
    });

    test('a saved location reaches the cached home page and leaves it when deleted', async ({ page }) => {
        test.skip(process.env.RICH_SNIPPETS_ADMIN_WRITE !== '1', 'writes a location; set RICH_SNIPPETS_ADMIN_WRITE=1');
        const organization = async (): Promise<Node> => {
            const organizations = ofType(jsonLd(await fetchPage('/'), '/'), ...ORGANIZATION_TYPES);
            expect(organizations).toHaveLength(1);

            return organizations[0];
        };
        // Warm the full page cache, so the checks below prove the save purged it.
        await organization();

        await page.goto(adminUrl('nebula_richsnippets/location/new/'), { waitUntil: 'networkidle' });
        await page.locator('#nebula-field-name').fill('Playwright location');
        await page.locator('#nebula-field-business_type').selectOption('HardwareStore');
        await page.locator('#nebula-field-street').fill('Teststraat 1');
        await page.locator('#nebula-field-postcode').fill('3542 AD');
        await page.locator('#nebula-field-city').fill('Utrecht');
        await page.locator('#nebula-field-country_id').selectOption('NL');
        await page.locator('#nebula-field-latitude').fill('52.0907374');
        await page.locator('#nebula-field-longitude').fill('5.1214201');
        for (const day of ['mo', 'tu', 'we', 'th']) {
            await page.locator(`#nebula-field-hours_${day}_opens`).fill('08:00');
            await page.locator(`#nebula-field-hours_${day}_closes`).fill('17:00');
        }
        await page.locator('#nebula-field-hours_sa_opens').fill('09:00');
        await page.locator('#nebula-field-hours_sa_closes').fill('12:00');
        await Promise.all([
            page.waitForURL(/location\/edit\/location_id\/\d+/, { waitUntil: 'networkidle' }),
            page.getByRole('button', { name: 'Save & Continue' }).first().click(),
        ]);
        await expect(page.getByText('You saved the location.').first()).toBeAttached();
        const id = page.url().match(/location_id\/(\d+)/)?.[1];
        expect(id, 'location id in the URL').toBeTruthy();

        try {
            const locations = ((await organization()).location ?? []) as Node[];
            const location = locations.find((node) => String(node['@id']).endsWith(`#location-${id}`));
            expect(location, 'the new location is listed').toBeTruthy();
            expect(location?.['@type']).toBe('HardwareStore');
            expect(location?.name).toBe('Playwright location');
            expect((location?.address as Node)?.addressCountry).toBe('NL');
            expect(location?.geo).toEqual({ '@type': 'GeoCoordinates', latitude: 52.0907374, longitude: 5.1214201 });
            expect(location?.openingHoursSpecification).toEqual([
                {
                    '@type': 'OpeningHoursSpecification',
                    dayOfWeek: ['https://schema.org/Monday', 'https://schema.org/Tuesday', 'https://schema.org/Wednesday', 'https://schema.org/Thursday'],
                    opens: '08:00',
                    closes: '17:00',
                },
                { '@type': 'OpeningHoursSpecification', dayOfWeek: 'https://schema.org/Saturday', opens: '09:00', closes: '12:00' },
            ]);
        } finally {
            await page.goto(adminUrl(`nebula_richsnippets/location/edit/location_id/${id}/`), { waitUntil: 'networkidle' });
            await page.getByRole('button', { name: 'Delete', exact: true }).first().click();
            await Promise.all([
                page.waitForURL(/location\/index/, { waitUntil: 'networkidle' }),
                page.getByRole('dialog').getByRole('button', { name: 'Delete', exact: true }).click(),
            ]);
            await expect(page.getByText('You deleted the location.').first()).toBeAttached();
        }

        const after = ((await organization()).location ?? []) as Node[];
        expect(after.some((node) => String(node['@id']).endsWith(`#location-${id}`)), 'gone after delete').toBe(false);
    });
});
