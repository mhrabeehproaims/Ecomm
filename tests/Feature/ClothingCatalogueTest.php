<?php

namespace Tests\Feature;

use App\Models\ClothingMaster;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Catalogue\CatalogueBackfill;
use App\Services\Catalogue\ProductInventoryService;
use App\Services\Catalogue\ProductPricingService;
use App\Services\Storefront\CheckoutService;
use App\Services\Storefront\PaymentGateway;
use App\Services\Storefront\PaymentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\FakeStorefrontGateway;
use Tests\Support\StorefrontFixtures;
use Tests\TestCase;

class ClothingCatalogueTest extends TestCase
{
    use StorefrontFixtures;

    private array $data;

    private int $colour;

    private int $otherColour;

    private int $small;

    private int $medium;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null,
            'cache.default' => 'array', 'catalog.revalidate_url' => '', 'storefront.test_checkout' => true, 'storefront.cod_enabled' => true,
            'storefront.shipping_minor' => ['kerala (KL)' => 0], 'storefront.shipping_tax_basis_points' => 0,
            'storefront.razorpay_key' => 'rzp_test_fixture', 'storefront.razorpay_secret' => 'test-provider-secret-not-a-real-key']);
        DB::purge('sqlite');
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Artisan::call('migrate', ['--force' => true]);
        Http::preventStrayRequests();
        Storage::fake('public');
        $this->seed(\Database\Seeders\ClothingMasterSeeder::class);
        $this->fixtures();
        $this->colour = ClothingMaster::where('kind', 'colours')->where('code', 'black')->value('id');
        $this->otherColour = ClothingMaster::where('kind', 'colours')->where('code', 'white')->value('id');
        $this->small = \App\Models\Size::where('code', 'S')->value('size_id');
        $this->medium = \App\Models\Size::where('code', 'M')->value('size_id');
        $p = Product::findOrFail($this->product);
        $this->data = ['product_name' => 'Fashion test shirt', 'style_code' => 'TEST-SHIRT', 'category' => $p->category_id, 'product_brand' => $p->brand_id, 'tax_schedule' => $p->tax_schedule_id,
            'product_mrp' => 150, 'retail_price' => 100, 'primary_price' => 'retail', 'size_group_id' => \App\Models\Size::find($this->small)->size_group_id,
            'product_highlights' => 'Soft test garment', 'variants' => [
                ['colour_id' => $this->colour, 'size_id' => $this->small, 'sku' => 'TEST-BLACK-S', 'opening_stock' => 3, 'minimum_stock' => 1, 'status' => 1],
                ['colour_id' => $this->colour, 'size_id' => $this->medium, 'sku' => 'TEST-BLACK-M', 'opening_stock' => 4, 'minimum_stock' => 1, 'status' => 1],
                ['colour_id' => $this->otherColour, 'size_id' => $this->medium, 'sku' => 'TEST-WHITE-M', 'opening_stock' => 0, 'minimum_stock' => 1, 'status' => 1],
            ]];
        $this->admin();
    }

    private function admin(): void
    {
        $this->actingAs(User::factory()->create()->forceFill(['manage_catalogue' => true]), 'web');
    }

    private function createProduct(): Product
    {
        $this->post('/products/store', $this->data)->assertRedirect();

        return Product::where('style_code', 'TEST-SHIRT')->with('variants')->firstOrFail();
    }

    private function customerAuth(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken(Customer::findOrFail($this->customer)->createToken('clothing-test')->plainTextToken);
    }

    private function updateData(Product $p): array
    {
        return array_replace($this->data, ['variants' => $p->variants->map(fn ($v) => collect($v->getAttributes())->only(['variant_id', 'colour_id', 'size_id', 'sku', 'minimum_stock', 'status'])->all())->all()]);
    }

    public function test_master_crud_requires_an_explicit_administrator_grant(): void
    {
        $this->actingAs(User::factory()->create(), 'web');
        $this->get('/clothing-masters/colours')->assertForbidden();
        $this->post('/clothing-masters/colours', ['name' => 'Blue'])->assertForbidden();
        $this->admin();
        $this->post('/clothing-masters/colours', ['name' => 'Blue', 'code' => 'blue', 'hex' => '#123456', 'status' => 1, 'display_order' => 0])->assertRedirect();
        $master = ClothingMaster::where('code', 'blue')->firstOrFail();
        $this->put('/clothing-masters/colours/'.$master->id, ['name' => 'Ocean', 'code' => 'blue', 'hex' => '#123456', 'status' => 1, 'display_order' => 3])->assertRedirect();
        $this->get('/clothing-masters/colours?q=Ocean&status=1')->assertOk()->assertSee('Ocean');
        $this->delete('/clothing-masters/colours/'.$master->id)->assertRedirect();
        $this->assertFalse($master->refresh()->status);
        $this->assertDatabaseHas('clothing_masters', ['id' => $master->id]);
    }

    public function test_master_and_chart_validation_and_idempotent_seeding(): void
    {
        $count = ClothingMaster::count();
        $sizes = \App\Models\Size::count();
        $this->seed(\Database\Seeders\ClothingMasterSeeder::class);
        $this->assertSame($count, ClothingMaster::count());
        $this->assertSame($sizes, \App\Models\Size::count());
        $this->postJson('/clothing-masters/colours', ['name' => 'Invalid', 'code' => 'invalid', 'hex' => 'javascript:bad', 'status' => 1, 'display_order' => 0])->assertUnprocessable();
        $chart = ['name' => 'Shirt chart', 'size_group_id' => $this->data['size_group_id'], 'status' => 1, 'display_order' => 0, 'measurement_unit' => 'cm', 'definitions' => ['chest', 'length'], 'measurements' => [$this->small => ['chest' => 92, 'length' => 65]]];
        $this->post('/clothing-masters/size-charts', $chart)->assertRedirect();
        $chart['measurements'] = [999 => ['unknown' => 20]];
        $this->postJson('/clothing-masters/size-charts', $chart)->assertUnprocessable();
    }

    public function test_create_multiple_variants_and_edit_view_are_complete(): void
    {
        $p = $this->createProduct();
        $this->assertTrue($p->variant_inventory);
        $this->assertSame(7, $p->stock);
        $this->assertCount(3, $p->variants);
        $this->assertSame('Soft test garment', $p->health_benefit);
        $this->get(route('products.edit', $p))->assertOk()->assertSee('Clothing Specifications')->assertSee('TEST-BLACK-S')->assertSee('Authorized stock adjustments');
        $this->get(route('products.create'))->assertOk();
        $this->assertDatabaseCount('stock_management', 3);
    }

    public function test_metadata_update_preserves_ids_stock_skus_and_omitted_variants(): void
    {
        $p = $this->createProduct();
        $ids = $p->variants->pluck('variant_id')->all();
        $data = $this->updateData($p);
        $data['product_name'] = 'Renamed shirt';
        $data['variants'] = [$data['variants'][0]];
        $this->put(route('products.update', $p), $data)->assertRedirect();
        $this->assertSame(7, $p->refresh()->stock);
        $this->assertSame($ids, $p->variants()->pluck('variant_id')->all());
        $this->assertDatabaseCount('stock_management', 3);
        $data['product_stock'] = 100;
        $this->putJson(route('products.update', $p), $data)->assertUnprocessable()->assertJsonValidationErrors('product_stock');
        $data = $this->updateData($p);
        $data['variants'][0]['opening_stock'] = 10;
        $this->putJson(route('products.update', $p), $data)->assertUnprocessable();
    }

    public function test_nested_validation_and_old_input_preservation(): void
    {
        foreach ([['opening_stock' => -1], ['size_id' => 99999], ['colour_id' => 99999], ['retail' => 200], ['sku' => 'bad sku']] as $invalid) {
            $data = $this->data;
            $data['variants'][0] = array_replace($data['variants'][0], $invalid);
            $this->postJson('/products/store', $data)->assertUnprocessable();
        }
        $data = $this->data;
        $data['variants'][] = $data['variants'][0];
        $this->from('/products_create')->post('/products/store', $data)->assertRedirect('/products_create')->assertSessionHasErrors()->assertSessionHasInput('style_code', 'TEST-SHIRT');
        $data = $this->data;
        $data['size_group_id'] = ClothingMaster::where('kind', 'size-groups')->where('code', 'waist')->value('id');
        $this->postJson('/products/store', $data)->assertUnprocessable()->assertJsonValidationErrors('variants.0.size_id');
        $this->assertDatabaseCount('product_variants', 0);
    }

    public function test_database_rejects_duplicate_null_combinations_negative_stock_and_duplicate_sku(): void
    {
        $base = ['product_id' => $this->product, 'sku' => 'DEFAULT', 'stock' => 1, 'minimum_stock' => 0];
        ProductVariant::create($base);
        foreach ([array_replace($base, ['sku' => 'SECOND']), array_replace($base, ['colour_id' => $this->colour, 'stock' => -1, 'sku' => 'NEGATIVE']), array_replace($base, ['colour_id' => $this->colour])] as $invalid) {
            try {
                ProductVariant::create($invalid);
                $this->fail('A database constraint should reject this variant.');
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
        $this->assertDatabaseCount('product_variants', 1);
    }

    public function test_effective_variant_prices_inherit_and_offers_are_applied_once(): void
    {
        $p = $this->createProduct();
        $v = $p->variants->first();
        $pricing = app(ProductPricingService::class);
        $this->assertSame(10000, $pricing->price($p, $v)['unit_minor']);
        $v->update(['retail' => 90]);
        $this->assertSame(9000, $pricing->price($p, $v)['unit_minor']);
        $p->update(['discount_type' => 'percentage', 'discount' => 50]);
        $this->assertSame(9000, $pricing->price($p, $v)['unit_minor']);
        $this->getJson('/api/api-products?keyword=Fashion')->assertOk()->assertJsonPath('data.0.wholesale', null)->assertJsonPath('data.0.variants.0.price', '90.00');
    }

    public function test_image_ownership_primary_colour_gallery_and_failed_upload_cleanup(): void
    {
        $p = $this->createProduct();
        $foreign = Product::find($this->product)->images()->create(['image_path' => 'Products/foreign.png']);
        $data = $this->updateData($p);
        $data['remove_images'] = [$foreign->image_id];
        $this->putJson(route('products.update', $p), $data)->assertUnprocessable();
        $data = $this->updateData($p);
        $data['product_images'] = [UploadedFile::fake()->image('shirt.png')];
        $data['new_images_meta'] = [['colour_id' => $this->colour, 'alt_text' => 'Black shirt front', 'display_order' => 2]];
        $this->put(route('products.update', $p), $data)->assertRedirect();
        $image = $p->images()->firstOrFail();
        Storage::disk('public')->assertExists($image->image_path);
        $this->getJson('/api/api-products?keyword=Fashion')->assertOk()->assertJsonPath('data.0.gallery.0.colour_id', $this->colour)->assertJsonPath('data.0.gallery.0.alt', 'Black shirt front');
        $data = $this->updateData($p);
        $data['remove_images'] = [$image->image_id];
        DB::beginTransaction();
        $this->put(route('products.update', $p), $data)->assertRedirect();
        Storage::disk('public')->assertExists($image->image_path);
        DB::rollBack();
        $this->assertDatabaseHas('product_images', ['image_id' => $image->image_id]);
    }

    public function test_removing_an_image_with_submitted_metadata_succeeds(): void
    {
        $p = $this->createProduct();
        $path = 'Products/removal.png';
        Storage::disk('public')->put($path, 'fixture');
        $image = $p->images()->create(['image_path' => $path, 'is_primary' => true]);
        $data = $this->updateData($p);
        $data['remove_images'] = [$image->image_id];
        $data['images_meta'] = [['image_id' => $image->image_id, 'alt_text' => 'Deleted image', 'display_order' => 0]];
        $this->put(route('products.update', $p), $data)->assertRedirect();
        $this->assertDatabaseMissing('product_images', ['image_id' => $image->image_id]);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_backfilled_inactive_product_can_be_reactivated(): void
    {
        Product::whereKey($this->product)->update(['status' => 0]);
        app(CatalogueBackfill::class)->apply();
        $variant = ProductVariant::where('product_id', $this->product)->firstOrFail();
        $this->assertTrue($variant->status);
        $this->assertSame(20, $variant->stock);
        Product::whereKey($this->product)->update(['status' => 1]);
        $this->assertNotNull(app(\App\Services\Catalogue\ProductVariantService::class)->resolve(Product::findOrFail($this->product), null));
    }

    public function test_unmapped_cart_line_is_rejected_for_variant_inventory(): void
    {
        $p = $this->createProduct();
        $this->bag(1, $this->customer, $p->product_id);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(CheckoutService::class)->quote($this->customer, $this->address, '', 'cod');
    }

    public function test_inventory_adjustments_are_atomic_idempotent_and_never_negative(): void
    {
        $p = $this->createProduct();
        $v = $p->variants->first();
        $service = app(ProductInventoryService::class);
        $key = 'test:'.Str::uuid();
        $service->move($p->product_id, $v->variant_id, -2, $key, 'Test stock deduction');
        $service->move($p->product_id, $v->variant_id, -2, $key, 'Test stock deduction');
        $this->assertSame(1, $v->refresh()->stock);
        $this->assertSame(5, $p->refresh()->stock);
        $this->postJson(route('variants.adjust', [$p, $v->variant_id]), ['delta' => -2, 'reason' => 'Too much stock', 'request_key' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertSame(1, $v->refresh()->stock);
        $this->post(route('variants.adjust', [$p, $v->variant_id]), ['delta' => 2, 'reason' => 'Approved inspected restock', 'request_key' => (string) Str::uuid()])->assertRedirect();
        $this->assertSame(3, $v->refresh()->stock);
    }

    public function test_backfill_preserves_exact_stock_and_is_idempotent(): void
    {
        $this->bag(2);
        $service = app(CatalogueBackfill::class);
        $this->assertSame(1, $service->report()['awaiting_cutover']);
        $service->apply();
        $variant = ProductVariant::firstOrFail();
        $this->assertSame(20, $variant->stock);
        $this->assertSame($this->product, $variant->product_id);
        $this->assertSame($variant->variant_id, DB::table('carts')->value('variant_id'));
        $service->apply();
        $this->assertDatabaseCount('product_variants', 1);
        $this->assertDatabaseCount('stock_management', 0);
        $this->assertSame(0, $service->report()['aggregate_mismatches']);
    }

    public function test_backfill_refuses_active_legacy_reservations(): void
    {
        $this->bag();
        $q = app(CheckoutService::class)->quote($this->customer, $this->address, '', 'online');
        app(CheckoutService::class)->place($this->customer, $q['quote_id'], (string) Str::uuid());
        $this->assertSame(1, app(CatalogueBackfill::class)->report()['legacy_reservations']);
        $this->expectException(\RuntimeException::class);
        app(CatalogueBackfill::class)->apply();
    }

    public function test_cart_lines_are_separate_by_variant_and_invalid_choices_are_rejected(): void
    {
        $p = $this->createProduct();
        $this->customerAuth();
        $id = encrypt($p->product_id);
        $vs = $p->variants;
        $this->postJson('/api/cart', ['product_id' => $id, 'quantity' => 1])->assertUnprocessable();
        foreach ([$vs[0], $vs[1]] as $v) {
            $this->postJson('/api/cart', ['product_id' => $id, 'variant_id' => $v->variant_id, 'quantity' => 1])->assertCreated();
        }
        $this->postJson('/api/cart', ['product_id' => $id, 'variant_id' => $vs[0]->variant_id, 'quantity' => 1])->assertCreated();
        $this->assertSame(2, DB::table('carts')->count());
        $this->assertSame(2, (int) DB::table('carts')->where('variant_id', $vs[0]->variant_id)->value('quantity'));
        $this->postJson('/api/cart', ['product_id' => $id, 'variant_id' => $vs[2]->variant_id, 'quantity' => 1])->assertUnprocessable();
        $this->postJson('/api/cart', ['product_id' => encrypt($this->product), 'variant_id' => $vs[0]->variant_id, 'quantity' => 1])->assertUnprocessable();
    }

    public function test_variant_checkout_cod_reservation_release_and_immutable_snapshots(): void
    {
        $p = $this->createProduct();
        $vs = $p->variants;
        foreach ([$vs[0], $vs[1]] as $v) {
            app(\App\Services\Catalogue\CartService::class)->mutate($this->customer, $p->product_id, $v->variant_id, 'add', 1);
        }
        $service = app(CheckoutService::class);
        $quote = $service->quote($this->customer, $this->address, '', 'online');
        $this->assertCount(2, $quote['items']);
        $order = $service->place($this->customer, $quote['quote_id'], (string) Str::uuid());
        $this->assertSame(5, $p->refresh()->stock);
        $this->assertSame(2, $vs[0]->refresh()->stock);
        $p->update(['product_name' => 'Changed after purchase']);
        $vs[0]->update(['sku' => 'CHANGED-SKU']);
        $line = \App\Models\OrderItem::where('order_id', $order['order_id'])->orderBy('order_item_id')->firstOrFail();
        $this->assertSame('Fashion test shirt', $line->purchased_name);
        $this->assertSame('TEST-BLACK-S', $line->variant_snapshot['sku']);
        $service->release($this->customer, $order['order_id']);
        $service->release($this->customer, $order['order_id']);
        $this->assertSame(7, $p->refresh()->stock);
        $quote = $service->quote($this->customer, $this->address, '', 'cod');
        $cod = $service->place($this->customer, $quote['quote_id'], (string) Str::uuid());
        $this->assertSame('committed', $cod['checkout_state']);
        $this->assertSame(5, $p->refresh()->stock);
        $this->assertDatabaseCount('carts', 0);
    }

    public function test_variant_price_change_invalidates_quote_and_payment_commit_is_idempotent(): void
    {
        $p = $this->createProduct();
        $v = $p->variants->first();
        app(\App\Services\Catalogue\CartService::class)->mutate($this->customer, $p->product_id, $v->variant_id, 'add', 1);
        $service = app(CheckoutService::class);
        $q = $service->quote($this->customer, $this->address, '', 'online');
        $v->update(['retail' => 95]);
        try {
            $service->place($this->customer, $q['quote_id'], (string) Str::uuid());
            $this->fail('Stale quote should fail.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $q = $service->quote($this->customer, $this->address, '', 'online');
        $order = $service->place($this->customer, $q['quote_id'], (string) Str::uuid());
        $gateway = new FakeStorefrontGateway;
        $this->app->instance(PaymentGateway::class, $gateway);
        $payments = app(PaymentService::class);
        $start = $payments->start($this->customer, $order['order_id']);
        $gateway->paymentState($start['razorpayOrderId'], 'captured');
        $data = ['razorpay_order_id' => $start['razorpayOrderId'], 'razorpay_payment_id' => 'pay_Test1', 'razorpay_signature' => hash_hmac('sha256', $start['razorpayOrderId'].'|pay_Test1', config('storefront.razorpay_secret'))];
        $payments->confirm($this->customer, $data);
        $payments->confirm($this->customer, $data);
        $this->assertSame(2, $v->refresh()->stock);
    }

    public function test_combined_catalogue_filters_match_one_available_combination(): void
    {
        $p = $this->createProduct();
        $this->getJson('/api/api-products?size_id='.$this->small.'&colour_id='.$this->otherColour.'&available=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/api-products?size_id='.$this->medium.'&colour_id='.$this->colour.'&available=1')->assertOk()->assertJsonCount(1, 'data');
        $this->delete(route('clothing-masters.destroy', ['colours', $this->colour]))->assertRedirect();
        $this->assertDatabaseHas('product_variants', ['product_id' => $p->product_id, 'colour_id' => $this->colour]);
    }
}
