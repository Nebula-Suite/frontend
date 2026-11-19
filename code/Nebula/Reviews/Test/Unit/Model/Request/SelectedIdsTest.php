<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Request;

use Nebula\Reviews\Model\Request\SelectedIds;
use PHPUnit\Framework\TestCase;

class SelectedIdsTest extends TestCase
{
    public function testPostedStringsBecomeUniquePositiveIds(): void
    {
        self::assertSame([3, 7], SelectedIds::from(['3', '7', '3', '0', '-2', 'x']));
    }

    public function testNothingSelectedGivesNoIds(): void
    {
        self::assertSame([], SelectedIds::from(null));
        self::assertSame([], SelectedIds::from('5'));
    }
}
