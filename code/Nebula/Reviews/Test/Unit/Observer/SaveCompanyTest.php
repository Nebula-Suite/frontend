<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Observer;

use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Review\Model\Review;
use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Nebula\Reviews\Model\CompanyReviewRule;
use Nebula\Reviews\Model\ResourceModel\ReviewMeta;
use Nebula\Reviews\Observer\CompanyRule;
use Nebula\Reviews\Observer\SaveCompany;
use PHPUnit\Framework\TestCase;

class SaveCompanyTest extends TestCase
{
    public function testStoresTheCompanyOfANewReview(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::once())->method('saveCompany')->with(12, 3, 'Acme BV', 5);

        (new SaveCompany($meta, $this->createStub(CompanyReviewRule::class)))->execute($this->event([
            CompanyRule::COMPANY_ID => 3,
            CompanyRule::COMPANY_NAME => 'Acme BV',
        ]));
    }

    public function testLaterSaveLeavesTheStoredNameAlone(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::never())->method('saveCompany');

        (new SaveCompany($meta, $this->createStub(CompanyReviewRule::class)))->execute($this->event([]));
    }

    public function testModerationSaveOfAnExistingReviewNeverTouchesTheKey(): void
    {
        $meta = $this->createStub(ReviewMeta::class);
        $meta->method('saveCompany')->willThrowException(new DuplicateException('Duplicate entry'));

        (new SaveCompany($meta, $this->createStub(CompanyReviewRule::class)))->execute($this->event(['status_id' => 1]));
        $this->addToAssertionCount(1);
    }

    public function testCompanyWithoutANameIsStillStoredByItsId(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::once())->method('saveCompany')->with(12, 3, null, 5);

        (new SaveCompany($meta, $this->createStub(CompanyReviewRule::class)))
            ->execute($this->event([CompanyRule::COMPANY_ID => 3, CompanyRule::COMPANY_NAME => null]));
    }

    public function testParallelReviewOfTheSameProductIsRefused(): void
    {
        $meta = $this->createStub(ReviewMeta::class);
        $meta->method('saveCompany')->willThrowException(new DuplicateException('Duplicate entry'));
        $rule = $this->createMock(CompanyReviewRule::class);
        $rule->expects(self::once())->method('racedRefusal')->with('Acme BV')
            ->willReturn(new GraphQlInputException(__('Acme BV already reviewed this product.')));

        $this->expectException(GraphQlInputException::class);

        (new SaveCompany($meta, $rule))->execute($this->event([
            CompanyRule::COMPANY_ID => 3,
            CompanyRule::COMPANY_NAME => 'Acme BV',
        ]));
    }

    /**
     * @param array<string, mixed> $data
     * @return Observer
     */
    private function event(array $data): Observer
    {
        $review = $this->getMockBuilder(Review::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $review->setIdFieldName('review_id');
        $review->setData(['review_id' => 12, 'entity_pk_value' => 5] + $data);

        return new Observer(['event' => new Event(['object' => $review])]);
    }
}
