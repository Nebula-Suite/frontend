import { expect, request as playwrightRequest, test, type APIRequestContext, type Page } from '@playwright/test';
import { env } from '../support/env';

/**
 * Nebula_Seo: what the JSON-LD says is what the page shows (module-nebula-seo#12). A guest gets the home
 * page, a category page and a product page, and each structured value is compared to the rendered one:
 * Product name, Offer price and currency, availability, review count, category name, FAQ questions,
 * and the shipping and return details when the Offer carries them.
 *
 * Copy into nebula-src/Nebula-Admin/tests/playwright/specs/ and run from there, once per store view:
 *   npx playwright test specs/schema-parity.spec.ts --project=chromium --workers=1
 *
 * Environment:
 *   PARITY_PLP   category path
 *   PARITY_PDP   product path
 *   PARITY_FAQ   CMS page path with an FAQ component (optional; the FAQ test is skipped without it)
 *   PARITY_PRICE_SELECTOR  element that holds the shown final price (default: the product page's
 *                          [data-price-type="finalPrice"], read from its data-price-amount)
 */

type Node = Record<string, unknown> & { '@type'?: string };

const PLP = process.env.PARITY_PLP;
const PDP = process.env.PARITY_PDP;
const FAQ = process.env.PARITY_FAQ;
if (!PLP || !PDP) {
    throw new Error('Set PARITY_PLP and PARITY_PDP to a category and a product path of the store view under test');
}
const PRICE_SELECTOR = process.env.PARITY_PRICE_SELECTOR ?? '[data-price-type="finalPrice"]';

let guest: APIRequestContext;

test.beforeAll(async () => {
    guest = await playwrightRequest.newContext({ baseURL: env.baseUrl, ignoreHTTPSErrors: true });
});

test.afterAll(async () => {
    await guest.dispose();
});

/** @param path Page path. @returns The server rendered HTML a crawler gets. */
async function fetchPage(path: string): Promise<string> {
    const response = await guest.get(path);
    expect(response.status(), `${path} status`).toBe(200);

    return response.text();
}

/** @param html Page HTML. @returns Every ld+json script, parsed. */
function jsonLd(html: string): Node[] {
    return [...html.matchAll(/<script[^>]*type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/g)]
        .map((match) => JSON.parse(match[1]) as Node);
}

/** @param nodes Parsed JSON-LD. @param types Accepted @type values. @returns The matching nodes. */
function ofType(nodes: Node[], ...types: string[]): Node[] {
    return nodes.filter((node) => types.includes(String(node['@type'])));
}

/** @param html Page HTML. @param name og: or product:price: property. @returns Its content, or null. */
function meta(html: string, name: string): string | null {
    const match = html.match(new RegExp(`<meta\\s+property="${name}"\\s+content="([^"]*)"`));

    return match ? match[1] : null;
}

/** @param page Rendered page. @returns Visible text of the page's single h1. */
async function heading(page: Page): Promise<string> {
    return (await page.locator('h1').first().innerText()).replace(/\s+/g, ' ').trim();
}

/** @param value Display text such as "€ 1.234,56" or "$1,234.56". @returns The number it shows. */
function parseShown(value: string): number {
    const digits = value.replace(/[^\d.,]/g, '');
    const decimal = Math.max(digits.lastIndexOf(','), digits.lastIndexOf('.'));
    if (decimal === -1 || digits.length - decimal - 1 === 3 && !/[.,]\d{2}$/.test(digits)) {
        return Number(digits.replace(/[.,]/g, ''));
    }

    return Number(digits.slice(0, decimal).replace(/[.,]/g, '') + '.' + digits.slice(decimal + 1));
}

