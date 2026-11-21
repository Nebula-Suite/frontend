<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\ViewModel\Admin;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Reviews\Model\Photo\Storage;
use Nebula\Reviews\Model\ResourceModel\Photo as PhotoResource;
use Nebula\Reviews\Observer\SavePhotoModeration;

/**
 * ViewModel for the `nebula_review_photos` snippet on the admin review form: every photo of the
 * review, rejected ones included, with a preview URL that works whatever the review status.
 *
 * @phpstan-type AdminPhoto array{id: int, thumb: string, full: string, width: int, height: int, rejected: bool}
 */
class ReviewPhotos implements ArgumentInterface
{
    /**
     * @param PhotoResource $photos
     * @param UrlInterface $url
     */
    public function __construct(
        private readonly PhotoResource $photos,
        private readonly UrlInterface $url
    ) {
    }

    /**
     * @param int $reviewId
     * @return list<AdminPhoto>
     */
    public function getPhotos(int $reviewId): array
    {
        if ($reviewId <= 0) {
            return [];
        }

        return array_map(fn (array $row): array => [
            'id' => $row['photo_id'],
            'thumb' => $this->previewUrl($row['token'], Storage::SIZE_THUMB),
            'full' => $this->previewUrl($row['token'], Storage::SIZE_FULL),
            'width' => $row['width'],
            'height' => $row['height'],
            'rejected' => $row['is_rejected'],
        ], $this->photos->getForReview($reviewId));
    }

    /**
     * @return string
     */
    public function shownField(): string
    {
        return SavePhotoModeration::SHOWN . '[]';
    }

    /**
     * @return string
     */
    public function rejectedField(): string
    {
        return SavePhotoModeration::REJECTED . '[]';
    }

    /**
     * @param string $token
     * @param string $size
     * @return string
     */
    private function previewUrl(string $token, string $size): string
    {
        return $this->url->getUrl('nebula_reviews/photo/preview', ['photo' => $token, 'size' => $size]);
    }
}
