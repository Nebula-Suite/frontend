/**
 * The whole fixture: a third-party module registering an Alpine component.
 *
 * Committed as plain ES2022 with no build step, which is the point — a module ships a bundle
 * it built itself (or, as here, hand-wrote), and the store serves it. Nothing here knows the
 * theme exists beyond the two hazards below, and neither is theme-specific: both come from
 * Alpine's CSP build and from module scripts being deferred.
 */

/*
 * HAZARD 1 — the guard. A bundle can be requested by more than one template on one page. The
 * browser downloads it once but runs the body per tag, and registering the same component
 * twice throws. The theme's own feature bundles carry the same guard.
 */
if (!window.__acmeAlpineProbeReady) {
    window.__acmeAlpineProbeReady = true;

    document.addEventListener('alpine:init', () => {
        /*
         * HAZARD 2 — read window.Alpine INSIDE the callback. At the top level of this file it
         * may not exist yet: module scripts are deferred and run in document order, and which
         * side of the theme's own bundle you land on is not yours to decide. Inside the
         * callback it is always there, because the event is what Alpine.start() dispatches.
         */
        const { Alpine } = window;

        Alpine.data('acmeGreeter', () => ({
            greeting: 'not started',

            init() {
                this.greeting = 'registered by Acme_AlpineProbe';
            },

            /*
             * HAZARD 3 — one statement per expression. Alpine's CSP build parses an expression,
             * it does not eval it, so `x-on:click="count++; save()"` is unparseable and fails at
             * runtime with nothing at build time to warn you. Markup names this method; the
             * method holds the logic. `npm run lint:alpine` enforces it across every package.
             */
            shout() {
                this.greeting = this.greeting.toUpperCase();
            },
        }));
    });
}
