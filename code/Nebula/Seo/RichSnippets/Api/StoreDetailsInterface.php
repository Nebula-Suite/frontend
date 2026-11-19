<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Api;

/**
 * The store's public details for the WebSite and Organization nodes, for the current store view.
 *
 * The seam for other sources: the default, Model\StoreDetails\ConfigStoreDetails, reads Magento's
 * Store Information config (plus the opening hours and social links that Siteation StoreInfo stores,
 * when they are set). A shop or a later Nebula Pro module can prefer its own implementation in di.xml.
 * Every value must be the same for every visitor: the page is held in the full page cache.
 */
interface StoreDetailsInterface
{
    /**
     * The store information name, '' when none is set.
     */
    public function getName(): string;

    public function getTelephone(): string;

    public function getEmail(): string;

    /**
     * PostalAddress properties without `@type`, empty ones left out.
     *
     * @return array<string, string>
     */
    public function getAddress(): array;

    /**
     * schema.org openingHours values ("Mo-Fr 08:00-17:00"); invalid entries are left out.
     *
     * @return list<string>
     */
    public function getOpeningHours(): array;

    /**
     * Profile URLs for sameAs.
     *
     * @return list<string>
     */
    public function getSocialLinks(): array;
}
