<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\CookieConsent\Model\UnknownCookies;

class UnknownCookieStatus implements OptionSourceInterface
{
    /**
     * @return list<array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => UnknownCookies::STATUS_NEW, 'label' => __('New')],
            ['value' => UnknownCookies::STATUS_IGNORED, 'label' => __('Ignored')],
        ];
    }
}
