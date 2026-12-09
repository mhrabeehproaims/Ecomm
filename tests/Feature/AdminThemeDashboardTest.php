<?php

namespace Tests\Feature;

use App\Models\SalesReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\StorefrontFixtures;
use Tests\TestCase;

class AdminThemeDashboardTest extends TestCase
{
    use RefreshDatabase, StorefrontFixtures;

    public function test_dashboard_renders_real_inr_ledger_sales_and_removes_fake_skote_placeholders(): void
    {
        $this->fixtures();
        $admin = User::factory()->create(['manage_catalogue' => true]);

        $orderId = DB::table('orders')->insertGetId([
            'customer_id' => $this->customer,
            'total_amount' => 3000,
            'discount' => 0,
            'status' => 'delivered',
            'payment_status' => 'paid',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'order_id');

        DB::table('storefront_financial_entries')->insert([
            [
                'order_id' => $orderId,
                'reference' => 'cap-1',
                'kind' => 'capture',
                'amount_minor' => 250000,
                'currency' => 'INR',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'order_id' => $orderId,
                'reference' => 'cod-1',
                'kind' => 'cod_collection',
                'amount_minor' => 100000,
                'currency' => 'INR',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'order_id' => $orderId,
                'reference' => 'ref-1',
                'kind' => 'refund',
                'amount_minor' => 50000,
                'currency' => 'INR',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->actingAs($admin, 'web')
            ->get('/dashboard')
            ->assertOk();

        $response->assertViewHas('net_sales_display', '₹3,000.00');
        $response->assertSee('₹3,000.00');
        $response->assertSee('vanthara-admin.css', false);
        $response->assertDontSee('$35, 723');
        $response->assertDontSee('$35,723');
        $response->assertDontSee('$16.2');
        $response->assertDontSee('June 2019');
    }

    public function test_dashboard_marks_net_sales_unavailable_when_paid_legacy_orders_lack_ledger_rows(): void
    {
        $this->fixtures();
        $admin = User::factory()->create(['manage_catalogue' => true]);

        DB::table('orders')->insert([
            'customer_id' => $this->customer,
            'total_amount' => 1499,
            'discount' => 0,
            'status' => 'delivered',
            'payment_status' => 'paid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($admin, 'web')
            ->get('/dashboard')
            ->assertOk();

        $response->assertViewHas('net_sales_display', 'Unavailable');
        $response->assertSee('Unavailable');
    }

    public function test_restricted_dashboard_hides_unauthorized_domain_metrics_and_actions(): void
    {
        $this->fixtures();
        $viewerOnly = User::factory()->create([
            'manage_catalogue' => false,
            'return_abilities' => null,
            'admin_abilities' => ['view-dashboard'],
        ]);

        $response = $this->actingAs($viewerOnly, 'web')
            ->get('/dashboard')
            ->assertOk();

        $response->assertSee('Limited workspace access');
        $response->assertDontSee('+ New product');
        $response->assertDontSee('Low-stock watchlist');
        $response->assertDontSee('Recent orders');
        $response->assertDontSee('Recent returns');
        $this->assertSame(0, $response->viewData('total_orders'));
        $this->assertSame(0, $response->viewData('total_return'));
    }

    public function test_all_redesigned_admin_and_auth_routes_render_cleanly(): void
    {
        $this->fixtures();
        $this->seed(\Database\Seeders\ClothingMasterSeeder::class);

        $admin = User::factory()->create(['manage_catalogue' => true]);

        $orderId = DB::table('orders')->insertGetId([
            'customer_id' => $this->customer,
            'total_amount' => 100,
            'discount' => 0,
            'status' => 'ordered',
            'payment_status' => 'unpaid',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'order_id');
        DB::table('order_status_logs')->insert([
            'order_id' => $orderId,
            'status' => 'ordered',
            'changed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $return = SalesReturn::create([
            'order_id' => $orderId,
            'customer_id' => $this->customer,
            'status' => 'requested',
            'return_date' => now(),
            'total_amount' => 100,
        ]);

        $guest = $this->get('/')->assertOk();
        $guest->assertSee('vanthara-admin.css', false);
        $guest->assertSee('Welcome back');

        $this->actingAs($admin, 'web');

        $routes = [
            '/dashboard',
            '/products',
            '/products_create',
            '/products-edit-'.$this->product,
            '/clothing-masters/colours',
            '/clothing-masters/size-charts',
            '/orders',
            '/order-details/'.encrypt($orderId),
            '/today_deliveries',
            '/stocks',
            '/sales-return',
            '/sales-return/'.$return->return_id,
            '/customers',
            '/customers/'.$this->customer,
            '/customers/purchase-history/'.encrypt($this->customer),
            '/categories',
            '/sub-categories',
            '/brands',
            '/units',
            '/packages',
            '/sizes',
            '/coupons',
            '/offers',
            '/offers/create',
            '/offers/create?type=amount_off_products',
            '/banner',
            '/featured-products',
            '/delivery_partners',
            '/weight',
            '/tax-master',
            '/policies',
            '/notification',
            '/admin/analytics',
            '/admin/checkout-history',
            '/wholesale-enquiries',
            '/wishlist',
            '/carts',
            '/admin-profile',
        ];

        foreach ($routes as $uri) {
            $resp = $this->get($uri);
            $this->assertSame(200, $resp->getStatusCode(), "Expected HTTP 200 for route {$uri}, got {$resp->getStatusCode()}");
            $body = (string) $resp->getContent();
            $this->assertTrue(
                str_contains($body, 'vanthara-admin.css'),
                "Missing vanthara-admin.css on route {$uri} (body length=".strlen($body).')'
            );
        }

        $this->get('/customers/'.$this->customer)
            ->assertSee('Edit Customer')
            ->assertDontSee('Add New Product');

        $this->get('/offers')
            ->assertDontSee('Offer Managdement');
    }
}
