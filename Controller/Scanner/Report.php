<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Controller\Scanner;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\Log\SameOrigin;
use Nebula\CookieConsent\Model\ScannerConfig;
use Nebula\CookieConsent\Model\UnknownCookies;

/**
 * POST nebula_consent/scanner/report: the unknown cookie names a browser found, as
 * `{"names": [...]}`. Names only: the request carries no cookie value, and nothing about the
 * visitor is read or stored. SameOrigin is the CSRF check, as on the consent log endpoint.
 * Answers 202, 400 on a malformed body, 403 cross-site, 404 while the module or scanner is off.
 */
class Report implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public const MAX_BODY_BYTES = 4096;

    public function __construct(
        private readonly Http $request,
        private readonly ResultFactory $resultFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config,
        private readonly ScannerConfig $scannerConfig,
        private readonly SameOrigin $sameOrigin,
        private readonly UnknownCookies $unknownCookies
    ) {
    }

    /**
     * @return Raw
     */
    public function execute(): Raw
    {
        $storeId = (int) $this->storeManager->getStore()->getId();
        if (!$this->config->isEnabled($storeId) || !$this->scannerConfig->isEnabled($storeId)) {
            return $this->respond(404);
        }
        $body = (string) $this->request->getContent();
        $data = strlen($body) <= self::MAX_BODY_BYTES ? json_decode($body, true) : null;
        $names = is_array($data) && is_array($data['names'] ?? null) ? $data['names'] : null;
        if ($names === null) {
            return $this->respond(400);
        }
        $this->unknownCookies->report($storeId, $names);

        return $this->respond(202);
    }

    /**
     * @param RequestInterface $request
     * @return bool|null
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return $request instanceof Http && $this->sameOrigin->isSameOrigin($request);
    }

    /**
     * @param RequestInterface $request
     * @return InvalidRequestException|null
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return new InvalidRequestException($this->respond(403));
    }

    private function respond(int $code): Raw
    {
        /** @var Raw $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_RAW);
        $result->setHttpResponseCode($code);
        $result->setHeader('Cache-Control', 'no-store', true);
        $result->setContents('');

        return $result;
    }
}
