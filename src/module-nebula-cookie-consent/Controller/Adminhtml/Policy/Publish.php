<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Controller\Adminhtml\Policy;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Model\PolicyPublisher;

/**
 * The Publish button of the history grid. GET behind the admin secret key, as Magento's own cache
 * flush is: Nebula grid toolbar buttons can only navigate.
 */
class Publish extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_CookieConsent::policy_publish';

    public function __construct(
        Context $context,
        private readonly PolicyPublisher $publisher,
        private readonly StoreManagerInterface $storeManager
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        try {
            $published = $this->publisher->publishChanged();
        } catch (\Exception $e) {
            $this->messageManager->addExceptionMessage($e, (string) __('The policy texts could not be published.'));
            $published = null;
        }

        if ($published === []) {
            $this->messageManager->addNoticeMessage(
                (string) __('No store view has changed texts since the last published version. Nothing was published.')
            );
        }
        foreach ($published ?? [] as $storeId => $version) {
            $this->messageManager->addSuccessMessage((string) __(
                'Published policy version %1 for %2. Its visitors are asked for consent again.',
                $version,
                $this->storeManager->getStore($storeId)->getName()
            ));
        }

        /** @var Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);

        return $redirect->setPath('*/*/index');
    }
}
