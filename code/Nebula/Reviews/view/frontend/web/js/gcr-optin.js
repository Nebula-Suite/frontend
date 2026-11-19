/**
 * Google Customer Reviews survey opt-in. Reads the order data from the
 * `script[data-nebula-gcr]` island and loads Google's platform.js, which calls
 * `window.renderOptIn` once it is ready.
 */
(() => {
    const island = document.querySelector('script[type="application/json"][data-nebula-gcr]');
    if (!island || window.renderOptIn) {
        return;
    }

    /** @type {{lang: string, merchant_id: number, order_id: string, email: string, delivery_country: string, estimated_delivery_date: string, opt_in_style: string} | null} */
    let data = null;
    try {
        data = JSON.parse(island.textContent || 'null');
    } catch {
        return;
    }
    if (!data) {
        return;
    }

    const { lang, ...options } = data;
    window.___gcfg = { ...(window.___gcfg || {}), lang };

    /** Called by platform.js through its `onload` parameter. */
    window.renderOptIn = () => {
        window.gapi.load('surveyoptin', () => window.gapi.surveyoptin.render(options));
    };

    const script = document.createElement('script');
    script.src = 'https://apis.google.com/js/platform.js?onload=renderOptIn';
    script.async = true;
    document.head.appendChild(script);
})();
