# Development handover

## Clone and constraints — 6 December 2026

Root is `C:\laragon\www\Ecomm`; branch `main`, HEAD `beea36d` (`Ecomm updates`), tracking `origin/main`. The catalogue migration, services, admin views, storefront integration and Phase 2 review fixes described in `CLOTHING-CATALOGUE-UPGRADE.md` exist in this clone. The working tree initially contained numerous modified tracked `vendor` files and an untracked `ecomm` file; preserve these user-owned changes. The default README is Laravel boilerplate. The latest prior documented work was the Phase 2 review: null-variant cart identity, inactive backfill variants, removed image metadata and status locking fixes; variant MySQL races and a full audit remained open. Earlier fashion and release documents are historical; later remediation and catalogue documents supersede applicable claims.

The user's constraints: do not modify the normal database, run destructive migrations, enable production checkout, commit, push, or begin Phase 2B without Phase 2A completion and verification. Production rollout and backfill require separate approval and the reconciliation described in the catalogue document.

## Architecture and inventory map

Laravel 12 uses Blade admin routes and Sanctum customer API routes. Product, ProductVariant, Size, ClothingMaster and SizeChart form the catalogue; Cart, OrderItem, StockManagement and SalesReturnItems carry variant references. The additive `2026_12_05_000001_create_clothing_catalogue` migration preserves legacy paths. Admin product forms use ProductService, ProductVariantService and ProductImageService; metadata edits preserve existing stock. Stock controllers call ProductInventoryService. CheckoutPricing and CheckoutService calculate prices server-side, lock customer/product/variant rows, reserve stock once and commit without a second deduction; release restores once. Payment verification, provider reconciliation, financial ledger and outbox are separate services. ReplacementService deducts stock for the purchased variant; changing variants remains unsupported. Legacy return handling refuses migrated products with unknown variant identity. Backfill transfers legacy stock while writes are stopped and checks pending reservations. Parent stock aggregates all variants, including inactive ones. Review legacy controller paths and cross-path lock ordering whenever changing inventory.

The Next 16 App Router storefront uses React, TypeScript and Zod; its server route handlers proxy Laravel and protect customer tokens. `storefront/AGENTS.md` requires reading installed Next documentation before frontend changes. `tests/Feature/ClothingCatalogueTest.php`, transaction/remediation suites, `tests/Storefront/` and storefront unit/Playwright tests provide coverage. Real provider acceptance, representative-data rehearsal, browser journeys, image transaction failure handling, catalogue performance and exchange policy are still open; historical passes are not production approval.

## Environment and verification

PHP 8.3.30, Composer 2.9.7, Node 25.9.0 and npm 11.12.1 are present; PHP SQLite and MySQL extensions are loaded and Composer production platform requirements pass. The configured normal database accepted a read-only `SELECT 1`; its schema and data were not changed. `vendor` and storefront dependencies are present, although tracked vendor files were already modified. PHPUnit was run with explicit testing environment, SQLite `:memory:`, empty `DB_URL`, array cache/session/mail and sync queue; the default config has no cached application config. Do not assume those overrides are present in a later shell.

MySQL 8.4.3 was initialized under `storage/framework/testing/mysql-checkout-20261113`, separately from the normal server, bound to loopback port 3339. `mysql-environment.php` verifies its datadir and restricts schema names, and `mysql-setup.php` refuses existing schemas. Fresh isolated migrations succeeded. The server and schemas are temporary test resources, not the application database; do not reuse existing schemas or clear them destructively. The variant harness requires a fresh schema and uses mock payments. It covers last unit, duplicate order, coupon contention, duplicate capture, expiry versus capture, duplicate replacement, duplicate adjustment and concurrent sibling adjustments; it checks parent/variant aggregate consistency. Worker startup barriers do not guarantee every possible database interleaving. More races involving checkout versus admin adjustments, different variant checkout, release/replacement interactions and metadata/status mutations remain to be designed and verified before claiming a complete inventory concurrency audit.

This PC's Node `os.userInfo()` fails with `uv_os_get_passwd` ENOMEM inside this execution environment. Storefront unit tests and production build succeeded with a temporary test-only `NODE_OPTIONS` preload in `storage/framework/testing/node-userinfo-workaround.cjs`; fix the environment for ordinary execution. Typecheck passed without it. No browser journeys were run in this session.

## Phase 2A status

In this session the full isolated SQLite suite passed 96 tests / 689 assertions after the fix. A confirmed consistency defect was fixed: a different `replacement_variant_id` could be checked for stock while the original variant was deducted and snapshotted. Different-variant replacement is now explicitly rejected until designed, and a focused regression passed. Eight variant MySQL race scenarios passed after fresh migration. Storefront unit tests passed 53/53, typecheck and production build passed. No live provider calls or production checkout enablement were performed. The isolated MySQL server was shut down after testing; its datadir and schemas remain for inspection.

Phase 2A remains open pending completion of the inventory mutation and lock-order audit, additional cross-path concurrency coverage, and investigation of remaining failure paths. The existing tests do not prove all interleavings or browser behavior. Do not start Phase 2B or treat these results as deployment approval. Future work also includes the original catalogue document's representative historical migration rehearsal, image outer-transaction rollback review, performance and business decisions for exchanges and restocking.

