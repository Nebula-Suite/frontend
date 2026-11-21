# Nebula Reviews

Product reviews for Nebula NFT storefronts, built on Magento's own `review` tables so NFT, Nebula
Admin and the rich snippets module keep working. Standalone: no Nebula Pro dependency. Plan and
owner decisions: Nebula-Suite/module-nebula-rich-snippets#36; phase 1: Nebula-Suite/module-nebula-reviews#1.

## What it adds

| Feature | How |
|---|---|
| Reviews on a variant show on the parent | `Observer\ParentRule` on `review_save_before` swaps a child product id for its configurable parent before Magento stores the review. Runs in every area, so imports and API saves follow it. |
| Verified buyer | `Observer\FlagVerifiedBuyer` on `review_save_after` looks up a processing or complete order (the only states that count; pending, held, canceled and closed orders do not) by the review's customer for the product or any of its variants, and writes `nebula_review.is_verified` and `order_id`. Saved again, it re-checks. |
| Login required | Enforced in code, whatever `catalog/review/allow_guest` says. `Plugin\LoginRequired` makes `Magento\Review\Helper\Data::getIsGuestAllowToWrite()` always false, which Magento reads in the form template (sign in link instead of the form), the review controller (a guest post goes to the login page unsaved) and the GraphQL `createProductReview` resolver (a guest gets an authorization error). `Observer\RejectGuestReview` on `review_save_before` (frontend and graphql areas only) refuses any review without a customer, as the backstop for save paths that skip Magento's check. `etc/config.xml` also defaults `allow_guest` to 0 so the admin setting matches. |
| Verified badge | In the NFT product page review list, a shop colour pill marks verified reviews. Only themes with the NFT theme in their parent chain get it (`ViewModel\VerifiedBadge::isSupportedTheme()`); any other theme keeps its own review list. `etc/di.xml` also tells Nebula Layout Strip to leave this module's `catalog_product_view.xml` alone, which is inert without that package. |
| Shop reply | `Observer\SaveShopReply` (adminhtml only) stores `shop_reply` from the admin review form in `nebula_review`. The NFT review list shows it under the review. |
| Moderation in Nebula Admin | Overlays on Nebula Admin's `review_product` grid and `review_product_edit` form (`view/adminhtml`, needs `Nebula_Theme`). The grid gets Rating (1 to 5 stars, from the average vote) and Verified columns with filters, and Approve and Reject mass actions that post to Magento's own `review/product/massUpdateStatus`, so the `Magento_Review::reviews_all` resource gates them. `Plugin\Admin\ModerationColumns` joins `nebula_review` and the vote average from `addStoreData()` and answers the two filters. The edit form gets a Shop Reply field (`Plugin\Admin\ShopReplyFormData` loads it, `Observer\SaveShopReply` saves it). Status filter and the status update mass action are Nebula Admin's own. |
| Review data for other modules | `Api\ProductReviewsInterface::getApproved()` returns a product's approved reviews with the author display name and `verified`. The author is the nickname, or "Name at Company" for a review by a B2B company member. Other modules read reviews through this interface, never through `nebula_review`. |
| Name at Company (B2B) | With Nebula B2B Core installed, `Model\CompanyReviewRule` looks up the active company of the customer writing a new product review. If that company already has a review for the product (or its parent), in any status (stored on a review, or written by anyone who is a member now), the review is refused with a message naming the company. The storefront form checks it before posting (`Plugin\Storefront\CompanyReviewMessage`, since Magento's controller hides save errors behind a generic message); `Observer\CompanyRule` on `review_save_before` (frontend and graphql areas, after the parent rule) is the backstop, and GraphQL shows its message. Otherwise `Observer\SaveCompany` stores `company_id`, `company_name` (null for a company without a name) and `company_product_id` in `nebula_review` once, at submit, and the unique key on company and product refuses a parallel second submit with the same message, so a later rename of the company never rewrites old reviews. The author then reads "Name at Company" (`Model\AuthorName`, the "at" phrase translated per store view) in the NFT review list, `Api\ProductReviewsInterface` (and so the JSON-LD `author`) and a Company column with filter on the admin review grid. Admin edits and imports are never refused. Without B2B Core every author is the nickname. |
| Review request email | A shipment queues one `nebula_review_request` row per order (`Observer\QueueReviewRequest` on `sales_order_shipment_save_after`), due at the first shipment's creation time plus **Days After First Shipment** (default 7). Later shipments change nothing. Cron `nebula_reviews_send_requests` (every 15 minutes, 100 per run) mails one email per recipient with one link per product, a variant linked to its parent. Statuses: pending, sent, skipped (with the reason), failed (with the error). `ResourceModel\RequestQueue::resend()` puts rows back as pending, due now. |
| Request skip rules | No email while **Customers Agreed to Review Request Emails** is No; none for canceled, fully refunded or guest orders (only signed in customers may review); products the buyer already reviewed, in any status, are left out, and with Nebula B2B Core installed so are products anyone at the buyer's company reviewed. No products left means skipped. |
| Request queue grid | **Marketing > User Content > Review Requests** (`nebula_reviews/request/index`), a Nebula Admin grid over `nebula_review_request` with the order number, status, store view, due and sent dates, recipients and reason, each filterable. **Send Again** puts the selected rows back as pending, due now, so the next cron run sends them; opted out addresses still get nothing. Resource `Nebula_Reviews::requests`. Needs nebula/admin (`Nebula_Grid`): without it the menu entry is hidden and the page answers 404. |
| Request recipients | The buyer and, for a B2B order, each active company admin, one email per distinct address. B2B Core is read from its tables when present (it has no public API for admins or members); without it every order is a consumer order. |
| Opt out | Each email carries a signed link (`nebula_reviews/request/optout`, HMAC of the address under the install's crypt key). The address goes into `nebula_review_optout` and gets no further requests. |
| Request template | `nebula_reviews_request_template` (`view/frontend/email/review_request.html`), a plain Magento email template, so the email template editor and block builder can edit it and a store view can pick its own copy under **Stores > Configuration > Catalog > Reviews**. Texts are translated for en_GB, nl_NL, de_DE and fr_FR. |
| Google Customer Reviews | **Stores > Configuration > Catalog > Reviews > Google Customer Reviews**, per store view: on or off, Merchant Center ID, survey language (default: the store locale mapped to a code Google supports), opt-in position and the estimated delivery date as a number of days after the order (default 5). On the checkout success page `ViewModel\GoogleCustomerReviews` puts the order number, email, delivery country (shipping, or billing for an order without shipping) and that date in a JSON island, and `js/gcr-optin.js` loads Google's `platform.js` and renders the opt-in. Nothing renders without a Merchant Center ID, an email or a country. Product GTINs are not sent (optional for Google, and there is no GTIN attribute to read). |
| Consent for the Google survey | Soft dependency on nebula/magento2-cookie-consent. While that module is installed and enabled for the store view, the script tag is written inert (`data-nebula-consent="marketing"`) and the consent script activates it once Marketing is granted, also on a later choice without a reload. Without the consent module, or with it switched off, the script loads at once. Hosts for `apis.google.com`, `www.gstatic.com` and `www.google.com` are in `etc/csp_whitelist.xml`. |
| No seller rating in product data | The Google seller rating is about the shop, not the product. It is never added to Product JSON-LD, and neither this module nor the bridge reads it. |
| Review photos | Off by default. **Stores > Configuration > Catalog > Reviews > Review Photos**, per store view: on or off, photos per review (default 3, at most 10), largest photo in MB (default 5, at most 20) and the text under the field (empty keeps the built in text on approval, consent and removed location data). The NFT review form then posts as multipart with a `nebula_review_photos[]` file field; `js/review-photo-field.js` checks count and size in the browser so the customer keeps what they typed. On the server `Plugin\Storefront\PhotoUploadCheck` refuses the whole post with one message per bad file before Magento saves the review, and a review without photos posts as before. `Model\Photo\Validator` judges the content, never the name or the browser's type: JPEG, PNG or WebP by `getimagesize()`, at least 200 pixels per side, at most 40 megapixels. `Observer\SavePhotos` on `review_save_after` (frontend only) then has `Model\Photo\Processor` (GD) turn each photo upright from its EXIF orientation and write it again as a JPEG of at most 1600 pixels plus a 480 pixel thumbnail, which drops all EXIF, GPS and other metadata. Files are stored in `var/nebula_reviews/photos/<ab>/<token>-{full,thumb}.jpg` under a random 32 character token, rows in `nebula_review_photo` (deleted with the review). |
| Photos on the product page | `nebula_reviews/photo/view/photo/<token>/size/{thumb,full}` serves a photo only while its review is Approved, visible in the store view and the photo is not rejected; anything else is an empty 404, so a pending or rejected photo cannot be fetched by URL. The NFT review list shows the thumbnails as links (they open without JavaScript), and `js/review-photos.js` opens them in one native `<dialog>` with previous and next buttons, arrow keys, Escape and backdrop to close, and focus back on the thumbnail. |
| Photo moderation | The admin review form (Nebula Admin) gets a Photos card with every photo of the review, pending and rejected ones included, through `nebula_reviews/photo/preview` (resource `Magento_Review::reviews_all`). **Reject this photo** hides one photo and keeps the review; untick it to show it again. `Observer\SavePhotoModeration` saves the ticks; a mass status update leaves them alone. Deleting a review deletes its files (`Observer\DeletePhotoFiles`). |
| Rich snippets (opt-in bridge) | The separate package `nebula/module-reviews-rich-snippets-bridge` in `packages/` feeds the Product JSON-LD reviews of nebula/module-rich-snippets through `Api\ProductReviewsInterface`. See below. |

Photos live in `var/` of the server that took the upload. A shop on several web servers needs `var/nebula_reviews` on shared storage, or uploads and views land on different disks. PHP's own `upload_max_filesize` and `post_max_size` must be at least the photo limit times the photo count; a file over them reads as too large.

Core tables are never changed. A review without a `nebula_review` row is unverified, has no reply and no company.

## Install

Add the repository as a composer path repository, `composer require nebula/module-reviews:@dev`, then
`bin/magento setup:upgrade`.

This module stands alone. It has no sequence on, and no composer requirement for, Nebula Rich
Snippets or Nebula Pro, and it installs, upgrades and compiles without them.

### Rich snippets bridge

Nebula Rich Snippets (`nebula/module-rich-snippets`) prints Product reviews in the JSON-LD through
its `ReviewSourceInterface`. To have it read reviews through Nebula Reviews (and so print the author
display name, "Name at Company" for B2B authors), install the bridge as well:

```
composer require nebula/module-reviews-rich-snippets-bridge:@dev
bin/magento setup:upgrade
```

With a path repository, add a second path entry for
`packages/module-nebula-reviews-rich-snippets-bridge` in this repository.

Why a bridge and not a soft dependency: the class that answers the rich snippets seam has to
implement that module's interface. Inside this module that class would break `setup:di:compile` on
every shop without rich snippets. A soft `<sequence>` does not help. The bridge requires both
packages, so it only ever lands where both are installed. This is the same shape as
`nebula/module-sitemap-robots-pro-bridge`. Each module keeps its own seam: Rich Snippets owns
`ReviewSourceInterface`, Reviews owns `ProductReviewsInterface`, and the bridge is about 40 lines
that join them.

Rich Snippets' review shape has no verified field, and neither does Schema.org `Review`, so the
bridge does not pass the verified flag on. The flag is for the storefront review list.

## Test

- Unit, no Magento install needed (what CI runs): `composer install -d dev-tools/unit --no-plugins --no-scripts`, then `dev-tools/unit/vendor/bin/phpunit`. The harness pulls only the Magento packages the tests touch from the public Mage-OS mirror. From a Magento root: `vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist <path>/code/Nebula/Reviews/Test/Unit`. The bridge has its own tests under `packages/module-nebula-reviews-rich-snippets-bridge/code/Nebula/ReviewsRichSnippetsBridge/Test/Unit`; they need rich snippets installed.
- Manual: as a logged-in customer with a completed order for a variant, post a review on the parent page; the review is stored on the parent, `nebula_review.is_verified` is 1. As a guest, the form shows a sign in link, also with `allow_guest` set to 1 in the admin, and a GraphQL `createProductReview` without a customer token is refused.

## Extend

The parent rule and the order lookup are plain services (`Model\ParentProduct`, `Model\VerifiedBuyer`); prefer your own in `di.xml` to change which orders count. To change what other modules see, prefer your own `Api\ProductReviewsInterface`. To feed another consumer, such as a feed or an API, write a small bridge that reads that interface, like the rich snippets one.
