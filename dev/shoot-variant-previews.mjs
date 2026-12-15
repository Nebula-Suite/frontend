#!/usr/bin/env node
/**
 * Re-shoots the admin picker preview images for the header, menu and footer variants.
 *
 *   node dev/shoot-variant-previews.mjs                 every variant
 *   node dev/shoot-variant-previews.mjs header menu     whole types
 *   node dev/shoot-variant-previews.mjs menu/shop       one variant
 *   node dev/shoot-variant-previews.mjs --store beauty menu     shoot another store view
 *   node dev/shoot-variant-previews.mjs --out /some/dir header  write the PNGs elsewhere (dry run)
 *
 * --store takes a store view code (default: default). The config scope and the base URL follow it,
 * so a store with a populated catalogue needs no root-category change. Without a store base URL
 * of its own, BASE_URL is used.
 *
 * Needs a Magento install serving this checkout (MAGENTO_ROOT, BASE_URL), the shop's store lock
 * (STORE=<shop> bin/store-lock.sh in nebula-wow), Playwright (PLAYWRIGHT_DIR, a directory with
 * playwright in node_modules) and ImageMagick.
 * The dev store switcher bar ("Sample stores") is removed from every shot.
 * Each shot is a 1500x960 viewport of the storefront, resized to 900x576 like the gallery
 * previews. The store-scope config it changes is restored afterwards.
 */
