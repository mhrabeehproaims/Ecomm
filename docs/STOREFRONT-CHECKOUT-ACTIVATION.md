# Storefront Checkout Activation & Operating Modes

## 1. Current Checkout Architecture

- **Authoritative Backend Pricing & Transactions**:
  - `CheckoutPricing::calculate()` computes product prices, offers, proportional coupon discounts, GST (`tax_schedules` + `storefront.shipping_tax_basis_points`), distance-based delivery fees (`DeliveryChargeService`) or legacy state rates, and integer paise totals (`subtotal_minor`, `discount_minor`, `tax_minor`, `shipping_minor`, `total_minor`).
  - `CheckoutService::quote()` persists `storefront_quotes` with a SHA-256 `fingerprint` and 10-minute expiry (`quote_minutes`).
  - `CheckoutService::place()` acquires customer/cart/product/variant/coupon locks, re-evaluates `CheckoutPricing::calculate()`, rejects stale quotes (`409`), reserves inventory atomically via `ProductInventoryService::move()`, records `orders` + `storefront_checkouts` + `outbox`, and commits COD orders or initiates Razorpay orders via `PaymentService::start()`.
- **Storefront BFF (`storefront/src/app/api/customer/[action]/route.ts`, `customer-server.ts`)**:
  - Proxies authenticated Sanctum requests server-side without exposing bearer tokens to browser JavaScript.
  - Verifies backend `/api/checkout/capabilities` (`checkoutAvailability()`) before permitting transactional routes.

## 2. Implemented Checkout Operating Modes

Centralized in `App\Services\Storefront\CheckoutAccess` and `config/storefront.php`:

| Mode | `STOREFRONT_CHECKOUT_MODE` | `STOREFRONT_LIVE_CHECKOUT_AUTHORIZED` | Database Requirement | `/__storefront-test/identity` Required? | Behavior |
| --- | --- | --- | --- | --- | --- |
| **Disabled** *(Default)* | `disabled` | `false` | Any | No | Transactional `quote`, `orders`, `cancel`, and `razorpay/*` return HTTP `503`. Non-transactional `POST /api/checkout/preview` lets customers preview delivery charge and estimated total without reserving stock or writing orders. |
| **Local COD** *(Local Only)* | `disabled` (`STOREFRONT_CHECKOUT_ENABLED=true`, `STOREFRONT_COD_ENABLED=true`, `STOREFRONT_RAZORPAY_ENABLED=false`) | `false` | Local / Testing (`APP_ENV=local` or `testing`; blocked in `production`) | No | Authorizes Cash on Delivery (`cod`) checkout on the local development database while keeping Razorpay disabled (`422` on quote, `503` on `/api/razorpay/payment`). |
| **Sandbox** | `sandbox` | `false` | `safeTestDatabase()` only (blocks `e-comm` and `production`) | Yes (Next.js verifies `STOREFRONT_SANDBOX_TRANSACTIONS=true` + isolated marker) | Full test checkout, inventory reservation, and `rzp_test_` gateway flow (when `STOREFRONT_RAZORPAY_ENABLED=true`) on isolated test databases only. |
| **Live** | `live` | `true` | Normal operational database | No | Authorized commercial checkout; additionally requires `CheckoutReadiness::passesForLive()` to pass before activating. Fails closed to `disabled` if any readiness check fails. |

## 2a. Local COD-Only Configuration & Temporary Razorpay Disabling

The local development `.env` is configured for authorized COD-only checkout with manual delivery collection:

```dotenv
STOREFRONT_CHECKOUT_ENABLED=true
STOREFRONT_COD_ENABLED=true
STOREFRONT_RAZORPAY_ENABLED=false
STOREFRONT_DELIVERY_POLICY=manual_collection
```

- **Manual Delivery Collection (`STOREFRONT_DELIVERY_POLICY=manual_collection`)**:
  - `CheckoutAccess::deliveryPolicy()` defaults to `manual_collection` (only `automatic` runs distance/state shipping calculation).
  - Under `manual_collection`, `CheckoutPricing` and `CheckoutReadiness` skip `DeliveryChargeService`, `DistanceCalculator`, dispatch/customer coordinates, active delivery rates, state shipping fallbacks, and `STOREFRONT_TEST_SHIPPING_TAX_BPS`. Checkout totals include merchandise, discounts, and product GST (`shipping_minor = 0`, `delivery_method = 'manual_collection'`), and the shop owner determines/collects delivery fees separately.

- **Razorpay Disabling Mechanism**:
  - `CheckoutAccess::razorpayEnabled()` returns `false` in `local_cod` mode or whenever `STOREFRONT_RAZORPAY_ENABLED=false`.
  - `GET /api/checkout/capabilities` exposes `razorpayEnabled: false`, `codEnabled: true`, `availablePaymentMethods: ["cod"]`, and `defaultPaymentMethod: "cod"`.
  - `CheckoutPricing::calculate()` rejects transactional `payment_method: "online"` quotes (`422`) and `PaymentService::start()` blocks `POST /api/razorpay/payment` (`503`) via `CheckoutAccess::assertRazorpayCheckoutEnabled()`.
  - Existing Razorpay services, `WebhookProcessor`, `PaymentService::confirm/failed/verify`, `RefundService`, and `ProviderRefunds` remain intact for historical transactions, webhooks, reconciliation, and refunds.
  - In Next.js (`SecureCheckout`), when `['cod']` is the sole available method, the payment dropdown is hidden, COD is auto-selected, a Cash on Delivery payment card is displayed, and the unavailable banner is removed.