## Cross-path continuation — 6 December 2026

See the new lock-order matrix and scenario list in `CLOTHING-CATALOGUE-UPGRADE.md`. A repeatable-read snapshot test reproduced a stale parent aggregate. The inventory service now locks the parent and performs current locking reads of variants before aggregate synchronization; its movement-key lookup is also a current locking read. An old-snapshot retry and old-snapshot sibling update are included in the MySQL harness. Do not use ordinary snapshot reads for inventory decisions in an enclosing transaction.

Actual commands and exits: full isolated SQLite PHPUnit **96 tests / 689 assertions, exit 0**; focused ClothingCatalogueTest **19 tests / 147 assertions, exit 0**; original legacy MySQL concurrency harness **8 scenarios, exit 0**; expanded variant MySQL harness **22 scenarios, exit 0** on a newly created isolated schema, after the initial reproduction failed as expected; scoped PHP syntax checks **exit 0**; scoped Pint formatting and `--test` **exit 0** after formatting the two harness files; `git diff --check` **exit 0**, with existing vendor line-ending warnings. No shared frontend contracts or frontend code changed, so storefront checks were not rerun. The earlier Node `os.userInfo()` ENOMEM issue and temporary preload workaround still apply.

Phase 2A is still incomplete. The requested approved-return-restock race has no corresponding approved-return-specific variant workflow: a generic admin adjustment with free-text reason is the only manual stock addition, and refunds do not automatically restock. The cross-path harness also does not yet assert every required financial, status, rollback and deadlock property per scenario, nor exercise multi-product lock-order contention. The legacy return code has a direct product stock increment with a status update outside its transaction and no variant movement key; migrated products are blocked there. Do not treat the test suite as proof that those paths are safe or invent a return policy. Preserve the pre-existing vendor changes and untracked `ecomm`; do not start Phase 2B.

## Final closure attempt — 6 December 2026

The later transaction and lock-order section of `CLOTHING-CATALOGUE-UPGRADE.md` supersedes the preceding status. Legacy return status and stock changes are now transactional, migrated product status is rechecked with parent locks, terminal legacy returns reject repeats, and legacy replacement now deducts stock through the inventory service. SQLite tests cover migrated-product rejection, injected stock-log failure rollback, duplicate refund, and replacement stock/rollback. The expanded MySQL harness passed **29 scenarios**, including multi-product opposite-order checkout, release versus checkout, aggregate contention, lock-timeout rollback, duplicate legacy refunds and legacy refund/replacement versus checkout.

Final results: isolated full PHPUnit **99 tests / 718 assertions, exit 0**; focused clothing suite **22 tests / 176 assertions, exit 0**; legacy MySQL **8 scenarios, exit 0**; expanded MySQL **29 scenarios, exit 0**; scoped PHP syntax, scoped Pint and `git diff --check` **exit 0**. A full PHPUnit run launched simultaneously with the focused suite failed one fake-image assertion, exit 1; both use the same fake storage directory. The full suite passed when rerun alone. Avoid overlapping these suites. The MySQL server used the guarded isolated datadir and fresh schemas and was shut down. No normal database migration, commit, push or checkout enablement occurred.

Phase 2A remains incomplete: the legacy replacement financial code sets `paid_at` on an unpaid order and calculates a multi-item total using only the final item's values. Its intended financial policy and multi-item behavior need review and regression coverage before all reachable paths can be considered verified. Phase 2D, explicitly deferred by the user, covers physical receipt, inspection, sellable/damaged disposition, original-variant restocking, exchanges, reservation/release and financial policy and race tests; it blocks production release. Do not start Phase 2B. The previously documented Node userInfo workaround remains relevant.

## Phase 2A closure — 6 December 2026

This section supersedes earlier Phase 2A status. Legacy replacement is now blocked with 409 before any financial, order, return-status or stock write: historical terms, verified delivery evidence and original payment/discount/tax treatment cannot safely be inferred. Existing historical reissues are untouched. A business/finance owner must decide whether and how such reissues are chargeable, how original discounted inclusive tax amounts and evidence are reconstructed, and how differences are settled. See the catalogue upgrade document for the complete policy findings. The supported storefront path continues to create zero-additional-charge replacements only against its verified checkout snapshot.

Phase 2A is complete with that explicit block and the previously documented test limitations. Phase 2D return receipt, inspection, disposition, variant restocking and exchanges remain unimplemented and block production readiness. Do not begin Phase 2B without a further instruction.

Final sequential results: focused clothing **23 tests / 198 assertions, exit 0**; full Laravel **100 tests / 740 assertions, exit 0**; legacy MySQL **8 scenarios, exit 0**; variant MySQL **29 scenarios, exit 0**; scoped PHP syntax and Pint **exit 0**. The focused replacement test records a real isolated COD collection ledger entry, checks a discounted multi-line zero-charge replacement, and injects a second-line stock failure to verify rollback. The MySQL suite includes blocked legacy replacement versus checkout. Node `os.userInfo()` still needs the previously documented test-only workaround on this machine. The normal database, vendor modifications and untracked `ecomm` were not changed; no commit or push occurred.

`git diff --check` exited 0 with existing line-ending warnings, and the isolated MySQL server was shut down after testing.

