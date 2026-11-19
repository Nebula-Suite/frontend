<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Config\Source;

use Nebula\Reviews\Model\Config\Source\GcrLanguage;
use PHPUnit\Framework\TestCase;

class GcrLanguageTest extends TestCase
{
    public function testMapsMagentoLocalesToGoogleCodes(): void
    {
        self::assertSame('en_GB', GcrLanguage::fromLocale('en_GB'));
        self::assertSame('zh-CN', GcrLanguage::fromLocale('zh_CN'));
        self::assertSame('de', GcrLanguage::fromLocale('de_AT'));
        self::assertSame('en_US', GcrLanguage::fromLocale('xx_XX'));
        self::assertSame('en_US', GcrLanguage::fromLocale(''));
    }
}
