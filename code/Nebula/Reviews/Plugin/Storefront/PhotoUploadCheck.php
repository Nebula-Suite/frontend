<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Plugin\Storefront;

use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Review\Controller\Product\Post;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Reviews\Model\Photo\Upload;

/**
 * Refuses the whole review post when a photo fails its check, with a message per photo, so the
 * customer can fix the photo and keeps the choice to send the review without it. Magento's
 * controller would only say "We can't post your review right now".
 */
class PhotoUploadCheck
{
    /**
     * @param Upload $upload
     * @param StoreManagerInterface $storeManager
     * @param ManagerInterface $messageManager
     * @param RedirectFactory $redirectFactory
     */
    public function __construct(
        private readonly Upload $upload,
        private readonly StoreManagerInterface $storeManager,
        private readonly ManagerInterface $messageManager,
        private readonly RedirectFactory $redirectFactory
    ) {
    }

    /**
     * @param Post $subject
     * @param callable $proceed
     * @return ResultInterface|ResponseInterface
     */
    public function aroundExecute(Post $subject, callable $proceed)
    {
        $errors = $this->upload->check((int) $this->storeManager->getStore()->getId());
        if ($errors === []) {
            return $proceed();
        }
        foreach ($errors as $error) {
            $this->messageManager->addErrorMessage((string) $error);
        }

        return $this->redirectFactory->create()->setRefererUrl();
    }
}
