<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Magento\Framework\DataObject;
use Nebula\StorefrontCore\Model\BundleOptionView;
use Nebula\StorefrontCore\Model\BundleOptionViewInterface;
use PHPUnit\Framework\TestCase;

/**
 * The Free side of the bundle option views: picture cards and the open step flow, whatever view an option
 * stores. Nebula Storefront Pro's resolver is tested in nebula-pro.
 */
class BundleOptionViewTest extends TestCase
{
    public function testFreeRendersCardsWhateverViewTheOptionStores(): void
    {
        $option = new DataObject(['type' => 'select', 'nebula_view' => 'chips']);

        self::assertSame(BundleOptionViewInterface::CARDS_TEMPLATE, (new BundleOptionView())->optionTemplate($option));
    }

    public function testFreeRendersTheOpenStepFlow(): void
    {
        self::assertSame(BundleOptionViewInterface::STEPS_TEMPLATE, (new BundleOptionView())->stepsTemplate());
    }
}
