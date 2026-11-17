/*
 * Nebula_Checkout — framework-free boot watchdog.
 *
 * Deliberately dependency-free plain JS (no Alpine, no bundle import) and shipped
 * as-is (no build). It loads independently of the main checkout bundle so it can
 * report the ONE failure the bundle cannot report itself: the bundle (or Alpine)
 * never booting — a stale/blocked asset, a JS error, an ad-blocker, an
 * incompatible browser.
 *
 * The component sets window.__nftCheckoutBooted = true in its init(). If that flag
 * is still unset after a grace period, we reveal the server-rendered fallback
 * (a message + a reload button) and mark the checkout failed so its now-inert
 * form is hidden. CSP-clean: external same-origin script, no inline handlers.
 */
(function () {
    'use strict';
    var GRACE_MS = 8000;

    function onReady(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    onReady(function () {
        var root = document.querySelector('.c-checkout');
        var fallback = document.getElementById('nft-checkout-fallback');
        if (!root || !fallback) {
            return;
        }

        var reload = document.getElementById('nft-checkout-reload');
        if (reload) {
            reload.addEventListener('click', function () {
                window.location.reload();
            });
        }

        window.setTimeout(function () {
            if (window.__nftCheckoutBooted) {
                return; // booted fine — nothing to do
            }
            root.setAttribute('data-nft-checkout-failed', '');
            fallback.hidden = false;
        }, GRACE_MS);
    });
})();
