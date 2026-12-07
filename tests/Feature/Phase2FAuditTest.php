<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Catalogue\CartService;
use App\Services\Catalogue\ProductInventoryService;
use App\Services\Storefront\CheckoutAccess;
use App\Services\Storefront\CheckoutService;
use App\Services\Storefront\ReturnService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase2FAuditTest extends TestCase
{
    use RefreshDatabase;

    private function seedMasters(): array
    {
        $catId = DB::table('categories')->insertGetId(['categ_name' => 'Apparel', 'return_days' => 14, 'status' => 1, 'created_at' => now(), 'updated_at' => now()], 'categ_id');
        $brandId = DB::table('brands')->insertGetId(['brand_name' => 'Vanthara', 'status' => 1, 'created_at' => now(), 'updated_at' => now()], 'brand_id');
        $taxId = DB::table('tax_schedules')->insertGetId(['tax_name' => 'GST 18%', 'tax_percentage' => 18, 'cgst' => 9, 'sgst' => 9, 'igst' => 18, 'status' => 1, 'created_at' => now(), 'updated_at' => now()], 'tax_id');
        $colourId = DB::table('clothing_masters')->insertGetId(['kind' => 'colours', 'name' => 'Black', 'code' => 'black', 'hex' => '#111111', 'status' => 1, 'display_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $sizeGrpId = DB::table('clothing_masters')->insertGetId(['kind' => 'size-groups', 'name' => 'Alphabetic', 'code' => 'alphabetic', 'status' => 1, 'display_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $sizeS = DB::table('sizes')->insertGetId(['size_name' => 'S', 'code' => 'S', 'size_group_id' => $sizeGrpId, 'status' => 1, 'created_at' => now(), 'updated_at' => now()], 'size_id');
        $sizeM = DB::table('sizes')->insertGetId(['size_name' => 'M', 'code' => 'M', 'size_group_id' => $sizeGrpId, 'status' => 1, 'created_at' => now(), 'updated_at' => now()], 'size_id');
        DB::table('return_policies')->insert([
            ['title' => 'Refund policy', 'return_type' => 'refund', 'return_days' => 14, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['title' => 'Exchange policy', 'return_type' => 'exchange', 'return_days' => 14, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        return compact('catId', 'brandId', 'taxId', 'colourId', 'sizeGrpId', 'sizeS', 'sizeM');
    }

    public function test_comment_endpoints_block_cross_customer_idor_parent_bypass_and_pii_leaks(): void
    {
        $m = $this->seedMasters();
        $owner = Customer::create(['first_name' => 'Owner', 'last_name' => 'One', 'phone' => '9000000011', 'email' => 'owner@example.test', 'address' => 'Secret Lane 1', 'city' => 'Kochi', 'zip' => '682001', 'password' => 'Pass1234!', 'status' => 1]);
        $attacker = Customer::create(['first_name' => 'Other', 'last_name' => 'Two', 'phone' => '9000000022', 'email' => 'other@example.test', 'password' => 'Pass1234!', 'status' => 1]);
        $product = Product::create(['product_name' => 'Shirt', 'category_id' => $m['catId'], 'brand_id' => $m['brandId'], 'mrp' => 1500, 'retail' => 1200, 'primary_price' => 'retail', 'stock' => 5, 'status' => 1]);
        $orderId = DB::table('orders')->insertGetId(['customer_id' => $owner->customer_id, 'total_amount' => 1200, 'discount' => 0, 'status' => 'delivered', 'payment_status' => 'paid', 'created_at' => now(), 'updated_at' => now()], 'order_id');
        $orderItemId = DB::table('order_items')->insertGetId(['order_id' => $orderId, 'product_id' => $product->product_id, 'quantity' => 1, 'price' => 1200, 'total' => 1200, 'created_at' => now(), 'updated_at' => now()], 'order_item_id');
        $ownerCommentId = DB::table('comments')->insertGetId(['customer_id' => $owner->customer_id, 'order_item_id' => $orderItemId, 'comment' => 'Great fit', 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs($attacker);
        $this->getJson("/api/order-items/{$orderItemId}/comments")->assertForbidden();
        $this->postJson("/api/order-items/{$orderItemId}/comments", ['comment' => 'Hijacked', 'parent_id' => $ownerCommentId])->assertForbidden();

        Sanctum::actingAs($owner);
        $resp = $this->getJson("/api/order-items/{$orderItemId}/comments")->assertOk();
        $custPayload = $resp->json('data.0.customer');
        $this->assertSame(['customer_id', 'first_name', 'last_name', 'profile_pic'], array_keys($custPayload));
        $this->assertArrayNotHasKey('phone', $custPayload);
        $this->assertArrayNotHasKey('email', $custPayload);
        $this->assertArrayNotHasKey('address', $custPayload);

        // Cross-order-item parent_id is also rejected.
        $secondItemId = DB::table('order_items')->insertGetId(['order_id' => $orderId, 'product_id' => $product->product_id, 'quantity' => 1, 'price' => 1200, 'total' => 1200, 'created_at' => now(), 'updated_at' => now()], 'order_item_id');
        $this->postJson("/api/order-items/{$secondItemId}/comments", ['comment' => 'Cross item reply', 'parent_id' => $ownerCommentId])->assertStatus(422);
    }

    public function test_admin_login_prevents_account_enumeration_is_rate_limited_and_wishlist_bad_id_returns_422(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin.sec@example.test', 'password' => Hash::make('AdminPass123!')]);
        $admin->forceFill(['manage_catalogue' => true])->save();

        // Missing vs existing admin email must not reveal account existence via exists validation error.
        $r1 = $this->post('/validate_creds', ['username' => 'missing.sec@example.test', 'password' => 'wrong']);
        $r1->assertRedirect(route('login.index'))->assertSessionHas('message', 'Invalid Credentials')->assertSessionHasNoErrors();

        $r2 = $this->post('/validate_creds', ['username' => 'admin.sec@example.test', 'password' => 'wrong']);
        $r2->assertRedirect(route('login.index'))->assertSessionHas('message', 'Invalid Credentials')->assertSessionHasNoErrors();

        // Brute-force throttling kicks in after 10 attempts per IP+username.
        for ($i = 0; $i < 9; $i++) {
            $this->post('/validate_creds', ['username' => 'admin.sec@example.test', 'password' => 'wrong']);
        }
        $this->post('/validate_creds', ['username' => 'admin.sec@example.test', 'password' => 'wrong'])->assertStatus(429);

        // Wishlist & category bad encrypted IDs must return 422 / 404, never 500.
        $cust = Customer::create(['first_name' => 'W', 'phone' => '9000000033', 'password' => 'Pass1234!', 'status' => 1]);
        Sanctum::actingAs($cust);
        $this->postJson('/api/wishlist', ['product_id' => 'not-valid-ciphertext'])->assertStatus(422);
        $this->getJson('/api/products_by_category/not-valid-ciphertext')->assertNotFound();
    }

    public function test_scheduled_cleanup_expires_existing_checkout_and_exchange_reservations_even_after_feature_disable(): void
    {
        $m = $this->seedMasters();
        config([
            'storefront.test_checkout' => true,
            'storefront.cod_enabled' => true,
            'storefront.variant_exchange_enabled' => true,
            'storefront.shipping_minor' => ['kerala (KL)' => 0],
            'storefront.shipping_tax_basis_points' => 0,
        ]);

        $admin = User::create(['name' => 'Ops', 'email' => 'ops@example.test', 'password' => 'Pass1234!']);
        $admin->forceFill(['manage_catalogue' => true])->save();
        $cust = Customer::create(['first_name' => 'Buyer', 'phone' => '9000000044', 'password' => 'Pass1234!', 'status' => 1]);
        $addrId = DB::table('delivery_addresses')->insertGetId(['customer_id' => $cust->customer_id, 'phone' => '9000000044', 'address_line1' => 'Street 1', 'city' => 'Kochi', 'state' => 'kerala (KL)', 'country' => 'India', 'postal_code' => '682001', 'is_default' => 1, 'created_at' => now(), 'updated_at' => now()], 'address_id');

        $p = Product::create(['product_name' => 'Exchange Jacket', 'style_code' => 'EXJ-1', 'slug' => 'exchange-jacket', 'public_id' => (string) Str::uuid(), 'category_id' => $m['catId'], 'brand_id' => $m['brandId'], 'tax_schedule_id' => $m['taxId'], 'mrp' => 2000, 'retail' => 1600, 'primary_price' => 'retail', 'stock' => 0, 'status' => 1, 'variant_inventory' => true]);
        $vS = ProductVariant::create(['product_id' => $p->product_id, 'colour_id' => $m['colourId'], 'size_id' => $m['sizeS'], 'sku' => 'EXJ-BLK-S', 'stock' => 0, 'minimum_stock' => 0, 'status' => true]);
        $vM = ProductVariant::create(['product_id' => $p->product_id, 'colour_id' => $m['colourId'], 'size_id' => $m['sizeM'], 'sku' => 'EXJ-BLK-M', 'stock' => 0, 'minimum_stock' => 0, 'status' => true]);
        app(ProductInventoryService::class)->move($p->product_id, $vS->variant_id, 4, 'open-s', 'Opening');
        app(ProductInventoryService::class)->move($p->product_id, $vM->variant_id, 4, 'open-m', 'Opening');

        // 1. Place delivered order and reserve an exchange on vM.
        app(CartService::class)->mutate($cust->customer_id, $p->product_id, $vS->variant_id, 'add', 1);
        $checkoutSvc = app(CheckoutService::class);
        $q1 = $checkoutSvc->quote($cust->customer_id, $addrId, '', 'cod');
        $o1 = $checkoutSvc->place($cust->customer_id, $q1['quote_id'], (string) Str::uuid());
        DB::table('orders')->where('order_id', $o1['order_id'])->update(['status' => 'delivered', 'payment_status' => 'paid', 'paid_at' => now()->subMinute()]);
        DB::table('order_status_logs')->insert(['order_id' => $o1['order_id'], 'status' => 'delivered', 'changed_at' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now()]);
        $oiId = (int) DB::table('order_items')->where('order_id', $o1['order_id'])->value('order_item_id');

        $retId = app(ReturnService::class)->request($cust->customer_id, [
            'order_id' => $o1['order_id'],
            'items' => [['product_id' => $p->product_id, 'order_item_id' => $oiId, 'replacement_variant_id' => $vM->variant_id, 'quantity' => 1]],
            'return_type' => 'replacement',
            'return_reason' => 'Size swap test',
            'product_condition' => 'unused',
            'request_key' => (string) Str::uuid(),
        ]);
        app(ReturnService::class)->transition($retId, 'accepted', $admin->id);

        // 2. Also create an online checkout reservation on vS.
        app(CartService::class)->mutate($cust->customer_id, $p->product_id, $vS->variant_id, 'add', 1);
        $q2 = $checkoutSvc->quote($cust->customer_id, $addrId, '', 'online');
        $o2 = $checkoutSvc->place($cust->customer_id, $q2['quote_id'], (string) Str::uuid());

        $this->assertSame(2, (int) DB::table('product_variants')->where('variant_id', $vS->variant_id)->value('stock'));
        $this->assertSame(3, (int) DB::table('product_variants')->where('variant_id', $vM->variant_id)->value('stock'));

        // 3. Now disable BOTH checkout and variant exchange flags (maintenance / feature disable) and travel past expiry.
        config(['storefront.test_checkout' => false, 'storefront.variant_exchange_enabled' => false]);
        $this->assertFalse(CheckoutAccess::enabled());
        $this->assertTrue(CheckoutAccess::cleanupEnabled());
        $this->travel(20)->minutes();

        // Scheduled tasks remain runnable for pending cleanup while new checkout stays 503.
        Sanctum::actingAs($cust);
        $this->postJson('/api/checkout/quote', ['address_id' => $addrId, 'payment_method' => 'online'])->assertStatus(503);

        $scheduleEvents = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains($e->command ?? '', 'storefront:financial-maintenance') || str_contains($e->command ?? '', 'storefront:expire-exchange-reservations'));
        $this->assertCount(2, $scheduleEvents);
        foreach ($scheduleEvents as $event) {
            $this->assertTrue($event->filtersPass($this->app));
        }

        // Cleanup expires both checkout and exchange reservations cleanly, restoring inventory once.
        Artisan::call('storefront:financial-maintenance');
        $this->assertSame(3, (int) DB::table('product_variants')->where('variant_id', $vS->variant_id)->value('stock'));
        $this->assertSame(4, (int) DB::table('product_variants')->where('variant_id', $vM->variant_id)->value('stock'));
        $this->assertSame('released', DB::table('storefront_checkouts')->where('order_id', $o2['order_id'])->value('state'));
        $this->assertSame('released', DB::table('storefront_replacement_reservations')->where('sales_return_id', $retId)->value('state'));

        // After all obligations resolve and test_checkout is false, cleanupEnabled() disables itself.
        $this->assertFalse(CheckoutAccess::cleanupEnabled());

        // Production environment strictly blocks both checkout and cleanup switches.
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertFalse(CheckoutAccess::cleanupEnabled());
        foreach ($scheduleEvents as $event) {
            $this->assertFalse($event->filtersPass($this->app));
        }
    }

    public function test_catalog_and_order_history_avoid_offer_size_and_checkout_n_plus_one(): void
    {
        $m = $this->seedMasters();
        $chartId = DB::table('size_charts')->insertGetId([
            'name' => 'Chart 1',
            'size_group_id' => $m['sizeGrpId'],
            'measurement_unit' => 'inches',
            'definitions' => json_encode(['Chest']),
            'measurements' => json_encode([(string) $m['sizeS'] => ['Chest' => '38'], (string) $m['sizeM'] => ['Chest' => '40']]),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ids = [];
        $inv = app(ProductInventoryService::class);
        for ($i = 1; $i <= 15; $i++) {
            $p = Product::create([
                'product_name' => "Guard Style {$i}", 'style_code' => "GRD-{$i}", 'slug' => "guard-style-{$i}", 'public_id' => (string) Str::uuid(),
                'category_id' => $m['catId'], 'brand_id' => $m['brandId'], 'tax_schedule_id' => $m['taxId'],
                'mrp' => 1500, 'retail' => 1200, 'primary_price' => 'retail', 'size_group_id' => $m['sizeGrpId'], 'size_chart_id' => $chartId,
                'stock' => 0, 'status' => 1, 'variant_inventory' => true,
            ]);
            $ids[] = (string) $p->product_id;
            foreach ([$m['sizeS'], $m['sizeM']] as $sId) {
                $v = ProductVariant::create(['product_id' => $p->product_id, 'colour_id' => $m['colourId'], 'size_id' => $sId, 'sku' => "GRD-{$i}-{$sId}", 'stock' => 0, 'minimum_stock' => 0, 'status' => true]);
                $inv->move($p->product_id, $v->variant_id, 3, "grd-{$i}-{$sId}", 'Seed');
            }
        }
        DB::table('offer_zones')->insert([
            'offer_type' => 'flash',
            'title' => '10% off',
            'discount_from' => 'retail',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'applicable_product_ids' => json_encode($ids),
            'product_details' => json_encode(collect($ids)->map(fn ($id) => ['product_id' => $id, 'final_price' => 1080])->all()),
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $res = $this->getJson('/api/api-products')->assertOk();
        $catalogQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(15, $res->json('data'));
        $this->assertLessThan(25, $catalogQueries);

        $cust = Customer::create(['first_name' => 'Hist', 'phone' => '9000000077', 'password' => 'Pass1234!', 'status' => 1]);
        for ($o = 1; $o <= 10; $o++) {
            $oid = DB::table('orders')->insertGetId(['customer_id' => $cust->customer_id, 'total_amount' => 1200, 'discount' => 0, 'status' => 'delivered', 'payment_status' => 'paid', 'created_at' => now(), 'updated_at' => now()], 'order_id');
            DB::table('order_items')->insert(['order_id' => $oid, 'product_id' => (int) $ids[0], 'quantity' => 1, 'price' => 1200, 'total' => 1200, 'created_at' => now(), 'updated_at' => now()]);
        }

        Sanctum::actingAs($cust);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $hist = $this->getJson('/api/purchase/history')->assertOk();
        $historyQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(10, $hist->json('data'));
        $this->assertLessThan(20, $historyQueries);
    }
}
