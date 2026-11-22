# Changelog

## Unreleased

### Removed

- The opt-in package `nebula/module-reviews-rich-snippets-bridge` (`packages/`). It targeted the archived `nebula/module-rich-snippets` and could not install on a current shop. `nebula/module-seo` ships the replacement, `nebula/module-seo-reviews-bridge`, which feeds the Product JSON-LD reviews, including the "Name at Company" author, through `Api\ProductReviewsInterface`. On a shop that had the old bridge: `composer remove nebula/module-reviews-rich-snippets-bridge`, then `composer require nebula/module-seo-reviews-bridge`. Nebula-Suite/module-nebula-reviews#25.

### Fixed

- Dropped the plain index `nebula_review.NEBULA_REVIEW_COMPANY_ID`, which the unique key on `company_id` and `company_product_id` already covers. When a parallel review submit is refused, only Magento's generic "We can't post your review right now" message is replaced now; other pending messages stay. Nebula-Suite/module-nebula-reviews#21.
- One review per company and product is now also enforced by the database: new nullable column `nebula_review.company_product_id` with a unique key on `company_id` and `company_product_id`, so two members submitting the same product at once cannot both save. The loser gets the same "already reviewed" message on the storefront and in GraphQL. A company id is now stored even when the company has no name. Existing reviews keep `company_product_id` NULL (no backfill), so the upgrade cannot fail on old duplicates. Nebula-Suite/module-nebula-reviews#20.

### Added

- Review photos (phase 5), off by default: customers add JPEG, PNG or WebP photos to a review on the NFT product page, checked on content, turned upright, resized to 1600 and 480 pixels and stripped of all metadata. Photos show only while the review is Approved; an admin can reject a single photo on the review form and keep the review. Store view settings for photos per review, largest photo and the text under the field. New table `nebula_review_photo`, files in `var/nebula_reviews/photos`. Nebula-Suite/module-nebula-reviews#12.
- Review request queue grid under Marketing > User Content > Review Requests (Nebula Admin): order, status, store view, due, sent, recipients and reason with filters, and a Send Again mass action that requeues the selected rows as due now. New ACL resource `Nebula_Reviews::requests`.
- Google Customer Reviews survey opt-in (phase 4): store view settings for Merchant Center ID, survey language, opt-in position and estimated delivery days; the opt-in renders on the checkout success page with order number, email, delivery country and date. With nebula/magento2-cookie-consent on, it waits for Marketing consent. Never in product JSON-LD. CSP whitelist for Google's hosts. Requires `magento/module-checkout`. Nebula-Suite/module-nebula-reviews#11.
- "Name at Company" (phase 3): with Nebula B2B Core installed, a new product review by a company member stores the company id and name in `nebula_review` at submit (never rewritten on a rename), and the author reads "Name at Company" in the NFT review list, `Api\ProductReviewsInterface` (so the JSON-LD `author`) and a new Company column on the admin review grid. One review per company and product, in any status, enforced on save in the frontend and graphql areas. The "at" phrase is translated for en_GB, nl_NL, de_DE and fr_FR. New columns `nebula_review.company_id` and `company_name`.
- Review request email (phase 2): a queue row per order on its first shipment, due after a store view setting (default 7 days); a cron sends one email per recipient with one link per product, a variant linked to its parent. B2B orders also mail each company admin. Skips canceled, fully refunded and guest orders and products already reviewed (by anyone at the company for B2B). Signed opt out link and stored opt out per address. No email without the store view's consent setting. Template editable in the email template editor. New tables `nebula_review_request` and `nebula_review_optout`.
- Module `Nebula_Reviews` on Magento's own review tables, with its own `nebula_review` table keyed on `review_id`.
- Parent rule: a review on a configurable's variant is stored on the parent (`review_save_before`, every area).
- Verified buyer flag: set after save when the author has a processing or complete order for the product or one of its variants. Only these two states count, on purpose: pending, held, canceled and closed (refunded) orders do not verify a buyer. This is narrower than the earlier draft in Nebula-Suite/module-nebula-reviews#5, which counted every order that was not canceled.
- Login required, enforced in code whatever `catalog/review/allow_guest` says: the review helper always answers "no guests" (form, controller, GraphQL), and a review without a customer is refused on save in the frontend and graphql areas.
- Shop reply storage, saved from the admin review form (`shop_reply`, adminhtml only).
- `Api\ProductReviewsInterface`: approved reviews with the author display name (the nickname, or "Name at Company" for a B2B author) and `verified`, the seam for other modules.
- Shop reply shown under the review in the NFT product page list, labelled "Reply from <store name>" (the store information name, else the store view name). Nebula-Suite/module-nebula-reviews#18.
- Verified buyer badge in the NFT product page review list (shop colour pill, AA contrast in light and dark). Themes other than NFT keep their own list. Skins restyle it through `--nebula-review-verified-*`.
- A review's star votes follow the review to the parent, so a variant review counts in the parent's rating summary.
- Moderation in Nebula Admin: Rating and Verified columns and filters on the review grid, Approve and Reject mass actions, and a Shop Reply field on the review edit screen (overlays on `review_product` and `review_product_edit`).
- Unit tests for the parent rule, verified buyer, shop reply storage and login required, run in CI without a Magento install (`dev-tools/unit`, public Mage-OS mirror).