import {execFileSync} from 'node:child_process';
import {createRequire} from 'node:module';
import {mkdirSync, mkdtempSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {dirname, join, resolve} from 'node:path';
import {fileURLToPath} from 'node:url';

const HOME = process.env.HOME;
const MAGENTO_ROOT = process.env.MAGENTO_ROOT ?? `${HOME}/Developer/nebula-development/nebula-dev-2`;
const BASE_URL = process.env.BASE_URL ?? 'https://nebula-dev-2.test/';
const PLAYWRIGHT_DIR = process.env.PLAYWRIGHT_DIR ?? `${HOME}/Developer/nebula-dev/nft-scan`;
const DEFAULT_OUT = resolve(dirname(fileURLToPath(import.meta.url)),
    '../src/magento2-storefront-core/view/adminhtml/web/images/variants');
const PATH_PREFIX = 'nebula_storefront/components/';
const VIEWPORT = {width: 1500, height: 960};
const PANEL_MENUS = ['megamenu', 'shop'];
/** Header shots keep this many menu items so the narrower variants do not overlap or wrap. */
const HEADER_MENU_ITEMS = 4;

/** @type {Record<string, string[]>} */
const VARIANTS = {
    header: ['classic', 'centered', 'compact', 'clean', 'stacked'],
    menu: ['inline', 'left', 'megamenu', 'shop'],
    footer: ['simple', 'columns', 'minimal', 'mega'],
};
/** Neutral choices for the other components while one type is shot. */
const BASE = {header: 'classic', menu: 'inline', footer: 'columns'};

const args = process.argv.slice(2);
/**
 * Takes a --name value pair out of the arguments.
 *
 * @param {string} name
 * @param {string} fallback
 * @returns {string}
 */
function takeOption(name, fallback) {
    const index = args.indexOf(`--${name}`);
    if (index === -1) {
        return fallback;
    }
    const value = args[index + 1];
    if (!value || value.startsWith('--')) {
        console.error(`--${name} needs a value`);
        process.exit(1);
    }
    args.splice(index, 2);
    return value;
}
const STORE = takeOption('store', 'default');
const OUT = resolve(takeOption('out', DEFAULT_OUT));

const {chromium} = createRequire(join(PLAYWRIGHT_DIR, 'package.json'))('playwright');

/**
 * Runs bin/magento in the install.
 *
 * @param {...string} args
 * @returns {string}
 */
const magento = (...args) => execFileSync('bin/magento', args, {cwd: MAGENTO_ROOT, encoding: 'utf8'});

/**
 * Runs a query through magerun2 in the install.
 *
 * @param {string} sql
 * @returns {string}
 */
const query = (sql) => execFileSync('mage', ['run', 'db:query', sql], {cwd: MAGENTO_ROOT, encoding: 'utf8'});

/**
 * Looks up the store view in the install.
 *
 * @returns {{id: string, baseUrl: string}}
 */
function resolveStore() {
    const [, id] = query(`SELECT store_id FROM store WHERE code = '${STORE.replace(/[^\w-]/g, '')}'`).trim().split('\n');
    if (!id) {
        console.error(`No store view with code ${STORE}`);
        process.exit(1);
    }
    const [, url] = query(`SELECT value FROM core_config_data WHERE scope = 'stores' AND scope_id = ${id} AND path = 'web/unsecure/base_url'`)
        .trim().split('\n');
    return {id, baseUrl: url || BASE_URL};
}

const {id: STORE_ID, baseUrl: STORE_URL} = resolveStore();

/**
 * Sets a component variant at store scope and clears the caches that hold it.
 *
 * @param {string} type
 * @param {string} key
 */
function setVariant(type, key) {
    magento('config:set', '--scope=stores', `--scope-code=${STORE}`, `${PATH_PREFIX}${type}_variant`, key);
    magento('cache:clean', 'config', 'full_page', 'block_html', 'layout');
}

/**
 * Reads the store-scope override from core_config_data, or null when the store has none.
 * config:show would return the effective value, which is not the same thing.
 *
 * @param {string} type
 * @returns {string|null}
 */
function getVariant(type) {
    const rows = query(`SELECT value FROM core_config_data WHERE scope = 'stores' AND scope_id = ${STORE_ID} AND path = '${PATH_PREFIX}${type}_variant'`)
        .trim().split('\n').slice(1);
    return rows[0] || null;
}

/**
 * Removes the store-scope override of a variant and clears the caches that hold it.
 *
 * @param {string} type
 */
function clearVariant(type) {
    query(`DELETE FROM core_config_data WHERE scope = 'stores' AND scope_id = ${STORE_ID} AND path = '${PATH_PREFIX}${type}_variant'`);
    magento('cache:clean', 'config', 'full_page', 'block_html', 'layout');
}

/**
 * Writes the 900 wide, 128 colour PNG for one variant.
 *
 * @param {string} shot Full size screenshot path.
 * @param {string} type
 * @param {string} key
 */
function save(shot, type, key) {
    mkdirSync(join(OUT, type), {recursive: true});
    execFileSync('magick', [shot, '-resize', '900x', '-colors', '128', `PNG8:${join(OUT, type, `${key}.png`)}`]);
}

const wanted = args;
const jobs = Object.entries(VARIANTS).flatMap(([type, keys]) => keys.map((key) => [type, key]))
    .filter(([type, key]) => !wanted.length || wanted.includes(type) || wanted.includes(`${type}/${key}`));
if (!jobs.length) {
    console.error(`Nothing matches ${wanted.join(' ')}`);
    process.exit(1);
}

const original = Object.fromEntries(Object.keys(VARIANTS).map((type) => [type, getVariant(type)]));
const work = mkdtempSync(join(tmpdir(), 'variant-previews-'));
const browser = await chromium.launch();
try {
    const page = await browser.newPage({viewport: VIEWPORT, ignoreHTTPSErrors: true});
    for (const [type, key] of jobs) {
        for (const [other, value] of Object.entries(BASE)) {
            setVariant(other, other === type ? key : value);
        }
        await page.goto(STORE_URL, {waitUntil: 'networkidle'});
        await page.evaluate(() => {
            document.querySelectorAll('body > div').forEach((item) => {
                if (getComputedStyle(item).position === 'fixed' && /^sample stores/i.test(item.textContent.trim())) {
                    item.remove();
                }
            });
        });
        if (type === 'header') {
            await page.evaluate((keep) => {
                document.querySelectorAll('header nav > ul > li').forEach((item, index) => index >= keep && item.remove());
            }, HEADER_MENU_ITEMS);
        }
        if (type === 'menu' && PANEL_MENUS.includes(key)) {
            await page.locator('.nft-nav-link').first().click();
            await page.waitForTimeout(400);
        }
        if (type === 'footer') {
            await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
            await page.waitForTimeout(300);
        }
        const shot = join(work, `${type}-${key}.png`);
        await page.screenshot({path: shot});
        save(shot, type, key);
        console.log(`${type}/${key}`);
    }
} finally {
    await browser.close();
    for (const [type, value] of Object.entries(original)) {
        if (value) {
            setVariant(type, value);
        } else {
            clearVariant(type);
        }
    }
}
