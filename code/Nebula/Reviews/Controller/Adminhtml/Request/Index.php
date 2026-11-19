<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Controller\Adminhtml\Request;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Module\Manager as ModuleManager;

/**
 * Marketing > Review Requests: the Nebula grid over the review request queue.
 */
class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_Reviews::requests';

    /**
     * @param Context $context
     * @param ModuleManager $moduleManager
     */
    public function __construct(
        Context $context,
        private readonly ModuleManager $moduleManager
    ) {
        parent::__construct($context);
    }

    /**
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        if (!$this->moduleManager->isEnabled('Nebula_Grid')) {
            /** @var Forward $forward */
            $forward = $this->resultFactory->create(ResultFactory::TYPE_FORWARD);

            return $forward->forward('noroute');
        }
        /** @var Page $page */
        $page = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $page->setActiveMenu('Nebula_Reviews::requests');
        $page->getConfig()->getTitle()->prepend((string) __('Review Requests'));

        return $page;
    }
}
