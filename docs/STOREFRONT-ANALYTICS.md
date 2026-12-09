# Vanthara Storefront Analytics & Business Intelligence Architecture

Last verified: 2026-12-08  
Timezone standard: `Asia/Kolkata` (`IST`)

## 1. Overview & Report Architecture

The `/admin/analytics` module (`AnalyticsController`) provides a modular 7-tab Fashion Commerce Business Intelligence workspace built on Laravel Blade, Bootstrap 5, local Chart.js (`public/assets/libs/chart.js/chart.umd.js`), and server-side query services with zero external chart CDN hotlinking.

Tabs:
1. **Overview**: Executive KPI summary (`Net Order Sales`, `Net Collections (Ledger)`, `Store Visitors`, `Valid Orders`, `Conversion Rate`, `Average Order Value`, `Return Rate`), sales trend chart, live pulse card, 5-stage session conversion funnel, best-selling styles, traffic sources, device breakdown doughnut, inventory insights, and fashion highlights.
2. **Live View**: Rolling 5-minute active session window (`VisitorAnalyticsService::LIVE_WINDOW_MINUTES`), authenticated vs anonymous activity, 30-minute shopping sessions, active carts, active checkouts, purchases today, recent paths/products, honest privacy-safe geo disclosure (no fabricated coordinates), and page-visibility-aware polling with exponential backoff (`15s`–`60s`).
3. **Sales**: Gross order value, discounts, `Net Order Sales` (accrual: Gross minus Discounts), `Net Collections (Ledger)` (cash-flow ledger balance), refunds, daily/weekly/monthly trends, category/brand/product/payment-method/status splits, return financial adjustments, and returns/exchanges operational summary. Profit / Gross Margin remains explicitly `Unavailable` (no COGS/supplier purchase cost table exists).
4. **Products**: Quantity and gated revenue rankings, view-to-order conversion %, high-view/low-conversion opportunities, colour swatch rankings, size distribution chart, immutable snapshot-backed variant/SKU rankings, and return reasons/disposition rates.
5. **Customers**: Aggregate registration trends, first-time vs returning purchaser cohorts, repeat purchase rate, orders per purchaser, segment AOV, and ledger-verified average lifetime spend (omitting customer PII).
6. **Inventory**: Canonical `ProductInventoryService` breakdown (`total_available`, `sellable_available`, `inactive_inventory`, `reserved_checkout`, `reserved_exchange`, `physical_inventory`), category breakdown, low/out-of-stock variant action links (`/stocks/{product_id}`), fast/slow velocity tables, and `stock_management` inflow/outflow trend.
7. **Marketing**: First-party channel classification (`Google / Search`, `Instagram / Social`, `Direct`, `Referral`, `UTM`), referring domains, UTM campaigns, landing paths, device distribution, popular searches, zero-result search gaps, and permission-gated coupon & offer attribution (`ROAS`/`CAC` unavailable without ad spend inputs).

## 2. Service Layer & Filter Contracts

- Filter DTO & Validation: `App\Support\Analytics\AnalyticsFilter`, `App\Http\Requests\AnalyticsFilterRequest`
  - Supported presets: `today`, `yesterday`, `last_7_days`, `last_30_days`, `this_month`, `last_month`, `this_year`, `custom`
  - Custom ranges are strictly validated (`end >= start`) and bounded to **366 days** (`AnalyticsFilter::MAX_DAYS`) in `Asia/Kolkata`.
  - Supports previous-period comparisons, `daily|weekly|monthly` granularity, and `category_id`, `brand_id`, `product_id`, `variant_id` scoping.
- Dedicated Services (`app/Services/Analytics/`):
  - `OverviewAnalyticsService`, `SalesAnalyticsService`, `ProductAnalyticsService`, `InventoryAnalyticsService`, `ReturnsAnalyticsService`, `CustomerAnalyticsService`, `VisitorAnalyticsService`, `ConversionAnalyticsService`, `MarketingAnalyticsService`, `AnalyticsPermissions`, `AnalyticsMetricDefinitions`, `CsvExportService`, `StorefrontEventTracker`.

## 3. Authoritative Metric Definitions & Accounting Safeguards

- **Valid Commercial Order Scope**: Excludes rejected orders (`orders.status = 'rejected'`), cancelled/expired/failed payment states (`payment_status IN ('cancelled','expired','failed')`), and zero-charge replacement/reissued orders (`reference_order_id IS NOT NULL` or `sales_returns.reissued_order_id = orders.order_id`).
- **Net Order Sales vs Net Collections (Ledger)**:
  - `Net Order Sales`: Accrual revenue of valid commercial orders (`Gross Order Total - Discounts`), never inflated by zero-charge replacement orders.
  - `Net Collections (Ledger)`: Computed from `storefront_financial_entries` matching `FinancialLedger::balance()` (`SUM(capture + cod_collection) - SUM(refund)` in minor units -> INR), reflecting cash collected minus refunds settled. If any paid non-replacement order in the period lacks a `capture` / `cod_collection` ledger row, `Net Collections (Ledger)` reports **`Unavailable`** with diagnostic count instead of fabricating figures or double-subtracting refunds.
