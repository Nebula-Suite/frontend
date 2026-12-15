<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Controller\Adminhtml\BannerTexts;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Model\StoreTexts;

/**
 * Saves the banner texts at the scope the form was opened on.
 */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_CookieConsent::config';

    public function __construct(
        Context $context,
        private readonly StoreTexts $storeTexts,
        private readonly StoreManagerInterface $storeManager
    ) {
        parent::__construct($context);
    }

    /**
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        $post = $this->getRequest()->getParams();
        $storeId = max(0, (int) $this->getRequest()->getParam('store'));
        $params = $storeId > 0 ? ['store' => $storeId] : [];

        if ($post === []) {
            return $redirect->setPath('*/*/edit', $params);
        }

        try {
            if ($storeId > 0) {
                $this->storeManager->getStore($storeId);
            }
            $this->storeTexts->save($storeId, $post);
            $this->messageManager->addSuccessMessage(__('The cookie consent texts were saved.'));
        } catch (NoSuchEntityException) {
            $this->messageManager->addErrorMessage(__('That store view no longer exists.'));

            return $redirect->setPath('*/*/edit');
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        return $redirect->setPath('*/*/edit', $params);
    }
}
