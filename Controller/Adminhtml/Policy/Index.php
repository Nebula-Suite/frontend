<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Controller\Adminhtml\Policy;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Module\Manager as ModuleManager;

/** Customers > Consent Policy History: the read-only Nebula grid over nebula_consent_policy. */
class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_CookieConsent::policy';

    public function __construct(
        Context $context,
        private readonly ModuleManager $moduleManager
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        // The layout mounts Nebula\Grid\Block\Grid; without Nebula_Grid there is no screen to show.
        if (!$this->moduleManager->isEnabled('Nebula_Grid')) {
            /** @var Forward $forward */
            $forward = $this->resultFactory->create(ResultFactory::TYPE_FORWARD);

            return $forward->forward('noroute');
        }
        /** @var Page $page */
        $page = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $page->setActiveMenu(self::ADMIN_RESOURCE);
        $page->getConfig()->getTitle()->prepend((string) __('Consent Policy History'));

        return $page;
    }
}
