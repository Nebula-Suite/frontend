# Changelog

All notable changes to this package are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and
this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- Cookie settings switches showed a second dark thumb on the Nebula storefront (the base layer draws its own `::after` thumb on `role="switch"`). The module now removes it and sizes the switch to 44x24.

## [1.0.0] - 2026-12-13

First release. It requires `nebula/magento2-storefront-core` and `nebula/magento2-theme-storefront` `^1.0 || ^2.0`.

### Added

- Policy text history: table `nebula_consent_policy` keeps every published version of a store view's banner texts, categories and cookie list, so a consent log row's policy version resolves to the text the visitor saw. **Customers > Consent Policy History** (Nebula grid, ACL `Nebula_CookieConsent::policy`) lists them, and its **Publish Changed Texts** button (ACL `Nebula_CookieConsent::policy_publish`) records changed store views and raises their policy version, which asks their visitors again. Labels in seven locales, draft translations pending the legal review. Closes #11.
- Cookie scanner with a review queue. Browsers report cookie names the store's cookie list does not declare (names only, never values or anything about the visitor) to `nebula_consent/scanner/report`, and Stores > Unknown Cookies (a Nebula grid, ACL `Nebula_CookieConsent::config`) adds them to the cookie list under a category or ignores them. A shop with no declared list starts from the shipped known cookies on its first classification. On by default under Cookie Scanner > Report Unknown Cookies. Ported from Pro. Nebula-Suite/module-nebula-cookie-consent#15.
- Shipped list of known cookies (Magento core, Nebula consent, Google Analytics 4, Google Ads, Meta, Microsoft Advertising, Microsoft Clarity, Hotjar) with provider, lifetime and purpose in seven locales. The dialog shows it when no `cookies/list` is declared. Draft texts, pending the legal review. Nebula-Suite/module-nebula-cookie-consent#17.
- Microsoft Clarity consent signal: `clarity('consentv2', ...)` with `ad_Storage` and `analytics_Storage` on the denied default, on accept and on reject. Closes #18.
- Geo rules. "Consent Regions" (formerly "Denied-by-default Regions") now also decides who sees the banner and accepts the names `EEA`, `EU` and `UK` next to ISO codes (`CH`, `US-CA`). The country comes from a CDN request header (settings Country Header and Region Header, Cloudflare defaults), never from a GeoIP database. A visitor outside the regions gets no banner, everything allowed, nothing stored or logged; an unknown country or a failed check is asked. New endpoint `GET nebula_consent/geo/scope` (`no-store, private`), so cached pages stay identical for everyone. New setting "Honour Global Privacy Control": a browser sending GPC never gets marketing allowed. Closes #14.

### Changed

- `ViewModel\Consent` takes `KnownCookies` as a required constructor argument (DI injects it) instead of a `new KnownCookies()` default, which broke `setup:di:compile`. Run `setup:di:compile` on installs that compile. Closes #39.
- Policy history: the Publish button shows only for roles with `Nebula_CookieConsent::policy_publish`, the history row and the policy version setting are saved in one transaction (a failure leaves neither), and the labels of the log and history grids are translated in seven locales (Dutch reviewed, the others draft pending the legal review). Closes #35.

- The consent lifetime defaults to 180 days (was 365). The lifetime is checked against the answer's age on every page, so visitors whose answer is 181 to 365 days old are asked again once; the log retention stays 365 days. Nebula-Suite/module-nebula-cookie-consent#6.
- The preferences dialog is the native `<dialog>` again, with no Alpine in the module templates: `banner.ts` calls `showModal()`, closes on the close button, a backdrop click and a saved choice, and leaves Escape to the browser. The `nebula-consent-open` event and the `x-htmldialog` and `nftDialog` attributes are gone. The package still requires `nebula/magento2-theme-storefront`, which loads `module.js`.
- The config and tags payloads sit in two `<script type="application/json">` blocks (`data-nebula-consent-config`, `data-nebula-consent-tags`) inside the consent root instead of `data-config` / `data-tags` attributes. About a third smaller, readable in devtools, no CSP hash needed. Encoded with `JSON_HEX_TAG|JSON_HEX_AMP`. The script still reads the attributes for one release, for themes that override `consent.phtml`.

### Fixed

