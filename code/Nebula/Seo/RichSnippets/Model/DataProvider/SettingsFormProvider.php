<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\DataProvider;

use Nebula\Component\Api\V1\FormDataProviderInterface;
use Nebula\Seo\RichSnippets\Model\ScopedSettings;

/**
 * Feeds the settings form the values stored at the scope picked in the store switcher.
 */
class SettingsFormProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly ScopedSettings $scopedSettings
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params `entityId` is the `store` request param, null on the default scope
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $storeId = max(0, (int) ($params['entityId'] ?? 0));

        return $this->scopedSettings->read($storeId) + [
            '_can_delete' => false,
            '_notices' => [
                [
                    'type' => 'info',
                    'message' => (string) __(
                        'Prices in the Product snippet always come from the guest price index, never from a logged-in customer\'s price. With Offer mode Auto the price is only printed while guests can see prices (Commerce365 Hide Prices for Guest Users).'
                    ),
                ],
            ],
        ];
    }
}
