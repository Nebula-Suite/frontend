<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Nebula\StorefrontCore\Model\Edition\ProTier;
use PHPUnit\Framework\TestCase;

/**
 * Free admin hides the checkout marketing settings. That every field the Pro package declares is
 * on the tier list is checked in nebula-pro, where the package lives.
 */
final class CheckoutMarketingTierTest extends TestCase
{
    public function testTheMarketingGroupIsLockedOnFreeWithStyleAsItsOnlyFreeField(): void
    {
        self::assertSame(['style'], ProTier::LOCKED_GROUPS['nebula_checkout/marketing']);
    }
}
