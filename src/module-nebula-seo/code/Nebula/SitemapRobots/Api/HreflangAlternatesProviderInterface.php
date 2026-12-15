<?php

declare(strict_types=1);

namespace Nebula\SitemapRobots\Api;

/**
 * Old name of the hreflang seam, kept so bridges written against Nebula_SitemapRobots still compile
 * and their preference still reaches Nebula_Seo.
 *
 * @deprecated Implement \Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface instead.
 */
interface HreflangAlternatesProviderInterface extends \Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface
{
}
