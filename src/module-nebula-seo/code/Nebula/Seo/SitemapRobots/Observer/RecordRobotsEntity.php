<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Observer;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Model\AbstractModel;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\SitemapRobots\Model\Robots\CurrentEntity;
use Nebula\Seo\SitemapRobots\Model\Robots\HomePage;

/**
 * Records which product, category or CMS page the request renders, for Plugin\Page\ApplyDefaultRobots.
 *
 * Hooked on the event the controller dispatches once the entity is loaded
 * (catalog_controller_product_init_after, catalog_controller_category_init_after, cms_page_render).
 * It only records: setting robots here would call PageConfig::build() and generate the layout before
 * the product handles and the CMS page's layout update exist. One class serves the three page types
 * through the virtual types in etc/frontend/di.xml; $actions keeps it to the page itself, because
 * core also loads a product for other pages (the cart's configure page).
 *
 * The home route ("/") records the store's configured home page, whatever page it renders, so a
 * campaign page with its own robots value never changes the robots value of "/".
 */
class RecordRobotsEntity implements ObserverInterface
{
    private const HOME_ACTION = 'cms_index_index';

    /**
     * @param string $entityType One of the RobotsMetaResolverInterface::ENTITY_* constants.
     * @param string $eventKey The event data key that holds the entity.
     * @param list<string> $actions Full action names the robots value applies to.
     */
    public function __construct(
        private readonly CurrentEntity $currentEntity,
        private readonly HttpRequest $request,
        private readonly HomePage $homePage,
        private readonly StoreManagerInterface $storeManager,
        private readonly string $entityType,
        private readonly string $eventKey,
        private readonly array $actions
    ) {
    }

    public function execute(Observer $observer): void
    {
        $entity = $observer->getEvent()->getData($this->eventKey);
        if (!$entity instanceof AbstractModel || !$entity->getId()) {
            return;
        }
        $action = (string) $this->request->getFullActionName();
        if (!in_array($action, $this->actions, true)) {
            return;
        }

        $entityId = (int) $entity->getId();
        if ($action === self::HOME_ACTION) {
            $entityId = $this->homePage->pageId((int) $this->storeManager->getStore()->getId());
            if ($entityId <= 0) {
                return;
            }
        }

        $this->currentEntity->set($this->entityType, $entityId);
    }
}
