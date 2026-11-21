<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\ViewModel;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Reviews\Model\Photo\Config;
use Nebula\Reviews\Model\Photo\Processor;
use Nebula\Reviews\Model\Photo\Storage;
use Nebula\Reviews\Model\Photo\Upload;
use Nebula\Reviews\Model\ResourceModel\Photo as PhotoResource;

/**
 * Review photos for the NFT product page: the upload field on the form and the approved photos in
 * the list. Photos already approved stay visible when the setting is switched off later; only new
 * uploads stop.
 *
 * @phpstan-type ListPhoto array{thumb: string, full: string, width: int, height: int, thumbWidth: int, thumbHeight: int}
 */
class ReviewPhotos implements ArgumentInterface
{
    /** @var array<int, list<ListPhoto>> */
    private array $photos = [];

    /**
     * @param Config $config
     * @param PhotoResource $photoResource
     * @param StoreManagerInterface $storeManager
     * @param UrlInterface $url
     */
    public function __construct(
        private readonly Config $config,
        private readonly PhotoResource $photoResource,
        private readonly StoreManagerInterface $storeManager,
        private readonly UrlInterface $url
    ) {
    }

    /**
     * @return bool whether the form offers the upload field
     */
    public function isUploadEnabled(): bool
    {
        return $this->config->isEnabled($this->storeId());
    }

    /**
     * @return string
     */
    public function fieldName(): string
    {
        return Upload::FIELD . '[]';
    }

    /**
     * @return string
     */
    public function accept(): string
    {
        return 'image/jpeg,image/png,image/webp';
    }

    /**
     * @return int
     */
    public function maxCount(): int
    {
        return $this->config->maxCount($this->storeId());
    }

    /**
     * @return int
     */
    public function maxSizeMb(): int
    {
        return $this->config->maxSizeMb($this->storeId());
    }

    /**
     * @return string the shop's privacy text, or the built in one
     */
    public function privacyText(): string
    {
        $text = $this->config->privacyText($this->storeId());

        return $text !== '' ? $text : (string) __(
            'Photos are shown with your review once the shop has approved them. Only add photos you took yourself, without other people or personal details in them. Location and camera data are removed from every photo.'
        );
    }

    /**
     * @param iterable<\Magento\Framework\DataObject> $reviews
     * @return void
     */
    public function load(iterable $reviews): void
    {
        $ids = [];
        foreach ($reviews as $review) {
            $id = (int) $review->getId();
            if ($id > 0 && !isset($this->photos[$id])) {
                $ids[] = $id;
                $this->photos[$id] = [];
            }
        }
        foreach ($this->photoResource->getVisible($ids, $this->storeId()) as $reviewId => $rows) {
            foreach ($rows as $row) {
                $this->photos[$reviewId][] = $this->listPhoto($row);
            }
        }
    }

    /**
     * @param int $reviewId
     * @return list<ListPhoto>
     */
    public function getPhotos(int $reviewId): array
    {
        return $this->photos[$reviewId] ?? [];
    }

    /**
     * @return bool whether any loaded review has a photo, so the page needs the viewer
     */
    public function hasAny(): bool
    {
        foreach ($this->photos as $photos) {
            if ($photos !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{token: string, width: int, height: int} $row
     * @return ListPhoto
     */
    private function listPhoto(array $row): array
    {
        $scale = min(1, Processor::THUMB_SIDE / max(1, $row['width'], $row['height']));

        return [
            'thumb' => $this->photoUrl($row['token'], Storage::SIZE_THUMB),
            'full' => $this->photoUrl($row['token'], Storage::SIZE_FULL),
            'width' => $row['width'],
            'height' => $row['height'],
            'thumbWidth' => max(1, (int) round($row['width'] * $scale)),
            'thumbHeight' => max(1, (int) round($row['height'] * $scale)),
        ];
    }

    /**
     * @param string $token
     * @param string $size
     * @return string
     */
    private function photoUrl(string $token, string $size): string
    {
        return $this->url->getUrl('nebula_reviews/photo/view', ['photo' => $token, 'size' => $size, '_nosid' => true]);
    }

    /**
     * @return int
     */
    private function storeId(): int
    {
        return (int) $this->storeManager->getStore()->getId();
    }
}
