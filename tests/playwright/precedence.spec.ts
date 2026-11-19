import { expect, request as playwrightRequest, test, type APIRequestContext } from '@playwright/test';
import { env } from '../support/env';

/**
 * Nebula SEO #8: one owner per head tag, per page type.
 *
 * A guest reads the home page, a CMS page, a category, a product and the search results. Each
 * must carry one robots meta and at most one canonical link: exactly one on the page types this
 * module has a canonical provider for, none required on search results. Search results must carry
 * the default NOINDEX,FOLLOW, every other page type must be indexable. The home page, category and
 * product must print JSON-LD; a CMS page prints it only for FAQ content (a Nebula Pro component)
 * and search results never do. A second canonical or robots tag is what a competing module or a
 * plugin ordering mistake produces.
 *
 * Runs in CI through dev/ci-magento-root.sh, which copies it into the Nebula-Admin checkout's
 * tests/playwright/specs/ and sets PRECEDENCE_PAGES from the seeded catalog. By hand, from that
 * checkout's tests/playwright (it uses that suite's support/env):
 *   PRECEDENCE_PAGES='home:|cms:about-us|category:women.html|product:joust-duffle-bag.html' \
 *   npx playwright test specs/precedence.spec.ts --project=chromium
 *
 * Environment:
 *   PRECEDENCE_PAGES  pipe list of type:path, paths relative to the base URL
 *                     (default: the home page and the search results)
 */

const PAGES: [string, string][] = (process.env.PRECEDENCE_PAGES ?? 'home:')
    .split('|')
    .map((entry) => entry.split(':') as [string, string]);
PAGES.push(['search', 'catalogsearch/result/?q=a']);

const tags = (html: string, pattern: RegExp): string[] => (html.split(/<\/head>/i)[0].match(pattern) ?? []);
const canonicals = (html: string) => tags(html, /<link\b[^>]*\brel=["']canonical["'][^>]*>/gi);
const robots = (html: string) => tags(html, /<meta\b[^>]*\bname=["']robots["'][^>]*>/gi);
const jsonLd = (html: string) => html.match(/<script\b[^>]*type=["']application\/ld\+json["'][^>]*>/gi) ?? [];

let guest: APIRequestContext;

test.beforeAll(async () => {
    guest = await playwrightRequest.newContext({ ignoreHTTPSErrors: true });
});

test.afterAll(async () => {
    await guest.dispose();
});

for (const [type, path] of PAGES) {
    test.describe(`${type} page`, () => {
        let html = '';

        test.beforeAll(async () => {
            const response = await guest.get(`${env.baseUrl}/${path}`);
            expect(response.status(), `${path} status`).toBe(200);
            html = await response.text();
        });

        test('carries one canonical at most, exactly one where this module provides it', () => {
            const found = canonicals(html);
            if (type === 'search') {
                expect(found.length, 'canonical links in the head').toBeLessThanOrEqual(1);
            } else {
                expect(found, 'canonical links in the head').toHaveLength(1);
            }
        });

        test('carries exactly one robots meta with the expected index state', () => {
            const found = robots(html);
            expect(found, 'robots metas in the head').toHaveLength(1);
            const noindex = /content=["'][^"']*noindex/i.test(found[0]);
            expect(noindex, `noindex on ${type}: ${found[0]}`).toBe(type === 'search');
        });

        test('prints JSON-LD', () => {
            test.skip(type === 'search', 'search results are noindex and carry no structured data');
            test.skip(type === 'cms', 'a CMS page prints JSON-LD only for FAQ content');
            expect(jsonLd(html).length, 'ld+json scripts').toBeGreaterThan(0);
        });
    });
}
