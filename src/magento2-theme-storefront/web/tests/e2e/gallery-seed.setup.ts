import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

import { magentoRoot } from '../magento';

const SEED = fileURLToPath(new URL('../../../../../dev/seed-gallery-test-data.php', import.meta.url));

/**
 * Creates the gallery products the gallery specs run against, so a shop that never
 * had the seed run does not fail them on the image count. The seed is idempotent.
 * Skipped for a remote store, an install that cannot be found, STOREFRONT_SKIP_SEED=1, or when
 * the specs are pointed at their own products. A failed seed stays a failure: swallowing
 * it would resurface as unrelated gallery spec failures.
 */
export default function globalSetup(): void {
    const root = magentoRoot();
    const ownProducts = process.env.STOREFRONT_GALLERY_PATH || process.env.STOREFRONT_GALLERY_SHOWCASE_PATH;
    if (root === null || process.env.STOREFRONT_BASE_URL || process.env.STOREFRONT_SKIP_SEED || ownProducts) {
        return;
    }
    try {
        execFileSync('php', [SEED, root], { stdio: 'inherit' });
    } catch (error) {
        throw new Error(
            `Gallery seed failed: php ${SEED} ${root}. Fix the install, or set STOREFRONT_SKIP_SEED=1 to run without seeding.`,
            { cause: error },
        );
    }
}
