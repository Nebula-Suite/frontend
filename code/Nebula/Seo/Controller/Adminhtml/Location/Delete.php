<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\Controller\Adminhtml\Location;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\Seo\RichSnippets\Model\LocationFactory;
use Nebula\Seo\RichSnippets\Model\ResourceModel\Location as LocationResource;

/**
 * Deletes one location; its store view links go with it (foreign key cascade).
 */
class Delete extends AbstractLocation implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        private readonly LocationFactory $locationFactory,
        private readonly LocationResource $resource
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $location = $this->locationFactory->create();
        $this->resource->load($location, (int) $this->getRequest()->getParam(self::ID_PARAM));
        if (!$location->getId()) {
            $this->messageManager->addErrorMessage(__('This location no longer exists.'));
        } else {
            try {
                $this->resource->delete($location);
                $this->messageManager->addSuccessMessage(__('You deleted the location.'));
            } catch (\Exception $e) {
                $this->messageManager->addErrorMessage($e->getMessage());
            }
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
