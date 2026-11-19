<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Request;

use Nebula\Reviews\Model\Request\DueDate;
use PHPUnit\Framework\TestCase;

class DueDateTest extends TestCase
{
    public function testAddsTheDelayToTheShipmentTime(): void
    {
        self::assertSame('2026-11-26 14:05:00', (new DueDate())->compute('2026-11-19 14:05:00', 7));
    }

    public function testCrossesMonthAndYearEnds(): void
    {
        self::assertSame('2027-01-04 23:30:00', (new DueDate())->compute('2026-12-28 23:30:00', 7));
    }

    public function testZeroDaysIsDueAtShipment(): void
    {
        self::assertSame('2026-11-19 14:05:00', (new DueDate())->compute('2026-11-19 14:05:00', 0));
    }

    public function testNegativeDelayCountsAsZero(): void
    {
        self::assertSame('2026-11-19 14:05:00', (new DueDate())->compute('2026-11-19 14:05:00', -3));
    }
}
