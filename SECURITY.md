# Security Policy

## Supported versions

The latest released version of Nebula Reviews receives security fixes.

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

This policy covers the `nebula/module-reviews` module. Issues in Magento itself, in
third party dependencies, or in unrelated Nebula modules should be reported to their respective
maintainers.

Reports about this module are especially welcome in these areas:

- `Observer\ParentRule`: a crafted review post that stores a review on a product other than the
  one the visitor reviewed,
- `Model\VerifiedBuyer`: any path that marks a review verified without an order by that customer,
- `Observer\SaveShopReply`: the reply is admin-only; any frontend path that writes it,
- guest posting: `catalog/review/allow_guest` defaults to 0 here and Magento rejects guest posts.
