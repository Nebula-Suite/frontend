<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Controller\Adminhtml\UnknownCookie;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\CookieConsent\Model\UnknownCookies;

/** Marks the selected names as ignored, so they no longer raise the admin alert. */
class MassIgnore extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_CookieConsent::config';

    public function __construct(
        Context $context,
        private readonly UnknownCookies $unknownCookies
    ) {
        parent::__construct($context);
    }

    /**
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $ignored = 0;
        foreach (MassClassify::ids($this->getRequest()->getParam('ids')) as $id) {
            $ignored += (int) $this->unknownCookies->ignore($id);
        }
        $this->messageManager->addSuccessMessage(__('%1 name(s) ignored.', $ignored));

        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }
}
