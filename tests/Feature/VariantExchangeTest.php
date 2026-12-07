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
use App\Services\Storefront\ReplacementService;
use App\Services\Storefront\ReturnDispositionService;
use App\Services\Storefront\ReturnService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\FakeStorefrontGateway;
use Tests\Support\StorefrontFixtures;
use Tests\TestCase;

class VariantExchangeTest extends TestCase
{
    use StorefrontFixtures;

    private FakeStorefrontGateway $gateway;

    private int $black;

    private int $white;

    private int $small;

    private int $medium;

    private int $large;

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
        $this->gateway = new FakeStorefrontGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
        $this->black = ClothingMaster::where('kind', 'colours')->where('code', 'black')->value('id');
        $this->white = ClothingMaster::where('kind', 'colours')->where('code', 'white')->value('id');
        $this->small = \App\Models\Size::where('code', 'S')->value('size_id');
        $this->medium = \App\Models\Size::where('code', 'M')->value('size_id');
        $this->large = \App\Models\Size::where('code', 'L')->value('size_id');
        $this->admin = User::factory()->create()->forceFill(['manage_catalogue' => true]);
    }

    private function createClothingProduct(array $variantRows = []): array
    {
        $this->actingAs($this->admin, 'web');
        $base = Product::findOrFail($this->product);
        $styleCode = 'EXCH-'.Str::upper(Str::random(6));
        $defaults = [
            ['colour_id' => $this->black, 'size_id' => $this->small, 'sku' => $styleCode.'-BLK-S', 'opening_stock' => 5, 'minimum_stock' => 1, 'status' => 1],
            ['colour_id' => $this->black, 'size_id' => $this->medium, 'sku' => $styleCode.'-BLK-M', 'opening_stock' => 4, 'minimum_stock' => 1, 'status' => 1],
            ['colour_id' => $this->white, 'size_id' => $this->small, 'sku' => $styleCode.'-WHT-S', 'opening_stock' => 4, 'minimum_stock' => 1, 'status' => 1],
            ['colour_id' => $this->white, 'size_id' => $this->medium, 'sku' => $styleCode.'-WHT-M', 'opening_stock' => 3, 'minimum_stock' => 1, 'status' => 1],
        ];
        $this->post('/products/store', [
            'product_name' => 'Exchange Kurta '.$styleCode,
            'style_code' => $styleCode,
            'category' => $base->category_id,
            'product_brand' => $base->brand_id,
            'tax_schedule' => $base->tax_schedule_id,
            'product_mrp' => 150,
            'retail_price' => 100,
            'primary_price' => 'retail',
            'size_group_id' => \App\Models\Size::find($this->small)->size_group_id,
            'variants' => $variantRows ?: $defaults,
        ])->assertRedirect();

        $product = Product::where('style_code', $styleCode)->firstOrFail();

        return [$product, $product->variants()->orderBy('variant_id')->get()->keyBy('sku')];
    }

    private function deliverVariantOrder(int $customerId, Product $product, ProductVariant $variant, int $qty = 1, string $couponCode = ''): array
    {
        app(CartService::class)->mutate($customerId, $product->product_id, $variant->variant_id, 'add', $qty);
        $addressId = DB::table('delivery_addresses')->where('customer_id', $customerId)->value('address_id');
        $checkout = app(CheckoutService::class);
        $quote = $checkout->quote($customerId, $addressId, $couponCode, 'cod');
        $order = $checkout->place($customerId, $quote['quote_id'], (string) Str::uuid());
        DB::table('orders')->where('order_id', $order['order_id'])->update(['status' => 'delivered']);
        DB::table('order_status_logs')->insert([
            'order_id' => $order['order_id'],
            'status' => 'delivered',
            'changed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(CodAccounting::class)->record($order['order_id'], $quote['total_minor'], (string) Str::uuid(), 'cod-exch-fixture', $this->admin->id);
        $orderItem = DB::table('order_items')->where('order_id', $order['order_id'])->where('variant_id', $variant->variant_id)->first();

        return ['order_id' => (int) $order['order_id'], 'order_item_id' => (int) $orderItem->order_item_id];
    }

    private function completeSellableDisposition(int $returnId, int $returnItemId, int $qty): void
    {
        $disp = app(ReturnDispositionService::class);
        $disp->recordReceipt($returnId, $this->admin->id, [
            'request_key' => (string) Str::uuid(),
            'notes' => 'Internal receipt OK',
            'items' => [['return_item_id' => $returnItemId, 'quantity' => $qty]],
        ]);
        $disp->recordInspection($returnId, $this->admin->id, [
            'request_key' => (string) Str::uuid(),
            'notes' => 'Internal inspection pass',
            'items' => [['return_item_id' => $returnItemId, 'sellable_quantity' => $qty, 'damaged_quantity' => 0, 'rejected_quantity' => 0]],
        ]);
    }

    public function test_same_size_different_colour_exchange_reserves_restocks_original_and_fulfills_without_double_deduction(): void
    {
        [$product, $variants] = $this->createClothingProduct();
        $orig = $variants->first(fn ($v) => (int) $v->colour_id === $this->black && (int) $v->size_id === $this->small);
        $repl = $variants->first(fn ($v) => (int) $v->colour_id === $this->white && (int) $v->size_id === $this->small);
        $order = $this->deliverVariantOrder($this->customer, $product, $orig, 2);

        $returns = app(ReturnService::class);
        $returnId = $returns->request($this->customer, [
            'order_id' => $order['order_id'],
            'items' => [[
                'product_id' => $product->product_id,
                'order_item_id' => $order['order_item_id'],
                'replacement_variant_id' => $repl->variant_id,
                'quantity' => 1,
            ]],
            'return_type' => 'replacement',
            'return_reason' => 'Prefer white colour instead of black',
            'product_condition' => 'unused',
            'request_key' => (string) Str::uuid(),
        ]);

        // Request itself must not change replacement stock.
        $this->assertSame(4, (int) DB::table('product_variants')->where('variant_id', $repl->variant_id)->value('stock'));
        $returnItemId = (int) DB::table('sales_return_items')->where('sales_return_id', $returnId)->value('return_item_id');

        // Approval reserves replacement stock once.
        $returns->transition($returnId, 'accepted', $this->admin->id);
        $returns->transition($returnId, 'accepted', $this->admin->id);
        $this->assertSame(3, (int) DB::table('product_variants')->where('variant_id', $repl->variant_id)->value('stock'));
        $reservation = DB::table('storefront_replacement_reservations')->where('sales_return_id', $returnId)->first();
        $this->assertSame('reserved', $reservation->state);

        // Cannot fulfill prior to physical receipt & sellable inspection.
        $returns->transition($returnId, 'picked_up', $this->admin->id);
        DB::table('sales_returns')->where('return_id', $returnId)->update(['status' => 'collected']);
        try {
            $returns->transition($returnId, 'replaced', $this->admin->id);
            $this->fail('Fulfillment before physical receipt & inspection must fail.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        DB::table('sales_returns')->where('return_id', $returnId)->update(['status' => 'picked_up']);
        $this->completeSellableDisposition($returnId, $returnItemId, 1);

        // Restock original sellable item -> goes strictly to original variant, NEVER replacement variant.
        app(ReturnDispositionService::class)->restockSellable($returnId, $this->admin->id, [
            'request_key' => (string) Str::uuid(),
            'notes' => 'Internal shelf A1',
            'items' => [['return_item_id' => $returnItemId, 'quantity' => 1]],
        ]);
        $this->assertSame(4, (int) DB::table('product_variants')->where('variant_id', $orig->variant_id)->value('stock'));
        $this->assertSame(3, (int) DB::table('product_variants')->where('variant_id', $repl->variant_id)->value('stock'));

        // Fulfill reserved replacement -> zero duplicate stock deduction, zero financial entries, paid_at null.
        $returns->transition($returnId, 'replaced', $this->admin->id);
        $returns->transition($returnId, 'replaced', $this->admin->id);

        $this->assertSame(3, (int) DB::table('product_variants')->where('variant_id', $repl->variant_id)->value('stock'));
        $reissuedId = (int) DB::table('sales_returns')->where('return_id', $returnId)->value('reissued_order_id');
        $this->assertGreaterThan(0, $reissuedId);
        $this->assertSame('committed', DB::table('storefront_replacement_reservations')->where('id', $reservation->id)->value('state'));
        $this->assertSame('fulfilled', DB::table('sales_returns')->where('return_id', $returnId)->value('exchange_status'));
        $this->assertDatabaseHas('orders', [
            'order_id' => $reissuedId,
            'reference_order_id' => $order['order_id'],
            'total_amount' => 0,
            'total_tax_amount' => 0,
            'status' => 'reissued',
            'payment_method' => 'replacement',
            'payment_status' => 'not_required',
            'paid_at' => null,
        ]);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $reissuedId,
            'variant_id' => $repl->variant_id,
            'quantity' => 1,
            'price' => 0,
            'total' => 0,
        ]);
        $replSnap = json_decode(DB::table('order_items')->where('order_id', $reissuedId)->value('variant_snapshot'), true);
        $this->assertSame($repl->sku, $replSnap['sku']);
        $this->assertSame('White', $replSnap['colour']);
        $this->assertSame('S', $replSnap['size']);
        $this->assertSame(0, DB::table('storefront_financial_entries')->where('order_id', $reissuedId)->count());
        $this->assertSame(
            (int) DB::table('product_variants')->where('product_id', $product->product_id)->sum('stock'),
            (int) DB::table('products')->where('product_id', $product->product_id)->value('stock')
        );
        // Original order item snapshot remains untouched.
        $origOrderItem = DB::table('order_items')->where('order_item_id', $order['order_item_id'])->first();
        $this->assertSame($orig->sku, json_decode($origOrderItem->variant_snapshot, true)['sku']);

        // Customer order history exposes privacy-safe exchange progress without internal notes/restock/staff IDs.
        Sanctum::actingAs(Customer::findOrFail($this->customer), ['customer']);
        $history = $this->getJson('/api/purchase/history')->assertOk()->json('data');
        $itemJson = collect(collect($history)->firstWhere('order_id', $order['order_id'])['items'])->firstWhere('order_item_id', $order['order_item_id']);
        $this->assertSame($repl->sku, $itemJson['return_progress']['replacement_sku']);
        $this->assertSame('fulfilled', $itemJson['return_progress']['exchange_status']);
        $this->assertSame($reissuedId, $itemJson['return_progress']['reissued_order_id']);
        $encoded = json_encode($itemJson);
        $this->assertStringNotContainsString('Internal receipt OK', $encoded);
        $this->assertStringNotContainsString('Internal shelf A1', $encoded);
        $this->assertStringNotContainsString('restocked_quantity', $encoded);
    }

    public function test_same_colour_different_size_and_different_colour_different_size_exchanges_succeed(): void
    {
        [$product, $variants] = $this->createClothingProduct();
        $blkS = $variants->first(fn ($v) => (int) $v->colour_id === $this->black && (int) $v->size_id === $this->small);
        $blkM = $variants->first(fn ($v) => (int) $v->colour_id === $this->black && (int) $v->size_id === $this->medium);
        $whtM = $variants->first(fn ($v) => (int) $v->colour_id === $this->white && (int) $v->size_id === $this->medium);

        $order1 = $this->deliverVariantOrder($this->customer, $product, $blkS, 1);
        $order2 = $this->deliverVariantOrder($this->customer, $product, $blkS, 1);
        $returns = app(ReturnService::class);

        $id1 = $returns->request($this->customer, [
            'order_id' => $order1['order_id'],
            'items' => [['product_id' => $product->product_id, 'order_item_id' => $order1['order_item_id'], 'replacement_variant_id' => $blkM->variant_id, 'quantity' => 1]],
            'return_type' => 'replacement',
            'return_reason' => 'Need medium size in same black colour',
            'product_condition' => 'unused',
            'request_key' => (string) Str::uuid(),
        ]);
        $id2 = $returns->request($this->customer, [
            'order_id' => $order2['order_id'],
            'items' => [['product_id' => $product->product_id, 'order_item_id' => $order2['order_item_id'], 'replacement_variant_id' => $whtM->variant_id, 'quantity' => 1]],
            'return_type' => 'replacement',
            'return_reason' => 'Need white colour and medium size',
            'product_condition' => 'unused',
            'request_key' => (string) Str::uuid(),
        ]);

        foreach ([$id1, $id2] as $rid) {
            $riId = (int) DB::table('sales_return_items')->where('sales_return_id', $rid)->value('return_item_id');
            $returns->transition($rid, 'accepted', $this->admin->id);
            $returns->transition($rid, 'picked_up', $this->admin->id);
            $this->completeSellableDisposition($rid, $riId, 1);
            $returns->transition($rid, 'replaced', $this->admin->id);
        }

        $this->assertDatabaseHas('sales_returns', ['return_id' => $id1, 'status' => 'replaced', 'exchange_status' => 'fulfilled']);
        $this->assertDatabaseHas('sales_returns', ['return_id' => $id2, 'status' => 'replaced', 'exchange_status' => 'fulfilled']);
    }

    public function test_feature_flag_disabled_blocks_cross_variant_exchange_while_preserving_same_variant_replacement(): void
    {
        [$product, $variants] = $this->createClothingProduct();
        $blkS = $variants->first(fn ($v) => (int) $v->colour_id === $this->black && (int) $v->size_id === $this->small);
        $whtM = $variants->first(fn ($v) => (int) $v->colour_id === $this->white && (int) $v->size_id === $this->medium);
        $order = $this->deliverVariantOrder($this->customer, $product, $blkS, 2);

        config(['storefront.variant_exchange_enabled' => false]);
        $returns = app(ReturnService::class);

        try {
            $returns->request($this->customer, [
                'order_id' => $order['order_id'],
                'items' => [['product_id' => $product->product_id, 'order_item_id' => $order['order_item_id'], 'replacement_variant_id' => $whtM->variant_id, 'quantity' => 1]],
                'return_type' => 'replacement',
                'return_reason' => 'Cross variant while disabled',
                'product_condition' => 'unused',
                'request_key' => (string) Str::uuid(),
            ]);
            $this->fail('Cross-variant exchange must fail when disabled.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('activation', json_encode($e->errors()));
        }

        // Same-variant replacement still works cleanly when cross-variant flag is false.
        $sameId = $returns->request($this->customer, [
            'order_id' => $order['order_id'],
            'items' => [['product_id' => $product->product_id, 'order_item_id' => $order['order_item_id'], 'quantity' => 1]],
            'return_type' => 'replacement',
            'return_reason' => 'Same variant defect replacement',
            'product_condition' => 'damaged',
            'request_key' => (string) Str::uuid(),
        ]);
        foreach (['accepted', 'picked_up', 'collected', 'replaced'] as $status) {
            $returns->transition($sameId, $status, $this->admin->id);
        }
        $this->assertDatabaseHas('sales_returns', ['return_id' => $sameId, 'status' => 'replaced', 'is_variant_exchange' => 0]);
    }

    public function test_invalid_product_inactive_variant_insufficient_stock_and_variant_deletion_protection(): void
    {
        [$productA, $variantsA] = $this->createClothingProduct([
            ['colour_id' => $this->black, 'size_id' => $this->small, 'sku' => 'EX-A-BLK-S', 'opening_stock' => 4, 'minimum_stock' => 1, 'status' => 1],
            ['colour_id' => $this->black, 'size_id' => $this->medium, 'sku' => 'EX-A-BLK-M', 'opening_stock' => 1, 'minimum_stock' => 0, 'status' => 1],
            ['colour_id' => $this->white, 'size_id' => $this->small, 'sku' => 'EX-A-WHT-S', 'opening_stock' => 3, 'minimum_stock' => 0, 'status' => 0],
        ]);
        [$productB, $variantsB] = $this->createClothingProduct();

        $orig = $variantsA['EX-A-BLK-S'];
        $lowStock = $variantsA['EX-A-BLK-M'];
        $inactive = $variantsA['EX-A-WHT-S'];
        $otherProdVar = $variantsB->first();

        $order = $this->deliverVariantOrder($this->customer, $productA, $orig, 2);
        $returns = app(ReturnService::class);

        foreach ([
            [$otherProdVar->variant_id, 1, 'different parent product'],
            [$inactive->variant_id, 1, 'inactive variant'],
            [$lowStock->variant_id, 2, 'insufficient replacement inventory'],
        ] as [$targetId, $qty, $label]) {
            try {
                $returns->request($this->customer, [
                    'order_id' => $order['order_id'],
                    'items' => [['product_id' => $productA->product_id, 'order_item_id' => $order['order_item_id'], 'replacement_variant_id' => $targetId, 'quantity' => $qty]],
                    'return_type' => 'replacement',
                    'return_reason' => 'Testing '.$label,
                    'product_condition' => 'unused',
                    'request_key' => (string) Str::uuid(),
                ]);
                $this->fail("Expected ValidationException for {$label}.");
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }

        // Valid request for lowStock (qty 1), approve & reserve, then verify variant deletion and deactivation protection.
        $rid = $returns->request($this->customer, [
            'order_id' => $order['order_id'],
            'items' => [['product_id' => $productA->product_id, 'order_item_id' => $order['order_item_id'], 'replacement_variant_id' => $lowStock->variant_id, 'quantity' => 1]],
            'return_type' => 'replacement',
            'return_reason' => 'Valid exchange to reserve',
            'product_condition' => 'unused',
            'request_key' => (string) Str::uuid(),
        ]);
        $returns->transition($rid, 'accepted', $this->admin->id);

        try {
            DB::table('product_variants')->where('variant_id', $lowStock->variant_id)->delete();
            $this->fail('FK restriction must prevent deleting variant referenced by historical exchange.');
        } catch (QueryException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->actingAs($this->admin, 'web');
        $this->put('/products/update/'.$productA->product_id, [
            'product_name' => $productA->product_name,
            'style_code' => $productA->style_code,
            'category' => $productA->category_id,
            'product_brand' => $productA->brand_id,
            'tax_schedule' => $productA->tax_schedule_id,
            'product_mrp' => 150,
            'retail_price' => 100,
            'primary_price' => 'retail',
            'size_group_id' => $productA->size_group_id,
            'variants' => [[
                'variant_id' => $lowStock->variant_id,
                'colour_id' => $lowStock->colour_id,
                'size_id' => $lowStock->size_id,
                'sku' => $lowStock->sku,
                'minimum_stock' => 0,
                'status' => 0,
            ]],
        ])->assertSessionHasErrors('variants');
    }

    public function test_ownership_delivery_evidence_duplicate_and_competing_quantity_guards(): void
    {
        [$product, $variants] = $this->createClothingProduct();
        $blkS = $variants->first(fn ($v) => (int) $v->colour_id === $this->black && (int) $v->size_id === $this->small);
        $whtS = $variants->first(fn ($v) => (int) $v->colour_id === $this->white && (int) $v->size_id === $this->small);

        // Undelivered order is rejected.
        app(CartService::class)->mutate($this->customer, $product->product_id, $blkS->variant_id, 'add', 2);
        $addrId = DB::table('delivery_addresses')->where('customer_id', $this->customer)->value('address_id');
        $quote = app(CheckoutService::class)->quote($this->customer, $addrId, '', 'cod');
        $undelivered = app(CheckoutService::class)->place($this->customer, $quote['quote_id'], (string) Str::uuid());
        $returns = app(ReturnService::class);

        try {
            $returns->request($this->customer, [
                'order_id' => $undelivered['order_id'],
                'items' => [['product_id' => $product->product_id, 'replacement_variant_id' => $whtS->variant_id, 'quantity' => 1]],
                'return_type' => 'replacement',
                'return_reason' => 'Not delivered yet',
                'product_condition' => 'unused',
                'request_key' => (string) Str::uuid(),
            ]);
            $this->fail('Undelivered order must be rejected.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // Delivered order, customer ownership violation.
        $order = $this->deliverVariantOrder($this->customer, $product, $blkS, 2);
        Sanctum::actingAs(Customer::findOrFail($this->other), ['customer']);
        $this->getJson('/api/orders/'.$order['order_id'].'/return-eligibility')->assertStatus(404);
        $this->postJson('/api/sales-return/save', [
            'order_id' => $order['order_id'],
            'items' => [['product_id' => encrypt($product->product_id), 'order_item_id' => $order['order_item_id'], 'replacement_variant_id' => $whtS->variant_id, 'quantity' => 1]],
            'return_type' => 'replacement',
            'return_reason' => 'Unauthorized other customer',
            'product_condition' => 'unused',
            'request_key' => (string) Str::uuid(),
        ])->assertStatus(404);

        // Duplicate request key idempotency vs mismatch 409, and competing refund + exchange exceeding qty.
        $reqKey = (string) Str::uuid();
        $payload = [
            'order_id' => $order['order_id'],
            'items' => [['product_id' => $product->product_id, 'order_item_id' => $order['order_item_id'], 'replacement_variant_id' => $whtS->variant_id, 'quantity' => 1]],
            'return_type' => 'replacement',
            'return_reason' => 'Size swap 1 of 2',
            'product_condition' => 'unused',
            'request_key' => $reqKey,
        ];
        $first = $returns->request($this->customer, $payload);
        $this->assertSame($first, $returns->request($this->customer, $payload));

        try {
            $returns->request($this->customer, [...$payload, 'return_reason' => 'Tampered duplicate key']);
            $this->fail('Reused key with different payload must return 409.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        // Refund for 2 against remaining 1 must fail.
        try {
            $returns->request($this->customer, [
                'order_id' => $order['order_id'],
                'items' => [['product_id' => $product->product_id, 'order_item_id' => $order['order_item_id'], 'quantity' => 2]],
                'return_type' => 'refund',
                'return_reason' => 'Exceeds remaining quantity',
                'product_condition' => 'unused',
                'request_key' => (string) Str::uuid(),
            ]);
            $this->fail('Excess competing refund quantity must fail.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    public function test_price_differences_and_discounted_historical_pricing_and_tax_safeguards(): void
    {
        [$product, $variants] = $this->createClothingProduct([
            ['colour_id' => $this->black, 'size_id' => $this->small, 'sku' => 'PR-BLK-S', 'retail' => 100, 'opening_stock' => 5, 'minimum_stock' => 0, 'status' => 1],
            ['colour_id' => $this->white, 'size_id' => $this->small, 'sku' => 'PR-WHT-S', 'retail' => 100, 'opening_stock' => 4, 'minimum_stock' => 0, 'status' => 1],
            ['colour_id' => $this->white, 'size_id' => $this->medium, 'sku' => 'PR-WHT-M', 'retail' => 130, 'opening_stock' => 4, 'minimum_stock' => 0, 'status' => 1],
            ['colour_id' => $this->black, 'size_id' => $this->medium, 'sku' => 'PR-BLK-M', 'retail' => 80, 'opening_stock' => 4, 'minimum_stock' => 0, 'status' => 1],
        ]);

        // Purchase PR-BLK-S with TESTSAVE coupon (equal tier pricing on PR-WHT-S passes; higher/lower fail).
        $order = $this->deliverVariantOrder($this->customer, $product, $variants['PR-BLK-S'], 1, 'TESTSAVE');
        $returns = app(ReturnService::class);

        foreach ([$variants['PR-WHT-M']->variant_id, $variants['PR-BLK-M']->variant_id] as $badId) {
            try {
                $returns->request($this->customer, [
                    'order_id' => $order['order_id'],
                    'items' => [['product_id' => $product->product_id, 'order_item_id' => $order['order_item_id'], 'replacement_variant_id' => $badId, 'quantity' => 1]],
                    'return_type' => 'replacement',
                    'return_reason' => 'Unequal price variant',
                    'product_condition' => 'unused',
                    'request_key' => (string) Str::uuid(),
                ]);
                $this->fail('Price-different replacement variant must be rejected.');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }

        // Equal tier with coupon passes cleanly (price_difference_minor === 0), preserving historical net unit value.
        $equalCouponExchange = $returns->request($this->customer, [
            'order_id' => $order['order_id'],
            'items' => [['product_id' => $product->product_id, 'order_item_id' => $order['order_item_id'], 'replacement_variant_id' => $variants['PR-WHT-S']->variant_id, 'quantity' => 1]],
            'return_type' => 'replacement',
            'return_reason' => 'Equal tier swap on coupon order',
            'product_condition' => 'unused',
            'request_key' => (string) Str::uuid(),
        ]);
        $this->assertSame(0, (int) DB::table('sales_return_items')->where('sales_return_id', $equalCouponExchange)->value('price_difference_minor'));
        $this->assertSame('equal', DB::table('sales_return_items')->where('sales_return_id', $equalCouponExchange)->value('commercial_eligibility_status'));

        // Offer-discounted purchase via OfferZone: once historical offer expires or changes, equal value is blocked even if retail unchanged.
        $offerId = DB::table('offer_zones')->insertGetId([
            'offer_type' => 'flat',
            'title' => 'Flash Offer',
            'discount_type' => 'fixed',
            'discount_value' => 15,
            'applicable_product_ids' => json_encode([(string) $product->product_id]),
            'product_details' => json_encode([['product_id' => (string) $product->product_id, 'final_price' => 85]]),
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orderOffer = $this->deliverVariantOrder($this->customer, $product->fresh(), $variants['PR-BLK-S'], 1);
        DB::table('offer_zones')->where('id', $offerId)->update(['status' => 0]); // Offer expired after purchase.
        try {
            $returns->request($this->customer, [
                'order_id' => $orderOffer['order_id'],
                'items' => [['product_id' => $product->product_id, 'order_item_id' => $orderOffer['order_item_id'], 'replacement_variant_id' => $variants['PR-WHT-S']->variant_id, 'quantity' => 1]],
                'return_type' => 'replacement',
                'return_reason' => 'Swap after offer expiration',
                'product_condition' => 'unused',
                'request_key' => (string) Str::uuid(),
            ]);
            $this->fail('Expired promotional offer price drift must block unapproved equal-value exchange.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // Tax schedule drift also blocks equal-value exchange safely.
        $orderPlain = $this->deliverVariantOrder($this->customer, $product->fresh(), $variants['PR-BLK-S'], 1);
        DB::table('tax_schedules')->where('tax_id', $product->tax_schedule_id)->update(['tax_percentage' => 12, 'cgst' => 6, 'sgst' => 6, 'igst' => 12]);
        try {
            $returns->request($this->customer, [
                'order_id' => $orderPlain['order_id'],
                'items' => [['product_id' => $product->product_id, 'order_item_id' => $orderPlain['order_item_id'], 'replacement_variant_id' => $variants['PR-WHT-S']->variant_id, 'quantity' => 1]],
                'return_type' => 'replacement',
                'return_reason' => 'Tax changed since purchase',
                'product_condition' => 'unused',
                'request_key' => (string) Str::uuid(),
            ]);
            $this->fail('Tax schedule drift must block unapproved exchange.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    public function test_reservation_expiry_cancellation_damaged_blocking_and_rollback(): void
    {
        [$product, $variants] = $this->createClothingProduct();
        $blkS = $variants->first(fn ($v) => (int) $v->colour_id === $this->black && (int) $v->size_id === $this->small);
        $whtS = $variants->first(fn ($v) => (int) $v->colour_id === $this->white && (int) $v->size_id === $this->small);
        $order = $this->deliverVariantOrder($this->customer, $product, $blkS, 2);

        $returns = app(ReturnService::class);
        $replSvc = app(ReplacementService::class);

        // 1. Expiry releases reservation once and blocks fulfillment on expired reservation.
        $rid1 = $returns->request($this->customer, [
            'order_id' => $order['order_id'],
            'items' => [['product_id' => $product->product_id, 'order_item_id' => $order['order_item_id'], 'replacement_variant_id' => $whtS->variant_id, 'quantity' => 1]],
            'return_type' => 'replacement',
            'return_reason' => 'Test reservation expiry',
            'product_condition' => 'unused',
            'request_key' => (string) Str::uuid(),
        ]);
        $returns->transition($rid1, 'accepted', $this->admin->id);
        $this->assertSame(3, (int) DB::table('product_variants')->where('variant_id', $whtS->variant_id)->value('stock'));
        $ri1 = (int) DB::table('sales_return_items')->where('sales_return_id', $rid1)->value('return_item_id');
        $returns->transition($rid1, 'picked_up', $this->admin->id);
        $this->completeSellableDisposition($rid1, $ri1, 1);
        DB::table('storefront_replacement_reservations')->where('sales_return_id', $rid1)->update(['expires_at' => now()->subMinute()]);

        try {
            $returns->transition($rid1, 'replaced', $this->admin->id);
            $this->fail('Fulfillment must reject expired reservation.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        $rel = $replSvc->releaseExpiredReservation($rid1, $this->admin->id);
        $this->assertSame(1, $rel['released_count']);
        $this->assertSame(0, $replSvc->releaseExpiredReservation($rid1, $this->admin->id)['released_count']);
        $this->assertSame(4, (int) DB::table('product_variants')->where('variant_id', $whtS->variant_id)->value('stock'));

        // 2. Damaged returned item blocks replacement fulfillment and never increases sellable stock; cancellation releases stock.
        $rid2 = $returns->request($this->customer, [
            'order_id' => $order['order_id'],
            'items' => [['product_id' => $product->product_id, 'order_item_id' => $order['order_item_id'], 'replacement_variant_id' => $whtS->variant_id, 'quantity' => 1]],
            'return_type' => 'replacement',
            'return_reason' => 'Second item test',
            'product_condition' => 'unused',
            'request_key' => (string) Str::uuid(),
        ]);
        $returns->transition($rid2, 'accepted', $this->admin->id);
        $this->assertSame(3, (int) DB::table('product_variants')->where('variant_id', $whtS->variant_id)->value('stock'));
        $ri2 = (int) DB::table('sales_return_items')->where('sales_return_id', $rid2)->value('return_item_id');
        $disp = app(ReturnDispositionService::class);
        $disp->recordReceipt($rid2, $this->admin->id, [
            'request_key' => (string) Str::uuid(),
            'items' => [['return_item_id' => $ri2, 'quantity' => 1]],
        ]);
        $disp->recordInspection($rid2, $this->admin->id, [
            'request_key' => (string) Str::uuid(),
            'items' => [['return_item_id' => $ri2, 'sellable_quantity' => 0, 'damaged_quantity' => 1, 'rejected_quantity' => 0]],
        ]);
        $this->assertSame(3, (int) DB::table('product_variants')->where('variant_id', $blkS->variant_id)->value('stock'));

        try {
            $returns->transition($rid2, 'replaced', $this->admin->id);
            $this->fail('Damaged item must block automatic exchange fulfillment.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        // Rejecting return after physical receipt stays blocked.
        try {
            $returns->transition($rid2, 'rejected', $this->admin->id);
            $this->fail('Cannot reject return after physical receipt.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        // Cancel releases replacement stock back to 4 cleanly and keeps return collected for review.
        $cancel = $replSvc->cancelExchange($rid2, $this->admin->id, 'Damaged unit not replaced');
        $this->assertSame(1, $cancel['released_count']);
        $this->assertSame('collected', $cancel['status']);
        $this->assertSame(4, (int) DB::table('product_variants')->where('variant_id', $whtS->variant_id)->value('stock'));

        // 3. Transaction rollback when DB trigger aborts fulfillment.
        $order2 = $this->deliverVariantOrder($this->customer, $product, $blkS, 1);
        $rid3 = $returns->request($this->customer, [
            'order_id' => $order2['order_id'],
            'items' => [['product_id' => $product->product_id, 'order_item_id' => $order2['order_item_id'], 'replacement_variant_id' => $whtS->variant_id, 'quantity' => 1]],
            'return_type' => 'replacement',
            'return_reason' => 'Rollback safety check',
            'product_condition' => 'unused',
            'request_key' => (string) Str::uuid(),
        ]);
        $ri3 = (int) DB::table('sales_return_items')->where('sales_return_id', $rid3)->value('return_item_id');
        $returns->transition($rid3, 'accepted', $this->admin->id);
        $returns->transition($rid3, 'picked_up', $this->admin->id);
        $this->completeSellableDisposition($rid3, $ri3, 1);

        DB::unprepared("CREATE TRIGGER abort_exchange_fulfill BEFORE INSERT ON order_status_logs WHEN NEW.status = 'reissued' BEGIN SELECT RAISE(ABORT, 'Trigger abort test'); END");
        try {
            $returns->transition($rid3, 'replaced', $this->admin->id);
            $this->fail('Trigger failure must roll back exchange fulfillment.');
        } catch (\Throwable) {
        } finally {
            DB::unprepared('DROP TRIGGER abort_exchange_fulfill');
        }
        $this->assertSame('collected', DB::table('sales_returns')->where('return_id', $rid3)->value('status'));
        $this->assertNull(DB::table('sales_returns')->where('return_id', $rid3)->value('reissued_order_id'));
        $this->assertSame('reserved', DB::table('storefront_replacement_reservations')->where('sales_return_id', $rid3)->value('state'));

        $this->assertSame(
            (int) DB::table('product_variants')->where('product_id', $product->product_id)->sum('stock'),
            (int) DB::table('products')->where('product_id', $product->product_id)->value('stock')
        );
    }

    public function test_admin_routes_authorization_rejection_release_arbitrary_transition_and_delivery_evidence(): void
    {
        [$product, $variants] = $this->createClothingProduct();
        $blkS = $variants->first(fn ($v) => (int) $v->colour_id === $this->black && (int) $v->size_id === $this->small);
        $whtS = $variants->first(fn ($v) => (int) $v->colour_id === $this->white && (int) $v->size_id === $this->small);
        $order = $this->deliverVariantOrder($this->customer, $product, $blkS, 2);

        $returns = app(ReturnService::class);
        $rid = $returns->request($this->customer, [
            'order_id' => $order['order_id'],
            'items' => [['product_id' => $product->product_id, 'order_item_id' => $order['order_item_id'], 'replacement_variant_id' => $whtS->variant_id, 'quantity' => 1]],
            'return_type' => 'replacement',
            'return_reason' => 'Admin controller flow test',
            'product_condition' => 'unused',
            'request_key' => (string) Str::uuid(),
        ]);

        // Unprivileged admin cannot manage exchanges.
        $nonCatAdmin = User::factory()->create()->forceFill(['manage_catalogue' => false]);
        $this->actingAs($nonCatAdmin, 'web');
        $this->get('/sales-return/'.$rid)->assertStatus(403);
        $this->post('/sales-return/'.$rid.'/exchange/reserve')->assertStatus(403);
        $this->post('/sales-return/'.$rid.'/exchange/cancel')->assertStatus(403);

        // Privileged admin reserves, checks view, then rejects before receipt -> releases reservation cleanly.
        $this->actingAs($this->admin, 'web');
        $this->get('/sales-return/'.encrypt($rid))->assertOk()->assertSee('Exchange &amp; Replacement Reservation', false)->assertSee($whtS->sku);
        $this->post('/sales-return/'.$rid.'/exchange/reserve', ['request_key' => (string) Str::uuid()])->assertRedirect();
        $this->assertSame(3, (int) DB::table('product_variants')->where('variant_id', $whtS->variant_id)->value('stock'));
        $this->putJson('/update-return-status/'.$rid, ['status' => 'rejected'])->assertOk();
        $this->assertSame(4, (int) DB::table('product_variants')->where('variant_id', $whtS->variant_id)->value('stock'));
        $this->assertSame('rejected', DB::table('sales_returns')->where('return_id', $rid)->value('exchange_status'));

        // New exchange -> approve/reserve -> arbitrary skip to replaced blocked -> receipt & inspection -> fulfill -> delivery evidence.
        $rid2 = $returns->request($this->customer, [
            'order_id' => $order['order_id'],
            'items' => [['product_id' => $product->product_id, 'order_item_id' => $order['order_item_id'], 'replacement_variant_id' => $whtS->variant_id, 'quantity' => 1]],
            'return_type' => 'replacement',
            'return_reason' => 'Full admin UI exchange',
            'product_condition' => 'unused',
            'request_key' => (string) Str::uuid(),
        ]);
        $ri2 = (int) DB::table('sales_return_items')->where('sales_return_id', $rid2)->value('return_item_id');
        $this->post('/sales-return/'.$rid2.'/exchange/reserve')->assertRedirect();
        $this->putJson('/update-return-status/'.$rid2, ['status' => 'replaced'])->assertStatus(409);

        $this->completeSellableDisposition($rid2, $ri2, 1);
        $this->post('/sales-return/'.$rid2.'/exchange/fulfill')->assertRedirect();
        $this->post('/sales-return/'.$rid2.'/exchange/delivery-evidence', [
            'tracking_id' => 'VAN-EXCH-9988',
            'status' => 'delivered',
        ])->assertRedirect();

        $reissuedId = (int) DB::table('sales_returns')->where('return_id', $rid2)->value('reissued_order_id');
        $this->assertDatabaseHas('orders', ['order_id' => $reissuedId, 'delivery_tracking_id' => 'VAN-EXCH-9988', 'status' => 'delivered', 'paid_at' => null]);
    }
}
