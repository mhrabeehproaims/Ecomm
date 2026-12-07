# Clothing Catalogue Migration Runbook

This runbook documents the verified migration, master seeding, inventory cutover/backfill, reconciliation, and backup-restore procedures prepared during **Phase 2E**. All rehearsals ran exclusively against isolated MySQL `8.4.3` schemas on port `3339` (`storage/framework/testing/mysql-checkout-20261113/`) and isolated SQLite `:memory:` test runs; the normal application database (`e-comm`) has **not** been mutated.

## 1. Current Baseline Assessment of `e-comm` (Read-Only Snapshot)

Observed read-only baseline of the configured MySQL `8.4.3` database (`e-comm`, zero writes performed):

- **Applied migrations**: `56` of `60` migrations (`0001_01_01_000000_create_users_table` through `2026_12_05_000001_create_clothing_catalogue`).
- **Pending migrations (`4`)**:
  1. `2026_12_07_000001_add_return_receipt_inspection_restock`
  2. `2026_12_07_000002_add_variant_exchange_and_reservations`
  3. `2026_12_07_000003_add_phase2d3_expiry_and_permissions`
  4. `2026_12_07_000004_add_admin_abilities_to_users`
- **Catalog & inventory**:
  - `products`: `2` rows (`2` active, `0` inactive, `variant_inventory = 0` on both, sum of `products.stock = 10`).
    - Product `#1` (`Premium Shirt`): `status = 1`, legacy `size_id = 1` (`"Medium"`, `size_group_id = null`, `code = null`), `stock = 10`, `minimum_stock = 5`, `tax_schedule_id = null`, `primary_price = 'special_price'`, `mrp = 1500.00`, `retail = 0.00`, `special_price = 1100.00`.
    - Product `#2` (`Pants`): `status = 1`, `size_id = null`, `stock = 0`, `minimum_stock = 0`, `tax_schedule_id = null`, `primary_price = 'special_price'`, `mrp = 2500.00`, `retail = 0.00`, `special_price = 2000.00`.
  - `product_variants`: `0` rows.
  - `product_images`: `5` rows (Product `#1`: `2`; Product `#2`: `3`).
  - `sizes`: `2` rows (`1`: `"Medium"`, `2`: `"XL"`).
  - `clothing_masters`: `0` rows; `size_charts`: `0` rows.
  - `tax_schedules`: `0` rows (`taxes = []`).
- **Carts, orders & financial ledger**:
  - `carts`: `1` row (`cart_id = 2`, `product_id = 1`, `variant_id = null`, `quantity = 5`, `price = 1100.00`, `options = null`).
  - `wishlists = 0`, `orders = 0`, `order_items = 0`, `payments = 0`, `sales_returns = 0`, `sales_return_items = 0`, `storefront_checkouts = 0`, `storefront_payment_attempts = 0`, `storefront_refunds = 0`, `storefront_financial_entries = 0`.
  - `stock_management`: `2` audit rows.
  - `users`: `1` admin user (`manage_catalogue = 1`, `return_abilities = null`).

### Pre-Activation Data Gaps Discovered on `e-comm`

1. **Missing GST tax schedules**: Both existing products have `tax_schedule_id = null` and `tax_schedules` is empty. Storefront checkout pricing requires an active GST schedule before production checkout can succeed.
2. **Legacy size label (`"Medium"`)**: `ClothingMasterSeeder` matches existing sizes case-sensitively by `size_name` (`'XS', 'S', 'M', 'L', 'XL', 'XXL'`). It reuses `"XL"` (`size_id = 2`) without duplication and creates `"M"` under the `Alphabetic` size group, leaving legacy `size_id = 1` (`"Medium"`) intact on Product `#1` so its foreign key is never broken. Operators should map/assign Product `#1` to an appropriate size group/variant set before merchandising additional variants.
3. **Retail price vs primary price**: Both products currently use `primary_price = 'special_price'` with `retail = 0.00`, and Product `#2` has `0` stock (`LEGACY-2-DEFAULT` created with `stock = 0`).

---

## 2. Pre-Cutover Conditions & Hard Blockers

Do **not** run cutover on the live/application database until all of the following are satisfied:

