# Nebula Cookie Consent
![Nebula Theme](https://img.shields.io/badge/Nebula-Theme-0E6B68) ![Free](https://img.shields.io/badge/Edition-Free-1C6B45)

Cookie consent for the Nebula NFT storefront. Off by default: installing it changes nothing until a
merchant enables it. This package is a tool for collecting consent; it is not legal advice.

This is the package skeleton (Siteation/nebula-frontend#947): configuration, a view model and a probe
block. The banner, categories, consent log and script gating follow in later issues of
Siteation/nebula-frontend#946.

## Install

```bash
composer require nebula/magento2-cookie-consent
bin/magento setup:upgrade
```

Configure under **Stores > Configuration > Nebula > Cookie Consent** (`nebula_cookie_consent/general/*`):
enable, privacy policy URL, policy version (raise it to ask everyone again) and consent lifetime in days.

## How it works

The module block is kept through the NFT layout strip by name (`etc/di.xml`), and its stylesheet is plain
token CSS at `view/frontend/web/css/module.css`. No inline script or style: configuration reaches the
browser as a data attribute.
