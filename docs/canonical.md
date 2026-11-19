# Canonical manager

Every page prints exactly one `<link rel="canonical">`. `Nebula\Seo\Canonical\Model\CanonicalManager`
collects candidates, picks one and writes it as a PageConfig remote asset before the head assets
print.

## Providers

Built in providers (product, category, CMS page and home) propose a URL for their page type.
Category pages beyond the first carry `?p=N`. To cover another page type, implement
`Nebula\Seo\Canonical\Api\CanonicalProviderInterface` and register it in the `providers` argument
of `CanonicalManager` in `etc/frontend/di.xml`.

## Other modules

A module can call `CanonicalManager::offer($url, $priority)`. A `canonical` asset that any other
module adds to PageConfig (Nebula Canonical and Hreflang in Pro, or core) is turned into a candidate
too, so it can never print a second tag.

## Priorities

The highest priority wins, and the first candidate wins a tie, providers first in their registered
order.

| Constant | Value | Used by |
| -------- | ----- | ------- |
| `CanonicalCandidate::PRIORITY_DEFAULT` | 100 | Built in providers |
| `CanonicalCandidate::PRIORITY_OVERRIDE` | 200 | Modules that know better, such as Pro or a landing page |

## Core flags

Core's own canonical output (`catalog/seo/product_canonical_tag` and `category_canonical_tag`) is
forced off by a plugin on the catalog helpers, so the manager is the only writer. The stored config
values stay untouched.
