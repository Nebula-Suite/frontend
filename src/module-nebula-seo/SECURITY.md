# Security Policy

## Supported versions

The latest released version of Nebula SEO receives security fixes.

| Version | Supported |
| ------- | --------- |
| 1.0.x   | Yes       |

## Reporting a vulnerability

Please report security issues privately. Do not open a public GitHub issue, and do not
disclose the issue publicly until a fix has been released.

Email security@qoliber.com with:

- a description of the issue and its impact,
- steps to reproduce or a proof of concept,
- the affected version and environment (Magento and PHP versions),
- any suggested remediation.

We aim to acknowledge a report within five business days and to agree a disclosure timeline
with you. Please allow reasonable time to release a fix before any public disclosure.

## Scope

This policy covers the `nebula/module-seo` package (with `nebula/module-seo-reviews-bridge`). Issues in Magento itself, in
third party dependencies, or in unrelated Nebula modules should be reported to their respective
maintainers.

Reports about this module are especially welcome in these areas:

- `Model\GuestPrice` and `Model\Schema\ProductBuilder`: the page is held in the full page cache, so
  any path that prints a logged-in customer's (Business Central) price would leak it to other visitors,
- `ViewModel\JsonLd` encoding: an attribute value that could close the `<script>` element,
- the admin settings controllers and their ACL resource `Nebula_RichSnippets::config`.
