<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Delivery\DeliveryChargeService;
use App\Services\Delivery\HaversineDistanceCalculator;
use App\Services\Storefront\CheckoutService;
use App\Services\Storefront\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Support\StorefrontFixtures;
use Tests\TestCase;

class DistanceDeliveryTest extends TestCase
{
    use RefreshDatabase;
    use StorefrontFixtures;

    private User $admin;

    private User $restrictedAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'storefront.test_checkout' => true,
            'storefront.cod_enabled' => true,
            'storefront.shipping_tax_basis_points' => 1800,
            'storefront.razorpay_key' => 'rzp_test_12345678',
            'storefront.razorpay_secret' => 'test_secret_123456',
            'delivery.osrm_url' => 'https://router.osrm.test',
            'delivery.google_routes_api_key' => 'test-google-key',
        ]);

        $this->fixtures();
        DB::table('carts')->insert([
            'user_id' => $this->customer,
            'product_id' => $this->product,
            'quantity' => 1,
            'price' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->admin = User::create([
            'name' => 'Delivery Admin',
            'email' => 'delivery.admin@vanthara.test',
            'password' => Hash::make('DeliveryPass123!'),
        ])->forceFill([
            'manage_catalogue' => true,
            'admin_abilities' => ['view-dashboard', 'manage-delivery-charges', 'manage-delivery', 'manage-orders'],
        ]);
        $this->admin->save();

        $this->restrictedAdmin = User::create([
            'name' => 'Restricted Clerk',
            'email' => 'restricted.clerk@vanthara.test',
            'password' => Hash::make('DeliveryPass123!'),
        ])->forceFill([
            'manage_catalogue' => false,
            'admin_abilities' => ['view-dashboard'],
        ]);
        $this->restrictedAdmin->save();
    }

    public function test_unauthorized_users_cannot_access_delivery_charge_settings_or_crud(): void
    {
        $this->get('/delivery-charges')->assertRedirect('/');

        $this->actingAs($this->restrictedAdmin)
            ->get('/delivery-charges')
            ->assertForbidden();

        $this->actingAs($this->restrictedAdmin)
            ->put('/delivery-charges/settings', ['calculation_method' => 'haversine'])
            ->assertForbidden();

        $this->actingAs($this->restrictedAdmin)
            ->postJson('/delivery-charges', [
                'name' => 'Zone A',
                'min_distance_km' => 0,
                'max_distance_km' => 5,
                'charge_inr' => 20,
            ])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get('/delivery-charges')
            ->assertOk()
            ->assertSee('Distance-Based Delivery Charges')
            ->assertSee('Delivery Charges');
    }

    public function test_admin_crud_validation_overlap_zero_fee_and_inactive_rate_rules(): void
    {
        $this->actingAs($this->admin)
            ->put('/delivery-charges/settings', [
                'is_enabled' => '1',
                'calculation_method' => 'haversine',
                'dispatch_name' => 'Kochi Atelier',
                'dispatch_address' => 'MG Road, Kochi, Kerala',
                'dispatch_latitude' => '9.9312328',
                'dispatch_longitude' => '76.2673041',
            ])
            ->assertRedirect(route('delivery_charges.index'));

        $this->assertDatabaseHas('delivery_settings', [
            'is_enabled' => 1,
            'calculation_method' => 'haversine',
            'dispatch_name' => 'Kochi Atelier',
        ]);

        // Zero fee (free delivery) is valid.
        $r1 = $this->actingAs($this->admin)->postJson('/delivery-charges', [
            'name' => 'Free Local Zone',
            'min_distance_km' => '0',
            'max_distance_km' => '5',
            'charge_inr' => '0',
            'is_active' => true,
        ])->assertCreated()->json('rate');
        $this->assertSame(0, $r1['charge_minor']);

        // Touching exclusive-min boundary 5-10 km is valid.
        $r2 = $this->actingAs($this->admin)->postJson('/delivery-charges', [
            'name' => 'City Standard',
            'min_distance_km' => '5',
            'max_distance_km' => '10',
            'charge_inr' => '30',
            'is_active' => true,
        ])->assertCreated()->json('rate');

        // Duplicate / overlapping active range is rejected.
        $this->actingAs($this->admin)->postJson('/delivery-charges', [
            'name' => 'Overlapping Band',
            'min_distance_km' => '4',
            'max_distance_km' => '8',
            'charge_inr' => '25',
            'is_active' => true,
        ])->assertUnprocessable();

        // Duplicate 0-5 active range is rejected.
        $this->actingAs($this->admin)->postJson('/delivery-charges', [
            'name' => 'Duplicate Zero Band',
            'min_distance_km' => '0',
            'max_distance_km' => '5',
            'charge_inr' => '10',
            'is_active' => true,
        ])->assertUnprocessable();

        // Invalid range (negative, max <= min) rejected.
        $this->actingAs($this->admin)->postJson('/delivery-charges', [
            'name' => 'Bad Range',
            'min_distance_km' => '-1',
            'max_distance_km' => '5',
            'charge_inr' => '10',
        ])->assertUnprocessable();

        $this->actingAs($this->admin)->postJson('/delivery-charges', [
            'name' => 'Inverted Range',
            'min_distance_km' => '10',
            'max_distance_km' => '10',
            'charge_inr' => '10',
        ])->assertUnprocessable();

        // Update + toggle status + delete.
        $this->actingAs($this->admin)->putJson('/delivery-charges/'.$r2['id'], [
            'name' => 'City Express',
            'min_distance_km' => '5',
            'max_distance_km' => '10',
            'charge_inr' => '35',
            'is_active' => true,
        ])->assertOk();

        $this->actingAs($this->admin)->patchJson('/delivery-charges/'.$r2['id'].'/status')
            ->assertOk()
            ->assertJson(['is_active' => false]);

        $this->actingAs($this->admin)->deleteJson('/delivery-charges/'.$r2['id'])
            ->assertOk();

        $this->assertDatabaseMissing('delivery_charge_rates', ['id' => $r2['id']]);
    }

    public function test_exact_distance_boundaries_and_haversine_precision(): void
    {
        $service = app(DeliveryChargeService::class);
        $service->updateSettings([
            'is_enabled' => true,
            'calculation_method' => 'haversine',
            'dispatch_name' => 'Hub',
            'dispatch_latitude' => 9.9312328,
            'dispatch_longitude' => 76.2673041,
        ]);

        $tier1 = $service->createRate(['name' => 'Tier 1', 'min_distance_km' => '0', 'max_distance_km' => '5', 'charge_inr' => '20', 'is_active' => true]);
        $tier2 = $service->createRate(['name' => 'Tier 2', 'min_distance_km' => '5', 'max_distance_km' => '10', 'charge_inr' => '30', 'is_active' => true]);
        $tier3 = $service->createRate(['name' => 'Tier 3', 'min_distance_km' => '10', 'max_distance_km' => '15', 'charge_inr' => '50', 'is_active' => true]);
        $inactive = $service->createRate(['name' => 'Inactive Promo', 'min_distance_km' => '10', 'max_distance_km' => '15', 'charge_inr' => '0', 'is_active' => false]);

        $this->assertTrue($tier1->matchesDistance(0));
        $this->assertTrue($tier1->matchesDistance(5000));
        $this->assertFalse($tier2->matchesDistance(5000));
        $this->assertTrue($tier2->matchesDistance(5001));
        $this->assertTrue($tier2->matchesDistance(10000));
        $this->assertFalse($tier3->matchesDistance(10000));
        $this->assertTrue($tier3->matchesDistance(10001));
        $this->assertFalse($inactive->matchesDistance(12000));

        // Real Haversine computation ~7.7 km between Kochi Ernakulam and Kakkanad.
        $calc = app(HaversineDistanceCalculator::class)->calculate(9.9312328, 76.2673041, 10.0158605, 76.3418666);
        $this->assertGreaterThan(5000, $calc->distanceMeters);
        $this->assertLessThanOrEqual(15000, $calc->distanceMeters);
    }

    public function test_checkout_validates_coordinates_ownership_coverage_tampering_and_rate_changes(): void
    {
        $service = app(DeliveryChargeService::class);
        $service->updateSettings([
            'is_enabled' => true,
            'calculation_method' => 'haversine',
            'dispatch_name' => 'Kochi Dispatch',
            'dispatch_address' => 'Kochi',
            'dispatch_latitude' => 9.9312328,
            'dispatch_longitude' => 76.2673041,
        ]);
        $service->createRate(['name' => '0-5 km', 'min_distance_km' => '0', 'max_distance_km' => '5', 'charge_inr' => '20', 'is_active' => true]);
        $rate2 = $service->createRate(['name' => '5-15 km', 'min_distance_km' => '5', 'max_distance_km' => '15', 'charge_inr' => '50', 'is_active' => true]);

        $customerModel = \App\Models\Customer::findOrFail($this->customer);
        Sanctum::actingAs($customerModel);

        // Missing customer coordinates -> rejected at quote.
        $noCoordAddr = DB::table('delivery_addresses')->insertGetId([
            'customer_id' => $this->customer,
            'phone' => '9876543210',
            'address_line1' => 'No Coords Street',
            'city' => 'Kochi',
            'state' => 'kerala (KL)',
            'country' => 'India',
            'postal_code' => '682001',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->postJson('/api/checkout/quote', ['address_id' => $noCoordAddr, 'payment_method' => 'online'])
            ->assertUnprocessable();

        // Invalid coordinates via API -> 422.
        $this->postJson('/api/delivery-address', [
            'phone' => '9876543210',
            'address_line1' => 'Bad Coords',
            'city' => 'Kochi',
            'state' => 'kerala (KL)',
            'country' => 'India',
            'postal_code' => '682001',
            'latitude' => 120,
            'longitude' => 76.26,
        ])->assertUnprocessable();

        // Near address (~1.1 km from dispatch -> matches 0-5 km, INR 20 = 2000 paise).
        $this->postJson('/api/delivery-address', [
            'phone' => '9876543210',
            'address_line1' => 'Near Pin',
            'city' => 'Kochi',
            'state' => 'kerala (KL)',
            'country' => 'India',
            'postal_code' => '682001',
            'latitude' => 9.9400000,
            'longitude' => 76.2700000,
            'location_source' => 'map_picker',
            'confirm_location' => true,
        ])->assertOk();
        $nearAddr = (int) DB::table('delivery_addresses')->where('customer_id', $this->customer)->max('address_id');

        // Far address (~12 km -> matches 5-15 km, INR 50 = 5000 paise).
        $this->postJson('/api/delivery-address', [
            'phone' => '9876543210',
            'address_line1' => 'Kakkanad Pin',
            'city' => 'Kochi',
            'state' => 'kerala (KL)',
            'country' => 'India',
            'postal_code' => '682030',
            'latitude' => 10.0158605,
            'longitude' => 76.3418666,
            'location_source' => 'manual',
        ])->assertOk();
        $farAddr = (int) DB::table('delivery_addresses')->where('customer_id', $this->customer)->max('address_id');

        // Out-of-coverage address (~500 km away).
        $outAddr = DB::table('delivery_addresses')->insertGetId([
            'customer_id' => $this->customer,
            'phone' => '9876543210',
            'address_line1' => 'Bengaluru Pin',
            'city' => 'Bengaluru',
            'state' => 'karnataka (KA)',
            'country' => 'India',
            'postal_code' => '560001',
            'latitude' => 12.9715987,
            'longitude' => 77.5945627,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->postJson('/api/checkout/quote', ['address_id' => $outAddr, 'payment_method' => 'online'])
            ->assertUnprocessable();

        // Foreign customer address -> 404.
        $otherCustomer = DB::table('customers')->insertGetId([
            'first_name' => 'Other',
            'phone' => '9123456789',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
        ]);
        $foreignAddr = DB::table('delivery_addresses')->insertGetId([
            'customer_id' => $otherCustomer,
            'phone' => '9123456789',
            'address_line1' => 'Foreign',
            'city' => 'Kochi',
            'state' => 'kerala (KL)',
            'country' => 'India',
            'postal_code' => '682001',
            'latitude' => 9.94,
            'longitude' => 76.27,
        ]);
        $this->postJson('/api/checkout/quote', ['address_id' => $foreignAddr, 'payment_method' => 'online'])
            ->assertNotFound();

        // Tampered request fields are ignored; server calculates 2000 paise (nearAddr).
        $nearQuote = $this->postJson('/api/checkout/quote', [
            'address_id' => $nearAddr,
            'payment_method' => 'online',
            'delivery_charge' => 0,
            'distance' => 1,
            'rate_id' => 999,
            'total_amount' => 1,
        ])->assertOk()->json('quote');
        $this->assertSame(2000, $nearQuote['shipping_minor']);
        $this->assertSame(12000, $nearQuote['total_minor']);
        $this->assertSame('0-5 km', $nearQuote['delivery']['rate_name']);

        // Changing address updates delivery charge to 5000 paise.
        $farQuote = $this->postJson('/api/checkout/quote', [
            'address_id' => $farAddr,
            'payment_method' => 'online',
        ])->assertOk()->json('quote');
        $this->assertSame(5000, $farQuote['shipping_minor']);
        $this->assertSame(15000, $farQuote['total_minor']);

        // Rate change after quote blocks stale quote with 409.
        $service->updateRate($rate2, [
            'name' => '5-15 km Updated',
            'min_distance_km' => '5',
            'max_distance_km' => '15',
            'charge_inr' => '65',
            'is_active' => true,
        ]);
        $this->postJson('/api/checkout/orders', [
            'quote_id' => $farQuote['quote_id'],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertConflict();

        // Fresh quote & order placement persists delivery charge, distance snapshot & online payment attempt amount.
        $freshQuote = $this->postJson('/api/checkout/quote', [
            'address_id' => $farAddr,
            'payment_method' => 'online',
        ])->assertOk()->json('quote');
        $this->assertSame(6500, $freshQuote['shipping_minor']);
        $this->assertSame(16500, $freshQuote['total_minor']);

        $order = $this->postJson('/api/checkout/orders', [
            'quote_id' => $freshQuote['quote_id'],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated()->json('order');

        $this->assertSame('165.00', number_format((float) $order['total_amount'], 2, '.', ''));
        $this->assertSame('65.00', number_format((float) $order['delivery_charge'], 2, '.', ''));

        Http::fake([
            'https://api.razorpay.com/v1/orders' => function ($request) {
                $body = $request->data();

                return Http::response([
                    'id' => 'order_rzp_dist_1',
                    'amount' => $body['amount'],
                    'currency' => $body['currency'],
                    'receipt' => $body['receipt'],
                ], 200);
            },
        ]);
        $attempt = app(PaymentService::class)->start($this->customer, $order['order_id']);
        $this->assertSame(16500, $attempt['amount']);

        // Editing or deleting the rate later never alters historical order snapshot/total.
        $service->deleteRate($rate2);
        $persistedOrder = DB::table('orders')->where('order_id', $order['order_id'])->first();
        $this->assertSame('65.00', number_format((float) $persistedOrder->delivery_charge, 2, '.', ''));
        $this->assertSame('165.00', number_format((float) $persistedOrder->total_amount, 2, '.', ''));
        $this->assertSame('5-15 km Updated', $persistedOrder->delivery_rate_name);
    }

    public function test_cod_order_and_routing_provider_failure_never_silently_fallback(): void
    {
        $service = app(DeliveryChargeService::class);
        $service->updateSettings([
            'is_enabled' => true,
            'calculation_method' => 'osrm',
            'dispatch_name' => 'Hub',
            'dispatch_latitude' => 9.9312328,
            'dispatch_longitude' => 76.2673041,
        ]);
        $service->createRate(['name' => '0-20 km', 'min_distance_km' => '0', 'max_distance_km' => '20', 'charge_inr' => '40', 'is_active' => true]);

        $addrId = DB::table('delivery_addresses')->insertGetId([
            'customer_id' => $this->customer,
            'phone' => '9876543210',
            'address_line1' => 'OSRM Address',
            'city' => 'Kochi',
            'state' => 'kerala (KL)',
            'country' => 'India',
            'postal_code' => '682001',
            'latitude' => 9.9500000,
            'longitude' => 76.2800000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Http::fake([
            'https://router.osrm.test/*' => Http::sequence()
                ->push([], 503)
                ->push(['routes' => [['distance' => 4200]]], 200),
        ]);
        try {
            app(CheckoutService::class)->quote($this->customer, $addrId, '', 'cod');
            $this->fail('Expected ValidationException when routing provider fails.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('delivery', $e->errors());
        }

        // OSRM returns 4.2 km -> matches 0-20 km -> COD order stores total 140.00 (100 product + 40 delivery).
        $quote = app(CheckoutService::class)->quote($this->customer, $addrId, '', 'cod');
        $this->assertSame(4000, $quote['shipping_minor']);
        $this->assertSame(14000, $quote['total_minor']);

        $codOrder = app(CheckoutService::class)->place($this->customer, $quote['quote_id'], (string) Str::uuid());
        $this->assertSame('140.00', number_format((float) $codOrder['total_amount'], 2, '.', ''));
        $this->assertSame('40.00', number_format((float) $codOrder['delivery_charge'], 2, '.', ''));
        $this->assertSame('osrm', $codOrder['delivery_method']);
    }

    public function test_missing_dispatch_coordinates_fails_closed_and_disabled_preserves_legacy_shipping(): void
    {
        $service = app(DeliveryChargeService::class);
        $addrId = DB::table('delivery_addresses')->insertGetId([
            'customer_id' => $this->customer,
            'phone' => '9876543210',
            'address_line1' => 'Legacy State Addr',
            'city' => 'Chennai',
            'state' => 'tamil_nadu (TN)',
            'country' => 'India',
            'postal_code' => '600001',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Disabled -> preserves existing config('storefront.shipping_minor').
        config(['storefront.shipping_minor' => ['tamil_nadu (TN)' => 5000]]);
        $legacyQuote = app(CheckoutService::class)->quote($this->customer, $addrId, '', 'online');
        $this->assertSame(5000, $legacyQuote['shipping_minor']);
        $this->assertNull($legacyQuote['delivery']);

        // Missing dispatch coordinates when enabled -> fails closed.
        DB::table('delivery_settings')->insert([
            'is_enabled' => true,
            'calculation_method' => 'haversine',
            'dispatch_latitude' => null,
            'dispatch_longitude' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->expectException(ValidationException::class);
        $service->quoteForAddress(DB::table('delivery_addresses')->where('address_id', $addrId)->first());
    }
}