- **Session-Cohort Conversion Rates**: Both funnel-wide conversion (`converted_sessions / cohort_visited_sessions`) and per-product conversion (`converted_sessions / view_sessions`) intersect distinct non-bot human session IDs with valid non-replacement purchases in the period, preventing unattributed/cancelled/replacement orders from distorting ratios above `100%`.
- **Product Variant Snapshots**: `ProductAnalyticsService` and `ReturnsAnalyticsService` read immutable `order_items.variant_snapshot` and `sales_return_items.original_variant_snapshot` JSON before falling back to live variants; legacy rows lacking historical attributes are grouped separately as `Legacy / Unspecified`.
- **Inventory Reconciliation**: `total_available = SUM(products.stock)` (canonical aggregate including inactive variants, never double-counting parent + variants). Active checkout reservations (`storefront_checkouts.state = 'reserved'`) and active exchange reservations (`storefront_replacement_reservations.state = 'reserved'`) are added separately to report `physical_inventory`.
- **Cart Abandonment**: Distinct sessions with `add_to_cart` where `last_active_at <= now - 30m` and no `purchase` occurred in that session (never raw `Cart::count()`).

## 4. First-Party Event Tracking, Privacy & Retention

- Additive Migration (`database/migrations/2026_12_08_000001_create_storefront_analytics_tables.php`):
  - `storefront_analytics_sessions`: opaque `session_id` PK (stored in browser `sessionStorage`), optional `customer_id`, sanitized `entry_path` / `last_path`, `referrer_domain` host only, UTM source/medium/campaign, coarse `device_category`, `is_bot` flag, session counters.
  - `storefront_analytics_events`: deduplicated `event_uuid` + nullable `dedupe_key` unique constraints (`purchase:order:{id}`), minimal payloads (`session_start`, `page_view`, `view_item`, `search`, `search_no_results`, `add_to_cart`, `remove_from_cart`, `begin_checkout`, `purchase`).
  - Additive performance indexes across `orders`, `order_items`, `stock_management`, `sales_returns`, `storefront_financial_entries`, and `visits`.
  - **Normal database safety**: New migrations have NOT been applied to the local `e-comm` database; run migrations only when explicitly approved.
- **Ingestion Security & Exclusions**:
  - Client collector `POST /api/analytics/events` & Next.js BFF `POST /api/analytics` strip URL query strings/tokens, sanitize search terms (blocking `@` email & 10+ digit phone inputs), reject client `purchase` events (`422`), reject raw Laravel auth tokens in client JS (attaching `Authorization` strictly server-side in Next.js BFF), throttle via `analytics-ingest` (`90/min`), and exclude bots (`StorefrontEventTracker::BOT_UA_PATTERN`), admin web sessions, and `/admin/*`, `/api/*`, `/up/*`, `/_next/*` paths.
  - No full IP addresses or invasive browser fingerprints are stored (`Visit` legacy writer also nulls `ip_address` / `user_agent`).
- **Authoritative Server Funnel Hooks**:
  - `CartController` (`add_to_cart`, `remove_from_cart`), `StorefrontCheckoutController` (`begin_checkout`), and `CheckoutService::commit` (`DB::afterCommit` `purchase` with `dedupe_key = 'purchase:order:{id}'`) correlate authenticated actions using privacy-safe `X-Vanthara-Session`.
- **Retention Cleanup**:
  - `php artisan analytics:prune --days=90` scheduled daily at `03:15` (`routes/console.php`, `STOREFRONT_ANALYTICS_RETENTION_DAYS=90`) purges expired raw events and inactive anonymous sessions >180 days.

## 5. Granular Permissions & CSV Export Security

- Routes require `can:view-analytics` (`AnalyticsFilterRequest` / `AnalyticsController`).
- Section & Export Gates (`AnalyticsPermissions`):
  - `overview`, `live`, `products` (counts/engagement only), `marketing` (traffic/search/devices), and `export/funnel`: `view-analytics`
  - `sales`, `export/sales`, monetary KPIs/revenue columns, `purchases_today`: `view-analytics` + `manage-orders`
  - `inventory`, `export/inventory`: `view-analytics` + `manage-inventory`
  - `returns`, `export/returns`, return rate cards: `view-analytics` + `view-returns`
  - `customers`, `export/customers`: `view-analytics` + `manage-customers`
  - `marketing_revenue` (coupon/offer attributed INR): `view-analytics` + `manage-orders` + (`manage-coupons` or `manage-offers`)
- Cross-user cache isolation: non-testing caches (`30s` TTL) include exact serialized permissions hash + filter key hash.
- CSV exports (`CsvExportService`) neutralize leading `=`, `+`, `-`, `@`, `\t`, `\r` formula characters across all cells with `Cache-Control: private, no-store`.

