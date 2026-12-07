# Credential Rotation & Secret Remediation Runbook

**Status**: **PREPARED — NOT EXECUTED.** No `APP_KEY` regeneration, live secret rotation, or Git history rewrite was performed. Never print actual secret values into logs, code, or reports.

---

## 1. Exposed Secret Categories & Blast Radius

Prior historical audit (`docs/runbooks/APP-KEY-REMEDIATION.md`) confirmed that an earlier `.env` containing a non-empty `APP_KEY` (`0dda0390383e`, `0ca10169687d`) and a built-in seeded admin password (`AdminTableSeeder` before explicit env provisioning) reached `origin/main`. Root `.env` and `storefront/.env.local` are now removed from the index and ignored in `.gitignore`, while commit history preserves the historical revisions until a separately authorized history cleanup occurs.

### Secret Categories Requiring Coordinated Rotation Before Production

| Secret Category | Dependency & Impact | Required Action |
| --- | --- | --- |
| **`APP_KEY`** (`Laravel` AES-256-CBC) | Encrypts cookies (`EncryptCookies`), signed/temporary URLs, optional encrypted session stores (`SESSION_ENCRYPT`), password-reset token HMAC generation, and encrypted entity IDs (`Product::$appends`, `ProductResource`, `CategoryResource`, `SubCategoryResource`, `OrderHistoryResource`, Blade `/customers/purchase-history/{id}`, `/order-details/{id}`, `/sales-return/{id}`). | Generate fresh key in target secret store only during approved rotation window; do **not** retain the exposed Git-history key indefinitely in `APP_PREVIOUS_KEYS`. |
| **Admin Passwords (`users.password`)** | Legacy admin accounts seeded before explicit `AdminTableSeeder` env enforcement (`VANTHARA_BOOTSTRAP_ADMIN_PASSWORD >= 16 chars`). | Force password reset for all existing admin accounts (`users`) and revoke remember-me tokens (`remember_token = null`) + active `sessions` rows. |
| **Storefront Session Secret (`STOREFRONT_SESSION_SECRET`)** | Next.js `vanthara_session` AES-256-GCM HttpOnly cookie sealing Sanctum customer bearer tokens. | Rotate separately (>= 32 chars random) in Next.js server environment; forces clean customer re-login without touching DB hashes. |
| **Catalog Revalidation Secret (`STOREFRONT_CATALOG_REVALIDATE_SECRET`)** | Bearer token between Laravel `CatalogInvalidation` and Next.js `/api/catalog/revalidate`. | Provision unique 32+ char secret identically on both Laravel and Next.js server envs. |
| **Payment & Webhook Secrets (`RAZORPAY_*`)** | Razorpay test/live API keys, secret, and `X-Razorpay-Signature` HMAC webhook secrets (`webhook_secret` + bounded `previous_webhook_secrets`). | Keep separate per environment; use `STOREFRONT_RAZORPAY_PREVIOUS_WEBHOOK_SECRETS` **only** during planned Razorpay webhook secret overlap windows, then clear. |
| **DB, Mail & Pusher/Broadcast Credentials** | `DB_PASSWORD`, `MAIL_PASSWORD`, `PUSHER_APP_SECRET`. | Rotate any host credentials potentially shared with developer machines or exposed artifacts. |

---

## 2. Encrypted Database & Payload Dependencies Audit

- **Encrypted DB columns/casts**: Source inspection confirms **no custom encrypted Eloquent casts**, no `Crypt::encryptString` columns, and no `ShouldBeEncrypted` queued jobs. Historical `orders`, `order_items`, `payments`, `storefront_financial_entries`, `storefront_checkouts`, `storefront_replacement_reservations`, and PDF document hashes (`OrderDocuments`) use plain integer/decimal/JSON snapshots — **unaffected by `APP_KEY` rotation**.
- **Relational IDs vs Encrypted URLs**: Primary/foreign keys (`product_id`, `variant_id`, `order_id`, `customer_id`, `cart_id`, `return_id`) are **plain integers**, not encrypted. Only API transport identifiers (`ProductResource::product_id`, `OrderHistoryResource::items.*.product_id`) and some legacy admin blade links (`encrypt($order_id)`) depend on `APP_KEY`.
- **Legacy `decrypt()` Deserialization Risk**: `decrypt()` uses PHP serialization by default for Laravel encrypted payloads. Retaining a Git-exposed `APP_KEY` in `APP_PREVIOUS_KEYS` permits attacker-crafted ciphertext forged with the leaked key. **Do not retain compromised keys indefinitely as a decryption fallback.**

---

## 3. Safe Rotation Procedure (Execute Only When Authorized)

1. **Snapshot & Backup First**: Take encrypted consistent backups of the target database and private storage (`storage/app/private/`) before touching keys.
2. **Coordinate Maintenance Window**: Run `php artisan down --retry=60` and stop `queue:work` / scheduler cron.
3. **Clear Old Sessions & Tokens**:
   - Invalidate Laravel admin sessions (`sessions` table truncate or driver flush) and clear `users.remember_token`.
   - Review any active customer password-reset rows (`password_reset_tokens`) and Sanctum tokens (`personal_access_tokens`) if compromise scope warrants re-auth.
4. **Rotate Keys Together**:
   - Update `APP_KEY` (and `STOREFRONT_SESSION_SECRET`, `STOREFRONT_CATALOG_REVALIDATE_SECRET`, DB/mail/Razorpay credentials) inside the deployment secret manager—never commit to Git or run `php artisan key:generate` against a live shared `.env` casually.
5. **Invalidate Catalog & SSR Caches**:
   - Clear Laravel config/route/view caches (`php artisan optimize:clear` then rebuild in target environment).
   - Restart Next.js BFF/SSR service and trigger catalog cache invalidation (`/api/catalog/revalidate`) so cached ISR pages immediately replace old `APP_KEY`-encrypted product/category IDs with freshly encrypted IDs (`public_id` & `slug` remain stable).
6. **Verify & Restore Service**:
   - Smoke-test admin login, `/products`, `/customers`, Next.js product browsing, cart add (`encrypt($product_id)` round-trip), and `POST /logout` before running `php artisan up`.

See [APP-KEY-REMEDIATION.md](file:///c:/laragon/www/vanthara-main/docs/runbooks/APP-KEY-REMEDIATION.md) for the historical exposure evidence and disposable key-rotation test helper (`php tests/Storefront/app-key-rehearsal.php`).
