<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\CookieConsent\Model\StoreTexts;

/** The categories a cookie list row can have, for the queue's Add to Cookie List action. */
class CookieCategory implements OptionSourceInterface
{
    private const LABELS = [
        'necessary' => 'Necessary',
        'preferences' => 'Preferences',
        'statistics' => 'Statistics',
        'marketing' => 'Marketing',
    ];

    /**
     * @return list<array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return array_map(
            static fn (string $category): array => ['value' => $category, 'label' => __(self::LABELS[$category])],
            StoreTexts::CATEGORIES
        );
    }
}
