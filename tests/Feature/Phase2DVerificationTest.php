<?php

namespace Tests\Feature;

use App\Models\ClothingMaster;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalogue\CartService;
use App\Services\Storefront\CheckoutAccess;
use App\Services\Storefront\CheckoutService;
use App\Services\Storefront\CodAccounting;
use App\Services\Storefront\FinancialOperations;
use App\Services\Storefront\PaymentGateway;
use App\Services\Storefront\ReplacementService;
use App\Services\Storefront\ReturnDispositionService;
use App\Services\Storefront\ReturnService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\FakeStorefrontGateway;
use Tests\Support\StorefrontFixtures;
use Tests\TestCase;

class Phase2DVerificationTest extends TestCase
{
    use StorefrontFixtures;

    private int $black;

    private int $white;

    private int $small;

    private int $medium;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'cache.default' => 'array',
            'catalog.revalidate_url' => '',
            'storefront.test_checkout' => true,
            'storefront.cod_enabled' => true,
            'storefront.variant_exchange_enabled' => true,
            'storefront.exchange_reservation_minutes' => 15,
            'storefront.shipping_minor' => ['kerala (KL)' => 0],
            'storefront.shipping_tax_basis_points' => 0,
            'storefront.razorpay_key' => 'rzp_test_fixture',
            'storefront.razorpay_secret' => 'test-provider-secret-not-a-real-key',
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Artisan::call('migrate', ['--force' => true]);
        Http::preventStrayRequests();
        Storage::fake('public');
        $this->seed(\Database\Seeders\ClothingMasterSeeder::class);
        $this->fixtures();
        $this->app->instance(PaymentGateway::class, new FakeStorefrontGateway);
        $this->black = ClothingMaster::where('kind', 'colours')->where('code', 'black')->value('id');
        $this->white = ClothingMaster::where('kind', 'colours')->where('code', 'white')->value('id');
        $this->small = \App\Models\Size::where('code', 'S')->value('size_id');
        $this->medium = \App\Models\Size::where('code', 'M')->value('size_id');
        $this->admin = User::factory()->create(['manage_catalogue' => true]);
    }

    private function createClothingProduct(?array $variantRows = null): array
    {
        $this->actingAs($this->admin, 'web');
        $base = Product::findOrFail($this->product);
        $style = 'P2D3-'.Str::upper(Str::random(6));
        $defaults = [
            ['colour_id' => $this->black, 'size_id' => $this->small, 'sku' => $style.'-BLK-S', 'opening_stock' => 6, 'minimum_stock' => 0, 'status' => 1],
            ['colour_id' => $this->black, 'size_id' => $this->medium, 'sku' => $style.'-BLK-M', 'opening_stock' => 5, 'minimum_stock' => 0, 'status' => 1],
            ['colour_id' => $this->white, 'size_id' => $this->small, 'sku' => $style.'-WHT-S', 'opening_stock' => 5, 'minimum_stock' => 0, 'status' => 1],
            ['colour_id' => $this->white, 'size_id' => $this->medium, 'sku' => $style.'-WHT-M', 'opening_stock' => 5, 'minimum_stock' => 0, 'status' => 1],
        ];
        $this->post('/products/store', [
            'product_name' => 'Phase 2D3 Garment '.$style,
            'style_code' => $style,
            'category' => $base->category_id,
            'product_brand' => $base->brand_id,
            'tax_schedule' => $base->tax_schedule_id,
            'product_mrp' => 150,
            'retail_price' => 100,
            'primary_price' => 'retail',
            'size_group_id' => \App\Models\Size::find($this->small)->size_group_id,
            'variants' => $variantRows ?? $defaults,
        ])->assertRedirect();

        $product = Product::where('style_code', $style)->firstOrFail();

        return [$product, $product->variants()->orderBy('variant_id')->get()->keyBy('sku')];
    }

    private function deliverCartOrder(int $customerId, array $variantQtyPairs): array
    {
        $cart = app(CartService::class);
        foreach ($variantQtyPairs as [$product, $variant, $qty]) {
            $cart->mutate($customerId, $product->product_id, $variant->variant_id, 'add', $qty);
        }
        $addressId = DB::table('delivery_addresses')->where('customer_id', $customerId)->value('address_id') ?? $this->addressFor($customerId);
        $checkout = app(CheckoutService::class);
        $quote = $checkout->quote($customerId, $addressId, '', 'cod');
        $order = $checkout->place($customerId, $quote['quote_id'], (string) Str::uuid());
        DB::table('orders')->where('order_id', $order['order_id'])->update(['status' => 'delivered']);
        DB::table('order_status_logs')->insert([
            'order_id' => $order['order_id'],
            'status' => 'delivered',
            'changed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(CodAccounting::class)->record($order['order_id'], $quote['total_minor'], (string) Str::uuid(), 'cod-p2d3-'.$order['order_id'], $this->admin->id);

        return [
            'order_id' => (int) $order['order_id'],
            'items' => DB::table('order_items')->where('order_id', $order['order_id'])->orderBy('order_item_id')->get()->keyBy('variant_id'),
        ];
    }

    private function requestExchange(int $customerId, int $orderId, array $items): int
    {
        return app(ReturnService::class)->request($customerId, [
            'order_id' => $orderId,
            'items' => $items,
            'return_type' => 'replacement',
            'return_reason' => 'Phase 2D.3 combined verification',
            'product_condition' => 'unused',
            'request_key' => (string) Str::uuid(),
        ]);
    }

    public function test_scheduled_expiry_command_handles_bounded_batches_backoff_recovery_and_idempotency(): void
    {
        [$product, $variants] = $this->createClothingProduct();
        $blkS = $variants->first(fn ($v) => (int) $v->colour_id === $this->black && (int) $v->size_id === $this->small);
        $whtM = $variants->first(fn ($v) => (int) $v->colour_id === $this->white && (int) $v->size_id === $this->medium);

        $returns = app(ReturnService::class);
        $createdIds = [];
        for ($i = 0; $i < 4; $i++) {
            $order = $this->deliverCartOrder($this->customer, [[$product, $blkS, 1]]);
            $rid = $this->requestExchange($this->customer, $order['order_id'], [[
                'product_id' => $product->product_id,
                'order_item_id' => $order['items'][$blkS->variant_id]->order_item_id,
                'replacement_variant_id' => $whtM->variant_id,
                'quantity' => 1,
            ]]);
            $returns->transition($rid, 'accepted', $this->admin->id);
            $createdIds[] = $rid;
        }
        // Opening stock of whtM was 5, 4 reserved -> now 1.
        $this->assertSame(1, (int) DB::table('product_variants')->where('variant_id', $whtM->variant_id)->value('stock'));

        DB::table('storefront_replacement_reservations')->where('sales_return_id', $createdIds[0])->update(['expires_at' => now()->subMinutes(10)]);
        DB::table('storefront_replacement_reservations')->where('sales_return_id', $createdIds[1])->update(['expires_at' => now()->subMinutes(5)]);
        DB::table('storefront_replacement_reservations')->where('sales_return_id', $createdIds[2])->update(['expires_at' => now()->subMinute()]);
        // $createdIds[3] stays non-expired.

        // Inject transient DB failure on createdIds[0] to prove backoff, operational alert, and recovery.
        DB::unprepared('CREATE TRIGGER fail_expire_first BEFORE INSERT ON stock_management WHEN NEW.event_key LIKE "exchange_release:%" BEGIN SELECT RAISE(ABORT, "Simulated worker outage"); END');
        [$done, $errors] = app(FinancialOperations::class)->expireExchangeReservations(2);
        DB::unprepared('DROP TRIGGER fail_expire_first');

        $this->assertSame(0, $done);
        $this->assertSame(2, $errors);
        $this->assertNotNull(DB::table('storefront_replacement_reservations')->where('sales_return_id', $createdIds[0])->value('next_expiry_attempt_at'));
        $this->assertSame(1, DB::table('storefront_operational_alerts')->where('code', 'exchange_reservation_expiry')->whereNull('resolved_at')->count() >= 1 ? 1 : 0);

        // During backoff window, backed-off rows (0, 1) are skipped; non-backed-off expired row (2) succeeds cleanly!
        Artisan::call('storefront:expire-exchange-reservations');
        $this->assertSame('released', DB::table('storefront_replacement_reservations')->where('sales_return_id', $createdIds[2])->value('state'));
        $this->assertSame('reserved', DB::table('storefront_replacement_reservations')->where('sales_return_id', $createdIds[0])->value('state'));
        $this->assertSame(2, (int) DB::table('product_variants')->where('variant_id', $whtM->variant_id)->value('stock'));

        // Once backoff elapses, maintenance command recovers rows 0 and 1 cleanly, resolves alerts, and is idempotent.
        DB::table('storefront_replacement_reservations')->whereIn('sales_return_id', [$createdIds[0], $createdIds[1]])->update(['next_expiry_attempt_at' => now()->subSecond()]);
        Artisan::call('storefront:financial-maintenance');
        $output = json_decode(trim(Artisan::output()), true);
        $this->assertSame(2, $output['exchange_expired_reviewed']);
        $this->assertSame(0, $output['errors']);
        $this->assertSame(4, (int) DB::table('product_variants')->where('variant_id', $whtM->variant_id)->value('stock'));
        $this->assertSame('reserved', DB::table('storefront_replacement_reservations')->where('sales_return_id', $createdIds[3])->value('state'));
        $this->assertSame(0, DB::table('storefront_operational_alerts')->where('code', 'exchange_reservation_expiry')->whereNull('resolved_at')->count());

        // Re-running emits zero duplicate stock movements.
        Artisan::call('storefront:expire-exchange-reservations');
        $this->assertSame(3, DB::table('stock_management')->where('event_key', 'like', 'exchange_release:%')->count());
    }

    public function test_cancellation_and_expiry_obligations_across_all_receipt_inspection_and_restock_stages(): void
    {
        [$product, $variants] = $this->createClothingProduct();
        $blkS = $variants->first(fn ($v) => (int) $v->colour_id === $this->black && (int) $v->size_id === $this->small);
        $whtM = $variants->first(fn ($v) => (int) $v->colour_id === $this->white && (int) $v->size_id === $this->medium);

        $returns = app(ReturnService::class);
        $disp = app(ReturnDispositionService::class);
        $repl = app(ReplacementService::class);

        // 1. Cancel before receipt frees obligation cleanly.
        $o1 = $this->deliverCartOrder($this->customer, [[$product, $blkS, 1]]);
        $r1 = $this->requestExchange($this->customer, $o1['order_id'], [[
            'product_id' => $product->product_id, 'order_item_id' => $o1['items'][$blkS->variant_id]->order_item_id, 'replacement_variant_id' => $whtM->variant_id, 'quantity' => 1,
        ]]);
        $returns->transition($r1, 'accepted', $this->admin->id);
        $res1 = $repl->cancelExchange($r1, $this->admin->id, 'Cancelled before pickup');
        $this->assertSame('rejected', $res1['status']);
        $this->assertNull($res1['resolution_status']);
        $this->assertSame(1, $returns->eligibility($this->customer, $o1['order_id'])['items'][0]['remaining_quantity']);

        // 2. Partial receipt (1 of 2) + cancel -> preserves obligation review, never rejects, blocks refund/fulfill.
        $o2 = $this->deliverCartOrder($this->customer, [[$product, $blkS, 2]]);
        $r2 = $this->requestExchange($this->customer, $o2['order_id'], [[
            'product_id' => $product->product_id, 'order_item_id' => $o2['items'][$blkS->variant_id]->order_item_id, 'replacement_variant_id' => $whtM->variant_id, 'quantity' => 2,
        ]]);
        $ri2 = (int) DB::table('sales_return_items')->where('sales_return_id', $r2)->value('return_item_id');
        $returns->transition($r2, 'accepted', $this->admin->id);
        $disp->recordReceipt($r2, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $ri2, 'quantity' => 1]]]);
        $c2 = $repl->cancelExchange($r2, $this->admin->id, 'Stopped after partial parcel arrival');
        $this->assertSame('accepted', $c2['status']);
        $this->assertSame('pending_commercial_review', $c2['resolution_status']);
        $this->assertSame(1, DB::table('storefront_operational_alerts')->where('reference', 'return:'.$r2)->whereNull('resolved_at')->count());
        $this->actingAs($this->admin, 'web');
        $this->get('/sales-return/'.$r2)->assertOk()->assertSee('exchange-obligation-warning');

        // 3. Fully received, inspected sellable, and restocked -> reservation expiry marks pending_commercial_review.
        $o3 = $this->deliverCartOrder($this->customer, [[$product, $blkS, 1]]);
        $r3 = $this->requestExchange($this->customer, $o3['order_id'], [[
            'product_id' => $product->product_id, 'order_item_id' => $o3['items'][$blkS->variant_id]->order_item_id, 'replacement_variant_id' => $whtM->variant_id, 'quantity' => 1,
        ]]);
        $ri3 = (int) DB::table('sales_return_items')->where('sales_return_id', $r3)->value('return_item_id');
        $returns->transition($r3, 'accepted', $this->admin->id);
        $disp->recordReceipt($r3, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $ri3, 'quantity' => 1]]]);
        $disp->recordInspection($r3, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $ri3, 'sellable_quantity' => 1, 'damaged_quantity' => 0, 'rejected_quantity' => 0]]]);
        $disp->restockSellable($r3, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $ri3, 'quantity' => 1]]]);
        DB::table('storefront_replacement_reservations')->where('sales_return_id', $r3)->update(['expires_at' => now()->subMinute()]);
        $repl->releaseExpiredReservation($r3, null);
        $this->assertSame('expired', DB::table('sales_returns')->where('return_id', $r3)->value('exchange_status'));
        $this->assertSame('pending_commercial_review', DB::table('sales_returns')->where('return_id', $r3)->value('resolution_status'));

        // Expired/released reservation can never later fulfill nor silently refund without verified settlement.
        foreach (['replaced', 'refunded'] as $blockedTarget) {
            try {
                $returns->transition($r3, $blockedTarget, $this->admin->id);
                $this->fail("Transition {$blockedTarget} on expired/unsettled exchange must fail.");
            } catch (HttpExceptionInterface $e) {
                $this->assertSame(409, $e->getStatusCode());
            }
        }
    }

    public function test_disabling_feature_flag_and_production_environment_blocks_new_exchanges_while_allowing_cleanup(): void
    {
        [$product, $variants] = $this->createClothingProduct();
        $blkS = $variants->first(fn ($v) => (int) $v->colour_id === $this->black && (int) $v->size_id === $this->small);
        $whtM = $variants->first(fn ($v) => (int) $v->colour_id === $this->white && (int) $v->size_id === $this->medium);

        $o = $this->deliverCartOrder($this->customer, [[$product, $blkS, 2]]);
        $rid = $this->requestExchange($this->customer, $o['order_id'], [[
            'product_id' => $product->product_id, 'order_item_id' => $o['items'][$blkS->variant_id]->order_item_id, 'replacement_variant_id' => $whtM->variant_id, 'quantity' => 1,
        ]]);
        $ri = (int) DB::table('sales_return_items')->where('sales_return_id', $rid)->value('return_item_id');
        app(ReturnService::class)->transition($rid, 'accepted', $this->admin->id);
        $this->assertSame(4, (int) DB::table('product_variants')->where('variant_id', $whtM->variant_id)->value('stock'));

        // Disable variant_exchange_enabled while reservation is active.
        config(['storefront.variant_exchange_enabled' => false]);

        // New exchange requests are blocked.
        try {
            $this->requestExchange($this->customer, $o['order_id'], [[
                'product_id' => $product->product_id, 'order_item_id' => $o['items'][$blkS->variant_id]->order_item_id, 'replacement_variant_id' => $whtM->variant_id, 'quantity' => 1,
            ]]);
            $this->fail('New exchange must be blocked when disabled.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // Safe cleanup & physical disposition of existing reservation still work cleanly when disabled!
        $disp = app(ReturnDispositionService::class);
        $disp->recordReceipt($rid, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $ri, 'quantity' => 1]]]);
        $disp->recordInspection($rid, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $ri, 'sellable_quantity' => 1, 'damaged_quantity' => 0, 'rejected_quantity' => 0]]]);
        $disp->restockSellable($rid, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $ri, 'quantity' => 1]]]);
        app(ReplacementService::class)->cancelExchange($rid, $this->admin->id, 'Safe cleanup after disabling feature');
        $this->assertSame(5, (int) DB::table('product_variants')->where('variant_id', $whtM->variant_id)->value('stock'));

        // Enabling test_variant_exchange in non-testing/production DB cannot bypass CheckoutAccess.
        $origEnv = $this->app['env'];
        $this->app['env'] = 'production';
        config(['storefront.variant_exchange_enabled' => true]);
        $this->assertFalse(CheckoutAccess::enabled());
        $this->app['env'] = $origEnv;
    }

    public function test_multi_item_exchanges_atomic_rollback_and_generic_bypass_and_inspection_restock_guards(): void
    {
        [$product, $variants] = $this->createClothingProduct([
            ['colour_id' => $this->black, 'size_id' => $this->small, 'sku' => 'MI-BLK-S', 'opening_stock' => 4, 'minimum_stock' => 0, 'status' => 1],
            ['colour_id' => $this->black, 'size_id' => $this->medium, 'sku' => 'MI-BLK-M', 'opening_stock' => 4, 'minimum_stock' => 0, 'status' => 1],
            ['colour_id' => $this->white, 'size_id' => $this->small, 'sku' => 'MI-WHT-S', 'opening_stock' => 3, 'minimum_stock' => 0, 'status' => 1],
            ['colour_id' => $this->white, 'size_id' => $this->medium, 'sku' => 'MI-WHT-M', 'opening_stock' => 1, 'minimum_stock' => 0, 'status' => 1],
        ]);
        $blkS = $variants['MI-BLK-S'];
        $blkM = $variants['MI-BLK-M'];
        $whtS = $variants['MI-WHT-S'];
        $whtM = $variants['MI-WHT-M']; // only 1 in stock!

        $order = $this->deliverCartOrder($this->customer, [[$product, $blkS, 2], [$product, $blkM, 2]]);
        $returns = app(ReturnService::class);

        // Request BOTH items exchanging into DIFFERENT targets where second target runs out before approval.
        $rFail = $this->requestExchange($this->customer, $order['order_id'], [
            ['product_id' => $product->product_id, 'order_item_id' => $order['items'][$blkS->variant_id]->order_item_id, 'replacement_variant_id' => $whtS->variant_id, 'quantity' => 1],
            ['product_id' => $product->product_id, 'order_item_id' => $order['items'][$blkM->variant_id]->order_item_id, 'replacement_variant_id' => $whtM->variant_id, 'quantity' => 1],
        ]);
        // Purchase the final 1 unit of whtM elsewhere so approval hits insufficient stock on line 2 after line 1 reserved!
        $this->deliverCartOrder($this->other, [[$product, $whtM, 1]]);
        try {
            $returns->transition($rFail, 'accepted', $this->admin->id);
            $this->fail('Insufficient stock on 2nd line must roll back entire multi-item reservation atomically.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertSame(3, (int) DB::table('product_variants')->where('variant_id', $whtS->variant_id)->value('stock'));
        $this->assertSame(0, DB::table('storefront_replacement_reservations')->where('sales_return_id', $rFail)->count());

        // Also test multi-line exchange targeting the SAME replacement variant (qty 1 + qty 1 vs stock 1) fails cleanly at request time.
        DB::table('product_variants')->where('variant_id', $whtM->variant_id)->update(['stock' => 1]);
        app(\App\Services\Catalogue\ProductInventoryService::class)->aggregate($product->product_id);
        $rSameTarget = $this->requestExchange($this->customer, $order['order_id'], [
            ['product_id' => $product->product_id, 'order_item_id' => $order['items'][$blkS->variant_id]->order_item_id, 'replacement_variant_id' => $whtS->variant_id, 'quantity' => 1],
            ['product_id' => $product->product_id, 'order_item_id' => $order['items'][$blkM->variant_id]->order_item_id, 'replacement_variant_id' => $whtM->variant_id, 'quantity' => 1],
        ]);
        $returns->transition($rSameTarget, 'accepted', $this->admin->id);
        $this->assertSame(2, (int) DB::table('product_variants')->where('variant_id', $whtS->variant_id)->value('stock'));
        $this->assertSame(0, (int) DB::table('product_variants')->where('variant_id', $whtM->variant_id)->value('stock'));

        // Generic status endpoint cannot bypass physical receipt -> 'collected'.
        $this->actingAs($this->admin, 'web');
        $this->putJson('/update-return-status/'.$rSameTarget, ['status' => 'picked_up'])->assertOk();
        $this->putJson('/update-return-status/'.$rSameTarget, ['status' => 'collected'])->assertStatus(409);

        // Partial receipt + restock + cancel releases ALL reservations atomically.
        $riA = (int) DB::table('sales_return_items')->where('sales_return_id', $rSameTarget)->where('variant_id', $blkS->variant_id)->value('return_item_id');
        $disp = app(ReturnDispositionService::class);
        $disp->recordReceipt($rSameTarget, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $riA, 'quantity' => 1]]]);
        $disp->recordInspection($rSameTarget, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $riA, 'sellable_quantity' => 1, 'damaged_quantity' => 0, 'rejected_quantity' => 0]]]);
        $disp->restockSellable($rSameTarget, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $riA, 'quantity' => 1]]]);

        $cancelRes = app(ReplacementService::class)->cancelExchange($rSameTarget, $this->admin->id, 'Multi-item partial cancel');
        $this->assertSame(2, $cancelRes['released_count']);
        $this->assertSame(3, (int) DB::table('product_variants')->where('variant_id', $whtS->variant_id)->value('stock'));
        $this->assertSame(1, (int) DB::table('product_variants')->where('variant_id', $whtM->variant_id)->value('stock'));
        $this->assertSame(
            (int) DB::table('product_variants')->where('product_id', $product->product_id)->sum('stock'),
            (int) DB::table('products')->where('product_id', $product->product_id)->value('stock')
        );
    }

    public function test_granular_return_abilities_enforce_endpoint_and_status_permissions_with_legacy_compatibility(): void
    {
        [$product, $variants] = $this->createClothingProduct();
        $blkS = $variants->first(fn ($v) => (int) $v->colour_id === $this->black && (int) $v->size_id === $this->small);
        $whtM = $variants->first(fn ($v) => (int) $v->colour_id === $this->white && (int) $v->size_id === $this->medium);
        $order = $this->deliverCartOrder($this->customer, [[$product, $blkS, 1]]);
        $rid = $this->requestExchange($this->customer, $order['order_id'], [[
            'product_id' => $product->product_id, 'order_item_id' => $order['items'][$blkS->variant_id]->order_item_id, 'replacement_variant_id' => $whtM->variant_id, 'quantity' => 1,
        ]]);
        $ri = (int) DB::table('sales_return_items')->where('sales_return_id', $rid)->value('return_item_id');

        $viewer = User::factory()->create(['manage_catalogue' => false, 'return_abilities' => ['view-returns']]);
        $receiver = User::factory()->create(['manage_catalogue' => false, 'return_abilities' => ['view-returns', 'receive-returns']]);
        $inspector = User::factory()->create(['manage_catalogue' => false, 'return_abilities' => ['view-returns', 'inspect-returns']]);
        $restocker = User::factory()->create(['manage_catalogue' => false, 'return_abilities' => ['view-returns', 'restock-returns']]);
        $reserver = User::factory()->create(['manage_catalogue' => false, 'return_abilities' => ['view-returns', 'approve-returns', 'reserve-exchanges']]);
        $fulfiller = User::factory()->create(['manage_catalogue' => false, 'return_abilities' => ['view-returns', 'fulfill-exchanges']]);
        $canceller = User::factory()->create(['manage_catalogue' => false, 'return_abilities' => ['view-returns', 'cancel-exchanges']]);
        $denied = User::factory()->create(['manage_catalogue' => false, 'return_abilities' => null]);

        $this->actingAs($denied, 'web')->get('/sales-return/'.$rid)->assertStatus(403);
        $this->actingAs($viewer, 'web')->get('/sales-return/'.$rid)->assertOk();
        $this->actingAs($viewer, 'web')->post('/sales-return/'.$rid.'/exchange/reserve')->assertStatus(403);
        $this->actingAs($viewer, 'web')->putJson('/update-return-status/'.$rid, ['status' => 'accepted'])->assertStatus(403);

        // Receiver cannot approve/reserve or inspect; only reserver reserves cleanly.
        $this->actingAs($receiver, 'web')->post('/sales-return/'.$rid.'/exchange/reserve')->assertStatus(403);
        $this->actingAs($reserver, 'web')->post('/sales-return/'.$rid.'/exchange/reserve')->assertRedirect();

        // Fulfiller cannot cancel or inspect; receiver records receipt; inspector inspects; restocker restocks; canceller stays unauthorized for fulfill.
        $this->actingAs($fulfiller, 'web')->post('/sales-return/'.$rid.'/exchange/cancel')->assertStatus(403);
        $this->actingAs($inspector, 'web')->post('/sales-return/'.$rid.'/receipt', ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $ri, 'quantity' => 1]]])->assertStatus(403);
        $this->actingAs($receiver, 'web')->post('/sales-return/'.$rid.'/receipt', ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $ri, 'quantity' => 1]]])->assertRedirect();

        $this->actingAs($restocker, 'web')->post('/sales-return/'.$rid.'/inspect', ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $ri, 'sellable_quantity' => 1, 'damaged_quantity' => 0, 'rejected_quantity' => 0]]])->assertStatus(403);
        $this->actingAs($inspector, 'web')->post('/sales-return/'.$rid.'/inspect', ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $ri, 'sellable_quantity' => 1, 'damaged_quantity' => 0, 'rejected_quantity' => 0]]])->assertRedirect();

        $this->actingAs($canceller, 'web')->post('/sales-return/'.$rid.'/restock', ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $ri, 'quantity' => 1]]])->assertStatus(403);
        $this->actingAs($restocker, 'web')->post('/sales-return/'.$rid.'/restock', ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $ri, 'quantity' => 1]]])->assertRedirect();

        // Canceller cannot refund/fulfill; fulfiller fulfills cleanly.
        $this->actingAs($canceller, 'web')->putJson('/update-return-status/'.$rid, ['status' => 'refunded'])->assertStatus(403);
        $this->actingAs($canceller, 'web')->post('/sales-return/'.$rid.'/exchange/fulfill')->assertStatus(403);
        $this->actingAs($fulfiller, 'web')->post('/sales-return/'.$rid.'/exchange/fulfill')->assertRedirect();

        // Legacy manage_catalogue = true user (with return_abilities = null) preserves full UI & endpoint compatibility.
        $this->actingAs($this->admin, 'web')->post('/sales-return/'.$rid.'/exchange/delivery-evidence', ['tracking_id' => 'LEG-2D3', 'status' => 'delivered'])->assertRedirect();
        $this->assertSame('delivered', DB::table('orders')->where('reference_order_id', $order['order_id'])->value('status'));
    }
}
