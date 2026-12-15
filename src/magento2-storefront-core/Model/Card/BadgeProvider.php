<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Model\Card;

use Nebula\StorefrontCore\ViewModel\CardFields;

/**
 * The card's configured badge attribute as a label: top start, in the badge's own look.
 */
class BadgeProvider implements CardLabelProviderInterface
{
    public function __construct(private readonly CardFields $cardFields)
    {
    }

    /**
     * @inheritDoc
     */
    public function labelsFor(array $products): array
    {
        $labels = [];
        foreach ($products as $product) {
            $text = $this->cardFields->badge($product);
            if ($text !== '') {
                $labels[(int) $product->getId()][] = [
                    'text' => $text,
                    'position' => self::TOP_START,
                    'priority' => 0,
                    'class' => 'card-badge',
                    'image' => '',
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
        return '';
    }
}
