<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\ViewModel;

use Magento\Framework\View\Asset\Repository as AssetRepository;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\GatedScripts as Registry;

/**
 * Feeds gated-scripts.phtml. Nothing is rendered while the module is off: without the consent
 * script nothing would ever grant a category, so the tags would only be dead weight.
 */
class GatedScripts implements ArgumentInterface
{
    public function __construct(
        private readonly Registry $registry,
        private readonly Config $config,
        private readonly AssetRepository $assetRepository
    ) {
    }

    /**
     * @return list<array{category: string, src: string, module: bool,
     *     attributes: array<string, string|true>}>
     */
    public function getScripts(): array
    {
        if (!$this->config->isEnabled()) {
            return [];
        }
        $scripts = [];
        foreach ($this->registry->getScripts() as $script) {
            $src = Registry::isAssetId($script['src'])
                ? $this->assetRepository->getUrl($script['src'])
                : $script['src'];
            $scripts[] = [
                'category' => $script['category'],
                'src' => $src,
                'module' => $script['module'],
                'attributes' => $script['attributes'],
            ];
        }

        return $scripts;
    }
}