## Phase 2B continuation

Phase 2B is **incomplete**: broad isolated admin browser journeys pass, but exhaustive optional-field save/edit verification and every master negative/dependency case are not yet established. See `CLOTHING-CATALOGUE-UPGRADE.md` for coverage, remaining work, script order and screenshot paths. Do not begin Phase 2C. The product list now uses eager-loaded relations, retail-only price information and a status filter; create/edit share a more compact form with available and total stock. Existing inactive colour/size, specification and image-colour references can be edited unchanged, but new inactive variant selections are rejected.

Final checks in this pass: focused clothing **24 tests / 213 assertions**, full Laravel **101 tests / 755 assertions**, six isolated Chromium scripts, PHP/JS syntax and scoped Pint all passed with exit 0. The browser suite needs its own fresh `clothing-admin-*` SQLite run and the task-owned loopback router; Playwright's expected browser revision was unavailable, so the existing Chromium binary was specified via `CLOTHING_BROWSER_PATH`. The normal database was not touched. Existing tracked vendor modifications and untracked `ecomm` remain user-owned. The existing Node userInfo workaround remains documented above.

## Phase 2B final continuation — 7 December 2026

The definitive product-field and master-validation matrices are in the final Phase 2B section of `CLOTHING-CATALOGUE-UPGRADE.md`; earlier Phase 2A/2B progress entries are historical. The shared form and services were checked against implemented database fields. Partial nested product updates now preserve omitted specification and dimension keys, incompatible category/subcategory combinations are rejected, and a cleared product unit stays clear on edit. Both size routes now apply consistent size name and status validation; legacy size deletion preserves size-chart-only references. Raw chart measurement JSON rejects duplicate keys and duplicate definitions are rejected ignoring case. Existing product stock and historical variants are preserved by metadata edits.

The focused field/master feature coverage uses isolated SQLite and directly checks persisted state. Browser fixtures and uploads are confined to `storage/framework/testing/vanthara-checkout-*`; `clothing-admin-router.php` checks the isolated run identity and permits loopback only. Use an unused `STOREFRONT_TEST_RUN`, run `php tests/Storefront/clothing-admin-setup.php`, then serve with `php -S 127.0.0.1:8143 -t public tests/Storefront/clothing-admin-router.php` and run the six `clothing-admin-*-browser.cjs` scripts sequentially. The installed Playwright requires setting `CLOTHING_BROWSER_PATH` to the available Chromium 1248 executable on this machine. Never point these fixtures at the normal application database.

Node `os.userInfo()` can fail with `uv_os_get_passwd` ENOMEM in this execution environment. The prior storefront test-only `NODE_OPTIONS` preload at `storage/framework/testing/node-userinfo-workaround.cjs` is a workaround, not an application fix; these direct Chromium scripts used the explicit executable path. Real provider acceptance, deployment and data reconciliation, later phases, and Phase 2D return/exchange policy and implementation remain production blockers. Do not enable production checkout or run application-database migrations/backfills without authorization.

Final Phase 2B verification: focused ClothingCatalogueTest 31 tests / 624 assertions (exit 0); master filter 6 / 313 (exit 0); full Laravel 108 / 1,166 (exit 0); all six Chromium scripts passed on fresh isolated run `clothing-admin-202612071202` (exit 0); nine scoped PHP syntax checks and browser-script Node syntax checks passed (exit 0); scoped Pint format and seven-file `--test` passed (exit 0). Formatting followed tests and changed formatting only. The inventory and storefront contracts did not change, so MySQL concurrency and storefront suites were not repeated. Phase 2B is complete for the implemented fields and applicable master rules; stop before Phase 2C. Production remains blocked as described above.
`git diff --check`: exit 0; Git reported line-ending warnings, including pre-existing vendor files.

## Phase 2C storefront verification continuation — 7 December 2026

Environment verified on the current PC: PHP `8.3.33` (`pdo_sqlite`, `pdo_mysql`, `mysqli`, `gd`, `bcmath`, `mbstring`, `openssl`, `intl`, `zip`), Composer `2.10.3`, Node `v26.12.1`, npm `12.2.1`. Node `os.userInfo()` works natively on this PC without the `node-userinfo-workaround.cjs` preload. Because `bootstrap/cache/config.php` is present for local Laragon serving and `config/cache.php` defaults the rate limiter to file-backed `storefront_limits`, run isolated PHPUnit with `APP_CONFIG_CACHE=storage/framework/testing/phpunit-config.php`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `DB_URL=`, `CACHE_STORE=array`, `STOREFRONT_RATE_LIMIT_STORE=array`, `SESSION_DRIVER=array`, `MAIL_MAILER=array`, `QUEUE_CONNECTION=sync`. Normal MySQL on port 3306 was untouched; isolated test-only SQLite databases under `storage/framework/testing/` were used for all verification.

