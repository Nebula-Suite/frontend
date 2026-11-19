<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Schema;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Theme\Block\Html\Breadcrumbs;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\StoreIdentity;

/**
 * BreadcrumbList from the trail the page shows.
 *
 * The source is the layout's `breadcrumbs` block (Magento\Theme\Block\Html\Breadcrumbs, which NFT
 * renders and Magento\Catalog\Block\Breadcrumbs fills during layout generation). Its crumbs are
 * protected; the block publishes them, serialized, in its cache key info, which is a public API.
 * When the block is absent or that fails, the trail is rebuilt the way the catalog block builds it:
 * Home plus Magento\Catalog\Helper\Data::getBreadcrumbPath().
 */
class BreadcrumbListBuilder implements SchemaBuilderInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly LayoutInterface $layout,
        private readonly CatalogHelper $catalogHelper,
        private readonly StoreIdentity $storeIdentity,
        private readonly UrlInterface $url,
        private readonly Json $json
    ) {
    }

    public function build(): ?array
    {
        if (!$this->config->isBreadcrumbsEnabled()) {
            return null;
        }

        return self::fromCrumbs($this->crumbs(), $this->currentUrl());
    }

    /**
     * Turns crumbs (`label`, optional `link`) into a BreadcrumbList with positions 1..n. A crumb
     * without a link gets the current page URL when it is the last one and is otherwise listed
     * without an item. Fewer than two crumbs is no trail.
     *
     * @param array<int|string, array<string, mixed>> $crumbs
     * @return array<string, mixed>|null
     */
    public static function fromCrumbs(array $crumbs, string $currentUrl): ?array
    {
        $items = [];
        $crumbs = array_values(array_filter(
            $crumbs,
            static fn ($crumb): bool => is_array($crumb) && self::text($crumb['label'] ?? '') !== ''
        ));
        $last = count($crumbs) - 1;
        foreach ($crumbs as $index => $crumb) {
            $item = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => self::text($crumb['label']),
            ];
            $link = is_string($crumb['link'] ?? null) ? trim($crumb['link']) : '';
            if ($link === '' && $index === $last) {
                $link = $currentUrl;
            }
            if ($link !== '') {
                $item['item'] = $link;
            }
            $items[] = $item;
        }

        if (count($items) < 2) {
            return null;
        }

        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    /**
     * @return array<int|string, array<string, mixed>>
     */
    private function crumbs(): array
    {
        $block = $this->layout->getBlock('breadcrumbs');
        if ($block instanceof Breadcrumbs) {
            try {
                $encoded = (string) ($block->getCacheKeyInfo()['crumbs'] ?? '');
                $crumbs = $this->json->unserialize((string) base64_decode($encoded, true));
                if (is_array($crumbs) && $crumbs !== []) {
                    return $crumbs;
                }
            } catch (\InvalidArgumentException) {
                // Fall through to the catalog path.
            }
        }

        $path = $this->catalogHelper->getBreadcrumbPath();
        if ($path === []) {
            return [];
        }

        return [
            ['label' => (string) __('Home'), 'link' => $this->storeIdentity->getBaseUrl()],
            ...array_values($path),
        ];
    }

    private function currentUrl(): string
    {
        return strtok($this->url->getCurrentUrl(), '?#') ?: '';
    }

    private static function text(mixed $value): string
    {
        if (!is_scalar($value) && !$value instanceof \Stringable) {
            return '';
        }

        return trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
