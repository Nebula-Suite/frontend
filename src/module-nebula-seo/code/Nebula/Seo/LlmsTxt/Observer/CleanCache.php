<?php

declare(strict_types=1);

namespace Nebula\Seo\LlmsTxt\Observer;

use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Indexer\CacheContext;
use Nebula\Seo\LlmsTxt\Model\Builder;

/**
 * Clears every cached llms.txt after a category or CMS page is saved or deleted. Through
 * clean_cache_by_tags, so the built in page cache and Varnish both drop it.
 */
class CleanCache implements ObserverInterface
{
    public function __construct(
        private readonly ManagerInterface $eventManager
    ) {
    }

    public function execute(Observer $observer): void
    {
        $context = new CacheContext();
        $context->registerTags([Builder::CACHE_TAG]);
        $this->eventManager->dispatch('clean_cache_by_tags', ['object' => $context]);
    }
}
