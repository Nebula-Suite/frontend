# Nebula Cookie Consent

> Read-only mirror of [frontend/src/module-nebula-cookie-consent](https://github.com/Nebula-Suite/frontend/tree/main/src/module-nebula-cookie-consent). Open issues and pull requests there.

Cookie consent for the Nebula Storefront. Off by default: installing it changes nothing until a
merchant enables it. This package is a tool for collecting consent; it is not legal advice.

It holds the consent record, a banner with preferences, Consent Mode v2 for Google and Microsoft tags,
script gating and a consent log without IP addresses.

## Standalone module

This module was extracted with its git history from `packages/magento2-cookie-consent` in
Nebula-Suite/nebula-frontend and was a standalone repository until the Nebula Suite consolidation.
It is developed in [Nebula-Suite/frontend](https://github.com/Nebula-Suite/frontend/tree/main/src/module-nebula-cookie-consent)
now, and Nebula-Suite/module-nebula-cookie-consent is its read-only mirror. The Magento module name
(`Nebula_CookieConsent`), the `nebula_consent_log` table and the `nebula_consent` cookie are
unchanged, so a shop keeps its log rows and no visitor is asked again.

| Decision (owner, 2026-10-26) | Meaning for this repo |
| --- | --- |
| Storefront | Nebula Storefront only, the same reach as before the move |
| Admin | Screens require the free Nebula Admin (`nebula/admin`) |
| Pro | `Nebula_CookieConsentPro` keeps today's split |
| Consent log | No IP address, a random consent id only |
| Lifetime | An answer is valid for 180 days, the log is kept for 365 (both are the defaults) |
| GDPR data requests | Not here; a separate Nebula Suite module later |
| Visibility | Private. A legal review of the default texts and categories comes before the repository goes public |

## Status

Version 1.0 is the first release. It requires `nebula/magento2-storefront-core` and
`nebula/magento2-theme-storefront`. The preferences dialog is a native `<dialog>`. The roadmap is in the repository issues.

## Install

```bash
composer require nebula/magento2-cookie-consent
bin/magento setup:upgrade
```

In a project that works from source clones, clone the repository beside the other Nebula sources
and add a path repository that matches it, for example `{"type": "path", "url": "nebula-src/*"}`.

Configure under **Stores > Configuration > Nebula > Cookie Consent** (`nebula_cookie_consent/general/*`):
enable, privacy policy URL, policy version (raise it to ask everyone again) and consent lifetime in days. **Banner** picks the layout (bar, box or corner) and the position per store view.
A bar uses only the top or bottom edge, a box is centred on a plain edge and sits in the chosen corner otherwise,
and a corner card without a side goes to the end side. Colours always come from the theme tokens.

## Development

The tests run without a Magento install. The harness pulls only the Magento packages it needs from the
public Mage-OS mirror.

```bash
composer install --working-dir=dev-tools/unit --no-plugins --no-scripts
dev-tools/unit/vendor/bin/phpunit
dev-tools/unit/vendor/bin/phpstan analyse

cd view/frontend/web/js
npm ci
npm test
npm run typecheck
npm run build   # rewrites the committed module.js
```

CI (`.github/workflows/ci.yml`) runs the same commands on PHP 8.3 and 8.4, and fails when `module.js`
differs from what the sources build.

## How it works

The module block is kept through the NFT layout strip by name (`etc/di.xml`), and its stylesheet is plain
token CSS at `view/frontend/web/css/module.css`. No inline script or style: configuration reaches the
browser as a data attribute.

### Consent state

`view/frontend/web/js/module.js` is linked by nft-core's module asset registry at the end of every page.
It is built from `view/frontend/web/js/src` (TypeScript) and committed, so a store needs no Node.

| Where | What |
| --- | --- |
| cookie `nebula_consent` | The record and the source of truth: schema version, policy version, timestamp, a random consent id and the three switchable categories (preferences, statistics, marketing). First-party and readable by PHP |
| localStorage `consent-mode` | The seven Google signals, the key and shape the Siteation consent modules wrote, so GTM setups reading it keep working. Rewritten from the cookie on each page, removed when there is no current answer |
| cookie `user_allowed_save_cookie` | Magento's own cookie, merged per website id on every answer (a refusal too), so the server keeps setting the cookies the shop needs |

A missing, corrupt or old-schema record, a different policy version or a record past its lifetime all
mean "not answered": every category reads as denied and the visitor is asked again.

The script exposes `window.nebulaConsent` (`choices()`, `signals()`, `needsPrompt()`, `save()`,
`acceptAll()`, `rejectAll()`) and fires on `window`: `nebula-consent-required` when there is no current
answer, `nebula-consent-change` (`detail: { choices, signals }`) and the theme's `nft-consent-granted` on
every save. `<html data-nebula-consent>` reads `required` or `given`.

### Consent Mode and Google tags

Basic Consent Mode v2, in the free edition (the advanced switch and `url_passthrough` are Pro). Order on
every page: the `default` call (all seven signals denied, `wait_for_update` 500, `ads_data_redaction`),
then `update` for a stored choice, then, only if allowed, the tags. A save sends `update`, pushes
`{ event: 'consent_update', nebula_consent: choices }` to `dataLayer` and the Microsoft UET queue
(`window.uetq`) gets the matching `ad_storage`. Microsoft Clarity gets `clarity('consentv2', ...)` with
`ad_Storage` and `analytics_Storage`, on the default, on accept and on reject. A `gtag` and `dataLayer` the page already defines are
reused. Under Stores > Configuration > Nebula > Cookie Consent > Consent Mode, "Denied-by-default Regions"
limits the default to ISO codes (empty means everywhere).

The Pro edition switches advanced mode, `url_passthrough` and the two ad signals through an optional `mode` object in the tags JSON block; nothing in this package sets it.

Magento_GoogleGtag prints its tags for everyone on a cached page, so while this module is enabled its
Analytics and Ads output is switched off (`Plugin/GoogleGtag`) and `ViewModel\Tags` hands the same
settings to the script as the tags JSON block. Because the NFT layout strip removes core's Gtag blocks, the order of a success
page is captured from the same success events (`Observer\CaptureSuccessOrders`, `Model\SuccessOrders`). The script loads gtag.js when Statistics (Analytics) or Marketing
(Ads) is allowed, configures each tag once, and sends the `purchase` and Ads `conversion` events of the
order success page. UET itself is not loaded here: put your UET tag in GTM and let it read the consent
state. Tags a merchant adds by hand to the theme are not gated by this module.
### Consent log

Every save is posted to `POST nebula_consent/log/record` and written as one row of `nebula_consent_log`:
the consent id, the granted categories (`necessary` first), the schema and policy version, the store view
and the server's time. **No IP address, user agent or customer id is stored**; a unit test fails the build
if such a column appears.

| Concern | How |
| --- | --- |
| CSRF | Pages are full page cached, so there is no form key. The endpoint requires `Content-Type: application/json` (a cross-site page cannot send it without a CORS preflight, which is never answered) and a same-origin `Origin` / `Sec-Fetch-Site` when the browser sends them |
| Abuse | 10 posts a minute per client. The client key is an HMAC of the address with the install's crypt key, kept in the cache for one minute and never in the log |
| Malformed body | Exactly `id`, `v`, `pv` and the three boolean categories (plus any key a registered audit field declares), at most 1 KB; anything else is a 400 and writes nothing |
| Retention | A daily cron (`nebula_cookie_consent_purge_log`) deletes rows older than **Consent Log > Keep Log Rows** (default 365 days) |
| Admin | **Customers > Consent Log**, a read-only Nebula grid behind the ACL resource `Nebula_CookieConsent::log`. It needs `nebula/admin` (Nebula_Grid); without it the menu entry is hidden and the screen answers 404, while the log is still written and purged |

Export: Nebula Grid toolbar, date range via the `created_at` filter. The export is Nebula_Grid's own and covers the consent log only. The dashboard widget stays in Pro (`nebula/module-cookie-consent-pro`).

#### Audit fields from another module

Another module adds a log column by implementing `Nebula\CookieConsent\Api\Log\AuditFieldInterface`, adding
the column in its own `db_schema.xml` and registering the class in the `auditFields` argument of
`Nebula\CookieConsent\Model\Log\Payload` (di.xml, keyed by column). Free registers none.

| Part | Rule |
| --- | --- |
| Column | Lowercase, not a core column, and nothing that names personal data (`ConsentLog::PERSONAL_DATA_PATTERN`); a field that breaks this fails at construction |
| Body key | Optional. A declared key is accepted, never required, so a page cached before the module was enabled still logs. An undeclared key still answers 400 |
| Storefront | The island's `logKeys` lists the declared keys; the script sends only those it has a value for. It knows `src`: how the choice was saved (`accept_all`, `reject_all` or `custom`, also in the `nebula-consent-change` detail as `source`) |
| Server only | A field without a body key gets `null` and the store view, and resolves its value itself |

Build and test: `npm ci && npm test && npm run build` in `view/frontend/web/js`.

### Policy history

The consent log stores the policy version a visitor answered. `nebula_consent_policy` stores the text behind
that number: one row per published version of one store view, with the banner sentence, the dialog intro,
the categories, the cookie list and the privacy URL as the storefront resolved them (translated defaults
included), as JSON plus its SHA-256. A log row's `store_id` and `policy_version` point at it.

| Concern | How |
| --- | --- |
| Admin | **Customers > Consent Policy History**, a read-only Nebula grid behind `Nebula_CookieConsent::policy`. Needs `nebula/admin` (Nebula_Grid), like the log |
| Publish | The grid's **Publish Changed Texts** button (ACL `Nebula_CookieConsent::policy_publish`) snapshots every enabled store view, compares it with that store view's last row and, where it differs, adds a row and raises **Policy Version** at store view scope to one above both the stored and the configured version. Visitors of that store view are asked again once the full page cache, which the publish marks invalid, is refreshed; unchanged store views keep their version |
| Saving texts | Saving the texts or the cookie list does not publish. Edit, check the storefront, then publish |
| Before the first publish | A store view without a row counts as changed, so its first publish raises its version. Log rows answered before that have no stored text |
| Retention | Never purged. The rows are the proof of what a visitor agreed to; a store view's rows go only when the store view is deleted |

### Cookie list on the privacy page

In the Nebula CMS block editor add the **Cookie List** component (Content panel) to the privacy page. It prints the
declared cookies per category as tables and has an optional heading and heading level. It needs Nebula CMS
(`Nebula_Component`); there is no Magento widget, since the shop runs the Nebula Storefront.

### Banner and preferences

The banner, the preferences `<dialog>` and the re-open button are rendered hidden by
`consent.phtml` and revealed by `module.js` from the consent cookie, so cached pages are the same
for every visitor and a visitor without JavaScript sees an unchanged page. Any element with
`data-nebula-consent-open` re-opens the dialog. Styles are plain token CSS in `module.css`.

The dialog is the native `<dialog>`. `module.js` opens it with `showModal()` and closes it on the close
button, a click on the backdrop (also `closedby="any"` on the element), a saved choice and Escape, which the
browser handles through the `cancel` and `close` events. Focus returns to the element that opened it. No
Alpine directive appears in the module templates and `module.js` does not use Alpine. `module.js` is only
linked by the NFT theme, so a Luma or Hyvä storefront never loaded the banner and is unaffected. The package
still requires `nebula/magento2-theme-storefront`, which loads `module.js`.

### Texts and cookie list

Nothing in the free admin edits these, but the storefront reads them from store view scoped config, so
another module (the Pro admin) can write them. Unset or empty values fall back to the translated defaults.

| Path under `nebula_cookie_consent/` | Use |
| --- | --- |
| `texts/notice` | Banner sentence. `%1` is the privacy URL and `%2` the link class, for an `<a>` tag (the only tag kept) |
| `texts/dialog_intro` | Plain text above the category switches |
| `texts/<category>_title`, `texts/<category>_description` | For `necessary`, `preferences`, `statistics`, `marketing` |
| `cookies/list` | JSON array of rows with `category`, `name`, `provider`, `purpose`, `duration`; shown per category in the dialog |

Edit both per store view in Nebula Admin under Stores > Cookie Consent Texts and Stores > Cookie Consent Cookies. A store view can use the list of the Default Values or its own.

#### Known cookies

A shop that declares no `cookies/list` shows the shipped list from `Model/KnownCookies.php`: the Magento
core cookies and the Nebula consent cookie (necessary), and the cookies of Google Analytics 4, Google Ads,
Meta, Microsoft Advertising (UET), Microsoft Clarity and Hotjar, each with provider, lifetime and purpose.
Purposes and lifetimes are translated in all seven locales (`en_US`, `de_DE`, `es_ES`, `fr_FR`, `it_IT`,
`nl_NL`, `pl_PL`). A declared list replaces the shipped one, it is not merged.

**Draft texts.** The shipped purposes, lifetimes and category assignments are drafts. They fall under the
legal review that comes before this repository goes public (owner decision 9). The list names cookies the
shop may not set at all, so a shop that uses none of the listed tools should declare its own list.

### Removing declined cookies

After a Reject, a withdrawal or any custom choice, and again on every page view with a current answer,
`module.js` expires the first-party cookies of each declined category (`preferences`, `statistics`,
`marketing`) from the effective cookie list: the declared `cookies/list`, else the shipped known cookies.
A `<placeholder>` in a name acts as `*`. A name ending in `*` matches a prefix (`_ga_*`) of at least three characters; a bare `*` is ignored.
Necessary rows, rows without a category and the consent cookies are never touched.

Out of reach: third-party cookies (set by another domain, only that domain can remove them), HttpOnly
cookies, and cookies that are on neither list. Declare every first-party cookie a gated script sets.

### Cookie scanner

Tags often set cookies the cookie list does not mention. With **Cookie Scanner > Report Unknown Cookies**
on (the default), the storefront script reads `document.cookie` a few seconds after load and after every
consent change, and posts the names no cookie list entry covers to `nebula_consent/scanner/report`. Names
only: no value, nothing about the visitor. Each name is sent once per browser tab.
The report runs whatever the visitor chose, before or without consent, since it sends no identifier;
a shop whose privacy text lists what runs before consent should mention it.

An entry ending in `*` (`_gcl_*`) or holding an angle bracket placeholder (`_ga_<container id>`) covers every
name it matches. A wildcard whose fixed start is shorter than three characters covers nothing, as in the
removal of declined cookies.

| Concern | How |
| --- | --- |
| CSRF | Same as the consent log endpoint: JSON content type and a same-origin `Origin` / `Sec-Fetch-Site` |
| Abuse | 120 reports a minute per store view, at most 20 names per report and 500 queued names per store view; a full queue drops its weakest row (ignored first, then fewest reports, then oldest) |
| Admin | **Stores > Unknown Cookies**, a Nebula grid behind `Nebula_CookieConsent::config`. **Add to Cookie List** puts the selected names on the store view's own list (or the Default Values list) under a category; **Ignore** keeps a name in the queue without raising the admin message again. Needs `nebula/admin` (Nebula_Grid); without it the menu entry and the message are hidden and the screen answers 404 |

A shop that declared no list shows the shipped known cookies. The first classified name therefore saves the
known cookies plus that name, so the storefront keeps showing them.

### Script gating

Any module can hold a script back until the visitor grants a category, with no change to this
module. Register it in the module's own `etc/frontend/di.xml`:

```xml
<type name="Nebula\CookieConsent\Model\GatedScripts">
    <arguments>
        <argument name="scripts" xsi:type="array">
            <item name="vendor_analytics" xsi:type="array">
                <item name="category" xsi:type="string">statistics</item>
                <item name="src" xsi:type="string">https://cdn.example.com/analytics.js</item>
                <item name="sortOrder" xsi:type="number">10</item>
                <item name="attributes" xsi:type="array">
                    <item name="async" xsi:type="boolean">true</item>
                </item>
            </item>
        </argument>
    </arguments>
</type>
```

* `category`: `preferences`, `statistics` or `marketing`. Necessary scripts need no gate.
* `src`: an `https://` URL or a static asset id (`Vendor_Module::js/file.js`). Inline script
  bodies are not supported, they would need `unsafe-inline`.
* `attributes`: `async`, `defer`, `crossorigin`, `integrity`, `referrerpolicy`, `id`. `module`
  (boolean, next to `src`) loads it as `type="module"`. `disabled` switches an entry off by name.
* A host loaded by URL must be whitelisted under `script-src` in the registering module's
  `etc/csp_whitelist.xml`.

The entry is rendered as `<script type="text/plain" data-nebula-consent="statistics"
data-src="...">`, which the browser neither fetches nor runs. The consent script swaps it for a
real `<script src>` once the category is granted, on page load or on a later choice without a
reload, and runs each one once. Withdrawing consent cannot unload a script that already ran; it
takes effect on the next page. A theme or template can write the same markup by hand. Nothing
is rendered while the module is off.

### Theme handover

While the module is on for a store view, Magento's cookie notice block (`Magento\Cookie\Block\Html\Notices`,
the NFT theme's own banner) renders nothing, so the visitor sees one banner: this one. Switch the module off or
remove it and the theme's notice comes back unchanged. The theme's storage helper asks `window.nebulaConsent`
per category: dark mode and the recently viewed and compared lists are `preferences`, and stay in memory until
the visitor allows that category.

### Not legal advice

This module is a tool, not legal advice. Whether and how a shop must ask for consent depends on
the shop, its markets and the services it loads. Have your own legal adviser review the wording,
the categories and your cookie policy before you go live.

See `docs/guide.md` for settings, Consent Mode and the CSP hosts.

## Third-party software

This module ships no third-party code, fonts, icons or images. At runtime it needs only Magento and Nebula packages (see `composer.json`). The committed storefront script `view/frontend/web/js/module.js` is built from this repository's own TypeScript; its npm `devDependencies` (esbuild, TypeScript, Vite, Vitest, jsdom) are build and test tools, and none of their code ends up in that file. The Composer projects under `dev-tools/` are development tools as well.

## License

Free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses. Copyright (c) 2026 Qoliber and Siteation. See [LICENSE](LICENSE).
