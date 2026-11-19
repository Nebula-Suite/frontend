<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model;

use Nebula\Reviews\Model\AuthorName;
use PHPUnit\Framework\TestCase;

class AuthorNameTest extends TestCase
{
    public function testCompanyMemberReadsNameAtCompany(): void
    {
        self::assertSame('Anna at Acme BV', (new AuthorName())->format(' Anna ', ' Acme BV '));
    }

    public function testWithoutCompanyItIsTheNickname(): void
    {
        self::assertSame('Anna', (new AuthorName())->format('Anna ', null));
        self::assertSame('Anna', (new AuthorName())->format('Anna', ''));
    }

    public function testEmptyNicknameFallsBackToTheCompany(): void
    {
        self::assertSame('Acme BV', (new AuthorName())->format('', 'Acme BV'));
    }
}
