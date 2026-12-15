import { beforeEach, describe, expect, it } from 'vitest';
import { removeDeclined } from '../src/cleanup';
import { COOKIE_NAME, DENIED, GRANTED } from '../src/state';

const names = (): string[] => document.cookie.split('; ').filter(Boolean).map((c) => c.split('=')[0]);

function clearAll(): void {
    for (const name of names()) {
        document.cookie = `${name}=; max-age=0; path=/`;
    }
}

const declared = {
    statistics: ['_ga', '_ga_*'],
    marketing: ['_fbp'],
    preferences: ['lang'],
};

describe('removeDeclined', () => {
    beforeEach(() => {
        clearAll();
        for (const name of ['_ga', '_ga_ABC123', '_fbp', 'lang', 'PHPSESSID', COOKIE_NAME]) {
            document.cookie = `${name}=1; path=/`;
        }
    });

    it('removes the cookies of every declined category, prefix patterns included', () => {
        expect(removeDeclined({ ...DENIED }, declared)).toBe(4);
        expect(names().sort()).toEqual([COOKIE_NAME, 'PHPSESSID'].sort());
    });

    it('keeps the cookies of granted categories', () => {
        removeDeclined({ ...GRANTED, statistics: false }, declared);
        expect(names().sort()).toEqual(['PHPSESSID', COOKIE_NAME, '_fbp', 'lang'].sort());
    });

    it('never removes the consent cookie, even when declared', () => {
        removeDeclined({ ...DENIED }, { marketing: [COOKIE_NAME, '*'] });
        expect(names()).toContain(COOKIE_NAME);
    });

    it('ignores a bare or too short wildcard instead of sweeping every cookie', () => {
        removeDeclined({ ...DENIED }, { marketing: ['*', '_*', 'PH*'] });
        expect(names()).toHaveLength(6);
    });

    it('does nothing without a declared list', () => {
        expect(removeDeclined({ ...DENIED }, undefined)).toBe(0);
        expect(names()).toHaveLength(6);
    });
});
