<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Services\Delivery\DeliveryChargeService;
use App\Services\Storefront\CheckoutAccess;
use App\Services\Storefront\CheckoutReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\StorefrontFixtures;
use Tests\TestCase;

class CheckoutActivationModesTest extends TestCase
{
    use RefreshDatabase;
    use StorefrontFixtures;

    private int $customerId;

    private int $addressId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtures();
        $this->customerId = $this->customer;

        DB::table('carts')->insert([
            'user_id' => $this->customerId,
            'product_id' => $this->product,
            'quantity' => 1,
            'price' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->addressId = DB::table('delivery_addresses')->insertGetId([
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
            'charge_inr' => '25',
            'is_active' => true,
        ]);

        config([
            'storefront.shipping_tax_basis_points' => 1800,
            'storefront.razorpay_key' => 'rzp_test_12345678',
            'storefront.razorpay_secret' => 'test_secret_123456',
            'storefront.webhook_secret' => 'whsec_test_123456',
        ]);
    }

    public function test_disabled_mode_blocks_transactions_but_allows_non_transactional_preview_quote(): void
    {
        config([
            'storefront.checkout_mode' => 'disabled',
            'storefront.test_checkout' => false,
            'storefront.live_checkout_authorized' => false,
        ]);

        $this->assertSame('disabled', CheckoutAccess::mode());
        $this->assertFalse(CheckoutAccess::enabled());

        $this->getJson('/api/checkout/capabilities')
            ->assertOk()
            ->assertJsonPath('checkoutMode', 'disabled')
            ->assertJsonPath('checkoutEnabled', false);

        $initialStock = (int) DB::table('products')->where('product_id', $this->product)->value('stock');
        Sanctum::actingAs(Customer::findOrFail($this->customerId));

        // Transactional quote, order placement, and payment remain blocked (503).
        $this->postJson('/api/checkout/quote', [
            'address_id' => $this->addressId,
            'payment_method' => 'online',
        ])->assertStatus(503);

        $this->postJson('/api/checkout/orders', [
            'quote_id' => (string) Str::uuid(),
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(503);

        // Non-transactional preview returns authoritative estimate without creating DB records or deducting stock.
        $preview = $this->postJson('/api/checkout/preview', [
            'address_id' => $this->addressId,
            'payment_method' => 'online',
            'delivery_charge' => 0,
            'total_amount' => 1,
        ])->assertOk();

        $preview->assertJsonPath('transactional', false)
            ->assertJsonPath('checkout_mode', 'disabled')
            ->assertJsonPath('preview.subtotal_minor', 10000)
            ->assertJsonPath('preview.shipping_minor', 2500)
            ->assertJsonPath('preview.total_minor', 12500)
            ->assertJsonPath('preview.delivery.rate_name', 'Local 0-5 km');

        $this->assertArrayNotHasKey('quote_id', $preview->json('preview'));
        $this->assertDatabaseCount('storefront_quotes', 0);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('storefront_checkouts', 0);
        $this->assertSame($initialStock, (int) DB::table('products')->where('product_id', $this->product)->value('stock'));
    }

    public function test_sandbox_mode_requires_isolated_database_and_rejects_normal_ecomm_database(): void
    {
        config([
            'storefront.checkout_mode' => 'sandbox',
            'storefront.test_checkout' => true,
        ]);

        $this->assertSame('sandbox', CheckoutAccess::mode());
        $this->assertTrue(CheckoutAccess::enabled());
        $this->getJson('/api/checkout/capabilities')
            ->assertOk()
            ->assertJsonPath('checkoutMode', 'sandbox')
            ->assertJsonPath('checkoutEnabled', true)
            ->assertJsonPath('testMode', true);

        // Normal e-comm database must be rejected in sandbox mode.
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => 3306,
            'database.connections.mysql.database' => 'e-comm',
        ]);
        $this->assertFalse(CheckoutAccess::safeTestDatabase());
        $this->assertSame('disabled', CheckoutAccess::mode());
        $this->assertFalse(CheckoutAccess::enabled());

        // Production environment must also be rejected in sandbox mode.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertFalse(CheckoutAccess::safeTestDatabase());
        $this->assertSame('disabled', CheckoutAccess::mode());
    }

    public function test_live_mode_requires_secondary_authorization_and_readiness_checks(): void
    {
        // Live mode without explicit secondary authorization fails closed.
        config([
            'storefront.checkout_mode' => 'live',
            'storefront.live_checkout_authorized' => false,
        ]);
        $this->assertSame('disabled', CheckoutAccess::mode());
        $this->assertFalse(CheckoutAccess::enabled());

        // Live mode with authorization but missing shipping tax fails closed.
        config([
            'storefront.live_checkout_authorized' => true,
            'storefront.shipping_tax_basis_points' => null,
        ]);
        $report = CheckoutReadiness::report();
        $this->assertFalse($report['ready_for_live']);
        $this->assertNotEmpty($report['blockers']);
        $this->assertSame('disabled', CheckoutAccess::mode());

        // Live mode in production rejects rzp_test_ key.
        config(['storefront.shipping_tax_basis_points' => 1800]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertFalse(CheckoutReadiness::passesForLive());
        $this->assertSame('disabled', CheckoutAccess::mode());

        // Live mode in production with rzp_live_ key & passing readiness activates live mode cleanly.
        config(['storefront.razorpay_key' => 'rzp_live_12345678']);
        $this->assertTrue(CheckoutReadiness::passesForLive());
        $this->assertSame('live', CheckoutAccess::mode());
        $this->assertTrue(CheckoutAccess::enabled());

        $this->getJson('/api/checkout/capabilities')
            ->assertOk()
            ->assertJsonPath('checkoutMode', 'live')
            ->assertJsonPath('checkoutEnabled', true)
            ->assertJsonPath('testMode', false)
            ->assertJsonPath('paymentConfigured', true);
    }
}