Completed work:
- Upgraded `/products_create` and `/products-edit-*` UI in `resources/views/Product/form.blade.php`, `resources/views/Product/field.blade.php`, and `public/assets/js/clothing-product-form.js` and re-verified with `ClothingCatalogueTest` (**31 tests / 624 assertions, exit 0**) and all 6 Chromium admin scripts (`clothing-admin-202612071020`, **exit 0**).
- Completed Phase 2C storefront browser verification (`storefront/playwright.clothing.config.ts`, `storefront/tests/clothing/clothing.spec.ts`, `tests/Storefront/clothing-storefront-setup.php`, `tests/Storefront/clothing-storefront-router.php`, `tests/Storefront/router.php`) and fixed confirmed storefront defects in `storefront/src/app/fashion.css`, `storefront/src/lib/customer-cart.ts`, `storefront/src/components/cart-quantity.tsx`, `storefront/src/components/catalog-filters.tsx`, `storefront/src/components/customer-screen.tsx`, and `storefront/src/app/api/customer/[action]/route.ts`. See `CLOTHING-CATALOGUE-UPGRADE.md` for defect details and full coverage.

Actual verification results:
- Full isolated SQLite Laravel PHPUnit (`APP_CONFIG_CACHE`, `STOREFRONT_RATE_LIMIT_STORE=array`): **108 tests / 1,166 assertions, exit 0**
- Storefront `npx next typegen` + `npm run typecheck`: **exit 0**
- Storefront unit tests (`npm test`): **53/53 passed, exit 0**
- Storefront production build (`npm run build`): **exit 0**
- Phase 2C clothing storefront Playwright (`playwright.clothing.config.ts`, run `clothing-storefront-202612071225`): **2/2 passed (2.7m), exit 0**
- PHP syntax (`php -l`) and Pint (`--test`) on `tests/Storefront/clothing-storefront-setup.php`, `tests/Storefront/clothing-storefront-router.php`, `tests/Storefront/router.php`: **exit 0**
- Admin Chromium suite (`clothing-admin-202612071020`): **6/6 scripts passed, exit 0**
- `git diff --check`: **exit 0**

Next task: **Phase 2D** — clothing returns receipt, quality inspection, sellable vs damaged disposition, idempotent original-variant restocking, different-size/colour exchanges, reservation/release and financial/concurrency verification (after business policy approval). Do not enable production checkout or run application-database migrations/backfills without explicit authorization.

## Latest Status: Phase 2D.1 Return Receipt, Quality Inspection and Variant Restocking (2026-12-07)

Completed work:
- Extended return schema (`database/migrations/2026_12_07_000001_add_return_receipt_inspection_restock.php`), models (`SalesReturn`, `SalesReturnItems`, `SalesReturnEvent`, `OrderItem`), and `ReturnService` lifecycle logging/guards without disturbing verified `RefundService`, `ReplacementService`, `FinancialLedger`, or HTTP `409` legacy replacement safeguards.
- Implemented `App\Services\Storefront\ReturnDispositionService` (`recordReceipt`, `recordInspection`, `restockSellable`) with `withinReturnLock`, canonical lock ordering (`customer -> order -> sales_return -> sales_return_items -> products ASC -> product_variants ASC`), `request_key` idempotency + `409` mismatch protection, strict reconciliation with `received_quantity`, and deterministic `ProductInventoryService::move` restocking (`return_restock:{return_item_id}:{request_key}`) keeping inactive variants unpurchasable and blocking unmapped variants (`409`).
- Protected admin return routes under `can:manage-catalogue` in `routes/web.php`, extended `SalesReturnController`, updated Blade/JS UI (`SalesReturn/returns.blade.php`, `SalesReturn/return-details.blade.php`, `change_return_status_component.blade.php`, `update-return-status.js`), and exposed privacy-safe customer `return_progress` in `OrderHistoryResource`, `storefront/src/lib/customer-contracts.ts`, and `storefront/src/components/customer-screen.tsx`.
- Added automated coverage in `tests/Feature/ReturnDispositionTest.php`, 6 new Phase 2D.1 scenarios in `tests/Storefront/mysql-variant-concurrency.php` / `concurrency-worker.php`, and isolated browser workflow checks (`tests/Storefront/return-disposition-setup.php`, `tests/Storefront/return-disposition-browser.cjs`).

Actual verification results:
- Full isolated SQLite Laravel PHPUnit (`APP_CONFIG_CACHE`, `STOREFRONT_RATE_LIMIT_STORE=array`): **113 tests / 1,250 assertions, exit 0**
- Isolated MySQL 8.4.3 variant concurrency (`tests/Storefront/mysql-variant-concurrency.php`): **35 scenarios passed, exit 0**; legacy MySQL concurrency: **8 scenarios passed, exit 0**
- Isolated Chromium Phase 2D.1 browser verification (`tests/Storefront/return-disposition-browser.cjs`): **exit 0**
- Storefront `npx next typegen` + `npm run typecheck` + `npm test` (**53/53**) + `npm run build`: **exit 0**
- PHP syntax (`php -l`), Pint (`--test` on 10 new/modified PHP files), and JS syntax (`node --check`): **exit 0**

Next task: **Phase 2D.2** — different-size and colour exchanges (reservation/release and commercial/financial settlement rules), followed by **Phase 2E** and **Phase 2F** after owner approvals. Do not enable production checkout or touch the normal MySQL database without authorization.

## Latest Status: Phase 2D.2 Different-Size and Colour Exchanges (2026-12-07)

