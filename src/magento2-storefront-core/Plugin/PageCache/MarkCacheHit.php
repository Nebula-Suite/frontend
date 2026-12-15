<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Plugin\PageCache;

use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Response\Http;

/**
 * Marks a response the built-in full page cache served, for BfcacheHeaders.
 *
 * On a hit no action runs, so the HTTP context stays empty. Core then reads a signed-in
 * customer's `X-Magento-Vary` cookie as a mismatch and calls `setNoCacheHeaders()` on the
 * stored response, which no longer carries `public, s-maxage`.
 */
class MarkCacheHit
{
    public const METADATA_KEY = 'nebula_storefront_fpc_hit';

    /**
     * @param Kernel $subject
     * @param Http|false $result
     * @return Http|false
     */
    public function afterLoad(Kernel $subject, $result)
    {
        if ($result instanceof Http) {
            $result->setMetadata(self::METADATA_KEY, true);
        }

        return $result;
    }
}
