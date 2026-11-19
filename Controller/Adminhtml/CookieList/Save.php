<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Controller\Adminhtml\CookieList;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Model\StoreCookieList;

/**
 * Saves the cookie list at the scope the form was opened on.
 *
 * The list arrives as one JSON string in `cookie_list`, so an emptied list still posts.
 */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_CookieConsent::config';

    public function __construct(
        Context $context,
        private readonly StoreCookieList $storeCookieList,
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
        $request = $this->getRequest();
        $storeId = max(0, (int) $request->getParam('store'));
        $params = $storeId > 0 ? ['store' => $storeId] : [];
        $raw = $request->getParam('cookie_list');

        if (!is_string($raw)) {
            return $redirect->setPath('*/*/edit', $params);
        }

        $rows = json_decode($raw, true);
        if (!is_array($rows)) {
            $this->messageManager->addErrorMessage(__('The cookie list could not be read. Nothing was saved.'));

            return $redirect->setPath('*/*/edit', $params);
        }

        try {
            if ($storeId > 0) {
                $this->storeManager->getStore($storeId);
            }
            $inherit = $storeId > 0 && (string) $request->getParam('cookie_list_inherit') === '1';
            $this->storeCookieList->save($storeId, $inherit ? null : $rows);
            $this->messageManager->addSuccessMessage(__('The cookie list was saved.'));
        } catch (NoSuchEntityException) {
            $this->messageManager->addErrorMessage(__('That store view no longer exists.'));

            return $redirect->setPath('*/*/edit');
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        return $redirect->setPath('*/*/edit', $params);
    }
}
