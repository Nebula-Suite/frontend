# Changelog

## Unreleased

### Added

- Module `Nebula_Reviews` on Magento's own review tables, with its own `nebula_review` table keyed on `review_id`.
- Parent rule: a review on a configurable's variant is stored on the parent (`review_save_before`, every area).
- Verified buyer flag: set after save when the author has a processing or complete order for the product or one of its variants. Only these two states count, on purpose: pending, held, canceled and closed (refunded) orders do not verify a buyer. This is narrower than the earlier draft in Nebula-Suite/module-nebula-reviews#5, which counted every order that was not canceled.
- Login required, enforced in code whatever `catalog/review/allow_guest` says: the review helper always answers "no guests" (form, controller, GraphQL), and a review without a customer is refused on save in the frontend and graphql areas.
- Shop reply storage, saved from the admin review form (`shop_reply`, adminhtml only).
- `Api\ProductReviewsInterface`: approved reviews with the author display name (the nickname; "Name at Company" is phase 3) and `verified`, the seam for other modules.
- Opt-in package `nebula/module-reviews-rich-snippets-bridge` (`packages/`): nebula/module-rich-snippets reads its Product JSON-LD reviews through Nebula Reviews. Nebula Reviews itself does not depend on rich snippets.
- Verified buyer badge in the NFT product page review list (shop colour pill, AA contrast in light and dark). Themes other than NFT keep their own list. Skins restyle it through `--nebula-review-verified-*`.
- A review's star votes follow the review to the parent, so a variant review counts in the parent's rating summary.
- Moderation in Nebula Admin: Rating and Verified columns and filters on the review grid, Approve and Reject mass actions, and a Shop Reply field on the review edit screen (overlays on `review_product` and `review_product_edit`).
- Unit tests for the parent rule, verified buyer, shop reply storage and login required, run in CI without a Magento install (`dev-tools/unit`, public Mage-OS mirror).
