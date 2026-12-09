<?php

namespace Tests\Feature;

use App\Models\ClothingMaster;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Product;
use App\Models\SalesReturn;
use App\Models\User;
use App\Support\AdminNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\StorefrontFixtures;
use Tests\TestCase;

class AdminSidebarTest extends TestCase
{
    use RefreshDatabase, StorefrontFixtures;

    public function test_full_admin_receives_complete_hierarchy_search_index_and_active_route_states(): void
    {
        $this->fixtures();
        $this->seed(\Database\Seeders\ClothingMasterSeeder::class);

        $admin = User::factory()->create(['manage_catalogue' => true]);
        $colour = ClothingMaster::where('kind', 'colours')->firstOrFail();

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

        Notification::create([
            'type' => 'order',
            'title' => 'Unread alert',
            'message' => 'Test alert',
            'notifiable_type' => Order::class,
            'notifiable_id' => $orderId,
            'is_read' => false,
        ]);

        $this->actingAs($admin, 'web');

        // Dashboard renders centralized sidebar with search index, storefront link, and CSRF logout
        $dash = $this->get('/dashboard')->assertOk();
        $dash->assertSee('id="va-sidebar"', false);
        $dash->assertSee('id="va-sidebar-search"', false);
        $dash->assertSee('Clothing Masters');
        $dash->assertSee('Returns &amp; Exchanges', false);
        $dash->assertSee('https://www.vanthara.com');
        $dash->assertSee('rel="noopener noreferrer"', false);
        $dash->assertSee('action="'.route('logout').'"', false);

        // Product edit highlights All Products and expands Products group
        $prodEdit = $this->get('/products-edit-'.$this->product)->assertOk();
        $prodEdit->assertSee('data-va-group="products"', false);
        $prodEdit->assertSee('va-sb-group is-open is-parent-active', false);

        // Clothing Master edit highlights the exact master and expands Clothing Masters
        $cmEdit = $this->get('/clothing-masters/colours/'.$colour->id.'/edit')->assertOk();
        $cmEdit->assertSee('data-va-group="clothing-masters"', false);
        $cmEdit->assertSee(route('clothing-masters.index', 'colours').'"', false);

        // Order details highlights All Orders and expands Orders
        $orderPage = $this->get('/order-details/'.encrypt($orderId))->assertOk();
        $orderPage->assertSee('data-va-group="orders"', false);
        $orderPage->assertSee('va-sb-group is-open is-parent-active', false);

        // Return details highlights Sales Returns and expands Returns & Exchanges
        $returnPage = $this->get('/sales-return/'.$return->return_id)->assertOk();
        $returnPage->assertSee('data-va-group="returns"', false);

        // Notification index highlights utility Notifications
        $notifPage = $this->get('/notification')->assertOk();
        $notifPage->assertSee('utility-link is-active', false);
    }

    public function test_restricted_admin_sidebar_and_search_index_never_expose_unauthorized_routes_or_counts(): void
    {
        Notification::create([
            'type' => 'order',
            'title' => 'Secret unread order',
            'message' => 'Should stay hidden',
            'is_read' => false,
        ]);

        $orderClerk = User::factory()->create([
            'manage_catalogue' => false,
            'return_abilities' => null,
            'admin_abilities' => ['view-dashboard', 'manage-orders'],
        ]);

        $nav = AdminNavigation::forUser($orderClerk, request(), 4);
        $searchLabels = array_column($nav['search'], 'label');

        $this->assertContains('Dashboard', $searchLabels);
        $this->assertContains('All Orders', $searchLabels);
        $this->assertContains("Today's Deliveries", $searchLabels);
        $this->assertContains('Visit Storefront', $searchLabels);
        $this->assertContains('Administrator Profile', $searchLabels);

        foreach (['Colour', 'All Products', 'Add Product', 'Sales Returns', 'All Customers', 'Coupons', 'Banners', 'Notifications', 'Analytics'] as $forbidden) {
            $this->assertNotContains($forbidden, $searchLabels);
        }
        $this->assertNull($nav['utilities']['notifications']);

        $resp = $this->actingAs($orderClerk, 'web')->get('/dashboard')->assertOk();
        $resp->assertSee('All Orders');
        $resp->assertDontSee('Clothing Masters');
        $resp->assertDontSee('Offers &amp; Coupons', false);
        $resp->assertDontSee('page-header-notifications-dropdown');
        $resp->assertDontSee('class="va-sb-badge"', false);

        // Return-only clerk sees Returns & Exchanges without Orders, Catalogue, or Notification badge
        $returnViewer = User::factory()->create([
            'manage_catalogue' => false,
            'return_abilities' => ['view-returns'],
            'admin_abilities' => ['view-dashboard'],
        ]);
        $retNav = AdminNavigation::forUser($returnViewer, request(), 4);
        $retLabels = array_column($retNav['search'], 'label');
        $this->assertContains('Sales Returns', $retLabels);
        $this->assertNotContains('All Orders', $retLabels);
        $this->assertNotContains('Colour', $retLabels);
        $this->assertNull($retNav['utilities']['notifications']);
    }
}
