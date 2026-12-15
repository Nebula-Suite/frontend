# Changelog

All notable changes to this package are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Versions move in **lockstep** across every package in the NFT stack.

## [Unreleased]

## [1.3.0] - 2026-12-13

### Changed

- Version moves with the rest of the storefront stack. No code change.

## [1.2.0]

No changes in this package. The version moves in lockstep with the stack.

## [1.0.0]

### Fixed

- **Inline style and script hashes survive a full page cache hit.** `DynamicCollector` is per request
  and a hit never renders the template, so the page's hashes were missing from the CSP header on every
  hit after the first and a strict policy blocked the inline `<style>` or `<script>`. `Plugin\PageCachePolicies`
  stores the page's dynamic policies with its own full page cache entry (built-in cache) and replays
  them on a hit. Scoped to that entry, so another page never carries them and the entry's tags and
  lifetime invalidate them.
- **`ViewModel/InlineScript` no longer drops attributes, or the rest of the buffer.** The attribute
  parser matched double-quoted assignments only: `type='module'` produced nothing, `type=module`
  produced nothing, and `type="module" defer` lost the `defer`. A module re-emitted as a classic
  script fails on its first `import`, and nothing reports it because the CSP hash covers the body
  rather than the tag. All three quoting forms and boolean attributes are now recognised, values are
  decoded once so they are not escaped twice, and a repeated name keeps the first occurrence as a
  browser would.
- **More than one script element is defined behaviour.** `preg_match` found the first and the return
  value was that element alone, so a second script, or any markup beside one, was deleted from the
  page. Every script element in the buffer is now hashed and re-emitted in place and everything
  around them is passed through untouched.

### Added

- **`begin(array $attributes = [])`.** Declared attributes replace parsing entirely, which is the
  supported route for a script whose `type` decides whether it runs at all. Markup is the one input
  this class does not control, so anything that matters should not be read back out of it.
- **A unit suite for the package**, which had none. Twelve of its nineteen cases fail against the
  previous parser.

First release. Reusable strict-CSP tooling for Magento 2: an FPC-safe inline-script hashing view model and a
strict-CSP template auditor.

This package requires **no other Siteation package**, it is usable on any Magento 2 project pursuing a
strict Content Security Policy.

### Added

- **`ViewModel/InlineScript`, an FPC-safe inline `<script>` wrapper.** `begin()` opens an output buffer;
  `end()` captures the tag, registers its **sha256 content hash** with Magento's `DynamicCollector`, and
  re-emits the tag with its attributes preserved. Template authors write a normal, syntax-highlighted
  `<script>` block instead of passing JavaScript to `$secureRenderer->renderTag()` as a PHP string.

  **The bug this exists to solve:** Magento allows inline `<script>` by a per-request **nonce**, and nonces
  are stripped from full-page cache. A cached page carries a baked-in nonce that no longer matches the
  response header, so the script is blocked under an enforced policy. (Magento already uses a *hash* for
  inline `<style>`, which is why styles were FPC-safe and scripts were not.) Taking the hash path for
  scripts makes the allowance content-derived and deterministic, so it survives full-page cache and Varnish.

- **`bin/magento nebula:nft:csp-audit`, a static CSP-compatibility auditor** for Alpine and Magento
  `.phtml`. It reports only what genuinely breaks under the `@alpinejs/csp` build or an inline-free policy,
  across eight categories, each with a fix hint: `x-data` with arguments or an inline object; `x-html`; any
  Alpine expression on `<iframe>` or `<script>`; an inline `<script>` not routed through the wrapper; native
  `on*=` handlers and `javascript:` URLs; plus two advisory `style-src` categories (inline `<style>` tags,
  dynamic `style=""` attributes). Options: an optional path argument, `--strict` (non-zero exit, for CI) and
  `--by-file`.

  It deliberately does **not** flag compound expressions. `@alpinejs/csp` 3.15 supports the full expression
  grammar, including ternaries, operators, method calls with arguments, and member and bracket access.

- Repository hygiene files (README, CHANGELOG, `.editorconfig`, `.gitignore`, LICENSE, SECURITY.md).

### Development

- PHPStan **level 6 with no baseline**, via `composer analyse`, with a portable bootstrap that resolves
  either a standalone `vendor/` or a host Magento application root.
- CI resolves dependencies from the **public Mage-OS mirror**, so no Marketplace credentials are needed.

[Unreleased]: https://github.com/Nebula-Suite/nebula-frontend/commits/main
