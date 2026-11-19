<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Schema;

use Magento\Catalog\Model\Product;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The Product node's `image`: the product's gallery images as absolute media URLs, in gallery order.
 *
 * Images hidden from the product page (`disabled` at this store view) and video entries are left out,
 * as are duplicates. Without a usable gallery the base image is used, as before. One image is printed as
 * a string, several as a list, capped at `maxImages` (an `etc/di.xml` argument, default 10).
 */
class ProductImages
{
    private const MEDIA_FOLDER = 'catalog/product/';

    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly int $maxImages = 10
    ) {
    }

    /**
     * @return string|list<string>|null One URL as a string, several as a list, none as null.
     */
    public function forProduct(Product $product): string|array|null
    {
        /** @var Store $store */
        $store = $this->storeManager->getStore();
        $gallery = $product->getMediaGallery('images');
        $urls = self::urls(
            $store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA) . self::MEDIA_FOLDER,
            is_array($gallery) ? $gallery : [],
            (string) $product->getImage(),
            $this->maxImages
        );

        return match (count($urls)) {
            0 => null,
            1 => $urls[0],
            default => $urls,
        };
    }

    /**
     * @param array<mixed> $gallery The product's `media_gallery['images']` rows.
     * @return list<string>
     */
    public static function urls(string $baseUrl, array $gallery, string $baseImage, int $max): array
    {
        $rows = array_values(array_filter($gallery, static fn ($row): bool => is_array($row)
            && self::isImage((string) ($row['file'] ?? ''))
            && empty($row['disabled'])
            && empty($row['removed'])
            && ($row['media_type'] ?? 'image') === 'image'));
        // Stable since PHP 8: rows without a position keep their order, after the positioned ones.
        usort($rows, static fn (array $a, array $b): int
            => ($a['position'] ?? PHP_INT_MAX) <=> ($b['position'] ?? PHP_INT_MAX));

        $files = array_map(static fn (array $row): string => (string) $row['file'], $rows);
        if ($files === [] && self::isImage($baseImage)) {
            $files = [$baseImage];
        }

        $urls = [];
        foreach ($files as $file) {
            $urls[] = $baseUrl . ltrim($file, '/');
        }

        return array_slice(array_values(array_unique($urls)), 0, max(1, $max));
    }

    private static function isImage(string $file): bool
    {
        return $file !== '' && $file !== 'no_selection';
    }
}
