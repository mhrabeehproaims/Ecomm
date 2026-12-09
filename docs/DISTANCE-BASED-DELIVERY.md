# Distance-Based Delivery Charge Settings & Checkout Integration

## 1. Existing Shipping Architecture Findings

- **Courier Services (`DeliveryPartnerController`, `DeliveryPartner`)**: Manages courier partner directory entries (`partner_name`, `per_km_rate`, `base_charge`, `DeliveryAgentPincode`) for order dispatch assignment. It did not calculate storefront checkout shipping fees.
- **Weights (`WeightController`, `weight`)**: Manages unit labels (`grams`, `kilograms`) linked to `products.weight_id` for product metadata. It did not calculate checkout shipping fees.
- **Checkout & Financial Pipeline (`CheckoutPricing`, `CheckoutService`, `PaymentService`, `OrderDocuments`, `FinancialLedger`)**:
  - `CheckoutPricing::calculate()` computes all amounts server-side in integer paise (`minor` units), including `shipping_minor`, `shipping_tax_minor` (via `config('storefront.shipping_tax_basis_points')`), and `total_minor`.
  - `CheckoutService::quote()` persists `storefront_quotes` with a SHA-256 `fingerprint` and expiry; `CheckoutService::place()` re-computes `CheckoutPricing::calculate()` inside a transaction and rejects any stale/changed delivery charge with HTTP `409`.
  - `orders.delivery_charge`, `orders.total_amount`, `storefront_payment_attempts.amount_minor`, COD receipts, and PDF invoices (`OrderDocuments` / `invoices.pdf`) already consume `shipping_minor` and `total_minor` directly.

## 2. Implemented Delivery Calculation Policy & Compatibility

- **Explicit Toggle (`delivery_settings.is_enabled`)**:
  - When `is_enabled` is `false` (default), `CheckoutPricing` preserves the existing `config('storefront.shipping_minor')` state/pincode behavior unchanged (`delivery` snapshot is `null`).
  - When `is_enabled` is `true`, distance-based delivery calculation is authoritative for storefront checkout. Existing `DeliveryPartner` courier assignment and `weight` product units continue operating independently without combining duplicate shipping charges.
- **Deterministic Distance Boundaries**:
  - Distances are normalized and stored as integer **metres** (`min_distance_m`, `max_distance_m`) parsed up to 3 decimal places (`0.001 km = 1 m`) to prevent floating-point boundary drift.
  - First range starting at `0 m`: inclusive minimum and inclusive maximum (`0 <= d <= max_m`).
  - Subsequent ranges (`min_m > 0`): exclusive minimum and inclusive maximum (`min_m < d <= max_m`).
  - Example: `0–5 km` (`0..5000 m`) matches `5.000 km` (`5000 m`); `5–10 km` (`5000..10000 m`) matches `5.001 km` (`5001 m`) through `10.000 km` (`10000 m`); `10.001 km` (`10001 m`) matches the next range.
  - Non-negative delivery charges (`charge_minor >= 0`), including `0` (`₹0.00`) for free delivery, are supported.
  - Overlapping active ranges and duplicate ranges are blocked under transactional locks (`DeliverySetting` + `DeliveryChargeRate` `lockForUpdate()`).
  - Uncovered gaps between active ranges trigger an explicit admin warning banner and fail closed at checkout (`422`); zero delivery charge is never silently assigned when no rule matches.

## 3. Database Schema

Additive migration `database/migrations/2026_12_08_000003_create_distance_delivery_charges_tables.php`:
- `delivery_settings`: `id`, `is_enabled`, `calculation_method` (`haversine`, `osrm`, `google_routes`), `dispatch_name`, `dispatch_address`, `dispatch_latitude`, `dispatch_longitude`, timestamps.
- `delivery_charge_rates`: `id`, `name`, `min_distance_m`, `max_distance_m`, `charge_minor`, `is_active`, timestamps, composite index `delivery_charge_rates_active_range_idx`.
- `delivery_addresses`: nullable `latitude`, `longitude`, `location_source`, `location_confirmed_at`.
- `orders`: nullable `delivery_distance_m`, `delivery_method`, `delivery_rate_id`, `delivery_rate_name` (immutable historical snapshot columns alongside `orders.delivery_charge` and `storefront_checkouts.breakdown`).

