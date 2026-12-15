<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\Log;

use Nebula\CookieConsent\Api\Log\AuditFieldInterface;
use Nebula\CookieConsent\Model\ResourceModel\ConsentLog;

/**
 * Parses the body the storefront script posts after a save. Anything that is not exactly the
 * expected shape is refused, so the log only ever holds what the cookie record holds.
 *
 * Body: {"id": "<uuid or 32 hex>", "v": <schema>, "pv": <policy>, "c": {"preferences": bool,
 * "statistics": bool, "marketing": bool}}. The time is the server's, never the visitor's.
 * A registered audit field may add one optional key and one column each; free registers none.
 */
class Payload
{
    /** Every category the visitor can switch, in log order. Necessary is implied and always first. */
    public const CATEGORIES = ['preferences', 'statistics', 'marketing'];
    public const MAX_BYTES = 1024;
    private const ID_PATTERN = '/^(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9a-f]{32})$/';
    private const MAX_VERSION = 1000000;
    private const KEYS = ['c', 'id', 'pv', 'v'];
    private const COLUMNS = ['log_id', 'consent_id', 'categories', 'schema_version', 'policy_version',
        'store_id', 'created_at'];
    private const NAME_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

    /** @var array<string, AuditFieldInterface> keyed by column */
    private readonly array $auditFields;

    /**
     * @param AuditFieldInterface[] $auditFields
     * @throws \LogicException When a field would overwrite a core column or key, or names personal data
     */
    public function __construct(array $auditFields = [])
    {
        $fields = [];
        $keys = self::KEYS;
        foreach ($auditFields as $field) {
            $column = $field->getColumn();
            $key = $field->getBodyKey();
            if (!self::isAllowedColumn($column) || isset($fields[$column])) {
                throw new \LogicException(sprintf('Consent log audit column "%s" is not allowed.', $column));
            }
            if ($key !== null) {
                if (preg_match(self::NAME_PATTERN, $key) !== 1 || in_array($key, $keys, true)) {
                    throw new \LogicException(sprintf('Consent log audit key "%s" is not allowed.', $key));
                }
                $keys[] = $key;
            }
            $fields[$column] = $field;
        }
        $this->auditFields = $fields;
    }

    /**
     * The optional body keys registered audit fields accept, for the storefront script.
     *
     * @return list<string>
     */
    public function getAuditKeys(): array
    {
        $keys = [];
        foreach ($this->auditFields as $field) {
            $key = $field->getBodyKey();
            if ($key !== null) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Turns a posted body into a log row, or null when the body is refused.
     *
     * @param string $body Raw request body
     * @param int $storeId Store view the choice was saved on, handed to audit fields
     * @return array<string, string|int|null>|null consent_id, categories, schema_version and
     *     policy_version, then one entry per audit column
     */
    public function parse(string $body, int $storeId = 0): ?array
    {
        if ($body === '' || strlen($body) > self::MAX_BYTES) {
            return null;
        }
        try {
            $data = json_decode($body, true, 4, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!is_array($data) || array_keys($data) !== array_unique(array_keys($data))) {
            return null;
        }
        $extra = array_diff_key($data, array_flip(self::KEYS));
        $core = array_diff_key($data, $extra);
        ksort($core);
        if (array_keys($core) !== self::KEYS || array_diff_key($extra, array_flip($this->getAuditKeys())) !== []) {
            return null;
        }
        $id = $data['id'];
        if (!is_string($id) || preg_match(self::ID_PATTERN, $id) !== 1) {
            return null;
        }
        if (!$this->isVersion($data['v']) || !$this->isVersion($data['pv'])) {
            return null;
        }
        $choices = $data['c'];
        if (!is_array($choices) || count($choices) !== count(self::CATEGORIES)) {
            return null;
        }
        $granted = ['necessary'];
        foreach (self::CATEGORIES as $category) {
            if (!array_key_exists($category, $choices) || !is_bool($choices[$category])) {
                return null;
            }
            if ($choices[$category]) {
                $granted[] = $category;
            }
        }

        $audit = [];
        foreach ($this->auditFields as $column => $field) {
            $key = $field->getBodyKey();
            $value = $key === null ? null : ($extra[$key] ?? null);
            if (!$field->isValid($value)) {
                return null;
            }
            $audit[$column] = $field->resolve($value, $storeId);
        }

        return [
            'consent_id' => $id,
            'categories' => implode(',', $granted),
            'schema_version' => $data['v'],
            'policy_version' => $data['pv'],
        ] + $audit;
    }

    /**
     * A plain lowercase name that is no core column and names no personal data.
     *
     * @param string $column
     * @return bool
     */
    private static function isAllowedColumn(string $column): bool
    {
        return preg_match(self::NAME_PATTERN, $column) === 1
            && preg_match(ConsentLog::PERSONAL_DATA_PATTERN, $column) !== 1
            && !in_array($column, self::COLUMNS, true);
    }

    /** @phpstan-assert-if-true int $value */
    private function isVersion(mixed $value): bool
    {
        return is_int($value) && $value >= 1 && $value <= self::MAX_VERSION;
    }
}
