<?php

declare(strict_types=1);

namespace Nebula\ProductLabelStorefront\Model;

use Nebula\StorefrontCore\Model\Card\CardLabelProviderInterface;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\Storefront\LabelResolver;

/**
 * Product labels on the NFT product card, through nft-core's card label provider pool.
 *
 * The only class of the label modules that names nft-core. The card's own CardLabels then keeps at most
 * two labels per corner across every provider, whatever this module's own setting allows.
 */
class CardLabelProvider implements CardLabelProviderInterface
{
    public function __construct(private readonly LabelResolver $resolver)
    {
    }

    /**
     * @inheritDoc
     */
    public function labelsFor(array $products): array
    {
        $labels = [];
        foreach ($this->resolver->forProducts($products, LabelInterface::SURFACE_LISTING) as $productId => $productLabels) {
            foreach ($productLabels as $label) {
                $labels[$productId][] = [
                    'text' => $label['text'],
                    'position' => $label['position'],
                    'priority' => $label['priority'],
                    'class' => $label['class'],
                    'image' => $label['image'],
                ];
            }
        }

        return $labels;
    }

    /**
     * @inheritDoc
     */
    public function cacheKey(): string
    {
        return $this->resolver->cacheKey(LabelInterface::SURFACE_LISTING);
    }
}
