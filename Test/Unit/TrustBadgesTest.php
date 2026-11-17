<?php

declare(strict_types=1);

namespace Nebula\CheckoutStoreInfo\Test\Unit;

use Nebula\CheckoutStoreInfo\Block\TrustBadges;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

require_once dirname(__DIR__, 2) . '/Block/TrustBadges.php';

class TrustBadgesTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function labels(): array
    {
        return [
            'generic' => ['creditcard', 'Credit card'],
            'brand' => ['applepay', 'Apple Pay'],
            'unknown hyphenated' => ['pay-later', 'Pay later'],
            'unknown plain' => ['newwallet', 'Newwallet'],
        ];
    }

    #[DataProvider('labels')]
    public function testPaymentLabel(string $code, string $expected): void
    {
        $block = (new ReflectionClass(TrustBadges::class))->newInstanceWithoutConstructor();

        self::assertSame($expected, $block->getPaymentLabel($code));
    }
}
