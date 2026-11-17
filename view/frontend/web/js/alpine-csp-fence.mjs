/*
 * @alpinejs/csp enumerates every property of globalThis at load and reads each one
 * (packages/csp/src/parser.js). Reading `globalThis.fence` fires Chrome's FencedFrame
 * deprecation, which fails the Lighthouse audit "Uses deprecated APIs" (Best Practices
 * 100 -> 81). Upstream skips "styleMedia" and "sharedStorage" for the same reason; the
 * fix for "fence" is alpinejs/alpine#4935, open and in no release (latest 3.17.5).
 *
 * Until it ships, add "fence" to that skip list at build time. Drop this file and its
 * plugin entry when @alpinejs/csp releases #4935. It throws when the pattern is missing,
 * so an Alpine bump that changes the parser (or ships the fix) fails the build instead of
 * silently leaving the patch dead. Nebula issue: Siteation/nebula-frontend#1342.
 */
const SKIP = /if \(key === "styleMedia" \|\| key === "sharedStorage"\)/;
const FILE = /[\\/]@alpinejs[\\/]csp[\\/]dist[\\/]module\.esm\.js$/;

export function patchAlpineCspParser(code) {
    if (!SKIP.test(code)) {
        throw new Error(
            "alpine-csp-fence: the globalThis skip list in @alpinejs/csp was not found. " +
            "Check whether alpinejs/alpine#4935 shipped; if so remove this patch, otherwise update the pattern.",
        );
    }
    return code.replace(SKIP, (m) => m.slice(0, -1) + " || key === \"fence\")");
}


/** esbuild plugin: patches the module esbuild resolves for `@alpinejs/csp`. */
export function alpineCspFence() {
    return {
        name: 'alpine-csp-fence',
        setup(build) {
            build.onLoad({ filter: FILE }, async (args) => {
                const { readFile } = await import('node:fs/promises');
                return { contents: patchAlpineCspParser(await readFile(args.path, 'utf8')), loader: 'js' };
            });
        },
    };
}
