---
title: Storefront for developers
description: "Reading order and scope for the Nebula Storefront developer documentation."
edition: free
related:
  - /developer/install/
  - /storefront/developer/getting-started/installation/
  - /storefront/developer/architecture/overview/
  - /storefront/developer/getting-started/troubleshooting/
---

## Start here

1. **[Installation](/storefront/developer/getting-started/installation/)**, requirements, the install command, and what happens after.
2. **[The stack](/storefront/developer/getting-started/stack/)**, the eight packages and which one owns what.
3. **[Architecture](/storefront/developer/architecture/overview/)**, how a page is composed, and why there is no parent theme.
4. **[Known limitations](/storefront/developer/getting-started/limitations/)**, what this release does not do. Read it before you
   commit to the stack.

## Then, by task

- **Changing how it looks** → [Theming, tokens, variants & skins](/storefront/developer/architecture/theming/), with the [manifest reference](/storefront/developer/architecture/manifest-reference/) and the configuration paths
- **Using your own CSS, or knowing how far that goes** → [Bring your own CSS](/storefront/developer/extending/bring-your-own-css/)
- **Adding a skin, a variant or a child theme** → [Child theme, skins and variants](/storefront/developer/extending/child-theme/)
- **Something looks wrong after an install or upgrade** → [Troubleshooting](/storefront/developer/getting-started/troubleshooting/)
- **Changing assets or the build** → [Build & assets](/storefront/developer/architecture/build-assets/)
- **Writing JavaScript** → [Security & CSP](/storefront/developer/operations/security-csp/). The storefront runs under a strict,
  enforced `script-src`; this page is not optional reading if you intend to add script.
- **Back and Forward feel slow, or show stale state** → [Back/forward cache](/storefront/developer/operations/bfcache/)
- **Running the gates** → [Testing & CI](/storefront/developer/operations/testing-ci/)
- **Day-to-day habits** → [Workflow](/storefront/developer/getting-started/workflow/)
- **Wiring a development checkout** → [Development checkout](/storefront/developer/getting-started/development-checkout/)
- **What is built today** → [Current state](/storefront/developer/architecture/current-state/)

## Scope

These docs are a compact reference, not a development archive. The stack is developed in a single
repository, `Nebula-Suite/frontend`, and each package is published from it to its own Composer
package. Package-level detail that does not belong here lives in each package's `README.md` and
`CHANGELOG.md`.