Completed work:
- Added commercial policy feature gating (`storefront.variant_exchange_enabled` default `false`, `storefront.exchange_reservation_minutes = 15`), `ExchangePricingService` (verifying same parent product, active product/variant, verified `storefront_checkouts` snapshot, GST tax parity, and exact `0`-difference `ProductPricingService` value), and `/api/checkout/capabilities` + `/api/orders/{order}/return-eligibility` option metadata.
- Created additive migration `database/migrations/2026_12_07_000002_add_variant_exchange_and_reservations.php` and `App\Models\ReplacementReservation`, extended `SalesReturn`, `SalesReturnItems`, `ProductVariantService` (blocking deactivation while reserved), `ReturnService`, and `ReplacementService` (approval reservation `exchange_reserve:*`, expiry/cancel/rejection release `exchange_release:*`, original receipt + sellable-inspection precondition blocking `409` on damaged/rejected returns, fulfillment conversion `reserved -> committed` without double stock deduction, zero financial ledger entries, original-variant-only restocking via `ReturnDispositionService`).
- Updated `SalesReturnController`, `Api\SalesReturnController`, `routes/web.php`, `OrderHistoryResource`, `SalesReturn/returns.blade.php`, `SalesReturn/return-details.blade.php`, and Next.js storefront (`customer-contracts.ts`, `api/customer/[action]/route.ts`, `order-support.tsx`, `customer-screen.tsx`, `fashion.css`). Fixed Eloquent `Product` casting in `ExchangePricingService`, PHP-side price-strip validation compatibility on `Api\SalesReturnController::store`, `$return->inspected_at` disposition gating for same-variant replacements, full multi-reason disabled warnings in `order-support.tsx`, MySQL `<64`-char FK names in migration, and Windows child pipe draining in browser harnesses.
- Added automated coverage in `tests/Feature/VariantExchangeTest.php`, `11` Phase 2D.2 concurrency races in `tests/Storefront/mysql-variant-concurrency.php` / `concurrency-worker.php`, and E2E browser scripts `tests/Storefront/variant-exchange-setup.php`, `variant-exchange-router.php`, and `variant-exchange-browser.cjs`.

Actual verification results:
- Focused return disposition & variant exchange PHPUnit (`ReturnDispositionTest`, `VariantExchangeTest`): **13 tests / 180 assertions, exit 0**
- Full isolated SQLite Laravel PHPUnit (`APP_CONFIG_CACHE`, `STOREFRONT_RATE_LIMIT_STORE=array`): **121 tests / 1,346 assertions, exit 0**
- Isolated MySQL 8.4.3 variant concurrency (`tests/Storefront/mysql-variant-concurrency.php`): **46 scenarios passed, exit 0**; legacy MySQL concurrency (`mysql-concurrency.php`): **8 scenarios passed, exit 0**
- Isolated Chromium Phase 2D.1 & 2D.2 browser verification (`return-disposition-browser.cjs`, `variant-exchange-browser.cjs`): **both exit 0**
- Storefront `npx next typegen` + `npm run typecheck` + `npm test` (**53/53**) + `npm run build`: **exit 0**
- PHP syntax (`php -l`), Pint (`--test`), `node --check`, and `git diff --check`: **exit 0**

Next task: **Phase 2E** (migration rehearsal & reconciliation) and **Phase 2F** (final readiness audit) only after commercial decisions in `docs/STOREFRONT-COMMERCIAL-DECISIONS.md` are reviewed/approved. Do not activate `STOREFRONT_TEST_CHECKOUT`, `STOREFRONT_TEST_COD`, or `STOREFRONT_TEST_VARIANT_EXCHANGE` in production without explicit sign-off.

## Latest Status: Phase 2D.3 Combined Verification & Phase 2D Closure (2026-12-07)

Completed work:
- Closed Phase 2D after verifying the combined return and exchange lifecycle across `ReturnService`, `ReturnDispositionService`, `ReplacementService`, `ExchangePricingService`, `ProductInventoryService`, and `ReplacementReservation`.
- Added automated replacement expiry (`FinancialOperations::expireExchangeReservations`, `storefront:expire-exchange-reservations`, `storefront:financial-maintenance`, every-minute mutexed scheduler in `routes/console.php`) with `next_expiry_attempt_at` retry backoff and `OperationalAlert` visibility (`2026_12_07_000003_add_phase2d3_expiry_and_permissions.php`).
- Fixed `ReplacementService::reserveWithinLock()` multi-line cumulative target variant stock decrements (`409` vs DB trigger exception), closed generic `update-return-status/{id}` `'collected'` bypass on unreceived `is_variant_exchange` returns, guarded `recordInspection()` against reducing `sellable_quantity` below `restocked_quantity`, and added `sales_returns.resolution_status = 'pending_commercial_review'` + `#exchange-obligation-warning` + `exchange_unresolved_obligation` alerts for received/restocked returns whose exchange was cancelled, expired, or damaged/rejected.
- Introduced 9 dedicated return/exchange `Gate` abilities (`view-returns`, `approve-returns`, `receive-returns`, `inspect-returns`, `restock-returns`, `reserve-exchanges`, `fulfill-exchanges`, `cancel-exchanges`, `process-refunds`) backed by `users.return_abilities` while preserving full compatibility for `manage_catalogue = true` admins (`return_abilities = null`).
- Added comprehensive Phase 2D.3 tests in `tests/Feature/Phase2DVerificationTest.php` and 6 new MySQL races (`scenarios 47–52`) in `tests/Storefront/mysql-variant-concurrency.php` / `concurrency-worker.php`.

