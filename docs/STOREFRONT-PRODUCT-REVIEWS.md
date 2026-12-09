# Vanthara Verified Purchase Product Comments, Ratings & Reviews

Last verified: 2026-12-08

## 1. Existing Comment Architecture Findings

- Legacy `comments` (`2025_10_07_115600_create_comments_table.php`) and `CommentController` (`GET/POST /api/order-items/{orderItemId}/comments`) implement customer-owned **private order-item discussions** (nested replies, nullable rating).
- Previously, `Product::comments()` (`hasManyThrough` via `order_items`) and `ProductWithCommentResource` exposed raw `$this->comments`, risking exposure of private order discussions and unmoderated notes on public product endpoints.
- **Architectural Resolution**: Reused and extended `comments` additively (`2026_12_08_000002_extend_comments_for_verified_reviews.php`) with strict separation via `is_review` and `moderation_status`:
  - Private order-item conversations written via `CommentController` set `is_review = false`, `moderation_status = 'private'`, `unique_review_order_item_id = null`, and `GET /api/order-items/{orderItemId}/comments` scopes to `is_review = false`.
  - Public product endpoints (`ProductWithCommentResource`, `GET /api/products/{id}/reviews`, `ProductReviewService::summariesForProductIds()`) strictly read `is_review = true AND parent_id IS NULL AND moderation_status = 'published'` and return `'comments' => []` on `ProductWithCommentResource` so private customer discussions never leak publicly.

## 2. Server-Authoritative Review Eligibility Rules

