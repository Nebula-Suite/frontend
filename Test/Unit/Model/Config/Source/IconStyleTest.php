<?php

declare(strict_types=1);

namespace Nebula\CheckoutStoreInfo\Test\Unit\Model\Config\Source;

use Nebula\CheckoutStoreInfo\Model\Config\Source\IconStyle;
use PHPUnit\Framework\TestCase;

class IconStyleTest extends TestCase
{
    public function testToOptionArrayReturnsExpectedOptions(): void
    {
        require_once dirname(__DIR__, 5) . '/Model/Config/Source/IconStyle.php';

        $source = new IconStyle();
        $options = $source->toOptionArray();

        self::assertCount(3, $options);
        self::assertSame(['default', 'flat', 'mono'], array_column($options, 'value'));
        self::assertSame('Default (card with mark)', (string) $options[0]['label']);
        self::assertSame('Flat', (string) $options[1]['label']);
        self::assertSame('Monochrome', (string) $options[2]['label']);
    }
}
