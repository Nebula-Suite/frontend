<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ResourceConnection;

/**
 * The review queue of cookie names browsers found that the cookie list does not know.
 * Only names are stored: no value, no IP address, no visitor or consent identifier.
 */
class UnknownCookies
{
    public const TABLE = 'nebula_cookie_consent_unknown_cookie';
    public const STATUS_NEW = 'new';
    public const STATUS_IGNORED = 'ignored';
    public const NAME_PATTERN = '/^[A-Za-z0-9_.\\-]{1,120}$/';
    public const MAX_NAMES_PER_REPORT = 20;
    public const MAX_ROWS_PER_STORE = 500;
    public const REPORTS_PER_MINUTE = 120;
    /** The same floor as cleanup.ts: a shorter wildcard (a bare `*`) would cover session and cart cookies. */
    public const MIN_PREFIX = 3;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Config $config,
        private readonly KnownCookies $knownCookies,
        private readonly StoreCookieList $cookieList,
        private readonly CacheInterface $cache
    ) {
    }

    /**
     * Records the unknown names of one report.
     *
     * @param int $storeId
     * @param array<mixed> $names
     * @return int how many names were new to the queue
     */
    public function report(int $storeId, array $names): int
    {
        if (!$this->withinBudget($storeId)) {
            return 0;
        }
        $names = array_slice(self::cleanNames($names), 0, self::MAX_NAMES_PER_REPORT);
        $names = self::unknownOf($names, $this->knownNames($storeId));
        if ($names === []) {
            return 0;
        }

        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $count = (int) $connection->fetchOne(
            $connection->select()->from($table, 'COUNT(*)')->where('store_id = ?', $storeId)
        );
        $seen = $connection->fetchCol(
            $connection->select()->from($table, 'name')->where('store_id = ?', $storeId)->where('name IN (?)', $names)
        );
        if ($seen !== []) {
            $connection->update(
                $table,
                ['reports' => new \Zend_Db_Expr('reports + 1'), 'last_seen_at' => new \Zend_Db_Expr('CURRENT_TIMESTAMP')],
                ['store_id = ?' => $storeId, 'name IN (?)' => $seen]
            );
        }

        $added = 0;
        foreach (array_diff($names, $seen) as $name) {
            if ($count >= self::MAX_ROWS_PER_STORE && !$this->evictWeakest($storeId)) {
                break;
            }
            $count = min($count + 1, self::MAX_ROWS_PER_STORE);
            $connection->insertOnDuplicate(
                $table,
                ['store_id' => $storeId, 'name' => $name],
                ['reports' => new \Zend_Db_Expr('reports + 1'), 'last_seen_at' => new \Zend_Db_Expr('CURRENT_TIMESTAMP')]
            );
            $added++;
        }

        return $added;
    }

    /**
     * @return int names waiting for review, over every store view
     */
    public function countNew(): int
    {
        $connection = $this->resource->getConnection();

        return (int) $connection->fetchOne(
            $connection->select()->from($this->resource->getTableName(self::TABLE), 'COUNT(*)')
                ->where('status = ?', self::STATUS_NEW)
        );
    }

    /**
     * Adds a queued name to the cookie list under the category and takes it off the queue. The
     * list is the store view's own when it has one, otherwise the default scope's. A shop that
     * declared no list yet starts from the shipped known cookies, which the storefront shows until
     * then, so the first classified name does not replace them.
     *
     * @param int $entityId
     * @param string $category one of StoreTexts::CATEGORIES
     * @return string|null the classified name; null when the row is gone, the category is unknown
     *     or the list is full
     */
    public function classify(int $entityId, string $category): ?string
    {
        $row = $this->row($entityId);
        if ($row === null || !in_array($category, StoreTexts::CATEGORIES, true)) {
            return null;
        }
        [$storeId, $name] = $row;
        $scope = $storeId > 0 && $this->cookieList->read($storeId) !== null ? $storeId : 0;
        $rows = $this->cookieList->read($scope) ?? [];
        if ($rows === []) {
            $rows = $this->knownCookies->getAll();
        }
        if (!in_array($name, array_column($rows, 'name'), true)) {
            if (count($rows) >= StoreCookieList::MAX_ROWS) {
                return null;
            }
            $rows[] = ['category' => $category, 'name' => $name, 'provider' => '', 'purpose' => '', 'duration' => ''];
            $this->cookieList->save($scope, $rows);
        }
        $this->delete($entityId);

        return $name;
    }

    /**
     * Keeps the name in the queue as ignored, so a later report does not raise the alert again.
     *
     * @param int $entityId
     * @return bool whether the row was new before
     */
    public function ignore(int $entityId): bool
    {
        return $this->resource->getConnection()->update(
            $this->resource->getTableName(self::TABLE),
            ['status' => self::STATUS_IGNORED],
            ['entity_id = ?' => $entityId, 'status = ?' => self::STATUS_NEW]
        ) > 0;
    }

    /**
     * The names the store view's cookie list declares; a shop that declared none has the shipped
     * known cookies, as on the storefront (ViewModel\Consent::getCookies).
     *
     * @param int $storeId
     * @return list<string>
     */
    public function knownNames(int $storeId): array
    {
        $rows = $this->config->getCookieList($storeId) ?: $this->knownCookies->getAll();

        return array_values(array_unique(array_filter(array_map(
            static fn (array $row): string => $row['name'],
            $rows
        ))));
    }

    /**
     * The names no known entry covers. An entry ending in `*` covers every name it starts, and an
     * angle bracket placeholder (`_ga_<container id>`) stands for any id. A wildcard entry whose
     * fixed start is shorter than MIN_PREFIX covers nothing.
     *
     * @param list<string> $names
     * @param list<string> $known
     * @return list<string>
     */
    public static function unknownOf(array $names, array $known): array
    {
        $exact = [];
        $patterns = [];
        foreach ($known as $entry) {
            $pattern = self::wildcardPattern($entry);
            if ($pattern !== null) {
                $patterns[] = $pattern;
            } elseif ($entry !== '' && !self::isWildcard($entry)) {
                $exact[$entry] = true;
            }
        }

        return array_values(array_filter($names, static function (string $name) use ($exact, $patterns): bool {
            if (isset($exact[$name])) {
                return false;
            }
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $name) === 1) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * @param array<mixed> $names
     * @return list<string> valid, unique names
     */
    public static function cleanNames(array $names): array
    {
        $clean = [];
        foreach ($names as $name) {
            if (is_string($name) && preg_match(self::NAME_PATTERN, $name) === 1) {
                $clean[$name] = true;
            }
        }

        return array_map('strval', array_keys($clean));
    }

    /**
     * @param string $entry a cookie list name
     * @return string|null the regex of a wildcard entry, null for an exact or a too short one
     */
    private static function wildcardPattern(string $entry): ?string
    {
        if (!self::isWildcard($entry)) {
            return null;
        }
        $parts = preg_split('/(<[^>]*>|\*$)/', $entry, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        if (strlen($parts[0] ?? '') < self::MIN_PREFIX) {
            return null;
        }
        $regex = '';
        foreach ($parts as $part) {
            $regex .= match (true) {
                $part === '*' => '.*',
                str_starts_with($part, '<') => '.+',
                default => preg_quote($part, '/'),
            };
        }

        return '/^' . $regex . '$/';
    }

    private static function isWildcard(string $entry): bool
    {
        return str_ends_with($entry, '*') || preg_match('/<[^>]*>/', $entry) === 1;
    }

    /**
     * @return array{0: int, 1: string}|null store id and name
     */
    private function row(int $entityId): ?array
    {
        $connection = $this->resource->getConnection();
        $row = $connection->fetchRow(
            $connection->select()->from($this->resource->getTableName(self::TABLE), ['store_id', 'name'])
                ->where('entity_id = ?', $entityId)
        );

        return is_array($row) ? [(int) $row['store_id'], (string) $row['name']] : null;
    }

    private function delete(int $entityId): void
    {
        $this->resource->getConnection()->delete(
            $this->resource->getTableName(self::TABLE),
            ['entity_id = ?' => $entityId]
        );
    }

    /**
     * Makes room in a full queue: ignored rows go first, then the fewest reports, then the oldest.
     * A flood of one-off junk names so replaces its own rows, while names many browsers report stay.
     */
    private function evictWeakest(int $storeId): bool
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $id = (int) $connection->fetchOne(
            $connection->select()->from($table, 'entity_id')->where('store_id = ?', $storeId)
                ->order('status ASC')->order('reports ASC')->order('last_seen_at ASC')->limit(1)
        );
        if ($id === 0) {
            return false;
        }
        $connection->delete($table, ['entity_id = ?' => $id]);

        return true;
    }

    /**
     * A shared per minute budget per store view, so a flood costs one cache read and no writes.
     * It is keyed by store only: counting per visitor would need an identifier.
     */
    private function withinBudget(int $storeId): bool
    {
        $key = 'nebula_consent_scan_' . $storeId . '_' . intdiv(time(), 60);
        $used = (int) $this->cache->load($key);
        if ($used >= self::REPORTS_PER_MINUTE) {
            return false;
        }
        $this->cache->save((string) ($used + 1), $key, [], 120);

        return true;
    }
}