## 4. Distance Calculation Architecture

- `App\Services\Delivery\DistanceCalculator` interface + `DistanceResult` value object.
- `HaversineDistanceCalculator`: Free straight-line great-circle calculation (`6,371,000 m` Earth radius), rounded to integer metres.
- `RoadDistanceCalculator`: Server-side provider adapter supporting `osrm` (`config('delivery.osrm_url')`) and `google_routes` (`config('delivery.google_routes_api_key')`) with `Http::timeout(...)` and `Cache` (`delivery:route:*`). Never silently falls back to straight-line Haversine if a configured road provider fails or is unconfigured.
- `DeliveryChargeService` + `DeliveryQuote` value object: Manages settings, CRUD, concurrency-safe overlap validation, gap analysis, cache invalidation (`CatalogInvalidation`), and checkout quoting.

## 5. Admin & Customer Integration

- **Admin Navigation & Authorization**:
  - Ability `manage-delivery-charges` defined in `AppServiceProvider` and registered in `AdminNavigation` under `Settings -> Shipping & Delivery -> Delivery Charges` (`delivery_charges.*`).
  - Controller: `App\Http\Controllers\DeliveryChargeController` with `DeliverySettingsRequest` and `DeliveryChargeRateRequest`.
  - View & JS: `resources/views/DeliveryCharges/index.blade.php` and `public/assets/js/delivery-charges.js` (KPI cards, dispatch coordinate picker + manual inputs, gap warning, searchable rate table, modal CRUD, `PATCH` status switch, `DELETE` confirmation).
  - Admin Order Details (`resources/views/Order/order-details.blade.php`): displays recorded `Delivery Charge` and `Delivery Distance & Tier` snapshot.
- **Customer Address & Storefront Checkout**:
  - `DeliverAddressRequest` & `Api\DeliveryAddressController`: validates `latitude` (`-90..90`), `longitude` (`-180..180`), `location_source`, and records `location_confirmed_at`.
  - Storefront `storefront/src/lib/customer-contracts.ts`, `customer-screen.tsx`, `secure-checkout.tsx`, and `fashion.css`: interactive pin grid, optional browser geolocation helper, manual coordinate entry, automatic checkout quote recalculation with stale-response sequence guarding, distance display, out-of-coverage blocking, and historical order snapshot preservation.

## 6. Configuration & Migration Requirements

- Environment variables (`config/delivery.php`):
  - `DELIVERY_CALCULATION_METHOD` (default `haversine`)
  - `DELIVERY_OSRM_URL` (optional, required only when `calculation_method=osrm`)
  - `DELIVERY_GOOGLE_ROUTES_API_KEY` (optional, required only when `calculation_method=google_routes`)
  - `DELIVERY_PROVIDER_TIMEOUT_SECONDS` (default `5`), `DELIVERY_ROUTE_CACHE_TTL_SECONDS` (default `900`)
- Pending normal DB migration: `2026_12_08_000003_create_distance_delivery_charges_tables.php` was **not** executed against `e-comm` during this task (requires explicit cutover approval).

## 7. Verification Results (Isolated Environments)

- **Laravel PHPUnit (`STOREFRONT_RATE_LIMIT_STORE=array`, SQLite `:memory:`)**:
  - `DistanceDeliveryTest` + `StorefrontTransactionsTest` + `StorefrontShoppingStateTest` + `AdminSidebarTest` + `FinalHardeningTest`: **51 passed (431 assertions)**, exit `0`.
- **Isolated MySQL 8.4 (`127.0.0.1:3339`, schema `vanthara_checkout_test_20261208122746`)**:
  - Fresh migration, column/index checks, and concurrent overlapping rate creation (`proc_open` barrier): **1 created, 1 overlap rejected, 1 active rate**, exit `0`.
