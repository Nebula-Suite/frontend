<?php

declare(strict_types=1);

namespace Nebula\CheckoutStoreInfo\Test\Unit\Model\Config\Source;

use Nebula\CheckoutStoreInfo\Model\Config\Source\UspLocation;
use PHPUnit\Framework\TestCase;

class UspLocationTest extends TestCase
{
    public function testToOptionArrayReturnsExpectedOptions(): void
    {
        require_once dirname(__DIR__, 5) . '/Model/Config/Source/UspLocation.php';

        $source = new UspLocation();
        $options = $source->toOptionArray();

        self::assertCount(7, $options);
        self::assertSame(
            ['footer', 'cart', 'header', 'product', 'category', 'custom_1', 'custom_2'],
            array_column($options, 'value')
        );
        self::assertSame('Footer', (string) $options[0]['label']);
        self::assertSame('Cart', (string) $options[1]['label']);
        self::assertSame('Header', (string) $options[2]['label']);
        self::assertSame('Product', (string) $options[3]['label']);
        self::assertSame('Category', (string) $options[4]['label']);
        self::assertSame('Custom 1', (string) $options[5]['label']);
        self::assertSame('Custom 2', (string) $options[6]['label']);
    }
}