- Consent dialog fit (Nebula-Suite/module-nebula-cookie-consent#48): the switch thumb is drawn as a background image on the input, so it no longer overshoots the track in Chromium, and the disabled "Always on" switch is no longer faded. The cookie table stacks as labelled rows below 40rem instead of scrolling the dialog sideways. The re-open button is a round icon button with the text as its accessible name.

### Added

- Nebula Admin screens for the banner texts (Stores > Cookie Consent Texts) and the cookie list (Stores > Cookie Consent Cookies), each edited per store view with a store switcher; a store view can inherit the Default Values list. Own route `nebula_cookieconsent` and ACL `Nebula_CookieConsent::config`, so they coexist with the Pro screens. They show only where Nebula Admin (`nebula/admin`) runs. Labels in seven locales; Dutch is reviewed, the others are draft translations pending the legal review. Nebula-Suite/module-nebula-cookie-consent#10.
- A `cookie-list` Nebula CMS block editor component (`view/adminhtml/component/cookie_list.json`) for the privacy page: every declared cookie per category, with an optional heading. It reads `ViewModel\Consent::getCookies()`, so a shipped fallback list (cc#17) shows too. Closes #16.
- Banner layouts per store view: bar (full width), box (centred card) and corner (compact card), with a position (top or bottom edge, or a start or end side). Set under **Stores > Configuration > Nebula > Cookie Consent > Banner** (`nebula_cookie_consent/banner/layout`, `banner/position`; defaults bar and bottom, so nothing changes on update). The layout is `data-layout` and `data-position` on the banner and plain CSS in `module.css`, with colours from the theme tokens only (light and dark come from the skin) and no colour pickers. No script change.
- Declined cookies are removed: the first-party cookies of a declined category (declared `cookies/list`, else the shipped known cookies) are expired after a save and on every page view (`src/cleanup.ts`). The config island carries the names as `cookies`. Third-party cookies are out of reach. Nebula-Suite/module-nebula-cookie-consent#19.
- Consent log audit fields: `Api\Log\AuditFieldInterface`, registered in the `auditFields` argument of `Model\Log\Payload`, lets another module add a column and one optional body key. Fields that name personal data or overwrite a core column are refused, and undeclared keys still answer 400. The island's `logKeys` tells the script which keys to send, and `nebula-consent-change` now carries `source` (`accept_all`, `reject_all`, `custom`). Free registers none.
- A `mode` object in the `data-tags` island (`advanced`, `urlPassthrough`, `denied`) that the Pro edition fills: advanced Consent Mode (tags load denied before consent), `url_passthrough`, and `ad_user_data` / `ad_personalization` held at denied. Free never sets it, so basic mode is unchanged.
- Texts and cookie list per store view: `Config::getText()` reads `nebula_cookie_consent/texts/*` (`notice`, `dialog_intro`, `<category>_title`, `<category>_description`) and `Config::getCookieList()` reads the JSON in `nebula_cookie_consent/cookies/list`. The view model exposes them and falls back to the translated defaults. The dialog lists declared cookies per category.
- Banner, preferences dialog and re-open button (F3): Accept all, Reject all and Customize at equal
  prominence, a native `<dialog>` with `role=switch` toggles, plain token CSS in `module.css`,
  strings in seven locales (de, en, es, fr, it, nl, pl). The markup is static per store view,
  so full page cache is safe.
- Consent log: table `nebula_consent_log` (random consent id, granted categories, schema and
  policy version, store view, time; no IP or other visitor identifier), a same-origin JSON record
  endpoint with a rate limit, a daily retention cron with configurable days, and a read-only
  Nebula grid under Customers > Consent Log with its own ACL resource.
- Package skeleton for `nebula/magento2-cookie-consent` (off by default): system config
  (enable, privacy URL, policy version, lifetime), a view model feeding a data island, and a
  probe block that survives the layout strip.
- Consent state script (`view/frontend/web/js/module.js`, built from TypeScript and committed):
  the `nebula_consent` cookie (schema and policy version, timestamp, consent id, categories),
  the `consent-mode` localStorage mirror with the seven Google signals, Magento's
  `user_allowed_save_cookie` merged per website id, and a re-prompt when the policy version
  changes or the lifetime runs out. Corrupt or old storage falls back to denied.
- Consent Mode v2 (basic): `gtag('consent','default')` with all seven signals denied, `wait_for_update`
  500 and `ads_data_redaction` goes first, a stored choice is applied with `update` before any tag, and
  every save sends `update` (`ad_user_data` and `ad_personalization` follow Marketing), the Microsoft
  UET `window.uetq` consent default and update, and a `consent_update` dataLayer event for GTM.
  New optional setting "Denied-by-default Regions". Magento_GoogleGtag's Analytics and Ads tags are
  silenced server-side while the module is enabled and loaded by the script after consent instead
  (Analytics on Statistics, Ads on Marketing), purchase and conversion events included. The advanced
  switch and `url_passthrough` stay in Pro.
- Script gating registry (decision 6): any module registers a script by category, `src` (https URL
  or `Vendor_Module::path`) and allowed attributes through `Model\GatedScripts` in its own
  `di.xml`. Rendered as inert `<script type="text/plain">` before `</body>`, activated once by the
  consent script when its category is granted, also on a later grant without a reload. Hosts go
  in the registering module's `etc/csp_whitelist.xml`; inline bodies are refused.
