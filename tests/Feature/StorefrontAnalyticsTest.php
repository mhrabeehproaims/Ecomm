<?php

namespace Tests\Feature;

use App\Models\ClothingMaster;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Analytics\ConversionAnalyticsService;
use App\Services\Analytics\CsvExportService;
use App\Services\Analytics\InventoryAnalyticsService;
use App\Services\Analytics\MarketingAnalyticsService;
use App\Services\Analytics\ProductAnalyticsService;
use App\Services\Analytics\ReturnsAnalyticsService;
use App\Services\Analytics\SalesAnalyticsService;
use App\Support\Analytics\AnalyticsFilter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class StorefrontAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function seedRichBiDataset(): array
    {
        $now = CarbonImmutable::now(AnalyticsFilter::TIMEZONE);
        $stamp = ['created_at' => $now, 'updated_at' => $now];

        $catShirts = DB::table('categories')->insertGetId(['categ_name' => 'Shirts', 'return_days' => 7, 'status' => 1] + $stamp, 'categ_id');
        $catTrousers = DB::table('categories')->insertGetId(['categ_name' => 'Trousers', 'return_days' => 7, 'status' => 1] + $stamp, 'categ_id');
        $brandA = DB::table('brands')->insertGetId(['brand_name' => 'Vanthara Atelier', 'status' => 1] + $stamp, 'brand_id');
        $brandB = DB::table('brands')->insertGetId(['brand_name' => 'Loom & Co', 'status' => 1] + $stamp, 'brand_id');
        $taxId = DB::table('tax_schedules')->insertGetId(['tax_name' => 'Apparel GST 12%', 'tax_percentage' => 12, 'cgst' => 6, 'sgst' => 6, 'igst' => 12, 'status' => 1] + $stamp, 'tax_id');

        $blackCol = ClothingMaster::create(['kind' => 'colours', 'name' => 'Midnight Black', 'code' => 'black', 'hex' => '#111111', 'status' => 1]);
        $ivoryCol = ClothingMaster::create(['kind' => 'colours', 'name' => 'Warm Ivory', 'code' => 'ivory', 'hex' => '#F8F5F0', 'status' => 1]);
        $sizeMId = DB::table('sizes')->insertGetId(['size_name' => 'M', 'code' => 'M', 'status' => 1] + $stamp, 'size_id');
        $sizeLId = DB::table('sizes')->insertGetId(['size_name' => 'L', 'code' => 'L', 'status' => 1] + $stamp, 'size_id');

        $shirt = Product::create([
            'product_name' => 'Oxford Linen Shirt',
            'style_code' => 'VNT-SH-01',
            'category_id' => $catShirts,
            'brand_id' => $brandA,
            'tax_schedule_id' => $taxId,
            'mrp' => 2500,
            'retail' => 2000,
            'wholesale' => 1700,
            'special_price' => 2000,
            'primary_price' => 'retail',
            'stock' => 13,
            'variant_inventory' => true,
            'status' => 1,
        ]);

        $shirtBlackM = ProductVariant::create([
            'product_id' => $shirt->product_id,
            'sku' => 'VNT-SH-01-BLK-M',
            'colour_id' => $blackCol->id,
            'size_id' => $sizeMId,
            'stock' => 10,
            'minimum_stock' => 3,
            'mrp' => 2500,
            'retail' => 2000,
            'status' => true,
        ]);

        $shirtIvoryL = ProductVariant::create([
            'product_id' => $shirt->product_id,
            'sku' => 'VNT-SH-01-IVR-L',
            'colour_id' => $ivoryCol->id,
            'size_id' => $sizeLId,
            'stock' => 2,
            'minimum_stock' => 5, // Low stock
            'mrp' => 2500,
            'retail' => 2000,
            'status' => true,
        ]);

        ProductVariant::create([
            'product_id' => $shirt->product_id,
            'sku' => 'VNT-SH-01-INACT',
            'colour_id' => $blackCol->id,
            'size_id' => $sizeLId,
            'stock' => 1,
            'minimum_stock' => 2,
            'mrp' => 2500,
            'retail' => 2000,
            'status' => false, // Inactive variant inventory preserved in aggregate (10 + 2 + 1 = 13)
        ]);

        $trouser = Product::create([
            'product_name' => 'Pleated Chino Trousers',
            'style_code' => 'VNT-TR-02',
            'category_id' => $catTrousers,
            'brand_id' => $brandB,
            'tax_schedule_id' => $taxId,
            'mrp' => 3000,
            'retail' => 2500,
            'wholesale' => 2000,
            'special_price' => 2500,
            'primary_price' => 'retail',
            'stock' => 0,
            'variant_inventory' => true,
            'status' => 1,
        ]);

        ProductVariant::create([
            'product_id' => $trouser->product_id,
            'sku' => 'VNT-TR-02-BLK-M',
            'colour_id' => $blackCol->id,
            'size_id' => $sizeMId,
            'stock' => 0, // Out of stock
            'minimum_stock' => 3,
            'mrp' => 3000,
            'retail' => 2500,
            'status' => true,
        ]);

        $inactiveProd = Product::create([
            'product_name' => 'Archived Jacket',
            'style_code' => 'VNT-JK-99',
            'category_id' => $catTrousers,
            'brand_id' => $brandB,
            'tax_schedule_id' => $taxId,
            'mrp' => 5000,
            'retail' => 4500,
            'wholesale' => 4000,
            'special_price' => 4500,
            'primary_price' => 'retail',
            'stock' => 4,
            'variant_inventory' => false,
            'status' => 0,
        ]);

        $cust1 = DB::table('customers')->insertGetId(['first_name' => 'Ananya', 'last_name' => 'Rao', 'phone' => '9000010001', 'password' => Hash::make('Secret123!'), 'status' => 1, 'created_at' => $now->subDays(40), 'updated_at' => $now], 'customer_id');
        $cust2 = DB::table('customers')->insertGetId(['first_name' => 'Kabir', 'last_name' => 'Mehta', 'phone' => '9000010002', 'password' => Hash::make('Secret123!'), 'status' => 1, 'created_at' => $now->subDays(3), 'updated_at' => $now], 'customer_id');

        $couponId = DB::table('coupons')->insertGetId(['code' => 'FESTIVE100', 'type' => 'fixed', 'value' => 100, 'min_order_amount' => 500, 'max_uses' => 50, 'max_uses_per_user' => 5, 'start_date' => $now->subDays(10)->toDateString(), 'end_date' => $now->addDays(10)->toDateString(), 'is_active' => 1] + $stamp);

        // 1. Paid completed order in current period (₹1,900 after ₹100 discount)
        $orderPaid = DB::table('orders')->insertGetId([
            'customer_id' => $cust1,
            'total_amount' => 1900.00,
            'discount' => 100.00,
            'total_tax_amount' => 203.57,
            'status' => 'delivered',
            'payment_method' => 'online',
            'payment_status' => 'paid',
            'paid_at' => $now->subDays(2),
            'coupon_id' => $couponId,
            'coupon_code' => 'FESTIVE100',
            'created_at' => $now->subDays(2),
            'updated_at' => $now->subDays(2),
        ], 'order_id');

        $oiPaid = DB::table('order_items')->insertGetId([
            'order_id' => $orderPaid,
            'product_id' => $shirt->product_id,
            'variant_id' => $shirtBlackM->variant_id,
            'variant_snapshot' => json_encode(['name' => 'Oxford Linen Shirt', 'sku' => 'VNT-SH-01-BLK-M', 'colour' => 'Midnight Black', 'size' => 'M']),
            'quantity' => 1,
            'actual_price' => 2000,
            'price' => 1900,
            'discountPerUnit' => 100,
            'total' => 1900,
            'offer_applied' => 1,
            'created_at' => $now->subDays(2),
            'updated_at' => $now->subDays(2),
        ], 'order_item_id');

        DB::table('storefront_financial_entries')->insert([
            'order_id' => $orderPaid,
            'reference' => 'cap-paid-1',
            'kind' => 'capture',
            'amount_minor' => 190000,
            'currency' => 'INR',
            'created_at' => $now->subDays(2),
            'updated_at' => $now->subDays(2),
        ]);

        // 2. Prior period valid order for cust1 (making cust1 a returning purchaser!)
        $orderPrior = DB::table('orders')->insertGetId([
            'customer_id' => $cust1,
            'total_amount' => 2000.00,
            'discount' => 0,
            'status' => 'delivered',
            'payment_method' => 'cod',
            'payment_status' => 'paid',
            'created_at' => $now->subDays(35),
            'updated_at' => $now->subDays(35),
        ], 'order_id');
        DB::table('order_items')->insert([
            'order_id' => $orderPrior,
            'product_id' => $shirt->product_id,
            'variant_id' => $shirtBlackM->variant_id,
            'variant_snapshot' => json_encode(['name' => 'Oxford Linen Shirt', 'sku' => 'VNT-SH-01-BLK-M', 'colour' => 'Midnight Black', 'size' => 'M']),
            'quantity' => 1,
            'price' => 2000,
            'total' => 2000,
            'created_at' => $now->subDays(35),
            'updated_at' => $now->subDays(35),
        ]);
        DB::table('storefront_financial_entries')->insert([
            'order_id' => $orderPrior,
            'reference' => 'cod-prior-1',
            'kind' => 'cod_collection',
            'amount_minor' => 200000,
            'currency' => 'INR',
            'created_at' => $now->subDays(35),
            'updated_at' => $now->subDays(35),
        ]);

        // 3. Pending COD order for cust2 (valid order awaiting delivery/collection)
        $orderPending = DB::table('orders')->insertGetId([
            'customer_id' => $cust2,
            'total_amount' => 2000.00,
            'discount' => 0,
            'status' => 'processing',
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
            'created_at' => $now->subDay(),
            'updated_at' => $now->subDay(),
        ], 'order_id');
        DB::table('order_items')->insert([
            'order_id' => $orderPending,
            'product_id' => $shirt->product_id,
            'variant_id' => $shirtIvoryL->variant_id,
            'variant_snapshot' => json_encode(['name' => 'Oxford Linen Shirt', 'sku' => 'VNT-SH-01-IVR-L', 'colour' => 'Warm Ivory', 'size' => 'L']),
            'quantity' => 1,
            'price' => 2000,
            'total' => 2000,
            'created_at' => $now->subDay(),
            'updated_at' => $now->subDay(),
        ]);

        // 4. Cancelled / Rejected order (MUST be excluded from valid sales/orders)
        DB::table('orders')->insert([
            'customer_id' => $cust2,
            'total_amount' => 5000.00,
            'discount' => 0,
            'status' => 'rejected',
            'payment_method' => 'online',
            'payment_status' => 'cancelled',
            'created_at' => $now->subDay(),
            'updated_at' => $now->subDay(),
        ]);

        // 5. Zero-charge replacement reissue order (MUST be excluded from new paid sales)
        $reissuedOrderId = DB::table('orders')->insertGetId([
            'reference_order_id' => $orderPaid,
            'customer_id' => $cust1,
            'total_amount' => 0.00,
            'discount' => 0,
            'status' => 'delivered',
            'payment_method' => 'exchange',
            'payment_status' => 'paid',
            'created_at' => $now->subDay(),
            'updated_at' => $now->subDay(),
        ], 'order_id');
        DB::table('order_items')->insert([
            'order_id' => $reissuedOrderId,
            'product_id' => $shirt->product_id,
            'variant_id' => $shirtIvoryL->variant_id,
            'quantity' => 1,
            'price' => 0,
            'total' => 0,
            'created_at' => $now->subDay(),
            'updated_at' => $now->subDay(),
        ]);

        // 6. Partial return & processed refund (₹500 refund in ledger + return item inspection)
        DB::table('storefront_financial_entries')->insert([
            'order_id' => $orderPaid,
            'reference' => 'ref-partial-1',
            'kind' => 'refund',
            'amount_minor' => 50000,
            'currency' => 'INR',
            'created_at' => $now->subDay(),
            'updated_at' => $now->subDay(),
        ]);
        $retId = DB::table('sales_returns')->insertGetId([
            'order_id' => $orderPaid,
            'reissued_order_id' => $reissuedOrderId,
            'customer_id' => $cust1,
            'status' => 'refunded',
            'return_type' => 'refund',
            'return_reason' => 'Size mismatch',
            'total_amount' => 500,
            'approved_at' => $now->subDay(),
            'received_at' => $now->subDay(),
            'return_date' => $now->subDay(),
            'created_at' => $now->subDay(),
            'updated_at' => $now->subDay(),
        ], 'return_id');
        DB::table('sales_return_items')->insert([
            'sales_return_id' => $retId,
            'product_id' => $shirt->product_id,
            'order_item_id' => $oiPaid,
            'variant_id' => $shirtBlackM->variant_id,
            'quantity' => 1,
            'price' => 500,
            'subtotal' => 500,
            'received_quantity' => 1,
            'sellable_quantity' => 1,
            'damaged_quantity' => 0,
            'rejected_quantity' => 0,
            'restocked_quantity' => 1,
            'original_variant_snapshot' => json_encode(['name' => 'Oxford Linen Shirt', 'sku' => 'VNT-SH-01-BLK-M', 'colour' => 'Midnight Black', 'size' => 'M']),
            'created_at' => $now->subDay(),
            'updated_at' => $now->subDay(),
        ]);

        // 7. Active checkout reservation + active replacement reservation (total 3 reserved units)
        $quoteId = (string) Str::uuid();
        DB::table('storefront_quotes')->insert([
            'id' => $quoteId,
            'customer_id' => $cust2,
            'fingerprint' => str_repeat('a', 64),
            'payload' => json_encode(['items' => []]),
            'expires_at' => $now->addMinutes(10),
        ] + $stamp);
        DB::table('storefront_checkouts')->insert([
            'order_id' => $orderPending,
            'customer_id' => $cust2,
            'quote_id' => $quoteId,
            'idempotency_key' => (string) Str::uuid(),
            'state' => 'reserved',
            'expires_at' => $now->addMinutes(15),
            'address_snapshot' => json_encode(['city' => 'Kochi']),
            'breakdown' => json_encode(['items' => [['product_id' => $shirt->product_id, 'variant_id' => $shirtBlackM->variant_id, 'quantity' => 2]]]),
        ] + $stamp);

        // 8. Stock movements
        DB::table('stock_management')->insert([
            'product_id' => $shirt->product_id,
            'variant_id' => $shirtBlackM->variant_id,
            'event_key' => 'init-shirt-m',
            'quantity' => 12,
            'stock_status' => 'in_stock',
            'notes' => 'Opening stock',
            'created_at' => $now->subDays(5),
            'updated_at' => $now->subDays(5),
        ]);

        // Rename live masters to verify ProductAnalyticsService honors historical variant snapshots!
        ClothingMaster::whereKey($blackCol->id)->update(['name' => 'Renamed Carbon']);
        DB::table('sizes')->where('size_id', $sizeMId)->update(['size_name' => 'Medium-Renamed']);

        return compact('shirt', 'shirtBlackM', 'shirtIvoryL', 'trouser', 'inactiveProd', 'cust1', 'cust2', 'orderPaid', 'orderPending');
    }

    public function test_sales_product_inventory_and_returns_calculations_are_exact_and_snapshot_backed(): void
    {
        $fx = $this->seedRichBiDataset();
        $filter = AnalyticsFilter::fromArray(['preset' => 'last_30_days', 'compare' => '1']);

        $sales = app(SalesAnalyticsService::class)->report($filter);
        $curr = $sales['summary']['current'];

        // Excludes cancelled ($5000) & zero-charge replacement ($0): orderPaid (1900) + orderPending (2000)
        $this->assertSame(2, $curr['orders_count']);
        $this->assertSame(1, $curr['completed_orders']);
        $this->assertSame(1, $curr['pending_orders']);
        $this->assertSame(1, $curr['cancelled_orders']);
        $this->assertSame(100.0, $curr['discounts']);
        $this->assertSame(3900.0, $curr['order_value']);
        $this->assertSame(4000.0, $curr['gross_sales']);
        $this->assertSame(1950.0, $curr['average_order_value']);
        $this->assertTrue($curr['net_collections_available']);
        // Ledger in last 30d: 1900.00 capture - 500.00 refund = 1400.00 Net Collections (distinct from Net Order Sales 3900.00)
        $this->assertSame(1400.0, $curr['net_collections']);
        $this->assertSame(500.0, $curr['refunds']);
        $this->assertFalse($sales['summary']['profit_margin']['available']);

        // Product analytics preserves snapshot names ("Midnight Black", "M") despite live master renames!
        $prod = app(ProductAnalyticsService::class)->report($filter, true, true);
        $colours = collect($prod['best_colours'])->pluck('units_sold', 'colour')->all();
        $sizes = collect($prod['best_sizes'])->pluck('units_sold', 'size')->all();
        $this->assertSame(1, $colours['Midnight Black'] ?? 0);
        $this->assertSame(1, $colours['Warm Ivory'] ?? 0);
        $this->assertArrayNotHasKey('Renamed Carbon', $colours);
        $this->assertSame(1, $sizes['M'] ?? 0);
        $this->assertArrayNotHasKey('Medium-Renamed', $sizes);

        // Inventory analytics matches ProductInventoryService without double-counting parent + variants
        $inv = app(InventoryAnalyticsService::class)->report($filter)['summary'];
        $this->assertSame(17, $inv['total_available']); // 13 (shirt incl. 1 inactive) + 0 (trouser) + 4 (archived legacy)
        $this->assertSame(12, $inv['sellable_available']); // 10 + 2 active shirt variants
        $this->assertSame(5, $inv['inactive_inventory']); // 1 inactive shirt variant + 4 inactive archived legacy product
        $this->assertSame(2, $inv['reserved_checkout']);
        $this->assertSame(19, $inv['physical_inventory']); // 17 available + 2 reserved
        $this->assertSame(1, $inv['low_stock_count']);
        $this->assertSame(1, $inv['out_of_stock_count']);

        // Returns analytics distinguishes lifecycle and return rate (1 returned / 2 units sold = 50.0%)
        $ret = app(ReturnsAnalyticsService::class)->report($filter)['summary'];
        $this->assertSame(1, $ret['requested_count']);
        $this->assertSame(1, $ret['approved_count']);
        $this->assertSame(1, $ret['received_count']);
        $this->assertSame(1, $ret['completed_count']);
        $this->assertSame(50.0, $ret['return_rate']);
        $this->assertSame(1, $ret['sellable_returned_qty']);
    }

    public function test_untracked_paid_legacy_orders_show_unavailable_net_sales_and_zero_data_store_is_safe(): void
    {
        $filter = AnalyticsFilter::fromArray(['preset' => 'last_30_days']);
        $emptySales = app(SalesAnalyticsService::class)->summary($filter);
        $this->assertSame(0, $emptySales['current']['orders_count']);
        $this->assertSame(0.0, $emptySales['current']['average_order_value']);
        $this->assertTrue($emptySales['current']['net_collections_available']);
        $this->assertSame(0.0, $emptySales['current']['net_collections']);
        $this->assertNull($emptySales['deltas']['orders_count']); // Zero denominator safely returns null delta

        // Seed a legacy paid order without storefront_financial_entries
        $cust = DB::table('customers')->insertGetId(['first_name' => 'Legacy', 'phone' => '9111111111', 'password' => 'x', 'status' => 1, 'created_at' => now(), 'updated_at' => now()], 'customer_id');
        DB::table('orders')->insert([
            'customer_id' => $cust,
            'total_amount' => 1200,
            'discount' => 0,
            'status' => 'delivered',
            'payment_method' => 'cod',
            'payment_status' => 'paid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sales = app(SalesAnalyticsService::class)->summary($filter);
        $this->assertFalse($sales['current']['net_collections_available']);
        $this->assertNull($sales['current']['net_collections']);
        $this->assertStringContainsString('lack storefront_financial_entries', $sales['current']['net_collections_note']);
    }

    public function test_first_party_event_tracking_deduplicates_excludes_bots_and_builds_conversion_funnel(): void
    {
        $fx = $this->seedRichBiDataset();
        $sessionA = 'vs_human_session_001';
        $uuid1 = (string) Str::uuid();

        // 1. Store visited + View item + Duplicate UUID ignored + Search zero-results + UTM attribution
        $this->postJson('/api/analytics/events', [
            'session_id' => $sessionA,
            'event_uuid' => $uuid1,
            'event_name' => 'session_start',
            'page_path' => '/products?secret=token123',
            'referrer' => 'https://www.google.com/search?q=vanthara+linen',
            'utm_source' => 'instagram',
            'utm_medium' => 'paid_social',
            'utm_campaign' => 'winter_edit',
            'device_category' => 'mobile',
        ], ['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148'])
            ->assertStatus(202)
            ->assertJson(['recorded' => true]);

        // Rapid session_start retry deduplicated cleanly
        $this->postJson('/api/analytics/events', [
            'session_id' => $sessionA,
            'event_uuid' => $uuid1,
            'event_name' => 'session_start',
            'page_path' => '/products',
        ])->assertStatus(202)->assertJson(['recorded' => false, 'reason' => 'deduplicated']);

        // View item event using encrypted product_ref
        $this->postJson('/api/analytics/events', [
            'session_id' => $sessionA,
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'view_item',
            'page_path' => '/products/oxford-linen-shirt',
            'product_ref' => $fx['shirt']->encrypted_product_id,
        ], ['User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X)'])
            ->assertStatus(202)
            ->assertJson(['recorded' => true]);

        // Zero-result search promotes automatically to search_no_results & discards PII email queries
        $this->postJson('/api/analytics/events', [
            'session_id' => $sessionA,
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'search',
            'search_term' => 'velvet kurta',
            'results_count' => 0,
        ], ['User-Agent' => 'Mozilla/5.0'])->assertStatus(202);

        $cartUuid = (string) Str::uuid();
        $this->postJson('/api/analytics/events', [
            'session_id' => $sessionA,
            'event_uuid' => $cartUuid,
            'event_name' => 'add_to_cart',
            'product_id' => $fx['shirt']->product_id,
            'variant_id' => $fx['shirtBlackM']->variant_id,
            'quantity' => 1,
        ], ['User-Agent' => 'Mozilla/5.0'])->assertStatus(202)->assertJson(['recorded' => true]);

        // Duplicate event_uuid on add_to_cart deduplicated via unique constraint
        $this->postJson('/api/analytics/events', [
            'session_id' => $sessionA,
            'event_uuid' => $cartUuid,
            'event_name' => 'add_to_cart',
            'product_id' => $fx['shirt']->product_id,
            'variant_id' => $fx['shirtBlackM']->variant_id,
            'quantity' => 1,
        ], ['User-Agent' => 'Mozilla/5.0'])->assertStatus(202)->assertJson(['recorded' => false, 'reason' => 'duplicate_uuid']);

        $this->postJson('/api/analytics/events', [
            'session_id' => $sessionA,
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'begin_checkout',
            'page_path' => '/checkout',
        ], ['User-Agent' => 'Mozilla/5.0'])->assertStatus(202);

        // Client CANNOT inject a fake purchase event
        $this->postJson('/api/analytics/events', [
            'session_id' => $sessionA,
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'purchase',
        ])->assertStatus(422);

        // Crawler bot session MUST be excluded from funnel & marketing metrics
        $this->postJson('/api/analytics/events', [
            'session_id' => 'vs_googlebot_session_001',
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'page_view',
            'page_path' => '/products',
        ], ['User-Agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)'])->assertStatus(202);

        // Admin internal path excluded
        $this->postJson('/api/analytics/events', [
            'session_id' => 'vs_admin_session_001',
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'page_view',
            'page_path' => '/admin/analytics',
        ], ['User-Agent' => 'Mozilla/5.0'])->assertStatus(202)->assertJson(['recorded' => false, 'reason' => 'excluded_internal']);

        // Second human session only visited and added to cart > 35m ago (abandoned)
        $sessionAbandoned = 'vs_human_abandoned_002';
        $staleAt = now()->subMinutes(45);
        DB::table('storefront_analytics_sessions')->insert([
            'session_id' => $sessionAbandoned,
            'started_at' => $staleAt,
            'last_active_at' => $staleAt,
            'entry_path' => '/',
            'last_path' => '/cart',
            'device_category' => 'desktop',
            'is_bot' => false,
            'page_views_count' => 1,
            'events_count' => 2,
            'created_at' => $staleAt,
            'updated_at' => $staleAt,
        ]);
        DB::table('storefront_analytics_events')->insert([
            ['event_uuid' => (string) Str::uuid(), 'session_id' => $sessionAbandoned, 'event_name' => 'page_view', 'occurred_at' => $staleAt, 'created_at' => $staleAt],
            ['event_uuid' => (string) Str::uuid(), 'session_id' => $sessionAbandoned, 'event_name' => 'add_to_cart', 'occurred_at' => $staleAt, 'created_at' => $staleAt],
        ]);

        // Server-side idempotent purchase event for sessionA
        $tracker = app(\App\Services\Analytics\StorefrontEventTracker::class);
        $tracker->recordServerEvent('purchase', $fx['cust1'], $sessionA, null, null, $fx['orderPaid'], null, 'purchase:order:'.$fx['orderPaid']);
        $tracker->recordServerEvent('purchase', $fx['cust1'], $sessionA, null, null, $fx['orderPaid'], null, 'purchase:order:'.$fx['orderPaid']); // Duplicate prevented

        $filter = AnalyticsFilter::fromArray(['preset' => 'last_30_days']);
        $funnel = app(ConversionAnalyticsService::class)->funnel($filter);
        $stages = collect($funnel['stages'])->keyBy('key');

        $this->assertSame(2, $stages['store_visited']['sessions']); // Bot excluded, 2 human sessions kept
        $this->assertSame(1, $stages['product_viewed']['sessions']);
        $this->assertSame(2, $stages['added_to_cart']['sessions']);
        $this->assertSame(1, $stages['checkout_initiated']['sessions']);
        $this->assertSame(1, $stages['order_completed']['sessions']);
        $this->assertSame(50.0, $funnel['overall_conversion_rate']);
        $this->assertSame(1, $funnel['abandoned_cart_sessions']);

        // Sanitized path stripped ?secret=token123; marketing search & UTM attribution captured
        $storedPath = DB::table('storefront_analytics_sessions')->where('session_id', $sessionA)->value('entry_path');
        $this->assertSame('/products', $storedPath);

        $mkt = app(MarketingAnalyticsService::class)->report($filter, true);
        $this->assertSame('velvet kurta', $mkt['zero_result_searches'][0]['term'] ?? null);
        $this->assertSame('winter_edit', $mkt['utm_campaigns'][0]['utm_campaign'] ?? null);
        $this->assertSame('google.com', $mkt['referring_domains'][0]['domain'] === 'www.google.com' ? 'google.com' : ($mkt['referring_domains'][0]['domain'] ?? null));
    }

    public function test_granular_permissions_and_csv_formula_protection_enforced_server_side(): void
    {
        $this->seedRichBiDataset();

        // Traffic-only analytics user (NO financial/inventory/return/customer permissions)
        $trafficOnly = User::factory()->create([
            'manage_catalogue' => false,
            'return_abilities' => null,
            'admin_abilities' => ['view-dashboard', 'view-analytics'],
        ]);

        $this->actingAs($trafficOnly, 'web');
        $this->get('/admin/analytics')->assertOk()
            ->assertDontSee('Net Collections (Ledger)')
            ->assertDontSee('Average Order Value');

        $this->get('/admin/analytics/tab/live')->assertOk();
        $this->get('/admin/analytics/tab/products')->assertOk()->assertDontSee('Revenue');
        $this->get('/admin/analytics/tab/marketing')->assertOk();

        // Unauthorized sensitive analytics tabs & CSV exports return 403
        $this->get('/admin/analytics/tab/sales')->assertStatus(403);
        $this->get('/admin/analytics/tab/inventory')->assertStatus(403);
        $this->get('/admin/analytics/tab/customers')->assertStatus(403);
        $this->get('/admin/analytics/export/sales')->assertStatus(403);
        $this->get('/admin/analytics/export/inventory')->assertStatus(403);
        $this->get('/admin/analytics/export/returns')->assertStatus(403);
        $this->get('/admin/analytics/export/customers')->assertStatus(403);

        // Authorized full admin can view every tab & export safely
        $fullAdmin = User::factory()->create(['manage_catalogue' => true]);
        $this->actingAs($fullAdmin, 'web');
        foreach (['overview', 'live', 'sales', 'products', 'customers', 'inventory', 'marketing'] as $tab) {
            $this->get('/admin/analytics/tab/'.$tab)->assertOk();
        }
        $this->get('/admin/analytics/live-data')->assertOk()->assertJsonStructure(['active_visitors', 'visitors_today', 'refreshed_at']);

        // Formula-injection neutralization check on CsvExportService
        $this->assertSame("'=CMD()", CsvExportService::sanitizeCell('=CMD()'));
        $this->assertSame("'+SUM(A1)", CsvExportService::sanitizeCell('+SUM(A1)'));
        $this->assertSame("'-1+1", CsvExportService::sanitizeCell('-1+1'));
        $this->assertSame("'@SUM(1,2)", CsvExportService::sanitizeCell('@SUM(1,2)'));
        $this->assertSame('Oxford Shirt', CsvExportService::sanitizeCell('Oxford Shirt'));

        $csvResp = $this->get('/admin/analytics/export/sales')->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
    }

    public function test_custom_range_validation_and_analytics_prune_command(): void
    {
        $admin = User::factory()->create(['manage_catalogue' => true]);
        $this->actingAs($admin, 'web');

        $this->get('/admin/analytics?preset=custom&start_date=2025-01-01&end_date=2026-12-08')
            ->assertSessionHasErrors('end_date');

        $old = now()->subDays(120);
        DB::table('storefront_analytics_events')->insert([
            'event_uuid' => (string) Str::uuid(),
            'session_id' => 'old_sess_123456',
            'event_name' => 'page_view',
            'occurred_at' => $old,
            'created_at' => $old,
        ]);
        DB::table('storefront_analytics_events')->insert([
            'event_uuid' => (string) Str::uuid(),
            'session_id' => 'new_sess_123456',
            'event_name' => 'page_view',
            'occurred_at' => now(),
            'created_at' => now(),
        ]);

        $this->artisan('analytics:prune --days=90')->assertExitCode(0);
        $this->assertSame(0, DB::table('storefront_analytics_events')->where('session_id', 'old_sess_123456')->count());
        $this->assertSame(1, DB::table('storefront_analytics_events')->where('session_id', 'new_sess_123456')->count());
    }

    public function test_analytics_failures_cannot_interrupt_cart_checkout_or_inventory_transactions(): void
    {
        $fx = $this->seedRichBiDataset();

        // Simulate missing/broken analytics schema while cart, quote, COD checkout, and stock moves run
        \Illuminate\Support\Facades\Schema::dropIfExists('storefront_analytics_events');
        \Illuminate\Support\Facades\Schema::dropIfExists('storefront_analytics_sessions');

        $customer = \App\Models\Customer::where('customer_id', $fx['cust1'])->firstOrFail();
        $addressId = DB::table('delivery_addresses')->insertGetId([
            'customer_id' => $customer->customer_id,
            'phone' => '9000010001',
            'address_line1' => '10 Resilience Lane',
            'city' => 'Kochi',
            'state' => 'kerala (KL)',
            'country' => 'India',
            'postal_code' => '682001',
            'is_default' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'address_id');

        \Laravel\Sanctum\Sanctum::actingAs($customer);
        config([
            'storefront.test_checkout' => true,
            'storefront.cod_enabled' => true,
            'storefront.shipping_minor' => ['kerala (KL)' => 0],
            'storefront.shipping_tax_basis_points' => 0,
            'storefront.postal_codes' => ['682001'],
        ]);

        // Cart add & remove still succeed cleanly even when analytics tables fail
        $this->postJson('/api/cart', [
            'product_id' => $fx['shirt']->encrypted_product_id,
            'variant_id' => $fx['shirtBlackM']->variant_id,
            'quantity' => 1,
        ], ['X-Vanthara-Session' => 'vs_resilience_sess_01'])->assertStatus(201);

        $this->postJson('/api/checkout/quote', [
            'address_id' => $addressId,
            'payment_method' => 'cod',
        ], ['X-Vanthara-Session' => 'vs_resilience_sess_01'])->assertOk();

        $quoteId = DB::table('storefront_quotes')->where('customer_id', $customer->customer_id)->orderByDesc('created_at')->value('id');
        $orderResp = $this->postJson('/api/checkout/orders', [
            'quote_id' => $quoteId,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(201);

        $createdOrderId = $orderResp->json('order.order_id');
        $this->assertNotNull($createdOrderId);
        $this->assertSame('committed', DB::table('storefront_checkouts')->where('order_id', $createdOrderId)->value('state'));
        $this->assertSame(9, (int) DB::table('product_variants')->where('variant_id', $fx['shirtBlackM']->variant_id)->value('stock'));
    }

    public function test_scheduler_registers_daily_analytics_prune_command(): void
    {
        $events = collect(\Illuminate\Support\Facades\Schedule::events())
            ->map(fn ($e) => $e->command ?? $e->description ?? '')
            ->implode("\n");

        $this->assertStringContainsString('analytics:prune', $events);
    }

    public function test_conversion_rates_use_distinct_cohort_sessions_and_exclude_cancelled_or_replacement_orders(): void
    {
        $fx = $this->seedRichBiDataset();
        $now = now();

        // Seed 3 distinct non-bot viewing sessions for shirt: 1 valid paid conversion, 1 cancelled order, 1 browse-only
        foreach (['cohort_s1', 'cohort_s2', 'cohort_s3'] as $sid) {
            DB::table('storefront_analytics_sessions')->insert([
                'session_id' => $sid,
                'started_at' => $now,
                'last_active_at' => $now,
                'device_category' => 'desktop',
                'is_bot' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('storefront_analytics_events')->insert([
                'event_uuid' => (string) Str::uuid(),
                'session_id' => $sid,
                'event_name' => 'view_item',
                'product_id' => $fx['shirt']->product_id,
                'occurred_at' => $now,
                'created_at' => $now,
            ]);
        }

        // Duplicate view_item on cohort_s1 must not inflate session denominator
        DB::table('storefront_analytics_events')->insert([
            'event_uuid' => (string) Str::uuid(),
            'session_id' => 'cohort_s1',
            'event_name' => 'view_item',
            'product_id' => $fx['shirt']->product_id,
            'occurred_at' => $now->addSeconds(5),
            'created_at' => $now->addSeconds(5),
        ]);

        // Cancelled order + zero-charge replacement order
        $cancelledOrderId = DB::table('orders')->where('status', 'rejected')->value('order_id');
        $replacementOrderId = DB::table('orders')->whereNotNull('reference_order_id')->value('order_id');

        DB::table('storefront_analytics_events')->insert([
            ['event_uuid' => (string) Str::uuid(), 'session_id' => 'cohort_s1', 'event_name' => 'purchase', 'order_id' => $fx['orderPaid'], 'occurred_at' => $now, 'created_at' => $now],
            ['event_uuid' => (string) Str::uuid(), 'session_id' => 'cohort_s2', 'event_name' => 'purchase', 'order_id' => $cancelledOrderId, 'occurred_at' => $now, 'created_at' => $now],
            ['event_uuid' => (string) Str::uuid(), 'session_id' => 'cohort_s3', 'event_name' => 'purchase', 'order_id' => $replacementOrderId, 'occurred_at' => $now, 'created_at' => $now],
        ]);

        $filter = AnalyticsFilter::fromArray(['preset' => 'last_30_days']);
        $funnel = app(ConversionAnalyticsService::class)->funnel($filter);
        $this->assertSame(3, $funnel['cohort_visited_sessions']);
        $this->assertSame(1, $funnel['converted_sessions']); // Cancelled & replacement excluded!
        $this->assertEqualsWithDelta(33.33, $funnel['overall_conversion_rate'], 0.05);

        $prod = app(ProductAnalyticsService::class)->report($filter, true, true);
        $shirtMetric = collect($prod['best_selling_qty'])->firstWhere('product_id', $fx['shirt']->product_id);
        $this->assertSame(3, $shirtMetric['view_sessions']);
        $this->assertSame(1, $shirtMetric['converted_sessions']);
        $this->assertEqualsWithDelta(33.3, $shirtMetric['conversion_rate'], 0.1);
    }

    public function test_authenticated_customer_sanctum_events_are_recorded_while_web_admin_traffic_is_excluded(): void
    {
        $fx = $this->seedRichBiDataset();
        $customer = \App\Models\Customer::findOrFail($fx['cust1']);
        $token = $customer->createToken('storefront-analytics-test')->plainTextToken;

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
        ])->postJson('/api/analytics/events', [
            'session_id' => 'cust_sanctum_sess_01',
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'view_item',
            'page_path' => '/products/oxford-linen-shirt',
            'product_ref' => $fx['shirt']->encrypted_product_id,
            'device_category' => 'desktop',
        ])->assertStatus(202)->assertJson(['recorded' => true]);

        $this->assertDatabaseHas('storefront_analytics_events', [
            'session_id' => 'cust_sanctum_sess_01',
            'customer_id' => $fx['cust1'],
            'event_name' => 'view_item',
            'product_id' => $fx['shirt']->product_id,
        ]);

        // Clear auth state/headers and authenticate as web admin user: must be excluded as internal traffic
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->flushHeaders();
        $admin = User::factory()->create(['manage_catalogue' => true]);
        $this->actingAs($admin, 'web')
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)'])
            ->postJson('/api/analytics/events', [
                'session_id' => 'admin_web_sess_01',
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'page_view',
                'page_path' => '/products',
            ])->assertStatus(202)->assertJson(['recorded' => false, 'reason' => 'excluded_internal']);

        $this->assertDatabaseMissing('storefront_analytics_events', [
            'session_id' => 'admin_web_sess_01',
        ]);
    }
}
