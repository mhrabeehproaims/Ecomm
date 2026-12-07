<?php

namespace Tests\Feature;

use App\Models\ClothingMaster;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Catalogue\CartService;
use App\Services\Storefront\CheckoutService;
use App\Services\Storefront\CodAccounting;
use App\Services\Storefront\PaymentGateway;
use App\Services\Storefront\PaymentService;
use App\Services\Storefront\RefundService;
use App\Services\Storefront\ReturnDispositionService;
use App\Services\Storefront\ReturnService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\FakeStorefrontGateway;
use Tests\Support\StorefrontFixtures;
use Tests\TestCase;

class ReturnDispositionTest extends TestCase
{
    use StorefrontFixtures;

    private FakeStorefrontGateway $gateway;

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
        $this->gateway = new FakeStorefrontGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
        $this->black = ClothingMaster::where('kind', 'colours')->where('code', 'black')->value('id');
        $this->white = ClothingMaster::where('kind', 'colours')->where('code', 'white')->value('id');
        $this->small = \App\Models\Size::where('code', 'S')->value('size_id');
        $this->medium = \App\Models\Size::where('code', 'M')->value('size_id');
        $this->admin = User::factory()->create()->forceFill(['manage_catalogue' => true]);
    }

    private function createClothingProduct(): array
    {
        $this->actingAs($this->admin, 'web');
        $base = Product::findOrFail($this->product);
        $this->post('/products/store', [
            'product_name' => 'Phase 2D Linen Shirt',
            'style_code' => 'P2D-SHIRT',
            'category' => $base->category_id,
            'product_brand' => $base->brand_id,
            'tax_schedule' => $base->tax_schedule_id,
            'product_mrp' => 150,
            'retail_price' => 100,
            'primary_price' => 'retail',
            'size_group_id' => \App\Models\Size::find($this->small)->size_group_id,
            'variants' => [
                ['colour_id' => $this->black, 'size_id' => $this->small, 'sku' => 'P2D-BLK-S', 'opening_stock' => 5, 'minimum_stock' => 1, 'status' => 1],
                ['colour_id' => $this->white, 'size_id' => $this->medium, 'sku' => 'P2D-WHT-M', 'opening_stock' => 4, 'minimum_stock' => 1, 'status' => 1],
            ],
        ])->assertRedirect();

        $product = Product::where('style_code', 'P2D-SHIRT')->with('variants')->firstOrFail();

        return [$product, $product->variants->firstWhere('sku', 'P2D-BLK-S'), $product->variants->firstWhere('sku', 'P2D-WHT-M')];
    }

    private function placeDeliveredReturn(Product $product, ProductVariant $variant, int $qty = 2, string $method = 'cod', string $returnType = 'refund'): array
    {
        $cart = app(CartService::class);
        $cart->mutate($this->customer, $product->product_id, $variant->variant_id, 'add', $qty);
        $checkout = app(CheckoutService::class);
        $quote = $checkout->quote($this->customer, $this->address, '', $method);
        $order = $checkout->place($this->customer, $quote['quote_id'], (string) Str::uuid());

        if ($method === 'online') {
            $payment = app(PaymentService::class)->start($this->customer, $order['order_id']);
            $attempt = DB::table('storefront_payment_attempts')->where('order_id', $order['order_id'])->first();
            $this->gateway->orders[$payment['razorpayOrderId']] = [
                'id' => $payment['razorpayOrderId'],
                'amount' => (int) $attempt->amount_minor,
                'currency' => 'INR',
                'receipt' => $attempt->id,
                'status' => 'paid',
                'amount_paid' => (int) $attempt->amount_minor,
                'amount_due' => 0,
            ];
            $this->gateway->paymentState($payment['razorpayOrderId'], 'captured', 'pay_P2D'.$order['order_id']);
            app(PaymentService::class)->verify($attempt, 'pay_P2D'.$order['order_id'], 'p2d-test');
            DB::table('orders')->where('order_id', $order['order_id'])->update(['status' => 'delivered']);
            DB::table('order_status_logs')->insert([
                'order_id' => $order['order_id'],
                'status' => 'delivered',
                'changed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('orders')->where('order_id', $order['order_id'])->update(['status' => 'delivered']);
            DB::table('order_status_logs')->insert([
                'order_id' => $order['order_id'],
                'status' => 'delivered',
                'changed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            app(CodAccounting::class)->record($order['order_id'], $quote['total_minor'], (string) Str::uuid(), 'cod-p2d', $this->admin->id);
        }

        $orderItem = DB::table('order_items')->where('order_id', $order['order_id'])->where('variant_id', $variant->variant_id)->first();
        $returnId = app(ReturnService::class)->request($this->customer, [
            'order_id' => $order['order_id'],
            'items' => [['product_id' => $product->product_id, 'order_item_id' => $orderItem->order_item_id, 'quantity' => $qty]],
            'return_type' => $returnType,
            'return_reason' => 'Size / fit issue',
            'product_condition' => 'unused',
            'request_key' => (string) Str::uuid(),
        ]);

        $returnItem = DB::table('sales_return_items')->where('sales_return_id', $returnId)->first();

        return [$order['order_id'], $orderItem, $returnId, $returnItem];
    }

    public function test_receipt_inspection_and_restock_require_authorization_and_reject_invalid_references(): void
    {
        [$product, $variant] = $this->createClothingProduct();
        [, , $returnId, $returnItem] = $this->placeDeliveredReturn($product, $variant, 2);
        app(ReturnService::class)->transition($returnId, 'accepted', $this->admin->id);

        $restricted = User::factory()->create();
        $this->actingAs($restricted, 'web');
        $this->get('/sales-return')->assertForbidden();
        $this->get('/sales-return/'.encrypt($returnId))->assertForbidden();
        $this->postJson('/sales-return/'.$returnId.'/receipt', ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]]])->assertForbidden();
        $this->postJson('/sales-return/'.$returnId.'/inspect', ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $returnItem->return_item_id, 'sellable_quantity' => 1, 'damaged_quantity' => 0, 'rejected_quantity' => 0]]])->assertForbidden();
        $this->postJson('/sales-return/'.$returnId.'/restock', ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]]])->assertForbidden();

        $this->actingAs($this->admin, 'web');
        $this->postJson('/sales-return/999999/receipt', ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]]])->assertNotFound();
        $this->postJson('/sales-return/'.$returnId.'/receipt', ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => 999999, 'quantity' => 1]]])->assertUnprocessable();

        // Legacy non-storefront return is blocked with 409
        $legacyOrder = DB::table('orders')->insertGetId(['customer_id' => $this->customer, 'total_amount' => 100, 'status' => 'delivered', 'payment_status' => 'paid', 'created_at' => now(), 'updated_at' => now()], 'order_id');
        $legacyOrderItem = DB::table('order_items')->insertGetId(['order_id' => $legacyOrder, 'product_id' => $this->product, 'quantity' => 1, 'price' => 100, 'total' => 100, 'created_at' => now(), 'updated_at' => now()], 'order_item_id');
        $legacyReturn = DB::table('sales_returns')->insertGetId(['order_id' => $legacyOrder, 'customer_id' => $this->customer, 'return_date' => now(), 'status' => 'accepted', 'return_type' => 'refund', 'created_at' => now(), 'updated_at' => now()], 'return_id');
        $legacyReturnItem = DB::table('sales_return_items')->insertGetId(['sales_return_id' => $legacyReturn, 'product_id' => $this->product, 'order_item_id' => $legacyOrderItem, 'quantity' => 1, 'price' => 100, 'subtotal' => 100, 'created_at' => now(), 'updated_at' => now()], 'return_item_id');

        $this->postJson('/sales-return/'.$legacyReturn.'/receipt', ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $legacyReturnItem, 'quantity' => 1]]])->assertStatus(409);
    }

    public function test_partial_and_complete_receipt_excess_rejection_and_idempotency(): void
    {
        [$product, $variant] = $this->createClothingProduct();
        [, , $returnId, $returnItem] = $this->placeDeliveredReturn($product, $variant, 2);

        // Cannot receive before approval
        $this->actingAs($this->admin, 'web');
        $this->postJson('/sales-return/'.$returnId.'/receipt', ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]]])->assertStatus(409);

        app(ReturnService::class)->transition($returnId, 'accepted', $this->admin->id);

        // Excess quantity rejected
        $this->postJson('/sales-return/'.$returnId.'/receipt', ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 3]]])->assertUnprocessable();
        $this->assertDatabaseHas('sales_return_items', ['return_item_id' => $returnItem->return_item_id, 'received_quantity' => 0]);

        // Partial receipt 1 of 2
        $key1 = (string) Str::uuid();
        $this->postJson('/sales-return/'.$returnId.'/receipt', [
            'request_key' => $key1,
            'notes' => 'First parcel arrived',
            'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]],
        ])->assertOk()->assertJsonPath('result.duplicate', false);

        // Duplicate submission with same request_key replays without doubling
        $this->postJson('/sales-return/'.$returnId.'/receipt', [
            'request_key' => $key1,
            'notes' => 'First parcel arrived',
            'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]],
        ])->assertOk()->assertJsonPath('result.duplicate', true);

        // Conflicting payload on same request_key returns 409
        $this->postJson('/sales-return/'.$returnId.'/receipt', [
            'request_key' => $key1,
            'notes' => 'Tampered note',
            'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]],
        ])->assertStatus(409);

        $this->assertDatabaseHas('sales_returns', ['return_id' => $returnId, 'status' => 'accepted']);
        $this->assertDatabaseHas('sales_return_items', ['return_item_id' => $returnItem->return_item_id, 'received_quantity' => 1]);

        // Rejecting return after partial receipt is blocked
        $this->putJson('/update-return-status/'.$returnId, ['status' => 'rejected'])->assertStatus(409);

        // Second receipt completes total 2/2 and promotes status to collected, without restocking!
        $this->postJson('/sales-return/'.$returnId.'/receipt', [
            'request_key' => (string) Str::uuid(),
            'notes' => 'Second parcel arrived',
            'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]],
        ])->assertOk();

        $this->assertDatabaseHas('sales_returns', ['return_id' => $returnId, 'status' => 'collected']);
        $this->assertDatabaseHas('sales_return_items', ['return_item_id' => $returnItem->return_item_id, 'received_quantity' => 2]);
        // Stock remains 3 (5 - 2 purchased), never auto-restocked!
        $this->assertSame(3, $variant->refresh()->stock);
        $this->assertSame(7, $product->refresh()->stock);
    }

    public function test_inspection_validation_sellable_restock_and_damaged_exclusion_preserve_snapshots_and_finances(): void
    {
        [$product, $variant, $otherVariant] = $this->createClothingProduct();
        [$orderId, $orderItem, $returnId, $returnItem] = $this->placeDeliveredReturn($product, $variant, 2);
        $originalSnapshot = DB::table('order_items')->where('order_item_id', $orderItem->order_item_id)->value('variant_snapshot');

        $this->actingAs($this->admin, 'web');
        app(ReturnService::class)->transition($returnId, 'accepted', $this->admin->id);

        // Cannot inspect before physical receipt
        $this->postJson('/sales-return/'.$returnId.'/inspect', [
            'request_key' => (string) Str::uuid(),
            'items' => [['return_item_id' => $returnItem->return_item_id, 'sellable_quantity' => 1, 'damaged_quantity' => 0, 'rejected_quantity' => 0]],
        ])->assertUnprocessable();

        $this->postJson('/sales-return/'.$returnId.'/receipt', [
            'request_key' => (string) Str::uuid(),
            'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 2]],
        ])->assertOk();

        // Cannot inspect more than received quantity (2)
        $this->postJson('/sales-return/'.$returnId.'/inspect', [
            'request_key' => (string) Str::uuid(),
            'items' => [['return_item_id' => $returnItem->return_item_id, 'sellable_quantity' => 2, 'damaged_quantity' => 1, 'rejected_quantity' => 0]],
        ])->assertUnprocessable();

        // Inspect: 1 sellable, 1 damaged
        $this->postJson('/sales-return/'.$returnId.'/inspect', [
            'request_key' => (string) Str::uuid(),
            'notes' => '1 tag intact, 1 torn seam',
            'items' => [['return_item_id' => $returnItem->return_item_id, 'sellable_quantity' => 1, 'damaged_quantity' => 1, 'rejected_quantity' => 0]],
        ])->assertOk();

        $this->assertDatabaseHas('sales_returns', ['return_id' => $returnId, 'inspection_status' => 'completed']);
        $this->assertDatabaseHas('sales_return_items', [
            'return_item_id' => $returnItem->return_item_id,
            'inspection_status' => 'mixed',
            'sellable_quantity' => 1,
            'damaged_quantity' => 1,
            'rejected_quantity' => 0,
        ]);

        // Stock has NOT changed yet
        $this->assertSame(3, $variant->refresh()->stock);
        $this->assertSame(4, $otherVariant->refresh()->stock);
        $this->assertSame(7, $product->refresh()->stock);

        // Cannot restock 2 (damaged unit cannot enter sellable inventory)
        $this->postJson('/sales-return/'.$returnId.'/restock', [
            'request_key' => (string) Str::uuid(),
            'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 2]],
        ])->assertUnprocessable();

        // Restock 1 sellable unit with idempotency
        $restockKey = (string) Str::uuid();
        $financialCountBefore = DB::table('storefront_financial_entries')->count();
        $this->postJson('/sales-return/'.$returnId.'/restock', [
            'request_key' => $restockKey,
            'notes' => 'Returned to shelf A1',
            'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]],
        ])->assertOk()->assertJsonPath('result.duplicate', false);

        // Replay same restockKey -> idempotent, zero duplicate stock movement
        $this->postJson('/sales-return/'.$returnId.'/restock', [
            'request_key' => $restockKey,
            'notes' => 'Returned to shelf A1',
            'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]],
        ])->assertOk()->assertJsonPath('result.duplicate', true);

        // Trying a new key to restock again fails
        $this->postJson('/sales-return/'.$returnId.'/restock', [
            'request_key' => (string) Str::uuid(),
            'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]],
        ])->assertUnprocessable();

        $this->assertSame(4, $variant->refresh()->stock);
        $this->assertSame(4, $otherVariant->refresh()->stock);
        $this->assertSame(8, $product->refresh()->stock);
        $this->assertDatabaseHas('sales_return_items', ['return_item_id' => $returnItem->return_item_id, 'restocked_quantity' => 1]);
        $this->assertDatabaseHas('stock_management', [
            'product_id' => $product->product_id,
            'variant_id' => $variant->variant_id,
            'quantity' => 1,
            'stock_status' => 'in_stock',
            'event_key' => 'return_restock:'.$returnItem->return_item_id.':'.$restockKey,
        ]);
        // Immutable order snapshot & financial entries untouched
        $this->assertSame($originalSnapshot, DB::table('order_items')->where('order_item_id', $orderItem->order_item_id)->value('variant_snapshot'));
        $this->assertSame($financialCountBefore, DB::table('storefront_financial_entries')->count());

        // Admin detail page renders cleanly with full breakdown
        $this->get('/sales-return/'.encrypt($returnId))
            ->assertOk()
            ->assertSee('P2D-BLK-S')
            ->assertSee('Mixed')
            ->assertSee('1 / 1');

        // Customer API exposes progress without leaking internal receipt/inspection notes or staff IDs
        $this->actingAs(Customer::disableCache()->find($this->customer), 'sanctum');
        $history = $this->getJson('/api/purchase/history')->assertOk();
        $itemJson = collect($history->json('data.0.items'))->first();
        $this->assertSame('collected', $itemJson['return_progress']['status']);
        $this->assertSame(2, $itemJson['return_progress']['received_quantity']);
        $this->assertSame('mixed', $itemJson['return_progress']['inspection_status']);
        $this->assertStringNotContainsString('1 tag intact, 1 torn seam', $history->getContent());
        $this->assertStringNotContainsString('Returned to shelf A1', $history->getContent());
        $this->assertArrayNotHasKey('restocked_quantity', $itemJson['return_progress']);
        $this->assertArrayNotHasKey('inspection_notes', $itemJson['return_progress']);
    }

    public function test_inactive_variant_stays_inactive_on_restock_and_unmapped_variant_is_blocked(): void
    {
        [$product, $variant] = $this->createClothingProduct();
        [, , $returnId, $returnItem] = $this->placeDeliveredReturn($product, $variant, 1);

        $this->actingAs($this->admin, 'web');
        app(ReturnService::class)->transition($returnId, 'accepted', $this->admin->id);
        $disposition = app(ReturnDispositionService::class);
        $disposition->recordReceipt($returnId, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]]]);
        $disposition->recordInspection($returnId, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $returnItem->return_item_id, 'sellable_quantity' => 1, 'damaged_quantity' => 0, 'rejected_quantity' => 0]]]);

        // Deactivate variant before restocking
        $variant->forceFill(['status' => false])->save();

        $disposition->restockSellable($returnId, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]]]);

        // Variant stock and parent aggregate updated, but variant remains inactive (unpurchasable)
        $variant->refresh();
        $this->assertFalse((bool) $variant->status);
        $this->assertSame(5, $variant->stock);
        $this->assertSame(9, $product->refresh()->stock);

        // Unmapped historical variant on a storefront return is blocked (409)
        DB::table('sales_return_items')->where('return_item_id', $returnItem->return_item_id)->update(['variant_id' => null, 'restocked_quantity' => 0]);
        $this->postJson('/sales-return/'.$returnId.'/restock', [
            'request_key' => (string) Str::uuid(),
            'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]],
        ])->assertStatus(409);
    }

    public function test_restock_rollback_on_movement_failure_and_refund_remains_independent(): void
    {
        [$product, $variant] = $this->createClothingProduct();
        [$orderId, , $returnId, $returnItem] = $this->placeDeliveredReturn($product, $variant, 1, 'online', 'refund');

        $this->actingAs($this->admin, 'web');
        app(ReturnService::class)->transition($returnId, 'accepted', $this->admin->id);
        $disposition = app(ReturnDispositionService::class);
        $disposition->recordReceipt($returnId, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]]]);
        $disposition->recordInspection($returnId, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $returnItem->return_item_id, 'sellable_quantity' => 1, 'damaged_quantity' => 0, 'rejected_quantity' => 0]]]);

        // Inject stock_management failure and verify complete rollback
        $beforeMovements = DB::table('stock_management')->count();
        $beforeEvents = DB::table('sales_return_events')->count();
        DB::unprepared("CREATE TRIGGER reject_return_restock BEFORE INSERT ON stock_management BEGIN SELECT RAISE(ABORT, 'restock trigger failure'); END");
        try {
            $disposition->restockSellable($returnId, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]]]);
            $this->fail('Expected failure did not abort transaction');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsString('restock trigger failure', $e->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER reject_return_restock');
        }

        $this->assertSame(4, $variant->refresh()->stock);
        $this->assertSame(8, $product->refresh()->stock);
        $this->assertDatabaseHas('sales_return_items', ['return_item_id' => $returnItem->return_item_id, 'restocked_quantity' => 0]);
        $this->assertSame($beforeMovements, DB::table('stock_management')->count());
        $this->assertSame($beforeEvents, DB::table('sales_return_events')->count());

        // Refund processed independently via existing RefundService; does NOT restock automatically, and restock can still proceed afterwards
        $refundResult = app(RefundService::class)->request($returnId);
        $this->assertSame('pending', $refundResult['status']);
        $this->gateway->refunds['rfnd_Test1']['status'] = 'processed';
        app(RefundService::class)->reconcile('rfnd_Test1');
        $this->assertDatabaseHas('sales_returns', ['return_id' => $returnId, 'status' => 'refunded']);
        $this->assertSame(4, $variant->refresh()->stock);

        // Authorized restock after refund succeeds
        $disposition->restockSellable($returnId, $this->admin->id, ['request_key' => (string) Str::uuid(), 'items' => [['return_item_id' => $returnItem->return_item_id, 'quantity' => 1]]]);
        $this->assertSame(5, $variant->refresh()->stock);
        $this->assertSame(9, $product->refresh()->stock);
        $this->assertDatabaseHas('orders', ['order_id' => $orderId, 'payment_status' => 'refunded']);
    }
}
