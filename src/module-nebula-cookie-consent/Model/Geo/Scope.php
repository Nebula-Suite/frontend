<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\Geo;

use Nebula\CookieConsent\Model\Config;

/**
 * Whether a visitor is in the places consent is asked. The country and subdivision come from
 * the CDN's request headers; nothing here looks an address up.
 */
class Scope
{
    public function __construct(
        private readonly Config $config
    ) {
    }

    /**
     * True when consent regions are not configured, the country is unknown (header missing, `XX`
     * or `T1`), or the country or its `COUNTRY-REGION` code is in the list. Unknown means asked.
     */
    public function applies(string $country, string $region = '', ?int $storeId = null): bool
    {
        $regions = $this->config->getRegions($storeId);
        $country = strtoupper(trim($country));
        if ($regions === [] || preg_match('/^[A-Z]{2}$/', $country) !== 1 || in_array($country, ['XX', 'T1'], true)) {
            return true;
        }
        $region = strtoupper(trim($region));

        return in_array($country, $regions, true)
            || ($region !== '' && in_array($country . '-' . $region, $regions, true));
    }
}
