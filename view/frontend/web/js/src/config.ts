/**
 * Reads the component's seed config from a JSON island (CSP-safe).
 *
 * Under the @alpinejs/csp build, `x-data` must be a bare registered component
 * name — no inline object. So the config is emitted as the FIRST child of the
 * x-data element:
 *
 *   <div x-data="nftCheckout">
 *     <script type="application/json"><?= json ?></script>
 *     …
 *   </div>
 *
 * and the component reads it in init() via readConfig(this.$el, fallback).
 */
export function readConfig<T>(el: Element, fallback: T): T {
    const island = el.querySelector(':scope > script[type="application/json"]');
    if (!island || !island.textContent) {
        return fallback;
    }
    try {
        const parsed = JSON.parse(island.textContent);
        return (parsed ?? fallback) as T;
    } catch {
        return fallback;
    }
}
