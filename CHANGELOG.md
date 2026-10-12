# Changelog

All notable changes to this package are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and
this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Versions move in **lockstep** across every package in the NFT stack. See
`okf/decisions/versioning.md` in the monorepo.

## [Unreleased]

### Added

- Package skeleton for `nebula/magento2-cookie-consent` (off by default): system config
  (enable, privacy URL, policy version, lifetime), a view model feeding a data island, and a
  probe block that survives the layout strip. Siteation/nebula-frontend#947.
- Consent state script (`view/frontend/web/js/module.js`, built from TypeScript and committed):
  the `nebula_consent` cookie (schema and policy version, timestamp, consent id, categories),
  the `consent-mode` localStorage mirror with the seven Google signals, Magento's
  `user_allowed_save_cookie` merged per website id, and a re-prompt when the policy version
  changes or the lifetime runs out. Corrupt or old storage falls back to denied.
  Siteation/nebula-frontend#948.
