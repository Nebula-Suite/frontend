<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\Controller\Adminhtml\Location;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\Seo\RichSnippets\Model\Location;
use Nebula\Seo\RichSnippets\Model\ResourceModel\Location as LocationResource;
use Nebula\Seo\RichSnippets\Model\ResourceModel\Location\CollectionFactory;

/**
 * A grid mass action on the selected locations. Each one is saved or deleted through the resource
 * model, one by one, so every change cleans the page cache like a single save.
 */
abstract class AbstractMassAction extends AbstractLocation implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        protected readonly CollectionFactory $collectionFactory,
        protected readonly LocationResource $resource
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $ids = $this->selectedIds();
        if ($ids === []) {
            $this->messageManager->addErrorMessage(__('Select at least one location.'));

            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        }

        $count = 0;
        $collection = $this->collectionFactory->create()->addFieldToFilter('location_id', ['in' => $ids]);
        /** @var Location $location */
        foreach ($collection as $location) {
            try {
                $this->apply($location);
                $count++;
            } catch (\Exception $e) {
                $this->messageManager->addErrorMessage($e->getMessage());
            }
        }
        if ($count > 0) {
            $this->messageManager->addSuccessMessage($this->successMessage($count));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }

    abstract protected function apply(Location $location): void;

    abstract protected function successMessage(int $count): string;
}
