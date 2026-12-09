import type { Alpine } from 'alpinejs';

declare global {
    interface Window {
        /**
         * The Alpine instance. Optional: a host theme (e.g. Nebula Storefront's nft-core bundle)
         * may already own it, or this module self-boots its own @alpinejs/csp.
         */
        Alpine?: Alpine;
        /** Registration guard — a page may emit this bundle more than once. */
        __nftCheckoutReady?: boolean;
        /** Set true in the component's init() — read by the framework-free watchdog. */
        __nftCheckoutBooted?: boolean;
    }
}

export {};
