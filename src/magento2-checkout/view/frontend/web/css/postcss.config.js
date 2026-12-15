/*
 * Minimal CSS pipeline: minify only (cssnano), no transpile.
 *
 * We author standards-based modern CSS (cascade layers, custom properties,
 * color-mix, :focus-visible — all broadly supported) and ship it INTACT. cssnano
 * does safe minification only; it does NOT lower nesting/custom-media or add
 * colour fallbacks (that transform work is exactly what we avoid — Lightning CSS
 * is the documented alternative, reached for only when wide-browser transpilation
 * is genuinely needed). A modern browserslist (.browserslistrc) keeps cssnano
 * from needlessly lowering anything.
 */
export default {
    plugins: {
        cssnano: { preset: 'default' },
    },
};
