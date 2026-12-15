// @vitest-environment jsdom
import { beforeEach, describe, expect, it } from 'vitest';
import { readConfig } from '../src';
import { readTags } from '../src/consent-mode';
import { readLogConfig } from '../src/log';

const CONFIG = { enabled: true, logUrl: '/consent/log/record', logKeys: ['a'], privacyUrl: '/privacy' };

describe('JSON blocks in the consent root', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('reads config and tags from script blocks', () => {
        document.body.innerHTML =
            `<div class="nebula-cookie-consent">` +
            `<script type="application/json" data-nebula-consent-config>${JSON.stringify(CONFIG)}</script>` +
            `<script type="application/json" data-nebula-consent-tags>{"mode":{"advanced":true}}</script></div>`;
        expect(readConfig()?.privacyUrl).toBe('/privacy');
        expect(readLogConfig()?.url).toBe('/consent/log/record');
        expect(readTags().mode?.advanced).toBe(true);
    });

    it('decodes the hex-escaped characters the server writes', () => {
        const json = JSON.stringify({ ...CONFIG, privacyUrl: '/p?a=1&b=<x>' })
            .replace(/</g, '\\u003C')
            .replace(/>/g, '\\u003E')
            .replace(/&/g, '\\u0026');
        document.body.innerHTML = `<div class="nebula-cookie-consent"><script type="application/json" data-nebula-consent-config>${json}</script></div>`;
        expect(readConfig()?.privacyUrl).toBe('/p?a=1&b=<x>');
    });

    it('still reads the data attributes of an overridden template', () => {
        document.body.innerHTML = `<div class="nebula-cookie-consent" data-config='${JSON.stringify(CONFIG)}' data-tags='{"mode":{"advanced":true}}'></div>`;
        expect(readConfig()?.privacyUrl).toBe('/privacy');
        expect(readTags().mode?.advanced).toBe(true);
    });

    it('treats a malformed or missing block as no island', () => {
        document.body.innerHTML = `<div class="nebula-cookie-consent"><script type="application/json" data-nebula-consent-config>{nope</script></div>`;
        expect(readConfig()).toBeNull();
        expect(readLogConfig()).toBeNull();
        expect(readTags()).toEqual(readTags(document.createElement("div")));
    });
});
