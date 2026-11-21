<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Photo;

use Magento\Framework\Phrase;

/**
 * Checks review photo uploads on their content, never on the name or the type the browser sent.
 */
class Validator
{
    /** @var array<int, string> image type constant to MIME type */
    public const TYPES = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
    ];

    /** Above this GD would need hundreds of megabytes to decode, whatever the file size. */
    public const MAX_PIXELS = 40_000_000;

    public const MIN_SIDE = 200;

    /**
     * @param list<array{name: string, tmp_name: string, size: int, error: int}> $files
     * @param int $maxCount
     * @param int $maxBytes
     * @return list<Phrase> one message per problem, empty when every file may be stored
     */
    public function validate(array $files, int $maxCount, int $maxBytes): array
    {
        if (count($files) > $maxCount) {
            return [__('You can add up to %1 photos.', $maxCount)];
        }
        $errors = [];
        foreach ($files as $file) {
            $error = $this->check($file, $maxBytes);
            if ($error !== null) {
                $errors[] = $error;
            }
        }

        return $errors;
    }

    /**
     * @param array{name: string, tmp_name: string, size: int, error: int} $file
     * @param int $maxBytes
     * @return Phrase|null
     */
    private function check(array $file, int $maxBytes): ?Phrase
    {
        $name = mb_substr(basename(str_replace('\\', '/', $file['name'])), 0, 80);
        $tooBig = __('%1 is larger than %2 MB.', $name, (int) round($maxBytes / 1048576));
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            return $tooBig;
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !$this->isUploaded($file['tmp_name'])) {
            return __('%1 could not be uploaded. Please try again.', $name);
        }
        $bytes = (int) filesize($file['tmp_name']);
        if ($bytes > $maxBytes) {
            return $tooBig;
        }
        $info = $bytes > 0 ? @getimagesize($file['tmp_name']) : false;
        if ($info === false || !isset(self::TYPES[$info[2]])) {
            return __('%1 is not a JPEG, PNG or WebP photo.', $name);
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            return __('%1 has too many pixels. Please use a smaller photo.', $name);
        }
        if (min($info[0], $info[1]) < self::MIN_SIDE) {
            return __('%1 is too small. Photos need at least %2 pixels on each side.', $name, self::MIN_SIDE);
        }

        return null;
    }

    /**
     * @param string $path
     * @return bool
     */
    protected function isUploaded(string $path): bool
    {
        return is_uploaded_file($path);
    }
}