test.describe('product page', () => {
    test('Offer price, currency, name and availability equal what the page shows', async ({ page }) => {
        const html = await fetchPage(PDP);
        const products = ofType(jsonLd(html), 'Product');
        expect(products, 'exactly one Product').toHaveLength(1);
        const product = products[0];

        await page.goto(PDP, { waitUntil: 'domcontentloaded' });
        expect(String(product.name).trim(), 'Product name is the h1').toBe(await heading(page));

        const offer = product.offers as Node | undefined;
        expect(offer, 'Offer present (the store view shows guest prices)').toBeDefined();

        const priceBox = page.locator(PRICE_SELECTOR).first();
        await expect(priceBox, 'a shown final price').toBeVisible();
        const attribute = await priceBox.getAttribute('data-price-amount');
        const shown = attribute !== null ? Number(attribute) : parseShown(await priceBox.innerText());
        const shownText = (await priceBox.innerText()).trim();
        console.log(`[parity] ${PDP} shown "${shownText}" (${shown}) JSON-LD ${offer?.price} ${offer?.priceCurrency}`);
        expect(Number(offer?.price), 'Offer.price is the shown price').toBeCloseTo(shown, 2);

        const code = String(offer?.priceCurrency);
        expect(meta(html, 'product:price:amount'), 'og price amount equals Offer.price').toBe(String(offer?.price));
        expect(meta(html, 'product:price:currency'), 'og price currency equals Offer.priceCurrency').toBe(code);
        const symbol = new Intl.NumberFormat('en', { style: 'currency', currency: code, currencyDisplay: 'narrowSymbol' })
            .formatToParts(1).find((part) => part.type === 'currency')?.value ?? code;
        expect(shownText, `shown price carries ${code} as "${symbol}"`).toMatch(
            new RegExp(`${symbol.replace(/[$]/g, '\\$')}|${code}`),
        );

        const inStock = /InStock$/.test(String(offer?.availability));
        const stockText = (await page.locator('.stock, [title="Availability"], .product-info-stock-sku').first().innerText().catch(() => '')).toLowerCase();
        if (stockText !== '') {
            expect(/out of stock|uitverkocht|niet op voorraad/.test(stockText), 'availability matches the stock label').toBe(!inStock);
        }
    });

    test('review count equals the visible count', async ({ page }) => {
        const html = await fetchPage(PDP);
        const rating = ofType(jsonLd(html), 'Product')[0]?.aggregateRating as Node | undefined;
        await page.goto(PDP, { waitUntil: 'domcontentloaded' });
        const visible = (await page.locator('.reviews-actions, .product-reviews-summary').first().innerText().catch(() => '')).match(/\d+/g);
        if (!rating) {
            expect(visible?.some((n) => Number(n) > 0) ?? false, 'no aggregateRating only when no review shows').toBe(false);
            return;
        }
        expect(visible, 'a visible review count').not.toBeNull();
        expect(visible!.map(Number), 'visible review count').toContain(Number(rating.reviewCount));
    });

    test('shipping and return details are well formed when present', async () => {
        const offer = ofType(jsonLd(await fetchPage(PDP)), 'Product')[0]?.offers as Node | undefined;
        for (const key of ['shippingDetails', 'hasMerchantReturnPolicy'] as const) {
            const value = offer?.[key];
            if (value === undefined) {
                continue;
            }
            for (const item of ([] as Node[]).concat(value as Node | Node[])) {
                expect(String(item['@type']), key).toMatch(/^(OfferShippingDetails|MerchantReturnPolicy)$/);
                expect(Object.keys(item).length, `${key} carries data`).toBeGreaterThan(1);
            }
        }
    });
});

test.describe('category page', () => {
    test('CollectionPage name equals the h1', async ({ page }) => {
        const nodes = jsonLd(await fetchPage(PLP));
        const collection = ofType(nodes, 'CollectionPage', 'ItemList')[0];
        await page.goto(PLP, { waitUntil: 'domcontentloaded' });
        if (collection?.name) {
            expect(String(collection.name).trim()).toBe(await heading(page));
        }
        const crumbs = ofType(nodes, 'BreadcrumbList')[0]?.itemListElement as Array<{ name: string }> | undefined;
        expect(crumbs?.at(-1)?.name.trim(), 'last breadcrumb is the category').toBe(await heading(page));
    });
});

test.describe('home page', () => {
    test('WebSite and Organization carry the same name', async () => {
        const nodes = jsonLd(await fetchPage('/'));
        const site = String(ofType(nodes, 'WebSite')[0]?.name ?? '').trim();
        const organization = ofType(nodes, 'Organization', 'LocalBusiness', 'Store')[0];
        expect(site, 'WebSite name').not.toBe('');
        if (organization) {
            expect(String(organization.name).trim(), 'Organization name equals WebSite name').toBe(site);
        }
    });
});

test.describe('FAQ page', () => {
    test.skip(!FAQ, 'PARITY_FAQ not set');

    test('every FAQPage question is visible on the page', async ({ page }) => {
        const faq = ofType(jsonLd(await fetchPage(FAQ!)), 'FAQPage')[0];
        expect(faq, 'FAQPage').toBeDefined();
        await page.goto(FAQ!, { waitUntil: 'domcontentloaded' });
        const body = (await page.locator('body').innerText()).replace(/\s+/g, ' ');
        for (const question of faq.mainEntity as Array<{ name: string }>) {
            expect(body, `question "${question.name}"`).toContain(question.name.replace(/\s+/g, ' ').trim());
        }
    });
});
