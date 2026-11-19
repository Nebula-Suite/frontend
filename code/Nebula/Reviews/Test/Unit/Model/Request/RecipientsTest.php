<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Request;

use Nebula\Reviews\Model\Request\Recipients;
use PHPUnit\Framework\TestCase;

class RecipientsTest extends TestCase
{
    public function testConsumerGetsOneEmail(): void
    {
        self::assertSame(['ann@example.com' => 'Ann'], (new Recipients())->resolve('Ann@Example.com', 'Ann', [], []));
    }

    public function testB2bBuyerAndCompanyAdminGetOneEachWhenTheyDiffer(): void
    {
        self::assertSame(
            ['buyer@example.com' => 'Bo', 'admin@example.com' => 'Ada'],
            (new Recipients())->resolve('buyer@example.com', 'Bo', ['admin@example.com' => 'Ada'], [])
        );
    }

    public function testBuyerWhoIsTheAdminGetsOneEmail(): void
    {
        self::assertSame(
            ['ada@example.com' => 'Ada'],
            (new Recipients())->resolve('ada@example.com', 'Ada', ['ADA@example.com' => 'Ada'], [])
        );
    }

    public function testOptedOutAddressesDropOut(): void
    {
        self::assertSame(
            ['admin@example.com' => 'Ada'],
            (new Recipients())->resolve('buyer@example.com', 'Bo', ['admin@example.com' => 'Ada'], ['buyer@example.com'])
        );
    }
}
