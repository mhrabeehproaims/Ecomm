<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Services\Delivery\DeliveryChargeService;
use App\Services\Delivery\DistanceCalculator;
use App\Services\Storefront\CheckoutAccess;
use App\Services\Storefront\CheckoutReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\StorefrontFixtures;
use Tests\TestCase;

class ManualDeliveryCollectionTest extends TestCase
{
    use RefreshDatabase;
    use StorefrontFixtures;

    private int $customerId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtures();
        $this->customerId = $this->customer;

        DB::table('carts')->insert([
            'user_id' => $this->customerId,
            'product_id' => $this->product,
            'quantity' => 2,
            'price' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        config([
            'storefront.delivery_policy' => CheckoutAccess::DELIVERY_MANUAL,
            'storefront.checkout_mode' => 'disabled',
            'storefront.test_checkout' => false,
            'storefront.live_checkout_authorized' => false,
            'storefront.checkout_enabled' => true,
            'storefront.cod_enabled' => true,
            'storefront.razorpay_enabled' => false,
            'storefront.shipping_minor' => [],
            'storefront.shipping_tax_basis_points' => null,
            'storefront.razorpay_key' => '',
            'storefront.razorpay_secret' => '',
            'storefront.webhook_secret' => '',
        ]);
    }

    public function test_public_delivery_charges_endpoint_exposes_only_active_rates(): void
    {
        $this->getJson('/api/delivery-charges')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(0, 'rates');

        app(DeliveryChargeService::class)->createRate([
            'name' => 'Local Zone',
            'min_distance_km' => '0',
            'max_distance_km' => '10',
            'charge_inr' => '40',
            'is_active' => true,
        ]);
        app(DeliveryChargeService::class)->createRate([
            'name' => 'Inactive Zone',
            'min_distance_km' => '10',
            'max_distance_km' => '20',
            'charge_inr' => '90',
            'is_active' => false,
        ]);

        $this->getJson('/api/delivery-charges')
            ->assertOk()
            ->assertJsonCount(1, 'rates')
            ->assertJsonPath('rates.0.name', 'Local Zone')
            ->assertJsonPath('rates.0.charge_minor', 4000);
    }

    public function test_customer_can_create_update_address_without_coordinates_and_place_cod_order_under_manual_collection(): void
    {
        $this->assertSame(CheckoutAccess::DELIVERY_MANUAL, CheckoutAccess::deliveryPolicy());
        $this->assertTrue(CheckoutAccess::isManualDelivery());

        // Readiness under manual_collection does not require dispatch coordinates, active rates, or shipping tax.
        $readiness = CheckoutReadiness::report();
        $this->assertTrue($readiness['checks']['delivery_configured']);
        $this->assertTrue($readiness['checks']['shipping_tax']);

        // Ensure DistanceCalculator is never invoked during manual_collection checkout.
        $this->app->instance(DistanceCalculator::class, new class implements DistanceCalculator
        {
            public function calculate(float $originLat, float $originLng, float $destLat, float $destLng, string $method = 'haversine'): \App\Services\Delivery\DistanceResult
            {
                throw new \RuntimeException('DistanceCalculator must not be called in manual_collection mode.');
            }
        });

        Sanctum::actingAs(Customer::findOrFail($this->customerId));

        // 1. Create ordinary address without coordinates.
        $this->postJson('/api/delivery-address', [
            'phone' => '9876543210',
            'address_line1' => '22 Loom Lane',
            'city' => 'Kozhikode',
            'state' => 'kerala (KL)',
            'country' => 'India',
            'postal_code' => '673001',
            'is_default' => true,
        ])->assertOk();

        $addressId = (int) DB::table('delivery_addresses')->where('customer_id', $this->customerId)->value('address_id');
        $this->assertNull(DB::table('delivery_addresses')->where('address_id', $addressId)->value('latitude'));

        // 2. Update address without coordinates.
        $this->putJson('/api/delivery-address/'.$addressId, [
            'phone' => '9876543210',
            'address_line1' => '24 Loom Lane',
            'city' => 'Kozhikode',
            'state' => 'kerala (KL)',
            'country' => 'India',
            'postal_code' => '673001',
            'is_default' => true,
        ])->assertOk();

        // 3. Checkout quote succeeds without dispatch coordinates, customer coordinates, active rates, or shipping tax.
        $quoteRes = $this->postJson('/api/checkout/quote', [
            'address_id' => $addressId,
            'payment_method' => 'cod',
        ])->assertOk()
            ->assertJsonPath('quote.delivery_policy', 'manual_collection')
            ->assertJsonPath('quote.shipping_minor', 0)
            ->assertJsonPath('quote.subtotal_minor', 20000)
            ->assertJsonPath('quote.total_minor', 20000)
            ->assertJsonPath('quote.delivery', null);

        // Razorpay remains blocked.
        $this->postJson('/api/checkout/quote', [
            'address_id' => $addressId,
            'payment_method' => 'online',
        ])->assertStatus(422);

        // 4. Place COD order cleanly.
        $quoteId = $quoteRes->json('quote.quote_id');
        $idempotencyKey = (string) Str::uuid();
        $initialStock = (int) DB::table('products')->where('product_id', $this->product)->value('stock');

        $placeRes = $this->postJson('/api/checkout/orders', [
            'quote_id' => $quoteId,
            'idempotency_key' => $idempotencyKey,
        ])->assertStatus(201);

        $orderId = (int) $placeRes->json('order.order_id');
        $this->assertSame('cod', $placeRes->json('order.payment_method'));
        $this->assertSame('unpaid', $placeRes->json('order.payment_status'));
        $this->assertSame('manual_collection', $placeRes->json('order.delivery_method'));
        $this->assertNull($placeRes->json('order.delivery_distance_m'));
        $this->assertNull($placeRes->json('order.delivery_rate_id'));
        $this->assertSame(0.0, (float) $placeRes->json('order.delivery_charge'));
        $this->assertSame(200.0, (float) $placeRes->json('order.total_amount'));
        $this->assertSame($initialStock - 2, (int) DB::table('products')->where('product_id', $this->product)->value('stock'));
        $this->assertSame(0, DB::table('carts')->where('user_id', $this->customerId)->count());
        $this->assertDatabaseHas('notifications', [
            'type' => 'order',
            'notifiable_type' => \App\Models\Order::class,
            'notifiable_id' => $orderId,
            'is_read' => 0,
        ]);

        // Duplicate submission does not create duplicate order.
        $this->postJson('/api/checkout/orders', [
            'quote_id' => $quoteId,
            'idempotency_key' => $idempotencyKey,
        ])->assertStatus(201)
            ->assertJsonPath('order.order_id', $orderId);
        $this->assertSame(1, DB::table('orders')->count());

        // Admin can record manual delivery charge when dispatching without altering accepted merchandise total.
        $admin = \App\Models\User::factory()->create()->forceFill(['manage_catalogue' => true]);
        $this->actingAs($admin, 'web');
        $this->putJson('/update-order-status/'.$orderId, [
            'status' => 'despatched',
            'approx_delivery_charge' => '50',
        ])->assertOk();

        $this->assertSame(50.0, (float) DB::table('orders')->where('order_id', $orderId)->value('delivery_charge'));
        $this->assertSame(200.0, (float) DB::table('orders')->where('order_id', $orderId)->value('total_amount'));

        $historyRes = $this->getJson('/api/purchase/history')
            ->assertOk()
            ->assertJsonPath('data.0.order_id', $orderId);
        $this->assertSame(50.0, (float) $historyRes->json('data.0.delivery_charge'));

        // Marking order as delivered updates payment_status to paid in orders table.
        $this->actingAs($admin, 'web');
        $this->putJson('/update-order-status/'.$orderId, [
            'status' => 'delivered',
        ])->assertOk();

        $deliveredOrder = DB::table('orders')->where('order_id', $orderId)->first();
        $this->assertSame('delivered', $deliveredOrder->status);
        $this->assertSame('paid', $deliveredOrder->payment_status);
        $this->assertNotNull($deliveredOrder->paid_at);
    }

    public function test_product_without_tax_schedule_uses_zero_tax_while_invalid_tax_schedule_still_blocks(): void
    {
        Sanctum::actingAs(Customer::findOrFail($this->customerId));

        $this->postJson('/api/delivery-address', [
            'phone' => '9876543210',
            'address_line1' => '10 Weaver Street',
            'city' => 'Kozhikode',
            'state' => 'kerala (KL)',
            'country' => 'India',
            'postal_code' => '673001',
            'is_default' => true,
        ])->assertOk();
        $addressId = (int) DB::table('delivery_addresses')->where('customer_id', $this->customerId)->value('address_id');

        // 1. Product without tax_schedule_id -> quote succeeds with tax 0.00 & COD order succeeds.
        DB::table('products')->where('product_id', $this->product)->update(['tax_schedule_id' => null]);

        $quoteRes = $this->postJson('/api/checkout/quote', [
            'address_id' => $addressId,
            'payment_method' => 'cod',
        ])->assertOk()
            ->assertJsonPath('quote.subtotal_minor', 20000)
            ->assertJsonPath('quote.tax_minor', 0)
            ->assertJsonPath('quote.total_minor', 20000)
            ->assertJsonPath('quote.items.0.tax_minor', 0)
            ->assertJsonPath('quote.items.0.tax_basis_points', 0);

        $placeRes = $this->postJson('/api/checkout/orders', [
            'quote_id' => $quoteRes->json('quote.quote_id'),
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(201);

        $orderId = (int) $placeRes->json('order.order_id');
        $this->assertSame(0.0, (float) $placeRes->json('order.total_tax_amount'));
        $this->assertSame(200.0, (float) $placeRes->json('order.total_amount'));

        $orderItem = DB::table('order_items')->where('order_id', $orderId)->first();
        $this->assertNotNull($orderItem);
        $this->assertSame(0.0, (float) $orderItem->tax_percent);
        $this->assertSame(0.0, (float) $orderItem->cgst_amount);
        $this->assertSame(0.0, (float) $orderItem->sgst_amount);
        $this->assertSame(0.0, (float) $orderItem->igst_amount);
        $this->assertSame(200.0, (float) $orderItem->amount_wo_tax);

        // 2. Explicitly invalid / broken tax_schedule_id (non-existent or conflicting GST) still fails closed.
        DB::table('carts')->insert([
            'user_id' => $this->customerId,
            'product_id' => $this->product,
            'quantity' => 1,
            'price' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $inactiveTaxId = DB::table('tax_schedules')->insertGetId([
            'tax_name' => 'Inactive GST',
            'tax_percentage' => 12,
            'cgst' => 6,
            'sgst' => 6,
            'igst' => 12,
            'status' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'tax_id');
        DB::table('products')->where('product_id', $this->product)->update(['tax_schedule_id' => $inactiveTaxId]);
        $this->postJson('/api/checkout/quote', [
            'address_id' => $addressId,
            'payment_method' => 'cod',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('tax');

        $badTaxId = DB::table('tax_schedules')->insertGetId([
            'tax_name' => 'Broken GST',
            'tax_percentage' => 18,
            'cgst' => 5,
            'sgst' => 5,
            'igst' => 18,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'tax_id');
        DB::table('products')->where('product_id', $this->product)->update(['tax_schedule_id' => $badTaxId]);
        $this->postJson('/api/checkout/quote', [
            'address_id' => $addressId,
            'payment_method' => 'cod',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('tax');
    }

    public function test_admin_can_reject_unpaid_committed_cod_order_and_restore_inventory_and_coupon_usage(): void
    {
        Sanctum::actingAs(Customer::findOrFail($this->customerId));

        $quoteRes = $this->postJson('/api/checkout/quote', [
            'address_id' => $this->address,
            'coupon_code' => 'TESTSAVE',
            'payment_method' => 'cod',
        ])->assertOk();

        $placeRes = $this->postJson('/api/checkout/orders', [
            'quote_id' => $quoteRes->json('quote.quote_id'),
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(201);

        $orderId = (int) $placeRes->json('order.order_id');
        $this->assertSame(18, (int) DB::table('products')->where('product_id', $this->product)->value('stock'));
        $this->assertDatabaseHas('storefront_checkouts', ['order_id' => $orderId, 'state' => 'committed']);
        $this->assertDatabaseCount('coupon_usages', 1);

        $admin = \App\Models\User::factory()->create()->forceFill(['manage_catalogue' => true]);
        $this->actingAs($admin, 'web');

        $this->putJson('/update-order-status/'.$orderId, [
            'status' => 'rejected',
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('status2', 'rejected');

        $this->assertDatabaseHas('orders', [
            'order_id' => $orderId,
            'status' => 'rejected',
            'payment_status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('storefront_checkouts', [
            'order_id' => $orderId,
            'state' => 'released',
        ]);
        $this->assertDatabaseHas('order_status_logs', [
            'order_id' => $orderId,
            'status' => 'rejected',
        ]);
        $this->assertSame(20, (int) DB::table('products')->where('product_id', $this->product)->value('stock'));
        $this->assertDatabaseCount('coupon_usages', 0);

        // Idempotent repeat rejection never double-restocks, and cancelled orders cannot be reopened.
        $this->putJson('/update-order-status/'.$orderId, ['status' => 'rejected'])->assertOk();
        $this->assertSame(20, (int) DB::table('products')->where('product_id', $this->product)->value('stock'));
        $this->putJson('/update-order-status/'.$orderId, ['status' => 'ordered'])->assertStatus(409);
        $this->putJson('/update-order-status/'.$orderId, ['status' => 'confirmed'])->assertStatus(409);
    }

    public function test_delivered_or_paid_committed_order_cannot_be_rejected_via_status_update(): void
    {
        Sanctum::actingAs(Customer::findOrFail($this->customerId));

        $quoteRes = $this->postJson('/api/checkout/quote', [
            'address_id' => $this->address,
            'payment_method' => 'cod',
        ])->assertOk();

        $placeRes = $this->postJson('/api/checkout/orders', [
            'quote_id' => $quoteRes->json('quote.quote_id'),
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(201);

        $orderId = (int) $placeRes->json('order.order_id');
        $admin = \App\Models\User::factory()->create()->forceFill(['manage_catalogue' => true]);
        $this->actingAs($admin, 'web');

        $this->putJson('/update-order-status/'.$orderId, ['status' => 'delivered'])->assertOk();
        $this->assertSame(18, (int) DB::table('products')->where('product_id', $this->product)->value('stock'));

        $this->putJson('/update-order-status/'.$orderId, ['status' => 'rejected'])->assertStatus(409);
        $this->assertDatabaseHas('orders', [
            'order_id' => $orderId,
            'status' => 'delivered',
            'payment_status' => 'paid',
        ]);
        $this->assertSame(18, (int) DB::table('products')->where('product_id', $this->product)->value('stock'));
    }
}
