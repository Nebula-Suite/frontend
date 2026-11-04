<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Plugin;

use Magento\Review\Helper\Data;
use Nebula\Reviews\Plugin\LoginRequired;
use PHPUnit\Framework\TestCase;

class LoginRequiredTest extends TestCase
{
    public function testGuestsMayNeverWriteEvenWhenConfigAllowsIt(): void
    {
        $helper = $this->createMock(Data::class);

        self::assertFalse((new LoginRequired())->afterGetIsGuestAllowToWrite($helper, true));
        self::assertFalse((new LoginRequired())->afterGetIsGuestAllowToWrite($helper, false));
    }
}
