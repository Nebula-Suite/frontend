<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model;

/**
 * The script gating registry (decision 6: generic, any module can use it).
 *
 * A module registers a script in its own etc/frontend/di.xml, with no change to this module:
 *
 *     <type name="Nebula\CookieConsent\Model\GatedScripts">
 *         <arguments>
 *             <argument name="scripts" xsi:type="array">
 *                 <item name="vendor_analytics" xsi:type="array">
 *                     <item name="category" xsi:type="string">statistics</item>
 *                     <item name="src" xsi:type="string">https://cdn.example.com/a.js</item>
 *                     <item name="attributes" xsi:type="array">
 *                         <item name="async" xsi:type="boolean">true</item>
 *                     </item>
 *                 </item>
 *             </argument>
 *         </arguments>
 *     </type>
 *
 * `src` is an https URL or a static asset id (`Vendor_Module::js/file.js`). A host loaded by URL
 * must be in the registering module's etc/csp_whitelist.xml under script-src. Entries are
 * rendered as `<script type="text/plain">` and the consent script activates each one once,
 * after its category is granted. Inline script bodies are not supported: they would need
 * `unsafe-inline`.
 *
 * Keys of the array are names, so another module can switch an entry off (`disabled` true) or
 * replace it by name. Entries that do not validate are dropped, never rendered half-gated.
 */
class GatedScripts
{
    /** The categories a visitor can switch; necessary scripts need no gate. */
    public const CATEGORIES = ['preferences', 'statistics', 'marketing'];

    /** Attributes copied onto the activated script. Anything else is dropped. */
    public const ATTRIBUTES = ['async', 'defer', 'crossorigin', 'integrity', 'referrerpolicy', 'id'];

    /**
     * @param array<string, mixed> $scripts
     */
    public function __construct(
        private readonly array $scripts = []
    ) {
    }

    /**
     * Valid, enabled entries in sort order (then by name).
     *
     * @return list<array{name: string, category: string, src: string, module: bool,
     *     attributes: array<string, string|true>}>
     */
    public function getScripts(): array
    {
        $entries = [];
        foreach ($this->scripts as $name => $entry) {
            $normalised = is_array($entry) ? $this->normalise((string) $name, $entry) : null;
            if ($normalised !== null) {
                $entries[] = [(int) ($entry['sortOrder'] ?? 0), (string) $name, $normalised];
            }
        }
        usort($entries, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_map(static fn (array $entry): array => $entry[2], $entries);
    }

    /**
     * @param array<mixed> $entry
     * @return array{name: string, category: string, src: string, module: bool,
     *     attributes: array<string, string|true>}|null
     */
    private function normalise(string $name, array $entry): ?array
    {
        if (!empty($entry['disabled'])) {
            return null;
        }
        $category = $entry['category'] ?? null;
        if (!is_string($category) || !in_array($category, self::CATEGORIES, true)) {
            return null;
        }
        $src = trim(is_string($entry['src'] ?? null) ? $entry['src'] : '');
        if (!self::isAssetId($src) && !self::isHttpsUrl($src)) {
            return null;
        }

        $attributes = [];
        $given = is_array($entry['attributes'] ?? null) ? $entry['attributes'] : [];
        foreach (self::ATTRIBUTES as $attribute) {
            $value = $given[$attribute] ?? null;
            if ($value === true || $value === '1' || $value === 1) {
                $attributes[$attribute] = true;
            } elseif (is_string($value) && $value !== '' && $value !== '0') {
                $attributes[$attribute] = $value;
            }
        }

        return [
            'name' => $name,
            'category' => $category,
            'src' => $src,
            'module' => !empty($entry['module']),
            'attributes' => $attributes,
        ];
    }

    public static function isAssetId(string $src): bool
    {
        return (bool) preg_match('#^[A-Z][A-Za-z0-9]*_[A-Za-z0-9]+::[A-Za-z0-9_./-]+$#', $src)
            && !str_contains($src, '..');
    }

    private static function isHttpsUrl(string $src): bool
    {
        return str_starts_with($src, 'https://')
            && filter_var($src, FILTER_VALIDATE_URL) !== false
            && (string) parse_url($src, PHP_URL_HOST) !== '';
    }
}
