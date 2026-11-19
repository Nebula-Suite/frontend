<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\Controller\Adminhtml\Location;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;
use Nebula\Seo\RichSnippets\Model\LocationFactory;
use Nebula\Seo\RichSnippets\Model\ResourceModel\Location as LocationResource;

/**
 * One location, or a new one: the Nebula form nebula_richsnippets_location_form.
 */
class Edit extends AbstractLocation implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly LocationFactory $locationFactory,
        private readonly LocationResource $resource
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $id = (int) $this->getRequest()->getParam(self::ID_PARAM);
        $title = (string) __('New Location');
        if ($id > 0) {
            $location = $this->locationFactory->create();
            $this->resource->load($location, $id);
            if (!$location->getId()) {
                $this->messageManager->addErrorMessage(__('This location no longer exists.'));

                return $this->resultRedirectFactory->create()->setPath('*/*/index');
            }
            $title = (string) $location->getData('name');
        }

        $page = $this->pageFactory->create();
        $page->setActiveMenu(self::MENU_ID);
        $page->getConfig()->getTitle()->prepend((string) __('Rich Snippet Locations'));
        $page->getConfig()->getTitle()->prepend($title);

        return $page;
    }
}