Implemented in `App\Services\Reviews\ProductReviewService` (`evaluateOrderItemEligibility`, `submit`, `forCustomerOrderItem`, `attachReviewStateToOrders`):
An authenticated `Customer` may submit a verified purchase review for `order_item_id` **only when all conditions pass on locked database rows**:
1. Order exists and `orders.customer_id === auth customer_id` (prevents IDOR by rejecting other customers' `order_item_id` with `403`).
2. Order is **not** a zero-charge replacement order (`orders.reference_order_id IS NULL`) — preventing inflated or duplicate ratings on reissued exchanges.
3. Order is **not** rejected, cancelled, expired, failed, or released (`orders.status !== 'rejected'`, `payment_status NOT IN ('cancelled','expired','failed')`, `storefront_checkouts.state !== 'released'`).
4. Order has `status === 'delivered'` **and** recorded delivery evidence in `order_status_logs` (`status = 'delivered'`) or `delivery_followups` (`delivery_status = 'delivered'`).
5. Payment contract holds:
   - Online orders: `payment_status IN ('paid', 'partially_refunded', 'refunded')`.
   - COD orders: `payment_method === 'cod'` with committed checkout (`! $checkout || $checkout->state === 'committed'`) or settled payment status.
6. Product exists in `products`, and optional client `product_id`/`product_ref`/`variant_id` fields match the `order_items` row (`422` otherwise; `product_id` and `variant_id` are always derived server-side).
7. Returns/refunds **after delivery** do not block genuine customer feedback (`is_returned` items remain eligible once delivered).
8. One top-level review per eligible `order_item_id`, enforced both by transactional lookup and the database unique constraint `comments_unique_review_order_item` (`409 Conflict` on duplicate or concurrent attempts).

## 3. Additive Database Schema & Required Migration

- Migration: `database/migrations/2026_12_08_000002_extend_comments_for_verified_reviews.php`
  - **Important**: Not applied to normal local `e-comm` database; pending explicit database cutover approval.
- Added columns on `comments`:
  - `product_id` (nullable FK `products.product_id`, `nullOnDelete`)
  - `variant_id` (nullable FK `product_variants.variant_id`, `nullOnDelete`)
  - `unique_review_order_item_id` (nullable `UNIQUE` — set to `order_item_id` only for top-level `is_review = true` rows, `NULL` for private comments/replies)
  - `is_review` (boolean, default `false`)
  - `title` (`string(120)`, nullable)
  - `fit_feedback` (`string(24)` nullable: `runs_small`, `true_to_size`, `runs_large`)
  - `verified_purchase` (boolean, default `false`)
  - `moderation_status` (`string(24)`, default `'private'`: `private`, `pending`, `published`, `rejected`)
  - `published_at`, `moderated_by`, `moderated_at`, `moderation_reason`, `moderation_history` (JSON)
  - `admin_reply`, `admin_replied_by`, `admin_replied_at`
  - Indexes: `comments_product_published_idx`, `comments_moderation_queue_idx`, `comments_order_item_scope_idx`, `comments_unique_review_order_item`.
- Historical variant options (`purchased_size`, `purchased_colour`, `purchased_sku`) are read strictly from immutable `order_items.variant_snapshot` JSON without inventing attributes when absent.

## 4. Customer Submission Workflow & Storefront UX

- **Order History Integration (`OrderHistoryResource`, `storefront/src/components/customer-screen.tsx`)**:
  - Delivered eligible order items display thumbnail, product name, snapshot size/colour/SKU, quantity, line total, and a **Write a Review** button.
  - Submitted items show star rating, status badge (`Pending moderation`, `Published`, `Not published`), **View Review**, and **Edit Review**.
  - Undelivered, cancelled, and replacement orders do not expose **Write a Review**.
- **Accessible Review Modal (`storefront/src/components/review-stars.tsx`)**:
  - Uses keyboard-operable `role="radiogroup"` 1–5 star selector (Arrow keys + click), optional fit pills (`Runs small`, `True to size`, `Runs large`), optional headline (`<= 120` chars), written review (`10–2000` chars with counter), input preservation on validation errors, and submit lock against double-clicking.
  - Editing a review resets `moderation_status` to `'pending'` and triggers `CatalogInvalidation::changed()` so unapproved edits never remain live without moderation.
- **Public Product Reviews & Catalogue Integration**:
  - `storefront/src/components/product-reviews.tsx` (`storefront/src/app/products/[slug]/page.tsx`): Average published rating, total count, clickable 5-to-1 star distribution filters, fit sentiment breakdown, sort (`Most recent`, `Highest rating`, `Lowest rating`), pagination (`/api/reviews`), `Verified Purchase` badge, safe customer display name (`"First L."` only — zero email/phone/address/order ID), historical size/colour snapshot pills, escaped plain-text comment rendering, and official Vanthara replies. Empty products display a clean no-reviews state with no fabricated numbers.
  - `ProductCard` (`catalog.tsx`), Categories, Search results, Related items, and `ProductExperience` / `QuickView` render `<RatingBadge>` strictly when `review_count > 0`.
- **SEO Structured Data (`storefront/src/app/products/[slug]/page.tsx`)**:
  - Outputs `aggregateRating` (`@type: 'AggregateRating'`) and `review` (`@type: 'Review'`) in JSON-LD **only** when published visible reviews exist (`review_count > 0` and `reviews.length > 0`).

## 5. Administrator Moderation Policy & Authorization

- Gate ability: `manage-reviews` defined in `AppServiceProvider` (legacy `manage_catalogue = true` compatibility preserved; restricted accounts require explicit `manage-reviews` grant).
- Sidebar navigation (`AdminNavigation`): **Customers > Product Reviews** (`admin.reviews.index`, gated by `manage-reviews` across menu & `Ctrl+K` quick search).
- `ProductReviewModerationController` (`/admin/reviews`, `PATCH /admin/reviews/{review}/moderate`, `POST /admin/reviews/{review}/reply`):
  - **Moderation Policy**: Only published after moderator approval. Negative ratings or critical fit comments **cannot** be rejected unless a documented policy reason applies (`abusive_language`, `spam_or_promotional`, `personal_info`, `off_topic`, `policy_violation`).
  - Administrators **cannot** create customer reviews, **cannot** modify customer ratings/titles/comments/verified flags (`prohibited` rules in `ModerateProductReviewRequest` & `ReplyProductReviewRequest`), and store replies (`admin_reply`) are never counted in customer review totals. Every action records an immutable timestamped entry in `moderation_history`.

## 6. Rating Calculation & Analytics Integration

- Batched `ProductReviewService::summariesForProductIds()` aggregates published top-level reviews in a single SQL `GROUP BY` query across catalog endpoints (`Api\ProductController`, `FeaturedApiController`, `WishlistController`, `UtilityController`) to prevent N+1 queries.
- `App\Services\Analytics\ReviewAnalyticsService` powers the **Published Reviews & Fit Sentiment** and **Most Reviewed & Low-Rated Styles** panels on `/admin/analytics` (`Products` tab), reporting `total_published`, `average_rating`, 1–5 distribution, fit breakdown, most reviewed, and `< 3.5 ★` low-rated alerts from published verified reviews only (`Unavailable` when 0 reviews).

## 7. API & BFF Contracts

- **Laravel Public API**:
  - `GET /api/products/{id}/reviews?sort=recent|highest|lowest&rating=1..5&page=1` (`ProductReviewController::index`)
  - `GET /api/api-products`, `GET /api/api-products/{id}`, `GET /api/featured-prods`: include batched `rating_summary`; detail endpoint also includes published `reviews` (`comments: []`).
- **Laravel Customer API (`auth:sanctum`)**:
  - `GET /api/order-items/{orderItemId}/review` (`showForOrderItem`)
  - `POST /api/order-items/{orderItemId}/review` (`store`, `throttle:customer-reviews` `10/min`)
  - `PATCH /api/reviews/{reviewId}` (`update`, `throttle:customer-reviews` `10/min`)
  - `GET /api/purchase/history`: batched `review_eligibility` + `review` per item (`OrderHistoryResource`).
- **Next.js Storefront Routes**:
  - `POST /api/customer/review-submit`, `POST /api/customer/review-update` (origin-checked BFF using `HttpOnly` Sanctum cookie).
  - `GET /api/reviews` (public paginated review query proxy).

## 8. Actual Verification Results & Screenshots

- Verified after final changes (`2026-12-08`):
  - **Isolated Populated MySQL 8.4.3 Migration & 8-Worker Race (`mysql_review_verify.php` on port `3339`)**: Populated pre-migration private order discussions (`3` rows incl. nested reply) before running `2026_12_08_000002_extend_comments_for_verified_reviews.php`; verified all legacy rows remained `is_review = 0`, `moderation_status = 'private'`, `unique_review_order_item_id = NULL`, verified `7` foreign keys + `10` indexes intact, confirmed additional post-migration `NULL` private rows succeed on the same `order_item_id`, and verified an 8-process barrier race against the same delivered `order_item_id` produced `1` created row, `7` clean `409` conflicts, and strictly `1` top-level review row in `comments`.
  - **Targeted Reliability, Cache & XSS SSR Verification (`CACHE_XSS_PRIVATE_TRANSITIONS_OK`, `ProductReviewTest` 4 tests)**:
    - Verified `AnalyticsController::resolveTabData()` (`analytics:reviews_version` bumped inside `ProductReviewService::invalidateReviewCaches()`) + Next.js `CatalogInvalidation` tag revalidation (`POST /api/catalog/revalidate`) across approve, edit-to-pending, re-approve, and reject transitions on live `next start` SSR HTML (`/products` and `/products/{slug}`).
    - Verified `</script><script>window.__pwned=true</script>` in title/comment/admin reply safely escaped as `\u003c/script>` in Next.js JSON-LD and `&lt;/script&gt;` in Admin Blade HTML with zero JS execution or console errors.
    - Verified published edit moderation reset (`published -> pending`, cleared `published_at`, blocked `moderation_status` tampering `422`), matching aggregates across `ProductReviewService` & `ReviewAnalyticsService`, private `CommentController` isolation (`rating = 5` private note never exposed), and `manage-reviews` RBAC (`403` for unauthorized admin, redirect for guests).
  - `ProductReviewTest` + `StorefrontAnalyticsTest` (`13` tests, `242` assertions), `Phase2FAuditTest` (`4` tests), `AdminSidebarTest` (`2` tests), Storefront `npm run typecheck`, `npm test` (`57` tests), `npm run build` (`34/34` routes), and Chromium E2E (`REVIEW_E2E_OK`, desktop `1440px` & mobile `393px`) all passed cleanly.
  - Captured verification screenshots under conversation artifacts (`artifacts/review_screenshots/01-order-review-modal-desktop.png` through `05-product-reviews-mobile-393.png`).

## 9. Remaining Limitations

- Migration `2026_12_08_000002_extend_comments_for_verified_reviews.php` has **not** yet been run on the normal local `e-comm` MySQL database (preserving local DB safety until cutover approval).
- Newly submitted or customer-edited reviews start in `'pending'` moderation until an administrator with `manage-reviews` approves them (auto-publish is intentionally disabled to guard public garment pages against spam/PII).
- Media uploads (customer review photos/videos) are out of scope in this release.
