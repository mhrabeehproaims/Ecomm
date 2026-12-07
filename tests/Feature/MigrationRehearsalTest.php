<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Catalogue\CatalogueBackfill;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\StorefrontFixtures;
use Tests\TestCase;

class MigrationRehearsalTest extends TestCase
{
    use StorefrontFixtures;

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
            'storefront.variant_exchange_enabled' => false,
            'storefront.shipping_minor' => ['kerala (KL)' => 0],
            'storefront.shipping_tax_basis_points' => 0,
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Artisan::call('migrate', ['--force' => true]);
        Http::preventStrayRequests();
        Storage::fake('public');
        $this->fixtures();
    }

    public function test_backfill_dry_run_and_apply_preserve_stock_carts_inactive_products_and_historical_financials(): void
    {
        $stamp = ['created_at' => now(), 'updated_at' => now()];
        $admin = User::factory()->create(['manage_catalogue' => true]);
        $sizeId = DB::table('sizes')->insertGetId(['size_name' => 'Medium', 'status' => 1] + $stamp, 'size_id');
        $base = Product::findOrFail($this->product);
        $base->update(['size_id' => $sizeId, 'stock' => 20]);

        $inactiveProductId = DB::table('products')->insertGetId([
            'product_name' => 'Legacy Archived Jacket',
            'category_id' => $base->category_id,
            'brand_id' => $base->brand_id,
            'tax_schedule_id' => $base->tax_schedule_id,
            'size_id' => null,
            'mrp' => 500,
            'retail' => 450,
            'primary_price' => 'retail',
            'stock' => 7,
            'minimum_stock' => 1,
            'status' => 0,
        ] + $stamp, 'product_id');

        DB::table('product_images')->insert(['product_id' => $this->product, 'image_path' => 'Products/legacy-bag.jpg', 'is_primary' => 1] + $stamp);
        DB::table('carts')->insert([
            ['user_id' => $this->customer, 'product_id' => $this->product, 'quantity' => 2, 'price' => 100] + $stamp,
            ['user_id' => $this->customer, 'product_id' => $this->product, 'quantity' => 3, 'price' => 100] + $stamp,
        ]);

        // Historical order & financial entry without variant identity must remain untouched.
        $histOrderId = DB::table('orders')->insertGetId([
            'customer_id' => $this->customer,
            'total_amount' => 100,
            'discount' => 0,
            'total_tax_amount' => 15.25,
            'status' => 'delivered',
            'payment_method' => 'online',
            'payment_status' => 'paid',
            'paid_at' => now()->subDay(),
            'delivery_state' => 'kerala (KL)',
        ] + $stamp, 'order_id');
        $histOrderItemId = DB::table('order_items')->insertGetId([
            'order_id' => $histOrderId,
            'product_id' => $this->product,
            'quantity' => 1,
            'actual_price' => 100,
            'price' => 100,
            'total' => 100,
        ] + $stamp, 'order_item_id');
        DB::table('storefront_financial_entries')->insert([
            'order_id' => $histOrderId,
            'kind' => 'payment_capture',
            'reference' => 'capture:rehearsal_1',
            'amount_minor' => 10000,
            'currency' => 'INR',
        ] + $stamp);

        $beforeOrdersHash = hash('sha256', json_encode(DB::table('orders')->orderBy('order_id')->get()->all()));
        $beforeItemsHash = hash('sha256', json_encode(DB::table('order_items')->orderBy('order_item_id')->get()->all()));
        $beforeLedgerHash = hash('sha256', json_encode(DB::table('storefront_financial_entries')->orderBy('id')->get()->all()));

        $this->artisan('catalogue:backfill', ['--dry-run' => true, '--json' => true])->assertExitCode(0);
        $dryReport = app(CatalogueBackfill::class)->report();
        $this->assertSame(2, $dryReport['awaiting_cutover']);
        $this->assertSame(27, $dryReport['parent_available']);
        $this->assertSame(0, $dryReport['variant_available']);

        // First apply + second idempotent apply.
        $this->artisan('catalogue:backfill', ['--apply' => true, '--json' => true])->assertExitCode(0);
        $this->artisan('catalogue:backfill', ['--apply' => true, '--json' => true])->assertExitCode(0);

        $afterReport = app(CatalogueBackfill::class)->report();
        $this->assertSame(0, $afterReport['awaiting_cutover']);
        $this->assertSame(27, $afterReport['parent_available']);
        $this->assertSame(27, $afterReport['variant_available']);
        $this->assertSame(0, $afterReport['aggregate_mismatches']);

        $v1 = ProductVariant::where('product_id', $this->product)->firstOrFail();
        $v2 = ProductVariant::where('product_id', $inactiveProductId)->firstOrFail();
        $this->assertSame('LEGACY-'.$this->product.'-DEFAULT', $v1->sku);
        $this->assertSame($sizeId, $v1->size_id);
        $this->assertSame(20, $v1->stock);
        $this->assertSame(7, $v2->stock);
        $this->assertSame(0, (int) DB::table('products')->where('product_id', $inactiveProductId)->value('status'));
        $this->assertSame(0, DB::table('stock_management')->count());

        // Duplicate legacy carts merged cleanly with audit zero-qty row preserved.
        $this->assertSame(5, (int) DB::table('carts')->where('user_id', $this->customer)->where('variant_id', $v1->variant_id)->value('quantity'));
        $this->assertSame(1, DB::table('carts')->where('user_id', $this->customer)->whereNull('variant_id')->where('quantity', 0)->count());

        // Historical financials & order item snapshots preserved identically.
        $this->assertSame($beforeOrdersHash, hash('sha256', json_encode(DB::table('orders')->orderBy('order_id')->get()->all())));
        $this->assertSame($beforeItemsHash, hash('sha256', json_encode(DB::table('order_items')->orderBy('order_item_id')->get()->all())));
        $this->assertSame($beforeLedgerHash, hash('sha256', json_encode(DB::table('storefront_financial_entries')->orderBy('id')->get()->all())));
        $this->assertNull(DB::table('order_items')->where('order_item_id', $histOrderItemId)->value('variant_id'));

        // Legacy admin retains return & exchange abilities.
        $this->assertTrue($admin->can('view-returns'));
        $this->assertTrue($admin->can('reserve-exchanges'));
        $this->assertFalse((bool) config('storefront.variant_exchange_enabled'));
    }

    public function test_backfill_blocks_unmapped_cart_options_and_unpaid_legacy_pending_orders(): void
    {
        $stamp = ['created_at' => now(), 'updated_at' => now()];
        DB::table('carts')->insert([
            'user_id' => $this->customer,
            'product_id' => $this->product,
            'quantity' => 1,
            'price' => 100,
            'options' => '{"size":"XL"}',
        ] + $stamp);

        $report = app(CatalogueBackfill::class)->report();
        $this->assertSame(1, $report['unmapped_cart_options']);

        try {
            app(CatalogueBackfill::class)->apply();
            $this->fail('Backfill must block unmapped cart options.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('unmapped_cart_options', $e->getMessage());
        }

        DB::table('carts')->where('user_id', $this->customer)->update(['options' => null]);
        DB::table('orders')->insert([
            'customer_id' => $this->customer,
            'total_amount' => 100,
            'status' => 'ordered',
            'payment_method' => 'online',
            'payment_status' => 'unpaid',
            'delivery_state' => 'kerala (KL)',
        ] + $stamp);

        try {
            app(CatalogueBackfill::class)->apply();
            $this->fail('Backfill must block unpaid legacy pending orders.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('legacy_pending_orders', $e->getMessage());
        }

        // Choosing both --apply and --dry-run fails safely.
        $this->artisan('catalogue:backfill', ['--apply' => true, '--dry-run' => true])->assertExitCode(1);
    }

    public function test_clothing_master_seeder_does_not_duplicate_existing_sizes(): void
    {
        $stamp = ['created_at' => now(), 'updated_at' => now()];
        DB::table('sizes')->insert([
            ['size_name' => 'Medium', 'status' => 1] + $stamp,
            ['size_name' => 'XL', 'status' => 1] + $stamp,
        ]);

        $this->seed(\Database\Seeders\ClothingMasterSeeder::class);
        $this->seed(\Database\Seeders\ClothingMasterSeeder::class);

        $this->assertSame(1, DB::table('sizes')->where('size_name', 'Medium')->count());
        $this->assertSame(1, DB::table('sizes')->where('size_name', 'XL')->count());
        $this->assertSame(1, DB::table('sizes')->where('size_name', 'M')->count());
    }
}
