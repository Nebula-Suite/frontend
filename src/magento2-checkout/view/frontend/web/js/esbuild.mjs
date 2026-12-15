import esbuild from 'esbuild';
import { alpineCspFence } from './alpine-csp-fence.mjs';

const watch = process.argv.includes('--watch');

/**
 * Single self-contained bundle for the native checkout. IIFE, same-origin,
 * CSP-safe (@alpinejs/csp, no eval). The output `checkout.js` is COMMITTED so a
 * plain `composer require` yields a working checkout with no theme Node build.
 */
const config = {
    entryPoints: { checkout: 'src/index.ts' },
    bundle: true,
    format: 'iife',
    target: 'es2022',
    outdir: '.',
    sourcemap: watch,
    minify: !watch,
    // Drop when @alpinejs/csp ships alpinejs/alpine#4935 (see alpine-csp-fence.mjs).
    plugins: [alpineCspFence()],
    logLevel: 'info',
};

if (watch) {
    const ctx = await esbuild.context(config);
    await ctx.watch();
    console.log('esbuild: watching src/ …');
} else {
    await esbuild.build(config);
    console.log('esbuild: built checkout.js');
}
