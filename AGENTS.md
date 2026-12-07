# Project guidance

Read `docs/DEVELOPMENT-HANDOVER.md` and `docs/CLOTHING-CATALOGUE-UPGRADE.md` before catalogue or checkout work. Historical reports in `docs/` can be superseded; check source and later reports before relying on them. `storefront/AGENTS.md` also applies within the Next.js app.

- Do not mutate the normal application database, run destructive migrations, enable production checkout, commit, or push without the user's approval. Use explicitly isolated databases and verify the actual connection before tests. Do not expose `.env` values.
- Preserve the existing Laravel/Sanctum transaction, payment, outbox and checkout access safeguards. Prices are server-calculated in minor units. Variant stock is authoritative after `variant_inventory` cutover; parent stock is the aggregate, including inactive variants.
- Inventory changes go through `ProductInventoryService` with stable idempotency keys; preserve lock ordering and the reservation/release lifecycle. Do not invent historical variant identity or automatically restock storefront refunds.
- Use the PHPUnit SQLite in-memory configuration and the guarded MySQL harness in `tests/Storefront/`; inspect isolation before invoking migrations. The MySQL harness creates fresh test schemas only on its checked task-owned datadir. Never point tests at the application database.
- Verify actual results and limitations in the handover. Do not proceed to Phase 2B until Phase 2A is completed and verified.
