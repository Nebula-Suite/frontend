# Cookie Consent guide

Nebula Cookie Consent (`nebula/magento2-cookie-consent`, free) asks visitors for consent, keeps
the answer, tells Google and Microsoft tags about it and holds scripts back until the matching
category is granted.

> **Not legal advice.** This module is a tool for collecting consent. Whether and how your shop
> must ask depends on the shop, its markets and the services it loads. Have your own legal adviser
> review the wording, the categories and your cookie policy before you go live. The same note sits
> under **Enabled** in the admin configuration.

## Settings

**Stores > Configuration > Nebula > Cookie Consent** (`nebula_cookie_consent/*`).

| Group / field | What it does |
| --- | --- |
| General > Enabled | Off by default |
| General > Privacy Policy URL | Linked from the banner |
| General > Policy Version | Raise it after a material change to ask every visitor again |
| General > Consent Lifetime (days) | How long a stored choice is honoured |
| Consent Mode > Consent Regions | Where consent is asked: ISO 3166 codes and the names `EEA`, `EU`, `UK` (`EEA, UK, CH, US-CA`). Empty asks everywhere |
| Consent Mode > Country Header, Region Header | Request headers your CDN sets with the visitor's country and state. Defaults `CF-IPCountry` and `CF-Region-Code` (Cloudflare, with "Add visitor location headers" on) |
| Consent Mode > Honour Global Privacy Control | Marketing stays denied for a browser that sends the GPC signal |

## Consent Mode

Basic Consent Mode v2: before the tags load, `gtag('consent', 'default', ...)` denies all seven
signals, then `update` follows the stored choice. A save also pushes `consent_update` to
`dataLayer` and sets `ad_storage` on `window.uetq` for Microsoft UET. Microsoft Clarity gets a `consentv2` call with `ad_Storage` and `analytics_Storage` at the same moments. The advanced switch is Pro.
UET itself is not loaded here: add your UET tag in GTM and let it read the consent state.

## Gating scripts from another module

Register the script in your module's `etc/frontend/di.xml` on `Nebula\CookieConsent\Model\GatedScripts`
(`category` is `preferences`, `statistics` or `marketing`; `src` is an `https://` URL or a static
asset id). It renders as an inert `text/plain` tag and becomes a real script once the category is
granted. Full example and attributes: README, "Script gating".

## Content Security Policy

The module uses no inline script, no inline style and needs no `unsafe-inline` or `unsafe-eval`.
`etc/csp_whitelist.xml` allows the fixed Google hosts gtag pings after consent
(`www.google.com`, `ad.doubleclick.net`, `googleads.g.doubleclick.net`) under `connect-src` and
`img-src`. Country domains such as `www.google.de` differ per shop: add the ones your report-only
CSP log shows to the shop's own whitelist. Hosts of gated scripts belong in the registering
module's whitelist.

## Geo rules and cached pages

With Consent Regions filled, a visitor without a current answer is checked once through `GET nebula_consent/geo/scope`, which reads the country header and answers `{"applies": true|false}` with `Cache-Control: no-store, private`. The page itself never contains the country, so full page cache, Varnish and the CDN keep serving one identical page to everyone. The banner waits (`<html data-nebula-consent="pending">`) until the answer arrives. Inside the regions, an unknown country or a failed check, the banner opens as usual. Outside them nothing is asked, stored or logged and every category is allowed (marketing stays denied under GPC).

Your CDN must send the header to the origin, and the origin must not be reachable around it: a visitor who reaches the origin directly can send any country and only downgrades their own banner. Google tags use the same list as Consent Mode `region`, so Google also keeps its denied default only in those regions.
