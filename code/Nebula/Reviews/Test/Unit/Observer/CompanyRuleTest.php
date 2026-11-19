<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Observer;

use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Review\Model\Review;
use Nebula\Reviews\Model\CompanyReviewRule;
use Nebula\Reviews\Observer\CompanyRule;
use PHPUnit\Framework\TestCase;

class CompanyRuleTest extends TestCase
{
    public function testNewReviewCarriesTheCompany(): void
    {
        $rule = $this->createMock(CompanyReviewRule::class);
        $rule->expects(self::once())->method('companyFor')->with(5, 7)->willReturn(['id' => 3, 'name' => 'Acme BV']);
        $review = $this->review(null, 5, 7);

        (new CompanyRule($rule))->execute($this->event($review));

        self::assertSame(3, $review->getData(CompanyRule::COMPANY_ID));
        self::assertSame('Acme BV', $review->getData(CompanyRule::COMPANY_NAME));
    }

    public function testConsumerReviewIsLeftAlone(): void
    {
        $rule = $this->createStub(CompanyReviewRule::class);
        $rule->method('companyFor')->willReturn(null);
        $review = $this->review(null, 5, 7);

        (new CompanyRule($rule))->execute($this->event($review));

        self::assertNull($review->getData(CompanyRule::COMPANY_ID));
    }

    public function testExistingReviewIsNeverChecked(): void
    {
        $rule = $this->createMock(CompanyReviewRule::class);
        $rule->expects(self::never())->method('companyFor');

        (new CompanyRule($rule))->execute($this->event($this->review(12, 5, 7)));
    }

    public function testGuestReviewIsNotChecked(): void
    {
        $rule = $this->createMock(CompanyReviewRule::class);
        $rule->expects(self::never())->method('companyFor');

        (new CompanyRule($rule))->execute($this->event($this->review(null, 0, 7)));
    }

    private function review(?int $reviewId, int $customerId, int $productId): Review
    {
        $review = $this->getMockBuilder(Review::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getEntityIdByCode'])
            ->getMock();
        $review->method('getEntityIdByCode')->willReturn(1);
        $review->setIdFieldName('review_id');
        $review->setData([
            'review_id' => $reviewId,
            'entity_id' => 1,
            'customer_id' => $customerId,
            'entity_pk_value' => $productId,
        ]);

        return $review;
    }

    private function event(Review $review): Observer
    {
        return new Observer(['event' => new Event(['object' => $review])]);
    }
}
