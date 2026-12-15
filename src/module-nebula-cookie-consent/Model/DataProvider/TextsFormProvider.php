<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\DataProvider;

use Nebula\Component\Api\V1\FormDataProviderInterface;
use Nebula\CookieConsent\Model\StoreTexts;

/**
 * Feeds the texts form the values stored at the scope picked in the store switcher.
 */
class TextsFormProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly StoreTexts $storeTexts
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

        return $this->storeTexts->read($storeId) + [
            '_can_delete' => false,
            '_notices' => [[
                'type' => 'warning',
                'message' => (string) __(
                    'These texts are not legal advice. Have your privacy and cookie wording checked against the law that applies to your shop.'
                ),
            ]],
        ];
    }
}
