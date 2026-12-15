<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model;

use Magento\Config\Model\ResourceModel\Config\Data\CollectionFactory;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Reads and writes the banner texts of the free Nebula_CookieConsent module at exactly one scope:
 * default (store 0) or one store view. An empty text deletes its row, so the scope falls back.
 */
class StoreTexts
{
    public const CATEGORIES = ['necessary', 'preferences', 'statistics', 'marketing'];
    public const TITLE_MAX_LENGTH = 80;
    public const TEXT_MAX_LENGTH = 2000;
    private const SECTION = 'nebula_cookie_consent/texts';

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly WriterInterface $writer,
        private readonly TypeListInterface $cacheTypeList
    ) {
    }

    /**
     * Every text key the free Config::getText() reads.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        $keys = ['notice', 'dialog_intro'];
        foreach (self::CATEGORIES as $category) {
            $keys[] = $category . '_title';
            $keys[] = $category . '_description';
        }

        return $keys;
    }

    /**
     * The texts stored at exactly this scope, without inherited values.
     *
     * @param int $storeId 0 for the default scope
     * @return array<string, string>
     */
    public function read(int $storeId): array
    {
        [$scope, $scopeId] = $this->scope($storeId);
        $collection = $this->collectionFactory->create()->addScopeFilter($scope, $scopeId, self::SECTION);
        $keys = array_flip(self::keys());
        $texts = [];
        foreach ($collection as $row) {
            $key = substr((string) $row->getData('path'), strlen(self::SECTION) + 1);
            if (isset($keys[$key])) {
                $texts[$key] = (string) $row->getData('value');
            }
        }

        return $texts;
    }

    /**
     * Saves the posted texts at this scope. Keys missing from the post are left alone.
     *
     * @param int $storeId 0 for the default scope
     * @param array<string, mixed> $post
     * @return void
     */
    public function save(int $storeId, array $post): void
    {
        [$scope, $scopeId] = $this->scope($storeId);
        foreach (self::keys() as $key) {
            if (!array_key_exists($key, $post)) {
                continue;
            }
            $path = self::SECTION . '/' . $key;
            $value = self::clean($key, $post[$key]);
            if ($value === '') {
                $this->writer->delete($path, $scope, $scopeId);
            } else {
                $this->writer->save($path, $value, $scope, $scopeId);
            }
        }

        $this->cacheTypeList->cleanType('config');
        $this->cacheTypeList->invalidate('full_page');
    }

    /**
     * Trims a posted text and caps its length; titles are a single line.
     *
     * @param string $key
     * @param mixed $value
     * @return string
     */
    public static function clean(string $key, mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $value = trim((string) $value);
        if (str_ends_with($key, '_title')) {
            return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, self::TITLE_MAX_LENGTH);
        }

        return mb_substr($value, 0, self::TEXT_MAX_LENGTH);
    }

    /**
     * @param int $storeId
     * @return array{0: string, 1: int}
     */
    private function scope(int $storeId): array
    {
        return $storeId > 0
            ? [ScopeInterface::SCOPE_STORES, $storeId]
            : [ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0];
    }
}
