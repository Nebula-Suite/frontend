/**
 * Removes first-party cookies of declined categories, by the names the merchant declared.
 * Runs on every save and on every page view with a current answer, so a cookie a script set
 * late is gone on the next page. A name ending in `*` matches a prefix (`_ga_*`).
 *
 * Out of reach: third-party cookies (another domain), HttpOnly cookies and cookies of another
 * path-less scope the browser will not let this page expire.
 */
import { CORE_COOKIE, COOKIE_NAME, type Choices } from './state';

const PROTECTED = [COOKIE_NAME, CORE_COOKIE];
/** A prefix pattern shorter than this (a bare `*`) would sweep up session and cart cookies. */
const MIN_PREFIX = 3;

function matches(name: string, pattern: string): boolean {
    if (!pattern.endsWith('*')) {
        return name === pattern;
    }
    const prefix = pattern.slice(0, -1);
    return prefix.length >= MIN_PREFIX && name.startsWith(prefix);
}

/** The host and each parent domain with at least two labels, as `domain=` values. */
function domains(host: string): string[] {
    const labels = host.split('.');
    const list: string[] = [];
    for (let i = 0; i <= labels.length - 2; i++) {
        list.push('.' + labels.slice(i).join('.'));
    }
    return list;
}

function expire(name: string): void {
    const base = `${encodeURIComponent(name)}=; max-age=0; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`;
    document.cookie = base;
    for (const domain of domains(location.hostname)) {
        document.cookie = `${base}; domain=${domain}`;
    }
}

/** Expires the declared cookies of every declined category that exist on this page. */
export function removeDeclined(choices: Choices, declared: Partial<Record<keyof Choices, string[]>> | undefined): number {
    if (!declared) {
        return 0;
    }
    const patterns = (Object.keys(declared) as Array<keyof Choices>)
        .filter((category) => choices[category] === false)
        .flatMap((category) => declared[category] ?? []);
    if (!patterns.length) {
        return 0;
    }
    let removed = 0;
    for (const pair of document.cookie.split('; ')) {
        const name = decodeURIComponent(pair.split('=')[0] ?? '');
        if (name && !PROTECTED.includes(name) && patterns.some((p) => matches(name, p))) {
            expire(name);
            removed++;
        }
    }
    return removed;
}
