<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\Controller\Adminhtml\Settings;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Model\ScopedSettings;

/**
 * Saves the settings at the scope the form was opened on. An empty value inherits.
 */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_RichSnippets::config';

    public function __construct(
        Context $context,
        private readonly ScopedSettings $scopedSettings,
        private readonly StoreManagerInterface $storeManager
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        $post = $this->getRequest()->getPostValue();
        $storeId = max(0, (int) $this->getRequest()->getParam('store'));
        $params = $storeId > 0 ? ['store' => $storeId] : [];

        if (!is_array($post) || $post === []) {
            return $redirect->setPath('*/*/edit', $params);
        }

        try {
            if ($storeId > 0) {
                $this->storeManager->getStore($storeId);
            }
            $this->scopedSettings->save($storeId, $post);
            $this->messageManager->addSuccessMessage(__('The rich snippets settings were saved.'));
        } catch (NoSuchEntityException) {
            $this->messageManager->addErrorMessage(__('That store view no longer exists.'));

            return $redirect->setPath('*/*/edit');
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        return $redirect->setPath('*/*/edit', $params);
    }
}
