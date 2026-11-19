<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\Reviews;

use Magento\Framework\DataObject;
use Magento\Review\Model\ResourceModel\Review\Collection as ReviewCollection;
use Magento\Review\Model\ResourceModel\Review\CollectionFactory;
use Magento\Review\Model\ResourceModel\Review\Summary\Collection as SummaryCollection;
use Magento\Review\Model\ResourceModel\Review\Summary\CollectionFactory as SummaryCollectionFactory;
use Magento\Review\Model\Review;
use Nebula\Seo\RichSnippets\Model\Reviews\NativeReviewSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NativeReviewSourceTest extends TestCase
{
    /**
     * @param array{rating: float, count: int}|null $expected
     */
    #[DataProvider('summaries')]
    public function testSummaryInStars(int $count, float $percent, ?array $expected): void
    {
        self::assertSame($expected, $this->source($count, $percent)->getSummary(42, 2));
    }

    /**
     * @return array<string, array{0: int, 1: float, 2: array{rating: float, count: int}|null}>
     */
    public static function summaries(): array
    {
        return [
            'four point three' => [3, 86.0, ['rating' => 4.3, 'count' => 3]],
            'one star' => [1, 20.0, ['rating' => 1.0, 'count' => 1]],
            'five stars' => [2, 100.0, ['rating' => 5.0, 'count' => 2]],
            'no approved reviews' => [0, 80.0, null],
            'reviews without votes' => [2, 0.0, null],
        ];
    }

    public function testNoLimitReadsNoReviews(): void
    {
        self::assertSame([], $this->source(1, 80.0)->getReviews(42, 2, 0));
    }

    public function testReviewsAreReadApprovedForTheStoreViewWithTheLimit(): void
    {
        $collection = $this->createMock(ReviewCollection::class);
        $collection->expects(self::once())->method('addStoreFilter')->with(2)->willReturnSelf();
        $collection->expects(self::once())->method('addStatusFilter')->with(Review::STATUS_APPROVED)->willReturnSelf();
        $collection->expects(self::once())->method('addEntityFilter')
            ->with(Review::ENTITY_PRODUCT_CODE, 42)->willReturnSelf();
        $collection->expects(self::once())->method('setDateOrder')->willReturnSelf();
        $collection->expects(self::once())->method('setPageSize')->with(5)->willReturnSelf();
        $collection->expects(self::once())->method('setCurPage')->with(1)->willReturnSelf();
        $collection->expects(self::once())->method('load')->willReturnSelf();
        $collection->expects(self::once())->method('addRateVotes')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator([]));

        self::assertSame([], $this->reviewSource($collection)->getReviews(42, 2, 5));
    }

    public function testReviewFieldsAndStarsAreMapped(): void
    {
        $collection = $this->reviewCollection([
            $this->review('Jan', '2026-10-01 12:30:00', 'Strak', 'Mooi vlak.', [80.0, 100.0]),
            $this->review('Els', '2026-09-30 08:00:00', 'Prima', 'Goed.', [20.0]),
        ]);

        self::assertSame([
            ['author' => 'Jan', 'date' => '2026-10-01', 'title' => 'Strak', 'body' => 'Mooi vlak.', 'rating' => 4.5],
            ['author' => 'Els', 'date' => '2026-09-30', 'title' => 'Prima', 'body' => 'Goed.', 'rating' => 1.0],
        ], $this->reviewSource($collection)->getReviews(42, 2, 5));
    }

    public function testReviewWithoutPositiveVotesHasNoRating(): void
    {
        $collection = $this->reviewCollection([
            $this->review('Jan', '2026-10-01 12:30:00', 'Strak', 'Mooi.', []),
            $this->review('Els', '2026-10-01 12:30:00', 'Prima', 'Goed.', [0.0]),
        ]);

        $reviews = $this->reviewSource($collection)->getReviews(42, 2, 5);

        self::assertNull($reviews[0]['rating']);
        self::assertNull($reviews[1]['rating']);
    }

    private function source(int $count, float $percent): NativeReviewSource
    {
        $collection = $this->createMock(SummaryCollection::class);
        $collection->method('addEntityFilter')->with(42)->willReturnSelf();
        $collection->method('addStoreFilter')->with(2)->willReturnSelf();
        $collection->method('getFirstItem')
            ->willReturn(new DataObject(['reviews_count' => $count, 'rating_summary' => $percent]));
        $summaryFactory = $this->createStub(SummaryCollectionFactory::class);
        $summaryFactory->method('create')->willReturn($collection);

        $reviewFactory = $this->createMock(CollectionFactory::class);
        $reviewFactory->expects(self::never())->method('create');

        return new NativeReviewSource($reviewFactory, $summaryFactory);
    }

    /**
     * @param list<float> $percents
     */
    private function review(string $author, string $createdAt, string $title, string $detail, array $percents): DataObject
    {
        $votes = array_map(static fn (float $percent): DataObject => new DataObject(['percent' => $percent]), $percents);

        return new DataObject([
            'nickname' => $author,
            'created_at' => $createdAt,
            'title' => $title,
            'detail' => $detail,
            'rating_votes' => $votes,
        ]);
    }

    /**
     * @param list<DataObject> $items
     */
    private function reviewCollection(array $items): ReviewCollection
    {
        $collection = $this->createStub(ReviewCollection::class);
        foreach (['addStoreFilter', 'addStatusFilter', 'addEntityFilter', 'setDateOrder', 'setPageSize', 'setCurPage', 'load', 'addRateVotes'] as $method) {
            $collection->method($method)->willReturnSelf();
        }
        $collection->method('getIterator')->willReturn(new \ArrayIterator($items));

        return $collection;
    }

    private function reviewSource(ReviewCollection $collection): NativeReviewSource
    {
        $reviewFactory = $this->createStub(CollectionFactory::class);
        $reviewFactory->method('create')->willReturn($collection);

        return new NativeReviewSource($reviewFactory, $this->createStub(SummaryCollectionFactory::class));
    }
}
