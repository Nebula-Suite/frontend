<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\ViewModel;

use Magento\Framework\DataObject;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Reviews\Model\AuthorName;
use Nebula\Reviews\Model\ResourceModel\ReviewMeta;

/**
 * Verified buyer flags, author lines and shop replies for the product page review list. The template
 * calls load() once with the reviews on the page, so they cost one query however many reviews there are. The list template
 * is a copy of NFT's, so it only renders on the themes named in $themeCodes.
 */
class VerifiedBadge implements ArgumentInterface
{
    /** @var array<int, bool> */
    private array $verified = [];

    /** @var array<int, string|null> */
    private array $companies = [];

    /** @var array<int, string> */
    private array $replies = [];

    /**
     * @param ReviewMeta $reviewMeta
     * @param DesignInterface $design
     * @param AuthorName $authorName
     * @param StoreManagerInterface $storeManager
     * @param array<string, bool> $themeCodes themes (and their children) the badge list is built for
     */
    public function __construct(
        private readonly ReviewMeta $reviewMeta,
        private readonly DesignInterface $design,
        private readonly AuthorName $authorName,
        private readonly StoreManagerInterface $storeManager,
        private readonly array $themeCodes = []
    ) {
    }

    /**
     * Whether the current theme is one the badge list template is built for. Any other theme keeps
     * its own review list, without badges.
     */
    public function isSupportedTheme(): bool
    {
        $theme = $this->design->getDesignTheme();
        while ($theme instanceof ThemeInterface) {
            if (!empty($this->themeCodes[(string) $theme->getCode()])) {
                return true;
            }
            $theme = $theme->getParentTheme();
        }

        return false;
    }

    /**
     * @param iterable<\Magento\Framework\DataObject> $reviews
     */
    public function load(iterable $reviews): void
    {
        $ids = [];
        foreach ($reviews as $review) {
            $id = (int) $review->getId();
            if ($id > 0 && !isset($this->verified[$id])) {
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return;
        }
        $meta = $this->reviewMeta->getByReviewIds($ids);
        foreach ($ids as $id) {
            $this->verified[$id] = $meta[$id]['is_verified'] ?? false;
            $this->companies[$id] = $meta[$id]['company_name'] ?? null;
            $this->replies[$id] = trim($meta[$id]['shop_reply'] ?? '');
        }
    }

    public function isVerified(int $reviewId): bool
    {
        return $this->verified[$reviewId] ?? false;
    }

    /**
     * @param DataObject $review a review passed to load()
     * @return string the nickname, or "Name at Company"
     */
    public function author(DataObject $review): string
    {
        return $this->authorName->format(
            (string) $review->getData('nickname'),
            $this->companies[(int) $review->getId()] ?? null
        );
    }

    /**
     * The shop's public reply to a review, or an empty string when there is none.
     */
    public function getReply(int $reviewId): string
    {
        return $this->replies[$reviewId] ?? '';
    }

    /**
     * The name the reply is attributed to: the store information name, else the store view's name.
     */
    public function getStoreName(): string
    {
        $store = $this->storeManager->getStore();

        return $store instanceof Store ? $store->getFrontendName() : (string) $store->getName();
    }
}