Actual verification results:
- Focused Phase 2D suites (`ReturnDispositionTest`, `VariantExchangeTest`, `Phase2DVerificationTest`): **18 tests / 249 assertions, exit 0**
- Full isolated SQLite Laravel PHPUnit (`APP_CONFIG_CACHE`, `STOREFRONT_RATE_LIMIT_STORE=array`): **126 tests / 1,415 assertions, exit 0**
- Isolated MySQL 8.4.3 variant concurrency (`tests/Storefront/mysql-variant-concurrency.php`): **52 scenarios passed, exit 0**; legacy MySQL concurrency (`mysql-concurrency.php`): **8 scenarios passed, exit 0**
- Isolated Chromium Phase 2D.1 & 2D.2 browser verification (`return-disposition-browser.cjs`, `variant-exchange-browser.cjs`): **both exit 0**
- Storefront `npx next typegen` + `npm run typecheck` + `npm test` (**53/53**) + `npm run build`: **exit 0**
- Scoped PHP syntax (`php -l`), Pint (`--test`), and `git diff --check`: **exit 0**

Phase 2D technical scope is complete.

## Latest Status: Phase 2E Migration Rehearsal, Backfill & Reconciliation (2026-12-07)

Completed work:
- Performed read-only baseline assessment of `e-comm` (MySQL `8.4.3`: `56` of `59` migrations applied, `2` legacy products totaling `stock = 10`, `0` variants/tax schedules/clothing masters, `1` unmapped cart row `qty = 5`, `2` sizes `"Medium"` and `"XL"`). Zero writes made to `e-comm`.
- Executed isolated MySQL `8.4.3` (`127.0.0.1:3339`) rehearsals against an exact `e-comm` clone (`vanthara_checkout_test_20261207130001`), backup-restore verification (`vanthara_checkout_test_20261207130003`), and a populated pre-`2026_12_05_000001` legacy dataset (`vanthara_checkout_test_20261207130002`), verifying `migrate --force`, `ClothingMasterSeeder`, `--dry-run`, double idempotent `catalogue:backfill --apply` under maintenance mode, `0` aggregate mismatches, historical `order_items.variant_id = NULL` & financial/payment/stock checksum preservation (`true`), legacy replacement `409` safeguard, `variant_exchange_enabled` default `false`, all `9` admin abilities preserved, and post-migration return/exchange fulfillment (`exit 0`).
- Created repeatable test coverage in `tests/Feature/MigrationRehearsalTest.php`, isolated MySQL browser verification in `tests/Storefront/rehearsal-router.php` and `tests/Storefront/rehearsal-browser.cjs`, and operational runbook `docs/CLOTHING-CATALOGUE-MIGRATION-RUNBOOK.md`.

Actual verification results:
- `tests/Feature/MigrationRehearsalTest.php`: **3 tests / 35 assertions, exit 0**
- Full isolated SQLite Laravel PHPUnit (`APP_CONFIG_CACHE`, `STOREFRONT_RATE_LIMIT_STORE=array`): **129 tests / 1,450 assertions, exit 0**
- Isolated MySQL `8.4.3` Rehearsal A (`e-comm` clone + restore checksum match `true`), Rehearsal B (populated legacy + post-migration return/exchange), and Chromium admin + customer browser check (`tests/Storefront/rehearsal-browser.cjs`): **exit 0**
- Pint (`--test`), `php -l`, `node --check`, and `git diff --check`: **exit 0**

Next step: **Phase 2F** completed below.

## Latest Status: Phase 2F Final Security, Performance & Production Readiness Audit (2026-12-07)

Completed work:
- Completed comprehensive security, inventory, payment/ledger, Next.js BFF storefront, dependency, Git hygiene, performance, scheduler/queue, and data-readiness audit documented in `docs/CLOTHING-CATALOGUE-FINAL-RELEASE-AUDIT.md`.
- Fixed confirmed technical blockers cleanly:
  1. `CommentController` cross-customer order-item IDOR, `parent_id` reply auth bypass, and `Customer` PII leakage (`customer_id, first_name, last_name, profile_pic` projection + ownership enforcement).
  2. `CheckoutAccess::cleanupEnabled()` + `assertCleanupEnabled()` across `routes/console.php`, `FinancialOperations`, and `Outbox` so scheduled reservation expiry continues draining active checkout/exchange obligations even when creation flags are disabled, while keeping `production` and `e-comm` strictly blocked (`safeTestDatabase()`).
  3. `throttle:admin-auth` rate limit on `POST /validate_creds`, removed `exists:users,email` admin email enumeration (`AuthControllerAdmin`), hardened `AdminController::profile_update()`, guarded malformed decrypt IDs (`WishlistController::store`, `UtilityController::getProductsByCategory`), and eager-loaded `WishlistController::index()`.
  4. Eliminated `OfferZone` (700 -> 1 query), `Size::find()` chart, and `OrderHistoryResource` checkout N+1 queries (measured on 100 products / 400 variants / 40 orders: `/api/api-products` **719 -> 17 queries**, filtered **712 -> 13 queries**, `/api/purchase/history` **93 -> 15 queries**).
