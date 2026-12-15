<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Controller\Geo;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\Geo\Scope as GeoScope;

/**
 * GET nebula_consent/geo/scope: `{"applies": bool}`, whether the visitor's country (CDN header) is
 * where consent is asked.
 *
 * Pages are full page cached and identical for everyone, so the country can never be part of a
 * page. The script asks here instead, only for a visitor without a current answer. The answer is
 * `no-store, private`: no CDN or Varnish keeps one visitor's answer for another.
 */
class Scope implements HttpGetActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly ResultFactory $resultFactory,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly GeoScope $scope
    ) {
    }

    public function execute(): Json
    {
        /** @var Json $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);
        $result->setHeader('Cache-Control', 'no-store, private', true);
        $storeId = (int) $this->storeManager->getStore()->getId();
        if (!$this->config->isEnabled($storeId)) {
            return $result->setHttpResponseCode(404)->setData([]);
        }

        return $result->setData(['applies' => $this->scope->applies(
            $this->header($this->config->getCountryHeader($storeId)),
            $this->header($this->config->getRegionHeader($storeId)),
            $storeId
        )]);
    }

    private function header(string $name): string
    {
        return $name === '' ? '' : (string) $this->request->getHeader($name);
    }
}