1. **Commercial & finance approvals**: Required decisions in `docs/STOREFRONT-COMMERCIAL-DECISIONS.md` are explicitly approved and documented.
2. **Full consistent backup created**: Logical SQL dump + storage assets snapshot (`storage/app/public/`, `public/assets/`) taken immediately before entering maintenance mode, with checksum verification tested against a throwaway restore schema.
3. **Dry-run blocker counts are zero**: Run `php artisan catalogue:backfill --dry-run --json` and verify all blocking counters are `0`:
   - `negative_legacy_stock === 0`
   - `legacy_reservations === 0` (release or expire any active `storefront_checkouts` in `reserved` state without variant breakdown first)
   - `legacy_pending_orders === 0` (resolve or cancel unpaid pre-cutover `orders` in `pending` / `awaiting_payment` without variant breakdown before cutover)
   - `unmapped_cart_options === 0` (assign structured `variant_id` or clean unmapped custom text cart `options`)
   - `aggregate_mismatches === 0` (any already-cutover `variant_inventory = 1` product must satisfy `products.stock == SUM(product_variants.stock)`)
4. **Checkout & exchange activation flags remain safe**: Do not enable `STOREFRONT_TEST_CHECKOUT`, `STOREFRONT_TEST_COD`, or `STOREFRONT_TEST_VARIANT_EXCHANGE` in production without explicit owner sign-off and production policy configuration.

---

## 3. Exact Cutover Sequence

> **Maintenance Mode Guarantee**: `App\Services\Catalogue\CatalogueBackfill::apply()` refuses to run unless `app()->isDownForMaintenance()` is `true` (`RuntimeException`). Legacy unmigrated traffic and `--apply` must never overlap.

1. **Capture pre-cutover baseline counts & backup**:
   ```bash
   mysqldump --single-transaction --routines --triggers <db> > pre_cutover_backup.sql
   php artisan migrate:status
   php artisan catalogue:backfill --dry-run --json
   ```
   *(If `migrate` has not yet added clothing columns on an older schema, take the baseline table counts/checksums before `migrate`, run step 3, and then run `--dry-run --json` before maintenance cutover.)*

2. **Put application in maintenance mode** (after draining active checkout reservations or verifying `legacy_reservations = 0` and `legacy_pending_orders = 0`):
   ```bash
   php artisan down --retry=60
   ```

3. **Apply pending schema migrations**:
   ```bash
   php artisan migrate --force
   ```

4. **Seed clothing masters (non-destructive, additive)**:
   ```bash
   php artisan db:seed --class=ClothingMasterSeeder --force
   ```
   Verify `sizes` rows and verify legacy `"Medium"` / existing records were preserved without duplicate `'XS'/'S'/'M'/'L'/'XL'/'XXL'` names.

5. **Dry-run preflight & idempotent backfill**:
   ```bash
   php artisan catalogue:backfill --dry-run --json
   php artisan catalogue:backfill --apply --json
   ```
   - Review JSON output: verify `awaiting_cutover === 0`, `aggregate_mismatches === 0`, and `variant_available === parent_available`.
   - Re-run `--apply --json` if validating idempotency; second run must produce zero additional stock movements or variant rows and identical variant stock totals.

6. **Verify config & permission readiness**:
   - Confirm `config('storefront.variant_exchange_enabled')` reflects the approved release state (`false` by default until approved).
   - Confirm existing `manage_catalogue = 1` admins with `return_abilities = null` still resolve all 9 return/exchange gates (`view-returns`, `approve-returns`, `receive-returns`, `inspect-returns`, `restock-returns`, `reserve-exchanges`, `fulfill-exchanges`, `cancel-exchanges`, `process-refunds`).
   - Confirm public `/storage/` symlink (`php artisan storage:link` if missing) and `public/assets/` are served by the web server.

7. **Run post-cutover inventory & financial reconciliation checks** (Section 4), verify `0` discrepancies, then exit maintenance mode:
   ```bash
   php artisan up
   ```

8. **Verify background scheduler/maintenance readiness** *(including post-disable cleanup)*:
   - Ensure cron/Task Scheduler runs `php artisan schedule:run` every minute, executing database-mutexed `storefront:financial-maintenance` and `storefront:expire-exchange-reservations`, alongside `php artisan queue:work database --queue=storefront-financial --sleep=1 --tries=3 --timeout=60` (`retry_after = 90`).
   - As verified in Phase 2F (`CheckoutAccess::cleanupEnabled()`), cleanup/expiry continues draining active checkout and exchange reservations even when creation flags are paused, while staying strictly disabled in `production` / `e-comm` without a separate production adapter.
   - Monitor `php artisan storefront:financial-status` (nonzero exit indicates unresolved `storefront_operational_alerts`). See [CLOTHING-CATALOGUE-FINAL-RELEASE-AUDIT.md](CLOTHING-CATALOGUE-FINAL-RELEASE-AUDIT.md) for the complete release-readiness checklist.