- Updated `docs/CLOTHING-CATALOGUE-MIGRATION-RUNBOOK.md`, `docs/STOREFRONT-COMMERCIAL-DECISIONS.md`, `docs/CLOTHING-CATALOGUE-UPGRADE.md`, and created `tests/Feature/Phase2FAuditTest.php` + `docs/CLOTHING-CATALOGUE-FINAL-RELEASE-AUDIT.md`.

Actual verification results (all post-final edit):
- Full isolated SQLite Laravel PHPUnit (`APP_CONFIG_CACHE`, `STOREFRONT_RATE_LIMIT_STORE=array`): **133 tests / 1,491 assertions, exit 0**
- Isolated MySQL `8.4.3` variant concurrency (`tests/Storefront/mysql-variant-concurrency.php`, incl. Scenario 50 barrier alignment to `$ec1`): **52 scenarios passed, exit 0**; legacy MySQL concurrency (`mysql-concurrency.php`): **8 scenarios passed, exit 0**
- Isolated Chromium & Playwright suites: `clothing-admin-browser.cjs` (**exit 0**), `return-disposition-browser.cjs` (**exit 0**), `variant-exchange-browser.cjs` (**exit 0**), `rehearsal-browser.cjs` (**exit 0**), and `storefront/tests/clothing/clothing.spec.ts` (**2/2 passed, exit 0**)
- Storefront `npx next typegen` + `npm run typecheck` + `npm test` (**53/53**) + `npm run build` (**32 static/SSG + SSR routes**): **exit 0**
- Pint (`--test` on 23 modified/new files), `php -l`, `node --check`, and `git diff --check`: **exit 0**
- Normal `e-comm` database confirmed untouched (`56` of `59` migrations, `2` legacy products, `0` variants, `stock_sum = 10`).

Current production decision: **NO-GO / BLOCKED** on external business/ops prerequisites.

## Latest Status: Final Release Hardening & Repository Hygiene (2026-12-07)

Completed work:
- **Eliminated state-changing GET endpoints (`routes/web.php`, `TaxController`, `WeightController`, `public/assets/js/toggleStatus.js`, `resources/views/layouts/app.blade.php`, `Tax/taxes.blade.php`, `Weight/weights.blade.php`)**: Converted `customers/{customer}/updateStatus`, `tax-master` status toggle, and `weight` status toggle strictly to `PATCH` with `X-CSRF-TOKEN`; removed status mutations from `tax-master.edit` and `weight.edit`; converted admin `logout` to `POST` with CSRF form submission.
- **Closed remaining admin authorization gaps (`2026_12_07_000004_add_admin_abilities_to_users`, `User::hasAdminAbility`, `AppServiceProvider`, `routes/web.php`, `OrderDocumentController`, `AdminController`, `ProductController`, `layouts/app.blade.php`)**: Enforced server-side `can:...` gates for dashboard, orders, customers, catalogue, inventory, coupons, offers, delivery, policies, content, notifications, analytics, returns/refunds, and admin management while preserving legacy `manage_catalogue = true` compatibility and blocking self-privilege escalation (`$fillable` + `prohibited` rules). Added `FinalHardeningTest` (`2 tests / 66 assertions`).
- **Dependency & Repository Hygiene**: Retried `composer audit --locked --no-dev` (network `cURL error 28` timeout recorded), ran `storefront npm audit` (`0` vulnerabilities) and root `npm audit` (`1` high dev-tooling `tar <= 8.0.1`, `npm audit fix --dry-run` blocked offline `EALLOWREMOTE`), hardened `.gitignore` for `vendor/`, `node_modules/`, `storefront/.next/`, `storage/framework/testing/*`, `storage/app/private/*`, DB backups, and logs, and documented exact `git rm -r --cached vendor` cleanup steps without executing mass `git rm`.
- **Credential Rotation, Maintenance Separation & Pagination Assessment**: Created `docs/CREDENTIAL-ROTATION-RUNBOOK.md`, documented independent checkout vs obligation-cleanup production requirements, and documented the opt-in pagination strategy compatible with Next.js contracts.

Actual verification results (post-hardening):
- Full isolated SQLite Laravel PHPUnit suite (`.\vendor\bin\phpunit`): **135 tests / 1,557 assertions, exit 0** (`FinalHardeningTest` **2 tests / 66 assertions, exit 0**)
- Admin & hardening Chromium browser verification (`clothing-admin-browser.cjs` + isolated hardening Chromium check for `PATCH` toggles, `POST /logout`, and restricted sidebar hiding): **PASS (exit 0)**
- Pint (`--test`), `php -l`, `node --check`, and `git diff --check`: **PASS (exit 0)**
- Normal `e-comm` database confirmed untouched (`56` of `60` total repo migrations, `2` products, `0` variants, `stock_sum = 10`).

