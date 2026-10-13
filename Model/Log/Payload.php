<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\Log;

/**
 * Parses the body the storefront script posts after a save. Anything that is not exactly the
 * expected shape is refused, so the log only ever holds what the cookie record holds.
 *
 * Body: {"id": "<uuid or 32 hex>", "v": <schema>, "pv": <policy>, "c": {"preferences": bool,
 * "statistics": bool, "marketing": bool}}. The time is the server's, never the visitor's.
 */
class Payload
{
    /** Every category the visitor can switch, in log order. Necessary is implied and always first. */
    public const CATEGORIES = ['preferences', 'statistics', 'marketing'];
    public const MAX_BYTES = 1024;
    private const ID_PATTERN = '/^(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9a-f]{32})$/';
    private const MAX_VERSION = 1000000;

    /**
     * @return array{consent_id: string, categories: string, schema_version: int, policy_version: int}|null
     */
    public function parse(string $body): ?array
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
        ksort($data);
        if (array_keys($data) !== ['c', 'id', 'pv', 'v']) {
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

        return [
            'consent_id' => $id,
            'categories' => implode(',', $granted),
            'schema_version' => $data['v'],
            'policy_version' => $data['pv'],
        ];
    }

    /** @phpstan-assert-if-true int $value */
    private function isVersion(mixed $value): bool
    {
        return is_int($value) && $value >= 1 && $value <= self::MAX_VERSION;
    }
}