---

## 4. Inventory & Financial Reconciliation Queries

Run these read-only checks after `catalogue:backfill --apply` (all must return `0` rows / matching sums):

1. **Products awaiting cutover**:
   ```sql
   SELECT COUNT(*) AS awaiting_cutover FROM products WHERE variant_inventory = 0;
   ```
2. **Parent stock vs variant stock aggregate mismatch**:
   ```sql
   SELECT p.product_id, p.stock AS parent_stock, COALESCE(SUM(v.stock), 0) AS variant_sum
   FROM products p
   LEFT JOIN product_variants v ON v.product_id = p.product_id
   WHERE p.variant_inventory = 1
   GROUP BY p.product_id, p.stock
   HAVING p.stock != COALESCE(SUM(v.stock), 0);
   ```
3. **Variant stock vs `stock_management` net movements**:
   - Any post-cutover `ProductInventoryService` movements have non-null `variant_id` and unique `event_key`; verify no duplicate `event_key` values and verify active/inactive variants stay summed into `products.stock`.
4. **Historical order items integrity**:
   - `order_items.variant_id` created pre-cutover MUST remain `NULL` (`CatalogueBackfill` must never fabricate historical variant identity).
   - `orders.total_amount`, `order_items`, `payments`, `storefront_financial_entries`, and `sales_returns` counts & row checksums must match pre-cutover baselines identically.
5. **Active cart rows integrity**:
   - `SUM(carts.quantity)` per user/product must equal the pre-cutover sum; merged duplicate unmapped cart rows retain audit trail (`quantity = 0, variant_id = NULL`) with the combined quantity assigned to the survivor row's backfilled `variant_id`.

---

## 5. Rollback & Restore Procedure

Because Laravel migrations include destructive reverse steps (dropping columns/tables added by clothing/return/exchange migrations) and because `--apply` sets `variant_inventory = 1` and assigns cart `variant_id` links:

- **Do not run `migrate:rollback` on a populated production/staging database.**
- **Restore from the pre-cutover logical backup (`pre_cutover_backup.sql`)**:
  1. Ensure `php artisan down` is active and stop queue workers / scheduler crons.
  2. Recreate or restore the target schema from `pre_cutover_backup.sql`.
  3. Verify `migrations` table count, `products.stock` sums, `carts`, `orders`, and `storefront_financial_entries` match pre-cutover baseline hashes.
  4. Check out the previous application artifact/release tag if code deployment accompanied the cutover, clear compiled caches (`php artisan optimize:clear`), and bring the service back up with `php artisan up`.

**Rehearsed in Phase 2E**: Restoring `e-comm` backup into isolated schema `vanthara_checkout_test_20261207130003` produced an exact checksum match (`backup_restore_checksum_match: true`) against the original `e-comm` `products`, `sizes`, `product_images`, `carts`, and `stock_management` snapshot.

**Local `e-comm` Cutover Executed (`2026-12-07`)**:
- Pre-cutover backup saved outside tracked directories (`192,870` bytes, SHA-256 `9265b0a0f8c5e7162363b51d929d9cbdce1b5abbd53ed478d642a8a652517595`), restored into isolated MySQL `3339` schema `vanthara_checkout_test_20261207170001` (`restore_checksum_match: true`), and verified through final 4-migration rehearsal + double `catalogue:backfill --apply`.
- Cutover applied to `127.0.0.1:3306/e-comm`: `56 -> 60` migrations applied (`0` pending), `35` `clothing_masters` across `9` kinds + `XS/S/M/L/XXL` (`XL` reused as `size_id = 2`, `"Medium"` preserved as `size_id = 1`), `2` products converted to `variant_inventory = 1` with `LEGACY-1-DEFAULT` (`stock = 10`) and `LEGACY-2-DEFAULT` (`stock = 0`), `cart_id = 2` linked to `variant_id = 1` (`quantity = 5`), **`0` aggregate mismatches**, `orders = 0`, `storefront_financial_entries = 0`, all admin gates preserved, and test/COD/exchange creation flags kept `false`. Production/staging schemas still require the full pre-flight & backup procedure above.
