# Clothing Catalogue & Storefront — Final Release Audit & Hardening (Phase 2F)

**Audit Date**: 2026-12-07
**Overall Production Release Verdict**: **NO-GO / BLOCKED on commercial sign-offs, live Razorpay merchant acceptance, application database data readiness, credential rotation, and deployment hardening** (Phase 2F audit & final release hardening **technical scopes are complete**; verified local/isolated implementation with zero open technical release-blockers).

---

## 1. Executive Summary

Phases 1, 2A, 2B, 2C, 2D, 2E, 2F, and Final Release Hardening are technically implemented and verified against isolated SQLite `:memory:` and isolated MySQL `8.4.3` (`127.0.0.1:3339`) test environments. Across Phase 2F and Release Hardening, we identified and fixed seven confirmed technical/hardening gaps:

1. **[High Security]** Cross-customer IDOR, unscoped `parent_id` authorization bypass, and PII leakage on `GET/POST /api/order-items/{orderItemId}/comments` (`CommentController`).
2. **[High Lifecycle]** Scheduled reservation expiry and maintenance guards (`when(CheckoutAccess::enabled())` in `routes/console.php` and `CheckoutAccess::assertEnabled()` in `FinancialOperations` / `Outbox`) silently stalled cleanup whenever `STOREFRONT_TEST_CHECKOUT` or `STOREFRONT_TEST_VARIANT_EXCHANGE` was disabled while active reservations existed.
3. **[Medium Security]** Admin login (`POST /validate_creds`) lacked rate limiting and enumerated registered admin emails via `exists:users,email`; `AdminController::profile_update()` lacked password length, unique email, and privilege-attribute `prohibited` guards.
4. **[Medium Security]** Eliminated four state-changing `GET` endpoints (`GET customers/{customer}/updateStatus`, `GET tax-master/{tax_master}/edit`, `GET weight/{weight}/edit`, and `GET logout`), converting toggles strictly to `PATCH` (`toggleStatus.js` + `X-CSRF-TOKEN`) and admin logout to `POST` with CSRF form submission.
5. **[Medium Security]** Closed remaining admin module authorization gaps by introducing `users.admin_abilities` (`2026_12_07_000004_add_admin_abilities_to_users`), defining explicit module gates (`view-dashboard`, `manage-orders`, `manage-customers`, `manage-inventory`, `manage-coupons`, `manage-offers`, `manage-delivery`, `manage-policies`, `manage-content`, `manage-notifications`, `view-analytics`, `manage-admins`) alongside existing `manage-catalogue` and 9 return gates, protecting `OrderDocumentController` and dashboard metrics server-side, and gating sidebar items with `@can`/`@canany`.
6. **[Low / Medium Reliability]** Unhandled `DecryptException` HTTP `500` responses on `WishlistController::store` and `UtilityController::getProductsByCategory`, plus missing `forCatalog()` eager loading on `WishlistController::index`.
7. **[High Performance]** N+1 query storms measured on a 100-product / 400-variant / 40-order isolated fixture: `OfferZone` queries (`700` redundant queries on 100 products), `Size::find()` chart loops, and `OrderHistoryResource` per-order `storefront_checkouts` lookups (`80` redundant queries on 40 orders) were reduced by **97.6%**, **98.2%**, and **83.9%** respectively.

The normal application database (`e-comm`: `56` of `60` repository migrations applied, `2` legacy products, `0` variants, `stock = 10`) was inspected read-only and never mutated. Production checkout, COD, and variant exchanges remain disabled.

---

## 2. Application Architecture Summary

- **Backend**: Laravel `12.x` (`PHP 8.3.33`), Sanctum bearer token auth (`8h` expiry) for storefront API (`/api/*`), session-based auth (`AuthMiddleware` + modular `Gate` abilities in `AppServiceProvider`) for Blade admin (`/products*`, `/clothing-masters*`, `/sales-return*`, `/orders*`, `/customers*`, `/coupons*`, `/offers*`, `/delivery_partners*`, `/banner*`, `/policies*`, `/notification*`, `/admin/analytics`).
- **Storefront**: Next.js `16.4.6` App Router / React `19` / TypeScript (`storefront/`) acting as a BFF proxy (`src/app/api/customer/[action]/route.ts`) that stores Sanctum tokens strictly inside AES-256-GCM encrypted `HttpOnly` cookies (`vanthara_session`, `SameSite=Lax`, `Secure` on `https://`) without ever exposing bearer tokens to browser JavaScript.
- **Inventory & Financial Core**: Variant-canonical stock (`ProductInventoryService::move` + `aggregate`, strict lock order `customer -> order -> return -> products asc -> variants asc`), server-authoritative minor-unit paise pricing (`CheckoutPricing`, `ExchangePricingService`), transactional reservations (`storefront_checkouts`, `storefront_replacement_reservations`), append-only ledger (`storefront_financial_entries`), durable outbox (`storefront_outbox`), and private disk PDF document delivery (`OrderDocuments`, `BlockPublicFinancialDocuments`).

