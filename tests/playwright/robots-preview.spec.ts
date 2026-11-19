import { expect, request as playwrightRequest, test, type Page } from '@playwright/test';
import { adminUrl, env } from '../support/env';

/**
 * Nebula_SitemapRobots #6: the robots.txt preview in Stores > Configuration > Nebula > Sitemap &
 * Robots equals the /robots.txt the website serves, and a preset toggle shows in it before Save.
 *
 * For each website it opens the section at website scope, takes the preview's visible text (the
 * hidden spans are presets that are off) and compares it with the file a guest gets. Then it flips
 * the AI crawler toggle without saving and checks that the preview follows. Nothing is saved.
 *
 * Needs `nebula_sitemap_robots/general/enabled = 1` on the websites under test, so the presets
 * are in play; with it off the comparison still runs, against the core file.
 *
 * Copy into nebula-src/Nebula-Admin/tests/playwright/specs/ and run from there (it uses that
 * suite's support/env and auth/admin.json), for example:
 *   npx playwright test specs/robots-preview.spec.ts --project=chromium --workers=1
 *
 * Environment:
 *   ROBOTS_PREVIEW_SITES  comma list of website_id|storefront base URL
 *                         (default: website 1 on BASE_URL, and website 2 on the garnica host when
 *                         BASE_URL is a De Gouw host)
 */

type Site = { websiteId: number; base: string };

function sites(): Site[] {
    if (process.env.ROBOTS_PREVIEW_SITES) {
        return process.env.ROBOTS_PREVIEW_SITES.split(',').map((entry) => {
            const [id, base] = entry.split('|');
            return { websiteId: Number(id), base: base.replace(/\/$/, '') };
        });
    }
    const list: Site[] = [{ websiteId: 1, base: env.baseUrl }];
    if (new URL(env.baseUrl).hostname.includes('degouw')) {
        list.push({ websiteId: 2, base: env.baseUrl.replace('degouw', 'garnica') });
    }
    return list;
}

/** The preview as a crawler would read it: the text without the presets that are switched off. */
async function previewText(page: Page): Promise<string> {
    return page.locator('#nebula-robots-preview').evaluate((pre) => {
        const copy = pre.cloneNode(true) as HTMLElement;
        copy.querySelectorAll('[hidden]').forEach((node) => node.remove());
        return copy.textContent ?? '';
    });
}

for (const site of sites()) {
    test(`website ${site.websiteId}: the preview is the served robots.txt`, async ({ page }) => {
        await page.goto(adminUrl(`admin/system_config/edit/section/nebula_sitemap_robots/website/${site.websiteId}/`));
        const preview = await previewText(page);

        const guest = await playwrightRequest.newContext({ ignoreHTTPSErrors: true });
        const response = await guest.get(`${site.base}/robots.txt`);
        // The body is what this test compares. A non-200 status is a shop problem, not a preview one.
        test.info().annotations.push({ type: 'robots.txt status', description: String(response.status()) });
        const served = await response.text();
        await guest.dispose();

        expect(preview).toBe(served);
    });

    test(`website ${site.websiteId}: a preset toggle shows in the preview before Save`, async ({ page }) => {
        await page.goto(adminUrl(`admin/system_config/edit/section/nebula_sitemap_robots/website/${site.websiteId}/`));
        const toggle = page.locator('#nebula_sitemap_robots_robots_txt_block_ai_crawlers');
        test.skip(
            (await page.locator('[data-nebula-robots-preset]').count()) === 0,
            'Sitemap & Robots is off for this website, so there are no presets to toggle',
        );

        const inherit = page.locator('#nebula_sitemap_robots_robots_txt_block_ai_crawlers_inherit');
        // The Nebula admin theme hides the native controls, so set them as the page's own script sees them.
        if (await inherit.evaluate((box: HTMLInputElement) => box.checked)) {
            await inherit.evaluate((box: HTMLInputElement) => box.click());
        }
        const wasOn = (await toggle.inputValue()) === '1';

        await toggle.evaluate((select: HTMLSelectElement, value: string) => {
            select.value = value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }, wasOn ? '0' : '1');
        if (wasOn) {
            expect(await previewText(page)).not.toContain('User-agent: GPTBot');
        } else {
            expect(await previewText(page)).toContain('User-agent: GPTBot\n');
        }
    });
}
