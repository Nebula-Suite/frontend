<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Model;

use Magento\Framework\DataObject;

/**
 * The Free bundle option view: every option as picture cards, steps as the open step flow. A view stored
 * per option waits for Nebula Storefront Pro.
 */
class BundleOptionView implements BundleOptionViewInterface
{
    /**
     * @inheritDoc
     */
    public function optionTemplate(DataObject $option): string
    {
        return self::CARDS_TEMPLATE;
    }

    /**
     * @inheritDoc
     */
    public function stepsTemplate(): string
    {
        return self::STEPS_TEMPLATE;
    }
}
