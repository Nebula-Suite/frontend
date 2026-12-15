<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Controller\Adminhtml\BannerTexts;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The banner texts form for the default scope or the store view in the `store` param.
 */
class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_CookieConsent::config';

    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly StoreManagerInterface $storeManager
    ) {
        parent::__construct($context);
    }

    /**
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $storeId = (int) $this->getRequest()->getParam('store');
        if ($storeId > 0) {
            try {
                $this->storeManager->getStore($storeId);
            } catch (NoSuchEntityException) {
                $this->messageManager->addErrorMessage(__('That store view no longer exists.'));

                return $this->resultRedirectFactory->create()->setPath('*/*/edit');
            }
        }

        /** @var Page $result */
        $result = $this->pageFactory->create();
        $result->setActiveMenu('Nebula_CookieConsent::banner_texts');
        $result->getConfig()->getTitle()->prepend((string) __('Cookie Consent Texts'));

        return $result;
    }
}
