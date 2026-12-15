import { describe, expect, it } from 'vitest';
// @ts-expect-error plain .mjs build tool, no declarations
import { patchAlpineCspParser } from '../alpine-csp-fence.mjs';

const parser = 'if (key === "styleMedia" || key === "sharedStorage")\n    return;';

describe('alpine-csp-fence build patch', () => {
    it('adds fence to the globalThis skip list', () => {
        expect(patchAlpineCspParser(parser)).toContain('key === "sharedStorage" || key === "fence")');
    });

    it('fails the build when the pattern is gone (Alpine bump or #4935 shipped)', () => {
        expect(() => patchAlpineCspParser('var x = 1;')).toThrow(/alpine-csp-fence/);
    });
});
