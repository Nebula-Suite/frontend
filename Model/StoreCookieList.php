<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model;

use Magento\Config\Model\ResourceModel\Config\Data\CollectionFactory;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Reads and writes the cookie list of the free Nebula_CookieConsent module at exactly one scope:
 * default (store 0) or one store view. The list is one JSON value, so a scope either has its own
 * list (an empty one included) or inherits the whole list from one level up.
 */
class StoreCookieList
{
    public const PATH = 'nebula_cookie_consent/cookies/list';
    public const FIELDS = ['category', 'name', 'provider', 'purpose', 'duration'];
    public const MAX_ROWS = 200;
    public const MAX_LENGTHS = ['name' => 120, 'provider' => 120, 'purpose' => 500, 'duration' => 80];

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly WriterInterface $writer,
        private readonly TypeListInterface $cacheTypeList
    ) {
    }

    /**
     * The list stored at exactly this scope, null when the scope inherits it.
     *
     * @param int $storeId 0 for the default scope
     * @return list<array<string, string>>|null
     */
    public function read(int $storeId): ?array
    {
        [$scope, $scopeId] = $this->scope($storeId);
        $collection = $this->collectionFactory->create()->addScopeFilter($scope, $scopeId, 'nebula_cookie_consent/cookies');
        foreach ($collection as $row) {
            if ((string) $row->getData('path') === self::PATH) {
                $rows = json_decode((string) $row->getData('value'), true);

                return self::clean(is_array($rows) ? $rows : []);
            }
        }

        return null;
    }

    /**
     * Saves the list at this scope, or deletes it so the scope inherits again.
     *
     * @param int $storeId 0 for the default scope
     * @param array<mixed>|null $rows null to inherit
     * @return void
     */
    public function save(int $storeId, ?array $rows): void
    {
        [$scope, $scopeId] = $this->scope($storeId);
        if ($rows === null) {
            $this->writer->delete(self::PATH, $scope, $scopeId);
        } else {
            $json = json_encode(self::clean($rows), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $this->writer->save(self::PATH, $json, $scope, $scopeId);
        }

        $this->cacheTypeList->cleanType('config');
        $this->cacheTypeList->invalidate('full_page');
    }

    /**
     * Keeps rows with a name and a known category, as single trimmed lines within their caps.
     *
     * @param array<mixed> $rows
     * @return list<array<string, string>>
     */
    public static function clean(array $rows): array
    {
        $list = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $clean = [];
            foreach (self::FIELDS as $field) {
                $value = is_scalar($row[$field] ?? null) ? (string) $row[$field] : '';
                $value = trim((string) preg_replace('/\s+/u', ' ', $value));
                $clean[$field] = isset(self::MAX_LENGTHS[$field])
                    ? mb_substr($value, 0, self::MAX_LENGTHS[$field])
                    : $value;
            }
            if ($clean['name'] === '' || !in_array($clean['category'], StoreTexts::CATEGORIES, true)) {
                continue;
            }
            $list[] = $clean;
            if (count($list) === self::MAX_ROWS) {
                break;
            }
        }

        return $list;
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
