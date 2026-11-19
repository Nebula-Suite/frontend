<?php

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Model\Hreflang;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Store\Model\ScopeInterface;

/**
 * Whether Nebula Canonical & Hreflang (Pro) prints hreflang in the page head itself. Read by
 * config path, so Free needs no dependency on the Pro package.
 */
class ProHreflang
{
    private const MODULE = 'Nebula_CanonicalHreflang';
    private const XML_MODE = 'nebula_canonical_hreflang/hreflang/mode';
    private const MODE_ENABLED = 'enabled';

    public function __construct(
        private readonly ModuleManager $moduleManager,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @param int $storeId
     * @return bool
     */
    public function isActive(int $storeId): bool
    {
        return $this->moduleManager->isEnabled(self::MODULE)
            && $this->scopeConfig->getValue(self::XML_MODE, ScopeInterface::SCOPE_STORE, $storeId)
                === self::MODE_ENABLED;
    }
}
