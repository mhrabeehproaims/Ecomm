# Clothing catalogue upgrade

## Audit and implementation plan — 5 December 2026

The existing Laravel 12 / Blade admin and Next 16 storefront are retained. The initial worktree was clean. No Colour model/controller or clothing master equivalent exists in the checked-in source. Sizes use `size_id`, products `product_id`, and stock movements `stock_id` (unsigned big integers). Product images and description images already have separate established tables.

Impacted components: Product/Size/Cart/OrderItem/StockManagement models; admin product, size and stock controllers/requests/views; catalogue resources and observers; encrypted-ID cart endpoints; CheckoutPricing/CheckoutService; replacement and return item matching; historical order resources, emails and private documents; storefront Zod contracts, API proxy, shopping identity, catalogue filters, detail, quick view, galleries, bag, checkout and orders. All product-related migrations and existing transaction regression fixtures were inspected. Existing documentation describes tax-inclusive prices, Money minor-unit calculations, offer-before-coupon priority and deliberately disabled production payments.

Findings: checkout groups by product, locks customer then product, decrements available stock at reservation and releases it once on expiry. Payment verification and COD commit consume the reservation without another decrement. Refunds do not automatically restock. Replacement currently matches snapshots by product. Product metadata updates overwrite stock; image files are removed before commit. Product status uses a GET mutation. Admin authentication currently grants every web User full catalogue access; customers use a distinct Sanctum Customer model. Existing API resources disclose wholesale prices. Shopping keys use mutable category/name because encrypted IDs are randomized.

Phases (implementation continues without routine approval):

1. Add masters, charts, variant and reference columns, explicit administrator permission migration, and dry-run/reconciliation tooling. Preserve all legacy columns and rows.
2. Add focused pricing, image, variant, inventory and product services; shared eight-section Blade form and master CRUD.
3. Integrate variant cart identity, checkout grouping, reservation/release, replacement and immutable snapshots. Keep legacy handling for products awaiting cutover.
4. Extend public resources and storefront contracts, selection, images, filters, stable product wishlist identity and variant bag identity.
5. Exercise isolated migrations, transaction regressions, frontend checks and browser journeys. Record actual results and deployment/rollback procedure below.

The per-product `variant_inventory` marker is the cutover boundary. Existing products remain on legacy inventory until the backfill command succeeds; new products use variants. No parent quantity is independently editable after cutover. Production checkout, provider restrictions, signatures, ledgers, outbox and CheckoutAccess remain intact.

## Financial contract

Existing checkout selects primary MRP/retail/wholesale/special price, caps it with an active offer, then allocates a coupon once in paise. Prices are tax-inclusive and GST is extracted using the configured tax schedule. The legacy product `discount` fields were not applied by CheckoutPricing; they remain commercial metadata rather than introducing a second discount. Variant overrides replace only the corresponding selected base field. No GST rate or Pieces master ID is embedded in the implementation.

## Implementation and verification status

The additive migration creates `clothing_masters`, `size_charts` and `product_variants` and extends users, sizes, categories, products, product images, carts, stock movements, order items and return items. Masters include colours, fabrics, patterns, fits, sleeves, necks, occasions, target groups and size groups. The shared product form, inventory adjustments, catalogue API and variant selection are implemented. Existing admins receive `manage_catalogue` during migration; new bootstrap admins receive it from the admin seeder.

Verification performed on 5 December 2026:

- Full isolated SQLite Laravel suite: 92 tests, 670 assertions passed before the final scoped formatting pass; the focused 15-test clothing suite was rerun after formatting.
- Storefront unit tests: 53 passed. TypeScript and Next production build passed before the final addition of the unit test.
- Fresh isolated MySQL 8.4 migration succeeded on port 3339, database `vanthara_checkout_test_20261205010000`. Existing MySQL concurrency harness: eight scenarios passed. Those scenarios exercise the legacy product-level path; variant-specific MySQL concurrency remains unverified.
- PHP syntax checks passed for new catalogue services, command and migration. Scoped Pint formatting was applied. `git diff --check` passed.
- Playwright fashion, catalogue and transaction suites, visual screenshots, production-data reconciliation and a variant-specific MySQL race were not completed. This work is not ready for production cutover until these checks and the issues below are resolved.

