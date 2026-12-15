import { defineConfig, type Plugin } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import { existsSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const root = dirname(fileURLToPath(import.meta.url));

/**
 * Finds the parent theme package from this web/ directory. Works from app/design/frontend/<Vendor>/<theme>/web,
 * from vendor/<vendor>/<theme>/web and from the Nebula-Suite/frontend monorepo (src/). NEBULA_STOREFRONT_DIR overrides it.
 *
 * @returns {string} Absolute path of the parent theme package.
 */
const findParent = (): string => {
    const forced = process.env.NEBULA_STOREFRONT_DIR;
    if (forced) {
        return resolve(forced);
    }
    for (let dir = root; dirname(dir) !== dir; dir = dirname(dir)) {
        for (const candidate of ['vendor/nebula/magento2-theme-storefront', 'magento2-theme-storefront']) {
            if (existsSync(join(dir, candidate, 'web/css/app.css'))) {
                return join(dir, candidate);
            }
        }
    }
    throw new Error('Parent theme nebula/magento2-theme-storefront not found. Set NEBULA_STOREFRONT_DIR to its path.');
};

const parent = findParent();
const parentWeb = join(parent, 'web');
const parentTool = async (name: string): Promise<Record<string, () => Plugin>> =>
    import(pathToFileURL(join(parent, 'tools', name)).href);

const { alpineCspFence } = await parentTool('alpine-csp-fence.mjs');
const { cssAsciiEscape } = await parentTool('css-ascii-escape.mjs');

/**
 * The parent sources import their packages (Alpine, Fylgja) from a node_modules next to the parent, which a
 * Composer install does not have. Resolve every one of them from this theme's own node_modules, and make the
 * parent's core entry take this theme's stylesheet (which imports the parent's) instead of the parent's own.
 *
 * @returns {Plugin}
 */
const parentSources = (): Plugin => ({
    name: 'nebula-child-parent-sources',
    enforce: 'pre',
    async resolveId(source, importer, options) {
        if (!importer || importer.startsWith(root) || !importer.startsWith(parentWeb)) {
            return null;
        }
        if (source === '../css/app.css' && importer === join(parentWeb, 'ts/core.ts')) {
            return join(root, 'css/source/app.css');
        }
        if (/^(@fylgja\/|@alpinejs\/|alpinejs$|tailwindcss$)/.test(source)) {
            return this.resolve(source, join(root, 'index.html'), { ...options, skipSelf: true });
        }
        return null;
    },
});

export default defineConfig({
    plugins: [parentSources(), alpineCspFence(), tailwindcss(), cssAsciiEscape()],
    resolve: {
        alias: [{ find: '@nebula/storefront', replacement: parentWeb }],
    },
    server: {
        host: 'localhost',
        port: 5174,
        strictPort: true,
        cors: true,
        origin: 'http://localhost:5174',
        fs: { allow: [root, parent] },
    },
    build: {
        outDir: 'dist',
        emptyOutDir: true,
        manifest: true,
        modulePreload: false,
        cssMinify: true,
        rollupOptions: {
            input: {
                'nft-core': resolve(root, 'ts/core.ts'),
                'nft-catalog': resolve(root, 'ts/catalog.ts'),
                'nft-customer': resolve(root, 'ts/customer.ts'),
                'nft-cart': resolve(root, 'ts/cart.ts'),
                'nft-orders': resolve(root, 'ts/orders.ts'),
            },
            output: {
                entryFileNames: '[name].[hash].js',
                chunkFileNames: 'chunks/[name].[hash].js',
                assetFileNames: '[name].[hash][extname]',
            },
        },
    },
});
