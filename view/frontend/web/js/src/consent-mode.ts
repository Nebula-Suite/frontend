/**
 * Consent Mode v2 (basic) for Google, the Microsoft UET consent queue, the GTM `consent_update`
 * event, and the gate for Magento_GoogleGtag's tags.
 *
 * Basic mode means no Google tag loads until the visitor has allowed it: the `default` call
 * (every signal denied) is queued first, a stored choice is applied with an `update` before any
 * tag is requested, and gtag.js itself is only injected once a category that needs it is on. The
 * advanced switch (tags loading before consent, cookieless pings) and `url_passthrough` are Pro.
 *
 * Magento_GoogleGtag's own output is switched off server-side while this module is enabled
 * (Plugin/*), so this file is the only thing that loads gtag.js. Its measurement id, Ads id and
 * order data arrive in the `data-tags` attribute of the config island.
 */
import { DENIED, signals, type Choices, type Signals } from './state';

/** Milliseconds a tag waits for an `update` after the `default` call. */
export const WAIT_FOR_UPDATE = 500;
export const GTAG_SRC = 'https://www.googletagmanager.com/gtag/js?id=';

export interface TagsConfig {
    /** ISO 3166 country or subdivision codes the denied default is limited to; empty = everywhere. */
    regions: string[];
    ga: { id: string; orders: { orders?: Record<string, unknown>[]; products?: unknown[] } | null } | null;
    ads: { id: string; label: string; conversion: boolean } | null;
}

type Gtag = (...args: unknown[]) => void;

declare global {
    interface Window {
        dataLayer?: unknown[];
        gtag?: Gtag;
        uetq?: unknown[];
    }
}

const EMPTY: TagsConfig = { regions: [], ga: null, ads: null };

/** The tag settings from the island, or an empty set when missing or malformed. Never throws. */
export function readTags(root: ParentNode = document): TagsConfig {
    const el = root.querySelector<HTMLElement>('.nebula-cookie-consent[data-tags]');
    let raw: unknown;
    try {
        raw = JSON.parse(el?.dataset.tags || '');
    } catch {
        return { ...EMPTY };
    }
    if (!raw || typeof raw !== 'object') {
        return { ...EMPTY };
    }
    const r = raw as Record<string, unknown>;
    const obj = (v: unknown): Record<string, unknown> | null =>
        v && typeof v === 'object' && !Array.isArray(v) ? (v as Record<string, unknown>) : null;
    const str = (v: unknown): string => (typeof v === 'string' ? v : '');
    const ga = obj(r.ga);
    const ads = obj(r.ads);
    return {
        regions: Array.isArray(r.regions) ? r.regions.filter((c): c is string => typeof c === 'string' && c !== '') : [],
        ga: ga && str(ga.id) ? { id: str(ga.id), orders: obj(ga.orders) as NonNullable<TagsConfig['ga']>['orders'] } : null,
        ads: ads && str(ads.id) ? { id: str(ads.id), label: str(ads.label), conversion: ads.conversion === true } : null,
    };
}

/** The shared `gtag()` and `dataLayer`, created if the page has not. Same shape Google's snippet makes. */
export function ensureGtag(): Gtag {
    window.dataLayer = window.dataLayer || [];
    if (!window.gtag) {
        window.gtag = function gtag(): void {
            // gtag.js reads the `arguments` object itself, an array would not be recognised.
            // eslint-disable-next-line prefer-rest-params
            (window.dataLayer as unknown[]).push(arguments);
        };
    }
    return window.gtag;
}

function uet(...args: unknown[]): void {
    window.uetq = window.uetq || [];
    window.uetq.push(...args);
}

/** What the `default` call carries: every signal denied (security_storage excepted), plus the wait. */
export function defaultPayload(regions: string[]): Record<string, unknown> {
    return {
        ...signals(DENIED),
        ...(regions.length ? { region: regions } : {}),
        wait_for_update: WAIT_FOR_UPDATE,
    };
}

export interface ConsentModeApi {
    /** Apply a choice (the stored one at load, or a fresh save). */
    apply(choices: Choices, sig: Signals): void;
    /** Stop listening for saves (tests; the page never needs it). */
    dispose(): void;
}

/**
 * Queue the denied defaults and wire the choice handling. Call once, before anything else on the
 * page can call gtag. `stored` is the visitor's current answer, if they have one: it is applied
 * straight away, still before any tag is requested.
 */
export function startConsentMode(tags: TagsConfig, stored: Choices | null): ConsentModeApi {
    const gtag = ensureGtag();
    gtag('consent', 'default', defaultPayload(tags.regions));
    gtag('set', 'ads_data_redaction', true);
    uet('consent', 'default', { ad_storage: signals(DENIED).ad_storage });

    const state = { loaded: false, ga: false, ads: false };

    const loadTags = (choices: Choices): void => {
        const ga = tags.ga && choices.statistics ? tags.ga : null;
        const ads = tags.ads && choices.marketing ? tags.ads : null;
        const first = ga ?? ads;
        if (!first) {
            return;
        }
        if (!state.loaded) {
            state.loaded = true;
            gtag('js', new Date());
            const script = document.createElement('script');
            script.async = true;
            script.src = GTAG_SRC + encodeURIComponent(first.id);
            document.head.appendChild(script);
        }
        if (ga && !state.ga) {
            state.ga = true;
            gtag('config', ga.id, { anonymize_ip: true });
            const orders = ga.orders;
            if (orders?.orders?.length) {
                gtag('event', 'purchase', { ...orders.orders[0], items: orders.products ?? [] });
            }
        }
        if (ads && !state.ads) {
            state.ads = true;
            gtag('set', 'developer_id.dYjhlMD', true);
            gtag('config', ads.id);
            if (ads.conversion && ads.label) {
                gtag('event', 'conversion', { send_to: `${ads.id}/${ads.label}` });
            }
        }
    };

    const onChange = (event: Event): void => {
        const detail = (event as CustomEvent<{ choices: Choices; signals: Signals }>).detail;
        api.apply(detail.choices, detail.signals);
    };
    const api: ConsentModeApi = {
        dispose: () => window.removeEventListener('nebula-consent-change', onChange),
        apply(choices, sig) {
            gtag('consent', 'update', sig);
            uet('consent', 'update', { ad_storage: sig.ad_storage });
            (window.dataLayer as unknown[]).push({ event: 'consent_update', nebula_consent: { ...choices } });
            loadTags(choices);
        },
    };

    if (stored) {
        api.apply(stored, signals(stored));
    }
    window.addEventListener('nebula-consent-change', onChange);
    return api;
}
