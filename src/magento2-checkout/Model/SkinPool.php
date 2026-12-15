<?php

declare(strict_types=1);

namespace Nebula\Checkout\Model;

/**
 * Registry of available checkout skins, populated via di.xml.
 *
 * The core registers `default` (the base skin — no extra CSS) and `fylgja`; a
 * skin add-on module registers its own entry by merging into this type's `skins`
 * argument (see nebula/magento2-checkout-skin-shopify). Each entry:
 *   label     — admin dropdown label (translated in the source model)
 *   css       — a view-file id loaded after the base skin (null for `default`)
 *   bodyClass — optional <body> class the skin styles against
 *   focused   — reserved for optional focused-only extras; header/footer stripping
 *               is now unconditional (Observer\FocusedCheckoutShell), not skin-gated
 *
 * The selected skin (nebula_checkout/general/skin) is applied by
 * Block\Checkout::_prepareLayout via pageConfig — reset-immune and config-driven,
 * so a skin is a store-config choice, not a module enable/disable.
 */
class SkinPool
{
    /**
     * @param array<string,array{label?:string,css?:string,bodyClass?:string,focused?:bool}> $skins
     */
    public function __construct(
        private readonly array $skins = []
    ) {
    }

    /** @return array{label?:string,css?:string,bodyClass?:string,focused?:bool}|null */
    public function get(string $code): ?array
    {
        return $this->skins[$code] ?? null;
    }

    public function has(string $code): bool
    {
        return isset($this->skins[$code]);
    }

    /**
     * code => label, for the admin dropdown.
     *
     * @return array<string,string>
     */
    public function getLabels(): array
    {
        $out = [];
        foreach ($this->skins as $code => $skin) {
            $out[$code] = (string) ($skin['label'] ?? $code);
        }
        return $out;
    }
}
