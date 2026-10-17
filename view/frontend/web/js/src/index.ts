/**
 * Entry of module.js, which nft-core's module asset registry loads at the end of every
 * storefront page. Reads the config island, settles the state and exposes `window.nebulaConsent`
 * for the banner and for other modules.
 *
 * Events, all on `window`:
 *   `nebula-consent-required`  no current answer (first visit, policy version bumped, expired).
 *                              The banner opens on it.
 *   `nebula-consent-change`    a choice was saved; `detail` is `{ choices, signals, source }`,
 *                              `source` being how: `accept_all`, `reject_all` or `custom`.
 *   `nft-consent-granted`      the theme's event (web/ts/util/storage.ts): fired with every save,
 *                              because every save writes Magento's cookie, which is what the
 *                              theme's storage gate reads.
 *
 * `<html data-nebula-consent>` carries `required` or `given`, for CSS and for tests.
 */
import { islandRoot, islandText } from './island';
import { readTags, startConsentMode } from './consent-mode';
import {
    DENIED,
    GRANTED,
    currentChoices,
    isCurrent,
    readRecord,
    save,
    signals,
    syncMirror,
    type Choices,
    type ConsentConfig,
    type Signals,
} from './state';

/** How a choice was saved: one of the two banner shortcuts, or an explicit set of switches. */
export type ConsentSource = 'accept_all' | 'reject_all' | 'custom';

export interface NebulaConsentApi {
    config: ConsentConfig;
    choices(): Choices;
    signals(): Signals;
    needsPrompt(): boolean;
    save(choices: Choices): void;
    acceptAll(): void;
    rejectAll(): void;
}

declare global {
    interface Window {
        nebulaConsent?: NebulaConsentApi;
    }
}

/** The island's config, or null when the island is missing, malformed or switched off. */
export function readConfig(root: ParentNode = document): ConsentConfig | null {
    const el = islandRoot('config', root);
    if (!el) {
        return null;
    }
    let raw: unknown;
    try {
        raw = JSON.parse(islandText('config', root));
    } catch {
        return null;
    }
    if (!raw || typeof raw !== 'object' || (raw as { enabled?: unknown }).enabled !== true) {
        return null;
    }
    const r = raw as Record<string, unknown>;
    const int = (value: unknown, fallback: number): number =>
        Number.isInteger(value) && (value as number) > 0 ? (value as number) : fallback;
    return {
        enabled: true,
        privacyUrl: typeof r.privacyUrl === 'string' ? r.privacyUrl : '',
        policyVersion: int(r.policyVersion, 1),
        lifetimeDays: int(r.lifetimeDays, 365),
        websiteId: int(r.websiteId, 1),
        coreCookieLifetime: int(r.coreCookieLifetime, 31_536_000),
    };
}

function mark(required: boolean): void {
    document.documentElement.dataset.nebulaConsent = required ? 'required' : 'given';
}

export function init(): NebulaConsentApi | null {
    if (window.nebulaConsent) {
        return window.nebulaConsent;
    }
    const config = readConfig();
    if (!config) {
        return null;
    }

    const store = (choices: Choices, source: ConsentSource): void => {
        const record = save(choices, config);
        mark(false);
        window.dispatchEvent(new CustomEvent('nebula-consent-change', {
            detail: { choices: { ...record.c }, signals: signals(record.c), source },
        }));
        window.dispatchEvent(new CustomEvent('nft-consent-granted'));
    };

    const api: NebulaConsentApi = {
        config,
        choices: () => currentChoices(config),
        signals: () => signals(currentChoices(config)),
        needsPrompt: () => !isCurrent(readRecord(), config),
        save: (choices) => store(choices, 'custom'),
        acceptAll: () => store({ ...GRANTED }, 'accept_all'),
        rejectAll: () => store({ ...DENIED }, 'reject_all'),
    };
    window.nebulaConsent = api;

    const record = readRecord();
    const current = isCurrent(record, config);
    // Google's denied defaults go first; a stored choice is applied before any tag is requested.
    startConsentMode(readTags(), current ? record.c : null);
    // The cookie is the truth: a cleared localStorage comes back, a stale mirror goes.
    syncMirror(current ? record.c : null);
    mark(!current);
    if (!current) {
        window.dispatchEvent(new CustomEvent('nebula-consent-required'));
    }
    return api;
}
