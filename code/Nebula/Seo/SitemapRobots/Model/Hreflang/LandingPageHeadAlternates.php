<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Hreflang;

use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface as Provider;

/**
 * A landing page's head alternates from the hreflang seam, in the shape the landing page view
 * prints: URL by hreflang code, x-default last. Same rule as Model\Sitemap\HreflangLinks, so the
 * head and the sitemap list the same set: nothing below two alternates. Both ask the provider
 * di.xml passes as landingPageProvider.
 */
class LandingPageHeadAlternates
{
    public function __construct(private readonly Provider $landingPageProvider)
    {
    }

    /**
     * @param int $pageId
     * @param int $storeId The store view being rendered.
     * @return array<string, string>
     */
    public function for(int $pageId, int $storeId): array
    {
        $alternates = $this->landingPageProvider->getAlternates(Provider::ENTITY_LANDING_PAGE, $pageId, $storeId);
        if (count($alternates) < 2) {
            return [];
        }

        $links = [];
        $xDefault = null;
        foreach ($alternates as $alternate) {
            $links[$alternate['hreflang_code']] = $alternate['url'];
            if ($alternate['is_x_default']) {
                $xDefault = $alternate['url'];
            }
        }
        if ($xDefault !== null) {
            $links['x-default'] = $xDefault;
        }

        return $links;
    }
}
