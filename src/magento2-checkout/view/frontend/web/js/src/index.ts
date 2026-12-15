/**
 * Nebula_Checkout — self-contained bundle entry.
 *
 * Registers the `nftCheckout` component and owns its Alpine lifecycle so the
 * module is a genuine drop-in on ANY theme:
 *
 *  - If a host already provides `window.Alpine` (e.g. the Nebula Storefront theme's nft-core
 *    bundle, which owns Alpine and starts it on DOMContentLoaded), we register
 *    `nftCheckout` against it via `alpine:init` and let the host call start() —
 *    NO second Alpine instance is created or started.
 *  - Otherwise (a foreign theme with no Alpine) we bundle and start our OWN
 *    @alpinejs/csp instance.
 *
 * Because a host's nft-core is a non-deferred script at the end of <body> and
 * this bundle is deferred, `window.Alpine` is already set (but not yet started)
 * when this runs on the Nebula Storefront theme — so the `alpine:init` listener is attached
 * before start() fires, exactly like the other Nebula Storefront feature bundles.
 *
 * The component template uses only stock CSP-safe directives (x-data/for/model/
 * show/text/cloak), so the self-booted instance needs no custom directives.
 */
import Alpine from '@alpinejs/csp';
import checkout from './components/checkout';

if (!window.__nftCheckoutReady) {
    window.__nftCheckoutReady = true;

    const register = (): void => {
        window.Alpine!.data('nftCheckout', checkout);
    };

    if (window.Alpine) {
        // A host owns Alpine — register before its start().
        document.addEventListener('alpine:init', register);
    } else {
        // No host Alpine — self-boot our own CSP build (drop-in on any theme).
        window.Alpine = Alpine;
        document.addEventListener('alpine:init', register);
        const start = (): void => Alpine.start();
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', start);
        } else {
            start();
        }
    }
}