## 6. Optional Google Analytics 4 Configuration

- Disabled by default (`NEXT_PUBLIC_GA4_MEASUREMENT_ID=` empty in `storefront/.env.example`).
- Requires:
  1. Valid `NEXT_PUBLIC_GA4_MEASUREMENT_ID=G-...` matching `/^G-[A-Z0-9]{6,16}$/`
  2. Non-test, non-automated browser (`NODE_ENV !== 'test'` and `navigator.webdriver !== true`)
  3. Explicit user consent (`localStorage.getItem('vanthara_analytics_consent') === 'granted'`)
- Supports standard GA4 e-commerce events (`view_item_list`, `select_item`, `view_item`, `add_to_cart`, `remove_from_cart`, `begin_checkout`, `purchase`, `refund`) with `INR` currency, stable `VAN...` `transaction_id` deduplication, and zero PII fields.
- External GA4 properties / Google Analytics Data API reporting are not required for internal Vanthara BI operation and remain strictly non-authoritative relative to backend ledger/inventory truth.

## 7. Remaining Limitations & Operational Notes

- **COGS / Margin & Ad Spend**: Cost of goods sold and ad campaign spend are not stored in the schema, so Profit/Margin and ROAS/CAC remain explicitly unavailable.
  - `StorefrontEventTracker::isAdminOrInternalTraffic()` checks explicitly for an authenticated `App\Models\User` on the `web` guard so Sanctum-authenticated `App\Models\Customer` requests routed through `OptionalSanctumAuth` are properly recorded and attributed to `customer_id` while web admin sessions remain excluded.
- **Consent Controls & Withdrawal UI (`storefront/src/components/analytics-consent.tsx`)**: Footer **"Analytics preferences"** modal lets visitors inspect default disabled GA4 state, grant optional GA4 consent (`vanthara_analytics_consent='granted'`), or **Withdraw consent** (sets `'denied'`, enables `window['ga-disable-' + id] = true`, calls `gtag('consent', 'update', { analytics_storage: 'denied' })`, clears `sessionStorage` keys `vanthara_sid`, `vanthara_sid_started`, `vanthara_ga4_purchases`, and expires `_ga`/`_gid`/`_gat` cookies).
- **Remaining Limitations & Operational Notes**:
  - **COGS / Margin & Ad Spend**: Cost of goods sold and ad campaign spend are not stored in the schema, so Profit/Margin and ROAS/CAC remain explicitly unavailable.
  - **Geo-Location**: Disabled until consent-approved CDN country headers or privacy-safe GeoIP is introduced.
  - **Historical Funnel Horizon**: Session funnel stages begin collecting from the deployment date of `2026_12_08_000001_create_storefront_analytics_tables.php`; earlier historical dates accurately show available order/sales metrics alongside an explicit funnel instrumentation date notice.
  - **Local DB Cutover Pending**: Before seeing live Next.js storefront events against the local `e-comm` database, run the additive analytics migration explicitly when ready to approve database writes.

## 8. Integration & Reliability Verification Summary (2026-12-08)

- **Isolated MySQL 8.4.3 Schema, Concurrency, Pruning & Benchmark** (port `3339`, task-owned datadir):
  - `php artisan migrate --force` clean (`72` foreign keys, `sae_uuid_unique`, `sae_dedupe_unique`, composite analytics indexes confirmed via `INFORMATION_SCHEMA.STATISTICS`, `EXPLAIN` using `sae_event_idx`).
  - 8-process barrier concurrency race on identical `event_uuid` and identical `purchase:order:999` inserted strictly `1` row each (`0` errors).
  - `analytics:prune --days=90` deleted expired events and stale anonymous sessions while retaining authenticated customer sessions.
  - Query count & latency benchmark across `1,000` sessions / `5,000` events / `200` orders / `400` order items: `overview` `69` queries (`231.49 ms`), `sales` `20` queries (`38.04 ms`), `products` `10` queries (`49.7 ms`), `inventory` `6` queries (`11.57 ms`), `returns` `10` queries (`12.47 ms`), `customers` `7` queries (`9.97 ms`), `funnel` `3` queries (`61.7 ms`), `marketing` `5` queries (`11.22 ms`), `live` `13` queries (`14.76 ms`).
- **Live Next.js -> Laravel E2E Collection (`live_bi_verify.cjs`)**: Starting from `0` sessions / `0` events / `0` orders, verified default-disabled GA4 + interactive consent grant/withdrawal cleanup, real browser `search`, `search_no_results` (`nonexistent_velvet`), authenticated customer `view_item`, `add_to_cart`, `begin_checkout`, and `purchase` rendering live in `/admin/analytics`, plus strict `403` RBAC and column scrubbing across CSV exports (`sales`, `products`, `funnel`, `inventory`, `returns`, `customers`, `marketing`).
