<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model;

use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Nebula\Reviews\Model\CompanyReviewRule;
use Nebula\Reviews\Model\ResourceModel\CompanyMembers;
use Nebula\Reviews\Model\ResourceModel\ReviewedProducts;
use Nebula\Reviews\Model\ResourceModel\ReviewMeta;
use PHPUnit\Framework\TestCase;

class CompanyReviewRuleTest extends TestCase
{
    public function testConsumerHasNoCompany(): void
    {
        $members = $this->createMock(CompanyMembers::class);
        $members->method('companyOf')->willReturn(null);
        $members->expects(self::never())->method('companyName');

        self::assertNull($this->rule($members, [], false)->companyFor(5, 7));
    }

    public function testFirstCompanyReviewGetsTheCompany(): void
    {
        self::assertSame(
            ['id' => 3, 'name' => 'Acme BV'],
            $this->rule($this->members('Acme BV'), [], false)->companyFor(5, 7)
        );
    }

    public function testColleagueAlreadyReviewedIsRefusedByName(): void
    {
        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage('Acme BV already reviewed this product.');

        $this->rule($this->members('Acme BV'), [7], false)->companyFor(5, 7);
    }

    public function testStoredCompanyReviewCountsAfterTheAuthorLeft(): void
    {
        $this->expectException(GraphQlInputException::class);

        $this->rule($this->members('Acme BV'), [], true)->companyFor(5, 7);
    }

    public function testCompanyWithoutANameIsStillRefused(): void
    {
        $this->expectExceptionMessage('Your company already reviewed this product.');

        $this->rule($this->members(null), [7], false)->companyFor(5, 7);
    }

    private function members(?string $name): CompanyMembers
    {
        $members = $this->createStub(CompanyMembers::class);
        $members->method('companyOf')->willReturn(3);
        $members->method('companyName')->willReturn($name);
        $members->method('memberIds')->willReturn([5, 6]);

        return $members;
    }

    /**
     * @param CompanyMembers $members
     * @param list<int> $reviewedByMembers products the current members already reviewed
     * @param bool $storedForCompany whether a review carrying the company exists
     * @return CompanyReviewRule
     */
    private function rule(CompanyMembers $members, array $reviewedByMembers, bool $storedForCompany): CompanyReviewRule
    {
        $reviewed = $this->createStub(ReviewedProducts::class);
        $reviewed->method('find')->willReturn($reviewedByMembers);
        $meta = $this->createStub(ReviewMeta::class);
        $meta->method('companyReviewed')->willReturn($storedForCompany);

        return new CompanyReviewRule($members, $reviewed, $meta);
    }
}