Remaining blockers before production cutover: (1) owner/accountant approvals in `docs/STOREFRONT-COMMERCIAL-DECISIONS.md`; (2) configuring GST `tax_schedules`, `e-comm` size mapping, and executing [CLOTHING-CATALOGUE-MIGRATION-RUNBOOK.md](docs/CLOTHING-CATALOGUE-MIGRATION-RUNBOOK.md) when authorized; (3) rotating exposed credentials per [CREDENTIAL-ROTATION-RUNBOOK.md](docs/CREDENTIAL-ROTATION-RUNBOOK.md); (4) live Razorpay test-mode merchant acceptance; and (5) online CI `composer audit --locked --no-dev`, root `tar` dev-tooling update, and production queue/scheduler supervision.

## Latest Status: Local Application Cutover & Development Environment Preparation (2026-12-07)

Completed work (with explicit local cutover approval; no commit/push):
- **Repository & Asset Hygiene (`public/assets/js/customer.js`, Git index)**: Fixed `ReferenceError: state is not defined` in `public/assets/js/customer.js` by guarding `#state` selector/variable access when absent (as on `/customers`), and untracked `vendor/` cleanly from the Git index via `git rm -r --cached -q vendor` (`0` tracked `vendor/` files, local `vendor/` dependencies intact on disk, lockfiles tracked, `git check-ignore` verified for `.env`, `storefront/.env.local`, and `backup_test.sql`).
- **Pre-Cutover Backup & 4-Migration Rehearsal (isolated MySQL `127.0.0.1:3339`)**: Dumped consistent backup of `e-comm` outside tracked workspace directories (`192,870` bytes, SHA-256 `9265b0a0f8c5e7162363b51d929d9cbdce1b5abbd53ed478d642a8a652517595`), restored into isolated schema `vanthara_checkout_test_20261207170001` (`restore_checksum_match: true`), verified all `4` pending migrations (`2026_12_07_000001`..`000004`), `ClothingMasterSeeder`, `--dry-run`, idempotent double `catalogue:backfill --apply`, aggregate equality (`0` mismatches), and admin/restricted `Gate` checks before tearing down port `3339`.
- **Controlled Local `e-comm` Cutover (`127.0.0.1:3306`)**: Executed `artisan down` -> `migrate --force` -> `db:seed --class=ClothingMasterSeeder --force` -> `catalogue:backfill --dry-run --json` -> `catalogue:backfill --apply --json` -> read-only reconciliation -> `artisan up`:
  - Migrations: `56` -> **`60` of `60` applied (`0` pending)**.
  - Catalogue & Variants: Preserved IDs `1` (`Premium Shirt`, slug `premium-shirt-1`, stock `10`, `size_id = 1`) and `2` (`Pants`, slug `pants-2`, stock `0`), both upgraded to `variant_inventory = 1` with default variants `LEGACY-1-DEFAULT` (`stock = 10`, `minimum_stock = 5`) and `LEGACY-2-DEFAULT` (`stock = 0`, `minimum_stock = 0`), **`0` aggregate mismatches**.
  - Carts, Masters & Media: `cart_id = 2` mapped to `variant_id = 1` (`quantity = 5`), `sizes` preserved `"Medium"` (`id = 1`) alongside reused `"XL"` (`id = 2`) and `"XS", "S", "M", "L", "XXL"` (`35` total `clothing_masters` across `9` kinds), `5` `product_images` verified on disk (`public/storage` symlink present), `orders = 0`, `storefront_financial_entries = 0`, all `8` tested admin gates `true`, and `test_checkout = false`, `cod_enabled = false`, `variant_exchange_enabled = false`.

Actual verification results (post-cutover):
- Live local servers (`http://127.0.0.1:8000`, `http://127.0.0.1:3000`): Laravel `/` and `/api/api-products` HTTP `200`; Chromium across Storefront `/`, `/products`, and both product detail routes returned HTTP `200`, loaded all images cleanly, displayed `LEGACY-1-DEFAULT` / `LEGACY-2-DEFAULT` stock and variants with **`0` console/page/HTTP errors**.
- Read-only authenticated admin Chromium check (ephemeral file-session loopback server against upgraded `e-comm`): All `9` inspected routes (`/dashboard`, `/products`, `/products_create`, `/products-edit-1`, `/clothing-masters/colours`, `/clothing-masters/fabrics`, `/clothing-masters/size-groups`, `/clothing-masters/size-charts`, `/customers`) rendered HTTP `200` with **`0` `pageerror`s, `0` console errors, `0` HTTP >= 400** (confirming `customer.js` clean).
- Focused PHPUnit & Syntax (`MigrationRehearsalTest` + `FinalHardeningTest`): **5 passed (101 assertions)** (`node --check public/assets/js/customer.js` exit `0`).

Local acceptance testing access & remaining non-local blockers:
- Local URLs already running during verification: Storefront `http://127.0.0.1:3000` (configured with `LARAVEL_API_ORIGIN=http://localhost:8000`, `STOREFRONT_SANDBOX_TRANSACTIONS=false`), Admin `http://127.0.0.1:8000` (login route `/`).
- Remaining items before real commercial/production use: configure GST `tax_schedules` (`0` rows), review Product `#1` `"Medium"` (`size_id = 1`) vs `"M"` (`Alphabetic`) variant mapping in admin, obtain owner/accountant commercial approvals, rotate exposed credentials, provision live Razorpay merchant keys, and implement production checkout/cleanup deployment config.
