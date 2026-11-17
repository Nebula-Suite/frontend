<?php

declare(strict_types=1);

namespace Nebula\Checkout\Model;

/**
 * Registry of checkout marketing style presets, populated via di.xml — mirrors
 * {@see SkinPool}, but for the *presentation* of the marketing blocks (USP strip,
 * trust badges, guarantee, testimonial) rather than the whole checkout skin.
 *
 * The core registers `minimal` (the base look — no extra CSS); a skin add-on
 * registers richer presets (e.g. the commercial Shopify skin adds `badges` and
 * `cards`) by merging into this type's `styles` argument. Each entry:
 *   label — admin dropdown label
 *   css   — a view-file id loaded when the preset is selected (null for `minimal`)
 *
 * The selected preset (nebula_checkout/marketing/style) is applied by
 * Block\Checkout: it loads the preset CSS via pageConfig and the template adds a
 * `c-mkt-style--<code>` class to the checkout root, which the preset CSS targets.
 * So a preset is a store-config choice, independent of the active skin.
 */
class MarketingStylePool
{
    /**
     * @param array<string,array{label?:string,css?:string}> $styles
     */
    public function __construct(
        private readonly array $styles = []
    ) {
    }

    /** @return array{label?:string,css?:string}|null */
    public function get(string $code): ?array
    {
        return $this->styles[$code] ?? null;
    }

    public function has(string $code): bool
    {
        return isset($this->styles[$code]);
    }

    /**
     * code => label, for the admin dropdown.
     *
     * @return array<string,string>
     */
    public function getLabels(): array
    {
        $out = [];
        foreach ($this->styles as $code => $style) {
            $out[$code] = (string) ($style['label'] ?? $code);
        }
        return $out;
    }
}
