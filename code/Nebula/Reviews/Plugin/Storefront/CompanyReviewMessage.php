<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Plugin\Storefront;

use Magento\Customer\Model\Session;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Review\Controller\Product\Post;
use Nebula\Reviews\Model\CompanyReviewRule;
use Nebula\Reviews\Model\ParentProduct;

/**
 * Checks one review per company and product before the review form posts. Magento's controller
 * turns any save exception into "We can't post your review right now", so without this the
 * backstop in Observer\CompanyRule would refuse the review without saying why. A parallel submit
 * that only the unique key catches gets the same message afterwards, replacing the generic one.
 */
class CompanyReviewMessage
{
    /**
     * @param Session $customerSession
     * @param CompanyReviewRule $rule
     * @param ParentProduct $parentProduct
     * @param ManagerInterface $messageManager
     * @param RedirectFactory $redirectFactory
     */
    public function __construct(
        private readonly Session $customerSession,
        private readonly CompanyReviewRule $rule,
        private readonly ParentProduct $parentProduct,
        private readonly ManagerInterface $messageManager,
        private readonly RedirectFactory $redirectFactory
    ) {
    }

    /**
     * @param Post $subject
     * @param callable $proceed
     * @return ResultInterface|ResponseInterface
     */
    public function aroundExecute(Post $subject, callable $proceed)
    {
        $customerId = (int) $this->customerSession->getCustomerId();
        $productId = (int) $subject->getRequest()->getParam('id');
        if ($customerId < 1 || $productId < 1) {
            return $proceed();
        }
        try {
            $this->rule->companyFor($customerId, $this->parentProduct->resolve($productId));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());

            return $this->redirectFactory->create()->setRefererUrl();
        }

        $result = $proceed();
        $raced = $this->rule->takeRacedMessage();
        if ($raced !== null) {
            $this->messageManager->getMessages(true);
            $this->messageManager->addErrorMessage($raced);
        }

        return $result;
    }
}
