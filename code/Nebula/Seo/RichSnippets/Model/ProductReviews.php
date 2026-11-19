<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

use Magento\Catalog\Model\Product;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Api\ReviewSourceInterface;

/**
 * The Product node's `aggregateRating` and `review`, from Api\ReviewSourceInterface.
 *
 * Prints nothing unless the setting is on, Magento's reviews are enabled for the store view (so the
 * page can show them) and the product has at least one approved, rated review. Google ignores or
 * penalises empty ratings and ratings the shop wrote about itself, so reviews without a rating, an
 * empty author or a rating outside 1 to 5 are left out, and the reviews only ever sit on a Product,
 * never on the Organization.
 */
class ProductReviews
{
    /** The newest reviews printed as `review`; the aggregate covers all of them. */
    public const MAX_REVIEWS = 5;
    private const AUTHOR_MAX_LENGTH = 100;
    private const BODY_MAX_LENGTH = 5000;

    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly ReviewSourceInterface $source
    ) {
    }

    /**
     * @return array<string, mixed> empty, or `aggregateRating` and `review`
     */
    public function build(Product $product): array
    {
        if (!$this->config->isReviewsEnabled()) {
            return [];
        }
        $productId = (int) $product->getId();
        $storeId = (int) $this->storeManager->getStore()->getId();

        $reviews = [];
        foreach ($this->source->getReviews($productId, $storeId, self::MAX_REVIEWS) as $review) {
            $node = self::review($review);
            if ($node !== null) {
                $reviews[] = $node;
            }
        }
        if ($reviews === []) {
            return [];
        }

        $node = [];
        $summary = $this->source->getSummary($productId, $storeId);
        if ($summary !== null && $summary['count'] > 0 && self::validRating($summary['rating'])) {
            $node['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => $summary['rating'],
                'bestRating' => 5,
                'worstRating' => 1,
                'reviewCount' => max($summary['count'], count($reviews)),
            ];
        }
        $node['review'] = $reviews;

        return $node;
    }

    /**
     * @param array{author: string, date: string, title: string, body: string, rating: float|null} $review
     * @return array<string, mixed>|null
     */
    private static function review(array $review): ?array
    {
        $author = mb_substr(self::text($review['author']), 0, self::AUTHOR_MAX_LENGTH);
        $rating = $review['rating'];
        if ($author === '' || $rating === null || !self::validRating($rating)) {
            return null;
        }

        $node = [
            '@type' => 'Review',
            'author' => ['@type' => 'Person', 'name' => $author],
        ];
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $review['date']) === 1) {
            $node['datePublished'] = $review['date'];
        }
        $title = self::text($review['title']);
        if ($title !== '') {
            $node['name'] = $title;
        }
        $body = self::text($review['body']);
        if ($body !== '') {
            $node['reviewBody'] = mb_substr($body, 0, self::BODY_MAX_LENGTH);
        }
        $node['reviewRating'] = [
            '@type' => 'Rating',
            'ratingValue' => $rating,
            'bestRating' => 5,
            'worstRating' => 1,
        ];

        return $node;
    }

    private static function validRating(float $rating): bool
    {
        return $rating >= 1 && $rating <= 5;
    }

    private static function text(string $value): string
    {
        $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
