# Security Policy

## Reporting a Vulnerability

Please report security vulnerabilities privately by email to **security@siteation.dev**.
Do not open public issues for security reports.

Reports are acknowledged within a few business days.

## Supported Versions

The latest released version is supported.

## Hardening this stack tolerates

**Blocking `/graphql`.** The storefront does not use the endpoint, so blocking it at a WAF, at the web
server, or by disabling the GraphQL modules costs no feature. This is the interim containment published
for CVE-2026-75650 (StyleSmuggler), and it is a supported configuration here rather than a workaround.

If you block it, cover the store-code and `index.php` forms of the route as well as the bare path. A rule
matched against `/graphql` alone misses `/<store>/graphql`, which is a real URL on any store with the code
in the URL.
