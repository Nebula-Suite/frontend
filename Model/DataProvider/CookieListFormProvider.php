<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\DataProvider;

use Nebula\Component\Api\V1\FormDataProviderInterface;
use Nebula\CookieConsent\Model\StoreCookieList;

/**
 * Feeds the cookie list form the list stored at the scope picked in the store switcher.
 */
class CookieListFormProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly StoreCookieList $storeCookieList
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
        $rows = $this->storeCookieList->read($storeId);
        $inherit = $storeId > 0 && $rows === null;
        if ($inherit) {
            // Shown read only while inherited, and the starting point once the store view gets its own list.
            $rows = $this->storeCookieList->read(0);
        }

        return [
            'store_id' => $storeId,
            'cookie_list' => $rows ?? [],
            'cookie_list_inherit' => $inherit,
            '_can_delete' => false,
            '_notices' => [[
                'type' => 'warning',
                'message' => (string) __(
                    'This list is not legal advice. Have the cookies your shop sets and their categories checked against the law that applies to your shop.'
                ),
            ]],
        ];
    }
}
