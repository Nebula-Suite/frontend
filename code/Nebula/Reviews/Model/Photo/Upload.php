<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Photo;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Phrase;
use Nebula\Reviews\Model\ResourceModel\Photo as PhotoResource;
use Psr\Log\LoggerInterface;

/**
 * The photos posted with the storefront review form (`nebula_review_photos[]`): checked before
 * the review is saved, stored once it has an id. No photo is a valid review.
 */
class Upload
{
    public const FIELD = 'nebula_review_photos';

    /** @var array<int, true> reviews whose photos this request already stored */
    private array $stored = [];

    /**
     * @param RequestInterface $request
     * @param Config $config
     * @param Validator $validator
     * @param Processor $processor
     * @param Storage $storage
     * @param PhotoResource $photos
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly Config $config,
        private readonly Validator $validator,
        private readonly Processor $processor,
        private readonly Storage $storage,
        private readonly PhotoResource $photos,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param int $storeId
     * @return list<Phrase> what is wrong with the posted photos, empty when they may be stored
     */
    public function check(int $storeId): array
    {
        $files = $this->files();
        if ($files === [] || !$this->config->isEnabled($storeId)) {
            return [];
        }

        return $this->validator->validate($files, $this->config->maxCount($storeId), $this->config->maxBytes($storeId));
    }

    /**
     * Stores the posted photos for a review that was just saved. Does nothing when photos are off,
     * none were posted, or any of them fails the check (the controller plugin refused those already).
     * A photo GD cannot decode after all is logged and left out; the review stands.
     *
     * @param int $reviewId
     * @param int $storeId
     * @return int photos stored
     */
    public function store(int $reviewId, int $storeId): int
    {
        $files = $this->files();
        if (
            $reviewId < 1 || isset($this->stored[$reviewId]) || $files === []
            || !$this->config->isEnabled($storeId) || $this->check($storeId) !== []
        ) {
            return 0;
        }
        $this->stored[$reviewId] = true;
        $count = 0;
        foreach ($files as $file) {
            try {
                $image = $this->processor->process($file['tmp_name']);
                $token = $this->storage->newToken();
                $this->storage->write($token, $image['full'], $image['thumb']);
                $this->photos->add($reviewId, $token, $image['width'], $image['height'], $count);
                $count++;
            } catch (\Throwable $e) {
                $this->logger->warning('Nebula Reviews: review photo not stored', [
                    'review_id' => $reviewId,
                    'exception' => $e->getMessage(),
                ]);
            }
        }

        return $count;
    }

    /**
     * The posted files as one flat list, without the empty entry a browser sends for no file.
     *
     * @return list<array{name: string, tmp_name: string, size: int, error: int}>
     */
    public function files(): array
    {
        if (!method_exists($this->request, 'getFiles')) {
            return [];
        }
        $posted = $this->request->getFiles(self::FIELD);
        if ($posted instanceof \Traversable) {
            $posted = iterator_to_array($posted);
        }
        if (!is_array($posted) || $posted === []) {
            return [];
        }
        if (isset($posted['tmp_name'])) {
            $posted = is_array($posted['tmp_name']) ? $this->transpose($posted) : [$posted];
        }
        $files = [];
        foreach ($posted as $file) {
            if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $files[] = [
                'name' => (string) ($file['name'] ?? ''),
                'tmp_name' => (string) ($file['tmp_name'] ?? ''),
                'size' => (int) ($file['size'] ?? 0),
                'error' => (int) $file['error'],
            ];
        }

        return $files;
    }

    /**
     * PHP's own `name[]` shape: one array per key instead of one array per file.
     *
     * @param array<string, array<int, mixed>> $posted
     * @return list<array<string, mixed>>
     */
    private function transpose(array $posted): array
    {
        $files = [];
        foreach ($posted['tmp_name'] as $index => $unused) {
            $file = [];
            foreach ($posted as $key => $values) {
                $file[$key] = is_array($values) ? ($values[$index] ?? null) : null;
            }
            $files[] = $file;
        }

        return $files;
    }
}
