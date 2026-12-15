/**
 * reCAPTCHA v3 token helper for the native place-order fetch (CSP-safe).
 *
 * Self-contained (no theme dependency): lazily injects Google's api.js on first
 * use and mints a fresh token per action. When reCAPTCHA is disabled the caller
 * simply never invokes getToken(), so api.js is never loaded — a checkout with
 * no reCAPTCHA makes zero Google requests.
 *
 * Only getToken() is needed by the checkout; the theme owns the broader
 * form-binding shim for its other protected forms.
 */
interface GreCaptcha {
    ready(cb: () => void): void;
    execute(siteKey: string, options: { action: string }): Promise<string>;
}

declare const grecaptcha: GreCaptcha | undefined;

let apiPromise: Promise<void> | null = null;

/** Inject Google api.js once (v3, render=<siteKey>); resolves when grecaptcha is ready. */
function loadApi(siteKey: string): Promise<void> {
    if (apiPromise) {
        return apiPromise;
    }
    apiPromise = new Promise<void>((resolve, reject) => {
        const script = document.createElement('script');
        script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(siteKey);
        script.async = true;
        script.defer = true;
        script.onload = () => resolve();
        script.onerror = () => reject(new Error('reCAPTCHA api.js failed to load'));
        document.head.appendChild(script);
    });
    return apiPromise;
}

/** Fetch a fresh reCAPTCHA v3 token for an action (lazy-loads api.js once). */
export function getToken(siteKey: string, action: string): Promise<string> {
    return loadApi(siteKey).then(
        () =>
            new Promise<string>((resolve, reject) => {
                if (typeof grecaptcha === 'undefined') {
                    reject(new Error('grecaptcha unavailable'));
                    return;
                }
                grecaptcha.ready(() => grecaptcha.execute(siteKey, { action }).then(resolve, reject));
            })
    );
}
