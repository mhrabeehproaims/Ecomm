<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Services\Delivery\DeliveryChargeService;
use App\Services\Storefront\CheckoutAccess;
use App\Services\Storefront\CodAccounting;
use App\Services\Storefront\FinancialLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\StorefrontFixtures;
use Tests\TestCase;

class LocalCodCheckoutTest extends TestCase
{
    use RefreshDatabase;
    use StorefrontFixtures;

    private int $customerId;

    private int $nearAddressId;

    private int $farAddressId;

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

        // ~1.0 km from Kochi Atelier
        $this->nearAddressId = DB::table('delivery_addresses')->insertGetId([
            'customer_id' => $this->customerId,
            'phone' => '9876543210',
            'address_line1' => 'Near Marine Drive',
            'city' => 'Kochi',
            'state' => 'kerala (KL)',
            'country' => 'India',
            'postal_code' => '682001',
            'latitude' => 9.9400000,
            'longitude' => 76.2700000,
            'location_source' => 'map_picker',
            'location_confirmed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // ~18 km from Kochi Atelier (outside 0-5 km rate)
        $this->farAddressId = DB::table('delivery_addresses')->insertGetId([
            'customer_id' => $this->customerId,
            'phone' => '9876543210',
            'address_line1' => 'Aluva Outskirts',
            'city' => 'Aluva',
            'state' => 'kerala (KL)',
            'country' => 'India',
            'postal_code' => '683101',
            'latitude' => 10.1000000,
            'longitude' => 76.3500000,
            'location_source' => 'map_picker',
            'location_confirmed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(DeliveryChargeService::class)->updateSettings([
            'is_enabled' => true,
            'calculation_method' => 'haversine',
            'dispatch_name' => 'Kochi Atelier',
            'dispatch_latitude' => 9.9312328,
            'dispatch_longitude' => 76.2673041,
        ]);
        app(DeliveryChargeService::class)->createRate([
            'name' => 'Local 0-5 km',
            'min_distance_km' => '0',
            'max_distance_km' => '5',
            'charge_inr' => '30',
            'is_active' => true,
        ]);

        config([
            'storefront.checkout_mode' => 'disabled',
            'storefront.test_checkout' => false,
            'storefront.live_checkout_authorized' => false,
            'storefront.checkout_enabled' => true,
            'storefront.cod_enabled' => true,
            'storefront.razorpay_enabled' => false,
            'storefront.shipping_tax_basis_points' => 1800,
            'storefront.razorpay_key' => '',
            'storefront.razorpay_secret' => '',
            'storefront.webhook_secret' => '',
        ]);
    }

    public function test_local_cod_mode_enables_cod_only_and_blocks_razorpay(): void
    {
        $this->assertSame(CheckoutAccess::MODE_LOCAL_COD, CheckoutAccess::mode());
        $this->assertTrue(CheckoutAccess::enabled());
        $this->assertTrue(CheckoutAccess::codEnabled());
        $this->assertFalse(CheckoutAccess::razorpayEnabled());
        $this->assertSame(['cod'], CheckoutAccess::availablePaymentMethods());

        $this->getJson('/api/checkout/capabilities')
            ->assertOk()
            ->assertJsonPath('checkoutEnabled', true)
            ->assertJsonPath('checkoutMode', 'local_cod')
            ->assertJsonPath('codEnabled', true)
            ->assertJsonPath('razorpayEnabled', false)
            ->assertJsonPath('availablePaymentMethods', ['cod'])
            ->assertJsonPath('defaultPaymentMethod', 'cod');

        Sanctum::actingAs(Customer::findOrFail($this->customerId));

        // Direct Razorpay quote request is rejected cleanly.
        $this->postJson('/api/checkout/quote', [
            'address_id' => $this->nearAddressId,
            'payment_method' => 'online',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('payment_method');

        // Direct Razorpay payment initiation is blocked.
        $this->postJson('/api/razorpay/payment', [
            'order_id' => 1,
        ])->assertStatus(503);

        // Out-of-coverage address is blocked.
        $this->postJson('/api/checkout/quote', [
            'address_id' => $this->farAddressId,
            'payment_method' => 'cod',
        ])->assertStatus(422);

        // Valid COD quote works without Razorpay credentials and includes distance delivery charge.
        $quoteRes = $this->postJson('/api/checkout/quote', [
            'address_id' => $this->nearAddressId,
            'payment_method' => 'cod',
        ])->assertOk();

        $quoteId = $quoteRes->json('quote.quote_id');
        $this->assertSame('cod', $quoteRes->json('quote.payment_method'));
        $this->assertSame(20000, $quoteRes->json('quote.subtotal_minor'));
        $this->assertSame(3000, $quoteRes->json('quote.shipping_minor'));
        $this->assertSame(23000, $quoteRes->json('quote.total_minor'));

        // Place COD order with idempotency key.
        $idempotencyKey = (string) Str::uuid();
        $initialStock = (int) DB::table('products')->where('product_id', $this->product)->value('stock');

        $placeRes = $this->postJson('/api/checkout/orders', [
            'quote_id' => $quoteId,
            'idempotency_key' => $idempotencyKey,
        ])->assertStatus(201);

        $orderId = (int) $placeRes->json('order.order_id');
        $this->assertSame('cod', $placeRes->json('order.payment_method'));
        $this->assertSame('unpaid', $placeRes->json('order.payment_status'));
        $this->assertNull($placeRes->json('order.paid_at'));
        $this->assertSame('ordered', $placeRes->json('order.status'));
        $this->assertSame('committed', $placeRes->json('order.checkout_state'));
        $this->assertSame(230.0, (float) $placeRes->json('order.total_amount'));
        $this->assertSame(30.0, (float) $placeRes->json('order.delivery_charge'));
        $this->assertSame('Local 0-5 km', $placeRes->json('order.delivery_rate_name'));

        // Inventory deducted exactly once; cart cleared; zero COD collection recorded yet.
        $this->assertSame($initialStock - 2, (int) DB::table('products')->where('product_id', $this->product)->value('stock'));
        $this->assertSame(0, DB::table('carts')->where('user_id', $this->customerId)->count());
        $this->assertSame(0, FinancialLedger::balance($orderId)['received_minor']);

        // Duplicate submission with same idempotency key does not create another order or deduct stock again.
        $dupRes = $this->postJson('/api/checkout/orders', [
            'quote_id' => $quoteId,
            'idempotency_key' => $idempotencyKey,
        ])->assertStatus(201);
        $this->assertSame($orderId, (int) $dupRes->json('order.order_id'));
        $this->assertSame(1, DB::table('orders')->count());
        $this->assertSame($initialStock - 2, (int) DB::table('products')->where('product_id', $this->product)->value('stock'));

        // Order appears in customer order history.
        $this->getJson('/api/purchase/history')
            ->assertOk()
            ->assertJsonPath('data.0.order_id', $orderId)
            ->assertJsonPath('data.0.payment_method', 'cod')
            ->assertJsonPath('data.0.payment_status', 'unpaid');

        // Authorized COD collection upon delivery marks order paid and records ledger entry.
        DB::table('orders')->where('order_id', $orderId)->update(['status' => 'delivered']);
        DB::table('order_status_logs')->insert([
            'order_id' => $orderId,
            'status' => 'delivered',
            'changed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $actorId = DB::table('users')->value('id') ?? DB::table('users')->insertGetId([
            'name' => 'COD Operator',
            'email' => 'cod-operator@example.test',
            'password' => bcrypt('OperatorPass123!'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(CodAccounting::class)->record($orderId, 23000, (string) Str::uuid(), 'cod-receipt-local-1', (int) $actorId);

        $this->assertSame('paid', DB::table('orders')->where('order_id', $orderId)->value('payment_status'));
        $this->assertSame(23000, FinancialLedger::balance($orderId)['received_minor']);
    }

    public function test_production_environment_blocks_local_cod_mode_and_sandbox_still_rejects_ecomm(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertSame(CheckoutAccess::MODE_DISABLED, CheckoutAccess::mode());
        $this->assertFalse(CheckoutAccess::enabled());

        $this->app->detectEnvironment(fn () => 'local');
        config([
            'storefront.checkout_mode' => 'sandbox',
            'storefront.test_checkout' => true,
            'database.default' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => 3306,
            'database.connections.mysql.database' => 'e-comm',
        ]);
        $this->assertFalse(CheckoutAccess::safeTestDatabase());
        $this->assertSame(CheckoutAccess::MODE_DISABLED, CheckoutAccess::mode());

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    }
}
