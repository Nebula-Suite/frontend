import esbuild from 'esbuild';

/**
 * One self-contained ES module. nft-core's module asset registry links `module.js` as a
 * `<script type="module">` at the end of the body: same origin, no inline script, no eval.
 * The output is COMMITTED so a plain `composer require` works with no Node build.
 */
await esbuild.build({
    entryPoints: ['src/main.ts'],
    bundle: true,
    format: 'esm',
    target: 'es2022',
    outfile: 'module.js',
    minify: true,
    legalComments: 'none',
    logLevel: 'info',
});