- **Storefront Checks (`storefront/`)**:
  - `npm run typecheck`, `npm test` (**59/59 passed**), `npm run build` (**34/34 routes compiled**), exit `0`.
- **Live Chromium End-to-End Verification (`1440px` & `393px`)**:
  - Restricted admin `403`, admin dispatch & rate CRUD (`0-5 km: ₹20`, `5-15 km: ₹50`), modal overlap rejection, customer pin display, automatic checkout fee calculation & address switching (`₹20 -> ₹50`), out-of-coverage blocking (`422`), COD order placement, rate edit (`₹50 -> ₹80`) preserving historical order (`₹50.00` / `1050`), zero horizontal overflow, zero unexpected errors, exit `0`.

## 8. Remaining Commercial Decisions & Limitations

- Normal `e-comm` database migration and production checkout (`STOREFRONT_TEST_CHECKOUT`, `STOREFRONT_TEST_COD`) remain disabled until explicit owner approval.
- GST treatment on delivery charges (`STOREFRONT_TEST_SHIPPING_TAX_BPS`) and whether delivery fees are refundable on partial/full returns require commercial sign-off before production enablement.
- Road-distance routing (`osrm` / `google_routes`) requires provisioning server-side routing endpoints/keys if road distance is preferred over straight-line Haversine.

## 9. Revised Manual Delivery Collection Policy (`manual_collection`, 2026-12-09)

Per owner direction, checkout now operates under `STOREFRONT_DELIVERY_POLICY=manual_collection` (default in `config/storefront.php`, `.env`, and `.env.example`):

- **Informational Rates Only**: Admin `Delivery Charges` (`Settings > Shipping & Delivery > Delivery Charges`) continues to manage `delivery_charge_rates` cleanly; active rates are exposed via `GET /api/delivery-charges` and shown in the **Delivery & returns** disclosure on product pages (`storefront/src/app/products/[slug]/page.tsx`) with the notice that delivery charges are confirmed by the shop team after order placement and collected separately. When no active rates exist, the rate table is hidden without fake rates or admin warnings.
- **No Checkout Distance Dependencies**: Under `manual_collection`, `CheckoutPricing::calculate()` and `CheckoutReadiness::report()` do not invoke `DeliveryChargeService` or `DistanceCalculator`, do not require dispatch coordinates, customer coordinates, `location_confirmed_at`, active rate tiers, state-based `shipping_minor`, or `STOREFRONT_TEST_SHIPPING_TAX_BPS`. Customer address forms in `customer-screen.tsx` and checkout in `secure-checkout.tsx` contain no location pin, GPS, or coordinate inputs.
- **Checkout Totals & Historical Preservation**: Checkout records merchandise subtotal, discounts, and product GST (`shipping_minor = 0`, `delivery_method = 'manual_collection'`, `delivery_distance_m = null`, `delivery_rate_id = null`), while `secure-checkout.tsx` shows `Confirmed separately` and `"Delivery charges are not included in this order total. Our team will confirm the applicable charge separately."` Historical orders retain their recorded `delivery_charge` and delivery snapshots.
- **Manual Collection Accounting Note**: Delivery fees determined and collected separately by the shop owner after order placement are outside the order's `FinancialLedger` entry until a dedicated delivery-adjustment/collection accounting workflow is explicitly authorized.
- **Verification**: `ManualDeliveryCollectionTest`, `LocalCodCheckoutTest`, `CheckoutActivationModesTest`, `DistanceDeliveryTest`, `StorefrontTransactionsTest`, and `StorefrontShoppingStateTest` passed (**54 passed, 446 assertions**); Storefront `typecheck`, `npm test` (**60 passed**), `next build` (**34/34 routes**), Pint `--test`, and Chromium E2E (`LOCAL_COD_CHECKOUT_BROWSER_OK`) passed.