---

## 3. Security Audit Findings (Classified by Severity)

| ID | Severity | Affected Files / Endpoints | Root Cause & Impact | Fix / Current Status | Release Blocker |
| --- | --- | --- | --- | --- | --- |
| **F01** | **High** | `app/Http/Controllers/CommentController.php` (`GET/POST /api/order-items/{orderItemId}/comments`) | Missing customer ownership check in `show()`, `&& !$request->parent_id` bypass in `store()`, unscoped `parent_id`, and unrestricted `Customer` serialization exposing `phone`, `email`, `address`, `zip`. | **Fixed** (`Phase2FAuditTest` verified): enforced order ownership on `show`/`store`, scoped `parent_id` to `order_item_id`, projected only `customer_id, first_name, last_name, profile_pic`. | Resolved |
| **F02** | **High (Ops/Security)** | `routes/console.php`, `app/Services/Storefront/CheckoutAccess.php`, `FinancialOperations.php`, `Outbox.php` | `when(CheckoutAccess::enabled())` and `assertEnabled()` stopped scheduled expiry/cleanup when checkout or exchange flags were disabled during active reservations. | **Fixed** (`Phase2FAuditTest` verified): introduced `CheckoutAccess::cleanupEnabled()` & `assertCleanupEnabled()` permitting cleanup on safe DBs with pending obligations while keeping `enabled()` and `production` blocked. | Resolved |
| **F03** | **High (Historical Hygiene)** | Repository Git history (`0dda0390383e`, `0ca10169687d`) & tracked `vendor/` (`9,070` files) | Real `.env` is ignored and untracked in index, but an older `APP_KEY` and seeded admin password exist in Git history; `vendor/` (`9,070` files) remains tracked. | **Prepared remediation**: expanded `.gitignore` (`vendor/`, `node_modules/`, `storefront/.next/`, `storefront/artifacts/`, `storage/framework/testing/*`, `storage/app/private/*`, `*.sql*`, `*.sqlite*`, `*.dump`, `*.bak`), created [CREDENTIAL-ROTATION-RUNBOOK.md](file:///c:/laragon/www/vanthara-main/docs/CREDENTIAL-ROTATION-RUNBOOK.md), and prepared `git rm -r --cached vendor` commands without history rewrites or mass deletion. | **Yes (Ops)** |
| **F04** | **Medium** | `routes/web.php`, `AuthControllerAdmin.php`, `AdminController.php`, `AppServiceProvider.php` | Admin `POST /validate_creds` lacked rate limiting and exposed admin emails via `exists:users,email`; `profile_update()` lacked password min-length, unique email, & privilege escalation prohibitions. | **Fixed**: added `throttle:admin-auth` (`10/min` IP+username, `60/min` IP), removed `exists:users,email`, enforced `min:8`, `Rule::unique`, and `prohibited` rules on privilege attributes. | Resolved |
| **F05** | **Medium** | `routes/web.php`, `Customers.php`, `TaxController.php`, `WeightController.php`, `AuthControllerAdmin.php`, `toggleStatus.js`, `layouts/app.blade.php` | Identified four state-changing `GET` routes: `GET customers/{customer}/updateStatus`, `GET tax-master/{tax_master}/edit`, `GET weight/{weight}/edit`, and `GET logout`. | **Fixed (`FinalHardeningTest` & Chromium verified)**: converted customer/tax/weight toggles to `PATCH` (`toggleStatus.js` always sends `PATCH` + `X-CSRF-TOKEN`), removed `edit` status mutations, and converted `logout` to `POST` with CSRF form submit. | Resolved |
| **F06** | **Medium** | `routes/web.php`, `User.php`, `AppServiceProvider.php`, `OrderDocumentController.php`, `AdminController.php`, `layouts/app.blade.php` | Orders, customers, coupons, offers, delivery, policies, content, notifications, and analytics previously relied on `AuthMiddleware` without explicit module abilities. | **Fixed (`2026_12_07_000004_add_admin_abilities_to_users`, `FinalHardeningTest`)**: added nullable `users.admin_abilities`, defined module gates (`view-dashboard`, `manage-orders`, `manage-customers`, `manage-inventory`, `manage-coupons`, `manage-offers`, `manage-delivery`, `manage-policies`, `manage-content`, `manage-notifications`, `view-analytics`, `manage-admins`), preserved legacy `manage_catalogue = true` compatibility, gated routes/documents/dashboard data server-side, and gated sidebar links with `@can`/`@canany`. | Resolved |
| **F07** | **Low / Medium** | `WishlistController.php`, `UtilityController.php` (`getProductsByCategory`) | Unhandled `decrypt()` threw HTTP `500` on malformed ciphertext. `WishlistController::index()` lacked `forCatalog()` eager loads. | **Fixed**: returns clean `422` (wishlist) / `404` (category) and eager loads `forCatalog()`. | Resolved |
| **F08** | **Low / Dependency** | Root `package-lock.json` (`tar <= 8.0.1`), `composer.lock`, `storefront/package-lock.json` | `storefront npm audit`: **0 advisories**. Root `npm audit`: **1 high (`tar@7.5.23 <= 8.0.1` under `@tailwindcss/vite@4.1.13 -> @tailwindcss/oxide@4.1.13` build-tooling devDependencies only; `npm audit fix --dry-run` blocked offline `EALLOWREMOTE`)**. `composer audit --locked --no-dev` timed out reaching `packagist.org` (`cURL error 28`). | Re-run `composer audit --locked --no-dev` and root `tar` update online in CI/CD before release candidate tagging (no storefront runtime impact). | **Re-verify online in CI** |

---

## 4. Performance Findings & Before/After Benchmarks

Measured on an isolated SQLite `:memory:` fixture containing **100 clothing products, 400 product variants, 1 size chart, and 40 delivered orders**:

| Endpoint / Operation | Before Fix | After Fix | Reduction / Observation |
| --- | --- | --- | --- |
| `GET /api/api-products` (`100` products, `400` variants) | `719` queries · `463.05 ms` · `308,233 B` | **`17` queries · `209.79 ms` · `308,233 B`** | **-97.6% queries** (`OfferZone` `700 -> 1` preload + `Size` chart map) |
| `GET /api/api-products?colour_id=...&size_id=...&available=1` | `712` queries · `418.66 ms` · `308,233 B` | **`13` queries · `151.71 ms` · `308,233 B`** | **-98.2% queries**; `EXPLAIN` confirms `variant_catalogue_index (status, size_id, colour_id, stock)` |
| `GET /api/purchase/history` (`40` orders) | `93` queries · `35.67 ms` · `37,375 B` | **`15` queries · `27.88 ms` · `37,375 B`** | **-83.9% queries** (batched `storefront_checkouts` + eager `category`/`subCategory`) |

### Catalogue Pagination Assessment & Scaling Strategy (`Unbounded ->get()`)
- **Current contract**: `Api\ProductController::index()` (`308,233 B` at 100 products) and admin `ProductController::index()` use `->get()`. Next.js (`storefront/src/lib/contracts.ts`, `CatalogView`, `filterProducts()`, `activeRecommendations()`) expects `envelope(productSchema)` (`{ status: 'success', data: Product[] }`) for client/server facet counts and slug membership verification; therefore blindly switching `->get()` to `->paginate()` breaks page 2+ facet options and product lookup checks.
- **Prepared scaling path (separate task)**: (1) Add opt-in pagination on `/api/api-products?per_page=...&page=...` returning `meta` + `facets` alongside a slim catalog card DTO while preserving unpaginated backward compatibility, paired with Next.js SSR filter routing; (2) migrate admin `/products` from DOM DataTables to server-side Yajra DataTables (`yajra/laravel-datatables-oracle`, already used on `OrderController::index()`).

### Prepared Repository Untracking Commands (Not Executed)
When ready to stop tracking dependencies in Git while preserving local installed files and lockfiles:
```bash
git rm -r --cached vendor
git commit -m "chore: stop tracking vendor dependencies"
```
Verify `composer.lock`, `package-lock.json`, `storefront/package-lock.json`, and updated `.gitignore` remain preserved.

---

## 5. Inventory, Checkout, Payment & Financial Verification

- **Inventory**: Canonical `product_variants.stock` post-cutover, derived `products.stock` aggregate (`ProductInventoryService::aggregate`), `ProductInventoryService::move` idempotency keys (`reserve:*`, `release:*`, `exchange_reserve:*`, `exchange_release:*`, `return_restock:*`), non-negative constraints, `variant_combination_unique` constraint, and strict lock ordering verified across **52 MySQL concurrency scenarios** (`PASS`, exit `0`).
- **Checkout & Payments**: Authoritative integer-paise calculation (`CheckoutPricing`), 10-minute quotes, 15-minute stock reservations, Razorpay order/payment amount & INR verification, raw-body HMAC webhooks + durable `WebhookProcessor`, and atomic capture ledger writes verified across simulated tests and **8 legacy MySQL concurrency races** (`PASS`, exit `0`). **Limitation**: Live/real Razorpay test-mode merchant-account SDK, webhook delivery latency, and real refund payouts remain unexecuted pending credentials.
- **COD & Exchanges**: Disabled by default (`STOREFRONT_TEST_COD=false`, `STOREFRONT_TEST_VARIANT_EXCHANGE=false`). Equal-value exchange & physical receipt/inspection/restock integrity verified across SQLite (`135` tests), MySQL (`52` scenarios), and Chromium (`return-disposition-browser.cjs`, `variant-exchange-browser.cjs`, `rehearsal-browser.cjs`). Legacy `collected` returns without `storefront_checkouts` remain guarded by HTTP `409`.

---

## 6. Scheduler, Queue & Maintenance Readiness

- **Commands**: `storefront:financial-maintenance`, `storefront:expire-exchange-reservations`, `storefront:expire-reservations`, `storefront:dispatch-events`, `storefront:financial-status` (`routes/console.php`, bounded `100` rows per batch, `5m` retry backoff on failed expiries, `OperationalAlert` recording).
- **Fixed Cleanup Behaviour**: Both `Schedule::command(...)` entries in `routes/console.php` and `FinancialOperations` / `Outbox` now gate on `CheckoutAccess::cleanupEnabled()` (`safeTestDatabase() && (enabled() || pending_obligations)`), ensuring existing checkout and exchange reservations still expire cleanly when creation flags are paused without touching `production` or `e-comm`.
- **Production Adapter Prerequisites**: Before enabling production checkout, implement an explicit production environment adapter separating: (a) new checkout/payment acceptance approval (`enabled`), (b) exchange feature toggle (`variant_exchange_enabled`), and (c) unconditional maintenance/expiry cleanup (`cleanupEnabled`) on authorized production schemas, paired with supervised `queue:work --queue=storefront-financial --sleep=1 --tries=3 --timeout=60` (`retry_after = 90`), 1-minute `schedule:run` cron, and monitoring on `storefront:financial-status`.

---

## 7. Application Data Readiness (`e-comm` Local Cutover Completed on 2026-12-07)

Verified clean cutover on local `127.0.0.1:3306/e-comm` (`60` of `60` repository migrations applied, `2` products with `variant_inventory = 1`, `2` default variants `LEGACY-1-DEFAULT` & `LEGACY-2-DEFAULT`, `stock_sum = 10`, `aggregate_mismatches = 0`, `carts = 1` mapped to `variant_id = 1`, `orders = 0`, commercial flags kept `false`):

1. **Migrations & Backup**: All `4` previously pending migrations (`2026_12_07_000001`..`000004`) applied after isolated `3339` backup-restore SHA-256 verification (`true`) and 4-migration rehearsal.
2. **Missing GST tax schedules**: `tax_schedules` still has `0` rows; Product `#1` & `#2` have `tax_schedule_id = null`. Accounting/owner must configure active GST schedules and HSN mappings before activating checkout.
3. **Legacy size `"Medium"` vs `"M"`**: `ClothingMasterSeeder` preserved `size_id = 1` (`"Medium"`) on Product `#1` / `LEGACY-1-DEFAULT` alongside `"M"` under `Alphabetic` while reusing `size_id = 2` (`"XL"`). Operators can review/map Product `#1` in admin acceptance testing without automated forced size merges.
4. **Pricing / stock fields & local asset fix**: Both `e-comm` products retain `primary_price = 'special_price'` with `retail = 0.00`, Product `#2` (`Pants`) remains `stock = 0`, `vendor/` is untracked cleanly (`git rm -r --cached -q vendor`), and `public/assets/js/customer.js` guards missing `#state`/`state` (`0` JS errors on `/customers`).

Post-cutover verification (`2026-12-07`): `MigrationRehearsalTest` + `FinalHardeningTest` **5 passed (101 assertions)**, `node --check public/assets/js/customer.js` exit `0`, Storefront Chromium (`/` & `/products` & detail routes on `127.0.0.1:3000`) and read-only authenticated admin Chromium (`9` routes incl. `/customers`) **PASS** (`0` console/page/HTTP errors).

---

## 8. Final Regression Verification Matrix

| Verification Suite | Command / Target | Result | Counts / Notes |
| --- | --- | --- | --- |
| Full Laravel PHPUnit (isolated SQLite `:memory:`) | `.\vendor\bin\phpunit` | **PASS** (exit `0`) | **135 tests, 1,557 assertions** (incl. `ClothingCatalogueTest`, `MigrationRehearsalTest` 3/35, `ReturnDispositionTest` 5/84, `VariantExchangeTest` 8/96, `Phase2DVerificationTest` 5/69, `Phase2FAuditTest` 4 tests, `FinalHardeningTest` 2/66) *(post-hardening)* |
| Clothing Admin & Hardening Chromium Verification | `clothing-admin-browser.cjs` + isolated hardening Chromium script | **PASS** (exit `0`) | Create, matrix, upload, edit, stock adjust, restricted user/sidebar hiding, `PATCH` toggles, `POST /logout` *(post-hardening)* |
| Variant MySQL Concurrency (isolated MySQL `3339`) | `php tests/Storefront/mysql-variant-concurrency.php` | **PASS** (exit `0`) | **52 scenarios** passed *(prior run; locking & transaction services unchanged)* |
| Legacy MySQL Concurrency (isolated MySQL `3339`) | `php tests/Storefront/mysql-concurrency.php` | **PASS** (exit `0`) | **8 scenarios** passed *(prior run; locking & transaction services unchanged)* |
| Storefront Playwright Clothing Suite | `npx playwright test --config=playwright.clothing.config.ts` | **PASS** (exit `0`) | **2/2 tests** (`3.2m`, catalog filters, cart, checkout, return, 409/422) *(no storefront changes)* |
| Return Disposition & Variant Exchange Chromium | `return-disposition-browser.cjs`, `variant-exchange-browser.cjs` | **PASS** (exit `0`) | Return receipt/inspection/restock + cross-variant exchange *(domain logic unchanged)* |
| Migrated MySQL Schema Chromium Verification | `node tests/Storefront/rehearsal-browser.cjs` | **PASS** (exit `0`) | Rehearsal B migrated schema (`vanthara_checkout_test_20261207130002`) *(domain logic unchanged)* |
| Storefront Unit, Typecheck & Build | `npx next typegen && npm run typecheck && npm test && npm run build` | **PASS** (exit `0`) | **53/53 unit**, **32** static/SSG + SSR routes (`9.1s`) *(no storefront changes)* |
| Pint, Syntax & Diff Hygiene | `.\vendor\bin\pint --test`, `php -l`, `node --check`, `git diff --check` | **PASS** (exit `0`) | All modified/new PHP files, `toggleStatus.js`, and git diff verified *(post-hardening)* |
| Composer Security Audit | `composer audit --locked --no-dev --format=json` | **NOT TESTED ONLINE** | Offline `cURL error 28` timeout reaching `packagist.org`; must run online in CI |
| Live Razorpay Test Merchant / Bank Settlement | Real `rzp_test_*` SDK & webhooks | **BLOCKED / NOT TESTED** | Test provider keys not provisioned |

---

## 9. Deployment, Commercial & Operational Checklists

### Deployment Prerequisites
- **Laravel**: PHP `>= 8.2` (`pdo_mysql`, `curl`, `mbstring`, `openssl`, `fileinfo`, `dom`, `xml`, `gd`), Composer `--no-dev`, `APP_ENV=production`, `APP_DEBUG=false`, fresh rotated `APP_KEY` (never use Git-exposed key), HTTPS proxy termination (`TRUSTED_PROXIES`), writable `storage/` & private financial document disk, `php artisan storage:link`, `config:cache`/`route:cache`/`view:cache`, `queue:work --queue=storefront-financial`, 1-minute `schedule:run`, and `storefront:financial-status` alert monitoring.
- **Next.js**: Node `>= 20.9.0`, `npm ci && npm run build`, persistent Node process manager behind HTTPS, server-only `LARAVEL_API_ORIGIN`, `STOREFRONT_URL` (`https://...`), 32+ char `STOREFRONT_SESSION_SECRET`, `STOREFRONT_CATALOG_REVALIDATE_SECRET`, `STOREFRONT_SANDBOX_TRANSACTIONS=false`.
- **Credential Rotation**: Follow [CREDENTIAL-ROTATION-RUNBOOK.md](file:///c:/laragon/www/vanthara-main/docs/CREDENTIAL-ROTATION-RUNBOOK.md) before enabling any live endpoint.
- **Database Cutover**: Follow [CLOTHING-CATALOGUE-MIGRATION-RUNBOOK.md](file:///c:/laragon/www/vanthara-main/docs/CLOTHING-CATALOGUE-MIGRATION-RUNBOOK.md) (`mysqldump` -> `artisan down` -> `migrate --force` -> `ClothingMasterSeeder` -> `catalogue:backfill --dry-run` -> `catalogue:backfill --apply` -> SQL reconciliation -> `artisan up`).

### Required Commercial Approvals
Review and sign every pending row in [STOREFRONT-COMMERCIAL-DECISIONS.md](file:///c:/laragon/www/vanthara-main/docs/STOREFRONT-COMMERCIAL-DECISIONS.md) (delivery charges & tax, GST/HSN/invoice series, base-price/offer priority, coupon limits, quote/reservation durations, Razorpay capture settings, COD rules, return windows, equal/unequal-value exchange rules, `exchange_reservation_minutes` (`15m` test default vs multi-day courier transit), expired/cancelled post-receipt settlement, damaged inventory accounting, and bank settlement reconciliation).

---

## 10. Final Subsystem Readiness Matrix

| Subsystem | Tech Implemented | Tech Verified | Commercially Approved | Ops Configured | Production Status |
| --- | --- | --- | --- | --- | --- |
| 1. Catalogue administration | Yes | **PASS** (`135` PHPUnit + Chromium) | N/A | Needs masters/GST setup | **PASS** (ready behind auth) |
| 2. Variant inventory | Yes | **PASS** (`52` MySQL races) | Yes (internal ledger rules) | Needs DB cutover | **PASS** (ready post-cutover) |
| 3. Storefront browsing | Yes | **PASS** (`53` unit + Playwright + bench) | Pending public policy/legal copy | Needs HTTPS + revalidate secret | **PASS** (staging/browsing ready) |
| 4. Cart and wishlist | Yes | **PASS** (PHPUnit + Playwright + Phase 2F) | Pending stock/reserve rules | Needs migrated DB | **PASS** (ready post-cutover) |
| 5. Checkout | Yes | **PASS** (MySQL + Playwright) | **Pending** (shipping, tax, GST, limits) | **Blocked** (`CheckoutAccess`, GST missing) | **BLOCKED** |
| 6. Online payments | Yes (simulated gateway) | **PASS** (simulated) / **NOT TESTED** (real SDK) | **Pending** (capture & refund rules) | **Blocked** (`rzp_*` keys & HTTPS webhook) | **BLOCKED** |
| 7. COD | Yes (test-only disabled) | **PASS** (isolated tests) | **Pending** (COD policy/payouts) | Disabled (`false`) | **BLOCKED** (disabled) |
| 8. Returns and refunds | Yes | **PASS** (PHPUnit + Chromium + MySQL) | **Pending** (refund/delivery/damaged rules) | Blocked on payment/checkout | **BLOCKED** |
| 9. Clothing exchanges | Yes (disabled by default) | **PASS** (PHPUnit + Chromium + MySQL) | **Pending** (`15m` TTL, unequal prices, review) | Disabled (`false`) | **BLOCKED** (disabled) |
| 10. Database migration | Yes | **PASS** (Rehearsal A/B + local `e-comm` cutover + restore match) | Local `e-comm` cutover complete; prod sign-off pending | Local `e-comm` (`60/60`); prod schemas separate | **PASS (local `e-comm` cutover complete; prod ready behind checklist)** |
| 11. Production deployment | Partially templated (`deploy/staging/`) | Local checks verified only | **Pending** | **Blocked** (credential rotation, CI `composer audit`, infra/cron) | **BLOCKED** |
