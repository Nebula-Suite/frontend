<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Model;

use Magento\Framework\DataObject;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Which templates render a bundle product's options: one per option, and the step flow of layout C.
 *
 * Free renders every option as picture cards and layout C (Pro only) as the open step flow.
 * Nebula Storefront Pro registers the resolver that reads each option's own view (`nebula_view`,
 * stored by Nebula-Admin) and renders steps one at a time. A replacement option template gets the
 * same data as option/cards.phtml; a replacement steps template the same data as ui/step-flow.phtml.
 */
interface BundleOptionViewInterface extends ArgumentInterface
{
    public const CARDS_TEMPLATE = 'Magento_Bundle::catalog/product/view/type/bundle/option/cards.phtml';
    public const STEPS_TEMPLATE = 'Nebula_StorefrontCore::ui/step-flow.phtml';

    /**
     * @param DataObject $option a bundle option of the product being shown
     * @return string the template that renders this option
     */
    public function optionTemplate(DataObject $option): string;

    /**
     * @return string the template that renders the options of layout C as steps
     */
    public function stepsTemplate(): string;
}
