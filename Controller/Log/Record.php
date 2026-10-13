<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Controller\Log;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\Log\Payload;
use Nebula\CookieConsent\Model\Log\RateLimiter;
use Nebula\CookieConsent\Model\Log\Recorder;
use Nebula\CookieConsent\Model\Log\SameOrigin;

/**
 * POST nebula_consent/log/record: the storefront script reports a saved choice here.
 *
 * Pages are full page cached, so there is no form key to send; SameOrigin is the CSRF check
 * instead. Answers 204 on a write, 400 on a malformed body, 403 cross-site, 404 while the module
 * is off, 429 over the rate limit. The client address is used for the limit only, never stored.
 */
class Record implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly ResultFactory $resultFactory,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly Payload $payload,
        private readonly SameOrigin $sameOrigin,
        private readonly RateLimiter $rateLimiter,
        private readonly Recorder $recorder,
        private readonly RemoteAddress $remoteAddress
    ) {
    }

    public function execute(): Raw
    {
        $storeId = (int) $this->storeManager->getStore()->getId();
        if (!$this->config->isEnabled($storeId)) {
            return $this->respond(404);
        }
        if (!$this->rateLimiter->allow((string) $this->remoteAddress->getRemoteAddress())) {
            return $this->respond(429);
        }
        $entry = $this->payload->parse((string) $this->request->getContent(), $storeId);
        if ($entry === null) {
            return $this->respond(400);
        }
        $this->recorder->record($entry, $storeId);

        return $this->respond(204);
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return $request instanceof Http && $this->sameOrigin->isSameOrigin($request);
    }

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
