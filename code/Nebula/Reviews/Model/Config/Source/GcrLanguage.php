<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Survey languages Google Customer Reviews supports, plus "use the store locale".
 */
class GcrLanguage implements OptionSourceInterface
{
    /** Google's own spelling, mixed `_` and `-` included. */
    public const CODES = [
        'af', 'ar', 'cs', 'da', 'de', 'en', 'en_AU', 'en_GB', 'en_US', 'es', 'es-419', 'fil', 'fr', 'ga',
        'id', 'it', 'ja', 'ms', 'nl', 'no', 'pl', 'pt_BR', 'pt_PT', 'ru', 'sv', 'tl', 'tr', 'zh-CN', 'zh-TW',
    ];
    public const FALLBACK = 'en_US';

    /**
     * @param string $locale a Magento locale such as nl_NL
     * @return string the exact code when Google has one, else the language part, else English
     */
    public static function fromLocale(string $locale): string
    {
        $dashed = str_replace('_', '-', $locale);
        foreach ([$locale, $dashed, strtok($locale, '_')] as $candidate) {
            if (is_string($candidate) && in_array($candidate, self::CODES, true)) {
                return $candidate;
            }
        }

        return self::FALLBACK;
    }

    /**
     * @return list<array{value: string, label: \Magento\Framework\Phrase|string}>
     */
    public function toOptionArray(): array
    {
        $options = [['value' => '', 'label' => __('Store locale')]];
        foreach (self::CODES as $code) {
            $options[] = ['value' => $code, 'label' => $code];
        }

        return $options;
    }
}
