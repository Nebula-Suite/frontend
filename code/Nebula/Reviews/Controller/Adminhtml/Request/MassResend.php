<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Controller\Adminhtml\Request;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\Reviews\Model\Request\SelectedIds;
use Nebula\Reviews\Model\ResourceModel\RequestQueue;

/**
 * Puts the selected requests back in the queue, due now. The cron sends them on its next run.
 */
class MassResend extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_Reviews::requests';

    /**
     * @param Context $context
     * @param RequestQueue $queue
     */
    public function __construct(
        Context $context,
        private readonly RequestQueue $queue
    ) {
        parent::__construct($context);
    }

    /**
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $count = $this->queue->resend(SelectedIds::from($this->getRequest()->getParam('ids')));
        $this->messageManager->addSuccessMessage(__('%1 request(s) queued to send again.', $count));

        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }
}