Known limitations: replacement requests currently use the originally purchased variant; choosing a different replacement variant is not exposed. Legacy order items with unknown variant identity are deliberately not assigned invented attributes and require operator review for replacement. The catalogue currently resolves some filtering and chart size names in application memory; larger catalogues need query optimization. Size chart administration accepts validated JSON rather than a measurement-grid editor. The parent `stock` field is a compatibility aggregate after cutover. Existing database connections and deployed instances must be inspected before enabling this work.

## Deployment and cutover

1. Back up the application database and uploaded files, verify restore, and rehearse with a copy. Stop web writes, schedulers and queue workers; enter maintenance mode. Check that the configured database is the intended one. Never use `migrate:fresh`, `db:wipe` or `truncate`.
2. Deploy the matching backend and storefront together and apply `php artisan migrate --force`. Optionally seed examples with `php artisan db:seed --class=ClothingMasterSeeder`; this does not create products. Confirm existing administrator access and any newly provisioned administrator permissions.
3. Run `php artisan catalogue:backfill --dry-run --json`. Resolve outstanding reservations and legacy unpaid orders through the existing transaction workflows, and investigate any negative inventory, unmatched cart options or aggregate mismatch. Do not erase records to bypass the checks. Stop all writers throughout cutover.
4. Run `php artisan catalogue:backfill --apply --json` once, and then rerun the dry-run report. Confirm zero products awaiting cutover, zero aggregate mismatches and the expected inventory totals against the pre-cutover report. Each legacy product becomes one default variant with its existing available quantity; historical order references remain unknown where not deterministically mapped.
5. Rebuild/restart services, check cache invalidation and exercise admin, catalogue and test-only checkout on an isolated environment. Production payment and checkout access remain governed by the existing safeguards.

The normal local MySQL server on port 3306 was unavailable during this work, so no migration, seeding, backfill or reconciliation was performed against the application database. The application code expects the additive schema and cannot be deployed independently of the migration.

## Rollback

The migration intentionally refuses destructive down-migration. Before variant writes start, restore the tested backup and previous application release together if rollback is required. After variant writes or transactions begin, do not simply switch to the old product-level code: stop writers, preserve the database and financial evidence, and reconcile variant stock, carts, reservations, order snapshots and payment state before preparing a reviewed rollback. Existing issued document bytes and unknown historical attributes must remain intact.

## Phase 2 review — in progress

This is not a complete independent audit or cutover approval. Confirmed findings addressed in this pass:

- **High — checkout cart identity:** a null-variant legacy cart row for a migrated product could be quoted as a variant but not consumed by the variant-aware commit. Such rows now fail validation and must be removed and re-added. Migration maps ordinary legacy carts explicitly.
- **High — inactive legacy product:** the backfill set its default variant inactive, preventing sale after the parent was reactivated. The parent remains the visibility control and the backfilled default variant is now active.
- **Medium — image edits:** removing an image while submitting its metadata caused an ownership lookup to fail after deletion, rolling back the update. Removed image metadata is now ignored after ownership validation.
- **Medium — product status race:** status toggling previously saved a stale unlocked model. It now locks the parent row inside a retryable transaction, serializing with inventory operations.

Regression coverage was added for the first three findings. A focused isolated SQLite run passed 18 tests and 140 assertions. Storefront typecheck and 53 unit tests passed. These results do not establish correctness under MySQL concurrency.

Outstanding high-risk work: a dedicated variant MySQL concurrency suite and browser journeys have not been run. Different-variant exchanges, their reservation lifecycle, inspection/restock rules and equal-price validation are not implemented. The current return workflow does not automatically restock and its existing purchased-variant replacement is not evidence that exchange is complete. Explicit commercial decisions remain necessary for price differences and inspection/restock policy. Migration rehearsal against representative historical records and pending payments is incomplete. Existing file operations inside nested database transactions require further review for outer rollback and post-commit failures. Audit of all changed files and query behavior remains incomplete. Do not deploy or apply the backfill based on the results above.

The user explicitly prohibited migration or backfill against the normal application database without separate approval. All database tests in this pass must use isolated connections.
