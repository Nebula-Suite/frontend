<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Controller\Request;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Nebula\Reviews\Model\Request\OptOutLink;
use Nebula\Reviews\Model\ResourceModel\OptOut;

/**
 * The opt out link from a review request email. GET on purpose: one click from the mail must be
 * enough, and the signed key makes it idempotent and unforgeable.
 */
class Optout implements HttpGetActionInterface
{
    /**
     * @param RequestInterface $request
     * @param OptOutLink $link
     * @param OptOut $optOut
     * @param ManagerInterface $messages
     * @param RedirectFactory $redirectFactory
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly OptOutLink $link,
        private readonly OptOut $optOut,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirectFactory
    ) {
    }

    /**
     * @return Redirect
     */
    public function execute(): Redirect
    {
        $email = (string) $this->request->getParam('email', '');
        $key = (string) $this->request->getParam('key', '');
        if ($this->link->isValid($email, $key)) {
            $this->optOut->add($email);
            $this->messages->addSuccessMessage(__('You will not receive review requests from us anymore.'));
        } else {
            $this->messages->addErrorMessage(__('This opt out link is not valid.'));
        }

        return $this->redirectFactory->create()->setPath('');
    }
}
