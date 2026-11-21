<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Controller\Adminhtml\Photo;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Raw;
use Nebula\Reviews\Model\Photo\Response;
use Nebula\Reviews\Model\Photo\Storage;
use Nebula\Reviews\Model\ResourceModel\Photo as PhotoResource;

/**
 * Serves any review photo, pending and rejected ones included, to an admin who may moderate reviews.
 */
class Preview extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Review::reviews_all';

    /**
     * @param Context $context
     * @param PhotoResource $photos
     * @param Storage $storage
     * @param Response $response
     */
    public function __construct(
        Context $context,
        private readonly PhotoResource $photos,
        private readonly Storage $storage,
        private readonly Response $response
    ) {
        parent::__construct($context);
    }

    /**
     * @return Raw
     */
    public function execute(): Raw
    {
        $token = (string) $this->getRequest()->getParam('photo', '');
        if (!$this->storage->isToken($token) || !$this->photos->exists($token)) {
            return $this->response->notFound();
        }

        return $this->response->photo(
            $token,
            $this->response->size((string) $this->getRequest()->getParam('size', '')),
            'private, no-store'
        );
    }
}
