<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Controller\Adminhtml\UnknownCookie;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\CookieConsent\Model\UnknownCookies;

/**
 * Adds the selected names to the cookie list under the posted `category` and takes them off the
 * queue. The grid posts the selection in `ids`.
 */
class MassClassify extends Action implements HttpPostActionInterface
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
        $category = (string) $this->getRequest()->getParam('category');
        $added = [];
        $failed = 0;
        foreach (self::ids($this->getRequest()->getParam('ids')) as $id) {
            $name = $this->unknownCookies->classify($id, $category);
            if ($name === null) {
                $failed++;
            } else {
                $added[] = $name;
            }
        }
        if ($added !== []) {
            $this->messageManager->addSuccessMessage(__(
                'Added to the cookie list as %1: %2. Fill in provider, purpose and duration under Stores > Cookie Consent Cookies.',
                $category,
                implode(', ', $added)
            ));
        }
        if ($failed > 0) {
            $this->messageManager->addErrorMessage(__(
                '%1 name(s) were not added: no longer in the queue, an unknown category, or a full cookie list.',
                $failed
            ));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }

    /**
     * @param mixed $ids the posted selection
     * @return list<int> positive, unique ids
     */
    public static function ids(mixed $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', is_array($ids) ? $ids : []),
            static fn (int $id): bool => $id > 0
        )));
    }
}
