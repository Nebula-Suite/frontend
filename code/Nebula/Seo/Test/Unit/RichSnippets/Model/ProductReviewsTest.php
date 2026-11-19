<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model;

use Magento\Catalog\Model\Product;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Api\ReviewSourceInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\ProductReviews;
use PHPUnit\Framework\TestCase;

class ProductReviewsTest extends TestCase
{
    private const REVIEW = [
        'author' => 'Jan',
        'date' => '2026-10-01',
        'title' => 'Strak <b>multiplex</b>',
        'body' => "Mooi\n  vlak.",
        'rating' => 4.0,
    ];

    public function testApprovedRatedReviewPrintsRatingAndReview(): void
    {
        $node = $this->build(true, [self::REVIEW], ['rating' => 4.3, 'count' => 3]);

        self::assertSame([
            '@type' => 'AggregateRating',
            'ratingValue' => 4.3,
            'bestRating' => 5,
            'worstRating' => 1,
            'reviewCount' => 3,
        ], $node['aggregateRating'] ?? null);
        self::assertSame([[
            '@type' => 'Review',
            'author' => ['@type' => 'Person', 'name' => 'Jan'],
            'datePublished' => '2026-10-01',
            'name' => 'Strak multiplex',
            'reviewBody' => 'Mooi vlak.',
            'reviewRating' => ['@type' => 'Rating', 'ratingValue' => 4.0, 'bestRating' => 5, 'worstRating' => 1],
        ]], $node['review'] ?? null);
    }

    public function testNoReviewsPrintsNothing(): void
    {
        self::assertSame([], $this->build(true, [], ['rating' => 4.0, 'count' => 2]));
    }

    public function testSettingOffPrintsNothing(): void
    {
        self::assertSame([], $this->build(false, [self::REVIEW], ['rating' => 4.0, 'count' => 1]));
    }

    public function testUnratedOrAnonymousReviewsAreLeftOut(): void
    {
        $node = $this->build(true, [
            ['rating' => null] + self::REVIEW,
            ['author' => '  '] + self::REVIEW,
            ['rating' => 7.0] + self::REVIEW,
        ], ['rating' => 4.0, 'count' => 3]);

        self::assertSame([], $node);
    }

    public function testNoSummaryKeepsReviewsWithoutAggregate(): void
    {
        $node = $this->build(true, [self::REVIEW], null);

        self::assertArrayNotHasKey('aggregateRating', $node);
        self::assertCount(1, $node['review']);
    }

    public function testReviewCountIsNeverBelowPrintedReviews(): void
    {
        $node = $this->build(true, [self::REVIEW, self::REVIEW], ['rating' => 4.0, 'count' => 1]);

        self::assertSame(2, $node['aggregateRating']['reviewCount']);
    }

    public function testBadDateIsLeftOut(): void
    {
        $node = $this->build(true, [['date' => 'yesterday'] + self::REVIEW], null);

        self::assertArrayNotHasKey('datePublished', $node['review'][0]);
    }

    /**
     * @param list<array<string, mixed>> $reviews
     * @param array{rating: float, count: int}|null $summary
     * @return array<string, mixed>
     */
    private function build(bool $enabled, array $reviews, ?array $summary): array
    {
        $config = $this->createStub(Config::class);
        $config->method('isReviewsEnabled')->willReturn($enabled);

        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(2);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $source = $this->createMock(ReviewSourceInterface::class);
        $source->method('getReviews')
            ->with(42, 2, ProductReviews::MAX_REVIEWS)
            ->willReturn($reviews);
        $source->method('getSummary')->willReturn($summary);

        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(42);

        return (new ProductReviews($config, $storeManager, $source))->build($product);
    }
}
