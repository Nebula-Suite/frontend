/**
 * Consent Mode v2 (basic) for Google, the Microsoft UET and Clarity consent signals, the GTM `consent_update`
 * event, and the gate for Magento_GoogleGtag's tags.
 *
 * Basic mode means no Google tag loads until the visitor has allowed it: the `default` call
 * (every signal denied) is queued first, a stored choice is applied with an `update` before any
 * tag is requested, and gtag.js itself is only injected once a category that needs it is on. The
 * advanced switch (tags loading before consent, cookieless pings), `url_passthrough` and pinning
 * ad_user_data / ad_personalization are Pro: it fills `mode` in the config island, and without it
 * every switch is off.
 *
 * Magento_GoogleGtag's own output is switched off server-side while this module is enabled
 * (Plugin/*), so this file is the only thing that loads gtag.js. Its measurement id, Ads id and
 * order data arrive in the tags JSON block.
 */
import { islandText } from './island';
import { DENIED, signals, type Choices, type Signals } from './state';

/** Milliseconds a tag waits for an `update` after the `default` call. */
export const WAIT_FOR_UPDATE = 500;
export const GTAG_SRC = 'https://www.googletagmanager.com/gtag/js?id=';

/**
 * Optional mode switches, filled in by the Pro edition (advanced Consent Mode, `url_passthrough`,
 * per-signal overrides). Free never sets them, so without Pro this is all off and basic mode runs
 * exactly as before.
 */
export interface ModeConfig {
    /** Load the tags before consent, in the denied state, so Google can send cookieless pings. */
    advanced: boolean;
    /** Carry ad click ids in the URL while ad_storage is denied. */
    urlPassthrough: boolean;
    /** Signals held at `denied` whatever the visitor chose. Only these two can be pinned. */
    denied: Array<'ad_user_data' | 'ad_personalization'>;
}

export const NO_MODE: Readonly<ModeConfig> = Object.freeze({ advanced: false, urlPassthrough: false, denied: [] });

export interface TagsConfig {
    /** ISO 3166 country or subdivision codes the denied default is limited to; empty = everywhere. */
    regions: string[];
    ga: { id: string; orders: { orders?: Record<string, unknown>[]; products?: unknown[] } | null } | null;
    ads: { id: string; label: string; conversion: boolean } | null;
    mode?: ModeConfig;
}

type Gtag = (...args: unknown[]) => void;

/** Microsoft Clarity's command function; before its script loads it only queues on `q`. */
type Clarity = ((...args: unknown[]) => void) & { q?: unknown[] };

declare global {
    interface Window {
        dataLayer?: unknown[];
        gtag?: Gtag;
        uetq?: unknown[];
        clarity?: Clarity;
    }
}

const EMPTY: TagsConfig = { regions: [], ga: null, ads: null, mode: NO_MODE };

const PINNABLE = ['ad_user_data', 'ad_personalization'] as const;

function readMode(value: unknown): ModeConfig {
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
        return NO_MODE;
    }
    const m = value as Record<string, unknown>;
    return {
        advanced: m.advanced === true,
        urlPassthrough: m.urlPassthrough === true,
        denied: PINNABLE.filter((name) => Array.isArray(m.denied) && m.denied.includes(name)),
    };
}

/** The signals with the pinned ones held at denied. Pinning can only deny, never grant. */
export function pinSignals(sig: Signals, mode: ModeConfig = NO_MODE): Signals {
    const out = { ...sig };
    for (const name of mode.denied) {
        out[name] = 'denied';
    }
    return out;
}

/** The tag settings from the island, or an empty set when missing or malformed. Never throws. */
export function readTags(root: ParentNode = document): TagsConfig {
    let raw: unknown;
    try {
        raw = JSON.parse(islandText('tags', root));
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
        mode: readMode(r.mode),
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

/** Send a Clarity consent v2 signal, queueing it the way Clarity's snippet does if its script has not loaded. */
function clarity(sig: Signals): void {
    if (!window.clarity) {
        const queue: Clarity = function clarityQueue(): void {
            // Clarity's script replays `q` and expects `arguments` objects.
            // eslint-disable-next-line prefer-rest-params
            (queue.q = queue.q || []).push(arguments);
        };
        window.clarity = queue;
    }
    window.clarity('consentv2', { ad_Storage: sig.ad_storage, analytics_Storage: sig.analytics_storage });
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
    const mode = tags.mode ?? NO_MODE;
    gtag('consent', 'default', defaultPayload(tags.regions));
    gtag('set', 'ads_data_redaction', true);
    if (mode.urlPassthrough) {
        gtag('set', 'url_passthrough', true);
    }
    uet('consent', 'default', { ad_storage: signals(DENIED).ad_storage });
    clarity(signals(DENIED));

    const state = { loaded: false, ga: false, ads: false };

    const loadTags = (choices: Choices): void => {
        const ga = tags.ga && (choices.statistics || mode.advanced) ? tags.ga : null;
        const ads = tags.ads && (choices.marketing || mode.advanced) ? tags.ads : null;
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
            const pinned = pinSignals(sig, mode);
            gtag('consent', 'update', pinned);
            uet('consent', 'update', { ad_storage: pinned.ad_storage });
            clarity(pinned);
            (window.dataLayer as unknown[]).push({ event: 'consent_update', nebula_consent: { ...choices } });
            loadTags(choices);
        },
    };

    if (stored) {
        api.apply(stored, signals(stored));
    } else if (mode.advanced) {
        // Advanced: the tags load now, still denied, and Google sends cookieless pings.
        loadTags(DENIED);
    }
    window.addEventListener('nebula-consent-change', onChange);
    return api;
}
