<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Observer;

use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Review\Model\Review;
use Nebula\Reviews\Model\ResourceModel\ReviewMeta;
use Nebula\Reviews\Observer\CompanyRule;
use Nebula\Reviews\Observer\SaveCompany;
use PHPUnit\Framework\TestCase;

class SaveCompanyTest extends TestCase
{
    public function testStoresTheCompanyOfANewReview(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::once())->method('saveCompany')->with(12, 3, 'Acme BV');

        (new SaveCompany($meta))->execute($this->event([
            CompanyRule::COMPANY_ID => 3,
            CompanyRule::COMPANY_NAME => 'Acme BV',
        ]));
    }

    public function testLaterSaveLeavesTheStoredNameAlone(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::never())->method('saveCompany');

        (new SaveCompany($meta))->execute($this->event([]));
    }

    public function testCompanyWithoutANameIsNotStored(): void
    {
        $meta = $this->createMock(ReviewMeta::class);
        $meta->expects(self::never())->method('saveCompany');

        (new SaveCompany($meta))->execute($this->event([CompanyRule::COMPANY_ID => 3, CompanyRule::COMPANY_NAME => null]));
    }

    /**
     * @param array<string, mixed> $data
     * @return Observer
     */
    private function event(array $data): Observer
    {
        $review = $this->getMockBuilder(Review::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $review->setIdFieldName('review_id');
        $review->setData(['review_id' => 12] + $data);

        return new Observer(['event' => new Event(['object' => $review])]);
    }
}
