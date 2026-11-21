<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Controller\Photo;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Reviews\Model\Photo\Response;
use Nebula\Reviews\Model\Photo\Storage;
use Nebula\Reviews\Model\ResourceModel\Photo as PhotoResource;

/**
 * Serves a review photo on the storefront, only while its review is approved and visible in this
 * store view and the shop has not rejected the photo. Anything else is a plain 404. Browsers may
 * keep a photo for an hour; shared caches may not keep it at all, so a rejection holds at once
 * for anyone who had not loaded it yet.
 */
class View implements HttpGetActionInterface
{
    private const CACHE = 'private, max-age=3600';

    /**
     * @param RequestInterface $request
     * @param StoreManagerInterface $storeManager
     * @param PhotoResource $photos
     * @param Storage $storage
     * @param Response $response
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly StoreManagerInterface $storeManager,
        private readonly PhotoResource $photos,
        private readonly Storage $storage,
        private readonly Response $response
    ) {
    }

    /**
     * @return Raw
     */
    public function execute(): Raw
    {
        $token = (string) $this->request->getParam('photo', '');
        $storeId = (int) $this->storeManager->getStore()->getId();
        if (!$this->storage->isToken($token) || !$this->photos->isVisible($token, $storeId)) {
            return $this->response->notFound();
        }

        return $this->response->photo($token, $this->response->size((string) $this->request->getParam('size', '')), self::CACHE);
    }
}