- **Re-enabling Razorpay in the Future**:
  1. Provision valid Razorpay credentials (`STOREFRONT_RAZORPAY_TEST_KEY`, `STOREFRONT_RAZORPAY_TEST_SECRET`, `STOREFRONT_RAZORPAY_WEBHOOK_SECRET`).
  2. Set `STOREFRONT_RAZORPAY_ENABLED=true` (and for production/live checkout, configure `STOREFRONT_CHECKOUT_MODE=live` and `STOREFRONT_LIVE_CHECKOUT_AUTHORIZED=true` after `CheckoutReadiness::passesForLive()` passes).
  3. Clear/warm config cache if cached (`php artisan config:cache`).

## 3. Production Readiness Checks (`CheckoutReadiness::report()`)

`CheckoutReadiness::report()` verifies:
1. `app_key`: `APP_KEY` configured (`>= 16` chars).
2. `tax_schedules`: Active `tax_schedules` exist and no active product has `tax_schedule_id = null`.
3. `shipping_tax`: `STOREFRONT_TEST_SHIPPING_TAX_BPS` (delivery GST basis points `0..10000`) explicitly configured.
4. `delivery_configured`: `delivery_settings.is_enabled` with valid dispatch coordinates and `>= 1` active `delivery_charge_rates` row (or explicit `STOREFRONT_TEST_SHIPPING_MINOR`).
5. `razorpay_configured`: Valid Razorpay key (`rzp_live_` required in `production`), secret, and webhook secret.
6. Explicit commercial policy flags (`STOREFRONT_TEST_COD`, `STOREFRONT_TEST_VARIANT_EXCHANGE`) remain `false` unless separately approved.

## 4. Safe Local Acceptance Workflow (Without Touching `e-comm`)

Run the isolated checkout/delivery test environment using a dedicated SQLite run under `storage/framework/testing/` or the isolated MySQL `8.4` datadir (`127.0.0.1:3339`):
1. Run `php artisan test tests/Feature/CheckoutActivationModesTest.php tests/Feature/DistanceDeliveryTest.php tests/Feature/StorefrontTransactionsTest.php` with `STOREFRONT_RATE_LIMIT_STORE=array`.
2. For browser testing, boot the isolated Laravel router (`STOREFRONT_TEST_CHECKOUT=true`, `STOREFRONT_CHECKOUT_MODE=sandbox`) and Next.js (`STOREFRONT_SANDBOX_TRANSACTIONS=true`) against an isolated `clothing-admin-*` SQLite database, never `e-comm`.

## 5. Exact Future Live Activation Procedure

Do **not** execute until all commercial decisions in `docs/STOREFRONT-COMMERCIAL-DECISIONS.md` and `docs/CLOTHING-CATALOGUE-FINAL-RELEASE-AUDIT.md` are signed off:
1. Apply pending database migrations (`2026_12_08_000001`, `000002`, `000003`) to the operational database after backup and maintenance-mode rehearsal.
2. Seed/configure active GST `tax_schedules` and assign `tax_schedule_id` to every active product; configure `STOREFRONT_TEST_SHIPPING_TAX_BPS`.
3. Configure Store Dispatch Location (`delivery_settings`) and active `delivery_charge_rates` in Admin (`Settings > Shipping & Delivery > Delivery Charges`).
4. Provision live Razorpay credentials (`STOREFRONT_RAZORPAY_TEST_KEY=rzp_live_...`, `STOREFRONT_RAZORPAY_TEST_SECRET`, `STOREFRONT_RAZORPAY_WEBHOOK_SECRET`), ensure queue worker and `schedule:run` (`storefront:financial-maintenance`) are supervised, and rotate any exposed development credentials per `docs/CREDENTIAL-ROTATION-RUNBOOK.md`.
5. Confirm `CheckoutReadiness::report()['ready_for_live'] === true`, then set `STOREFRONT_CHECKOUT_MODE=live` and `STOREFRONT_LIVE_CHECKOUT_AUTHORIZED=true` in Laravel `.env` (and keep `STOREFRONT_TEST_COD=false` / `STOREFRONT_TEST_VARIANT_EXCHANGE=false` unless separately approved).
6. Clear and warm config cache (`php artisan config:cache`), verify `GET /api/checkout/capabilities` returns `checkoutMode: "live"` and `checkoutEnabled: true`, and verify a controlled live ₹1 smoke order + webhook capture + reconciliation.

## 6. Verification Results

- `LocalCodCheckoutTest`, `CheckoutActivationModesTest`, `DistanceDeliveryTest`, `StorefrontTransactionsTest`, `StorefrontShoppingStateTest`: **52 passed (412 assertions, exit 0)**, verifying `local_cod` mode, `422` rejection of `online` quotes, `503` blocking of `/api/razorpay/payment`, out-of-coverage address blocking, COD order creation (`unpaid`, inventory deducted once, idempotency), `CodAccounting` ledger collection on delivery, production blocking of `local_cod`, and `safeTestDatabase()` rejection of `e-comm` in `sandbox` mode.
- Pint `--test`: Passed across all 6 modified PHP files.
- Storefront (`storefront/`): `npm run typecheck`, `npm test` (**60 passed**), and `npm run build` (**34/34 routes**) passed.
- Live Chromium verification (`LOCAL_COD_CHECKOUT_BROWSER_OK`): Verified desktop (`1440px`) and mobile (`393px`) `/checkout` hides Razorpay and the payment dropdown, renders the Cash on Delivery card, displays `Total payable on delivery`, and places a COD order (`payment: unpaid · cod`) with zero console/HTTP `>= 500` errors and zero horizontal overflow.
