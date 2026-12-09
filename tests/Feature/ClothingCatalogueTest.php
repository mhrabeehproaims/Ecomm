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

    public function test_all_clothing_master_kinds_enforce_codes_and_authorization(): void
    {
        $admin = auth('web')->user();
        foreach (array_keys(ClothingMaster::KINDS) as $kind) {
            $existing = ClothingMaster::where('kind', $kind)->firstOrFail();
            $base = ['name' => 'Unique '.$kind, 'code' => 'qa-'.$kind, 'status' => 1, 'display_order' => 1];
            $this->postJson('/clothing-masters/'.$kind, [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'code', 'status', 'display_order']);
            $this->postJson('/clothing-masters/'.$kind, array_replace($base, ['code' => $existing->code]))->assertUnprocessable()->assertJsonValidationErrors('code');
            $this->post('/clothing-masters/'.$kind, $base)->assertRedirect();
            $created = ClothingMaster::where('kind', $kind)->where('code', $base['code'])->firstOrFail();
            $this->put('/clothing-masters/'.$kind.'/'.$created->id, $base)->assertRedirect();
            $this->putJson('/clothing-masters/'.$kind.'/'.$created->id, array_replace($base, ['code' => $existing->code]))->assertUnprocessable()->assertJsonValidationErrors('code');
            $this->actingAs(User::factory()->create(), 'web');
            $this->postJson('/clothing-masters/'.$kind, $base)->assertForbidden();
            $this->putJson('/clothing-masters/'.$kind.'/'.$created->id, $base)->assertForbidden();
            $this->putJson('/clothing-masters/'.$kind.'/'.$created->id, array_replace($base, ['status' => 0]))->assertForbidden();
            $this->deleteJson('/clothing-masters/'.$kind.'/'.$created->id)->assertForbidden();
            $this->actingAs($admin, 'web');
            $this->delete('/clothing-masters/'.$kind.'/'.$created->id)->assertRedirect();
            $this->assertDatabaseHas('clothing_masters', ['id' => $created->id, 'status' => 0]);
        }
    }

    public function test_referenced_specification_masters_can_be_deactivated_without_losing_existing_assignments(): void
    {
        foreach (ClothingMaster::PRODUCT_FIELDS as $field => $kind) {
            $this->data[$field] = $field === 'size_group_id' ? $this->data[$field] : ClothingMaster::where('kind', $kind)->firstOrFail()->id;
        }
        $p = $this->createProduct();
        $update = $this->updateData($p);
        foreach (ClothingMaster::PRODUCT_FIELDS as $field => $kind) {
            $this->delete('/clothing-masters/'.$kind.'/'.$this->data[$field])->assertRedirect();
            $this->assertDatabaseHas('clothing_masters', ['id' => $this->data[$field], 'status' => 0]);
        }
        $update['product_name'] = 'References retained';
        $this->put(route('products.update', $p), $update)->assertRedirect();
        foreach (ClothingMaster::PRODUCT_FIELDS as $field => $kind) {
            $this->assertDatabaseHas('products', ['product_id' => $p->product_id, $field => $this->data[$field]]);
            $new = ['product_name' => 'New product', 'style_code' => 'REJECT-'.strtoupper(str_replace('_', '-', $field)), 'category' => $p->category_id, 'product_brand' => $p->brand_id, 'product_mrp' => 100, 'primary_price' => 'mrp', $field => $this->data[$field]];
            $this->postJson('/products/store', $new)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertSame(7, $p->refresh()->stock);
    }

    public function test_size_and_chart_reject_invalid_relations_values_and_duplicate_definitions(): void
    {
        $this->postJson('/clothing-masters/sizes', ['name' => 'Invalid', 'code' => 'invalid', 'size_group_id' => 999999, 'status' => 1, 'display_order' => 0])->assertUnprocessable()->assertJsonValidationErrors('size_group_id');
        $this->postJson('/clothing-masters/colours', ['name' => 'Bad', 'code' => 'bad', 'hex' => '#12345Z', 'status' => 1, 'display_order' => 0])->assertUnprocessable()->assertJsonValidationErrors('hex');
        $chart = ['name' => 'Invalid chart', 'size_group_id' => $this->data['size_group_id'], 'status' => 1, 'display_order' => 0, 'measurement_unit' => 'cm', 'definitions' => ['chest', 'Chest'], 'measurements' => [$this->small => ['chest' => 92]]];
        $this->postJson('/clothing-masters/size-charts', $chart)->assertUnprocessable()->assertJsonValidationErrors('definitions.0');
        $chart['definitions'] = ['chest'];
        $chart['measurements'] = [$this->small => ['chest' => -1]];
        $this->postJson('/clothing-masters/size-charts', $chart)->assertUnprocessable()->assertJsonValidationErrors('measurements.'.$this->small.'.chest');
        $chart['measurements'] = [999999 => ['chest' => 92]];
        $this->postJson('/clothing-masters/size-charts', $chart)->assertUnprocessable()->assertJsonValidationErrors('measurements');
        $chart['measurements'] = '{"'.$this->small.'":{"chest":90},"'.$this->small.'":{"chest":91}}';
        $this->postJson('/clothing-masters/size-charts', $chart)->assertUnprocessable()->assertJsonValidationErrors('measurements');
        $chart['measurements'] = '{"'.$this->small.'":{"chest":90,"ch\\u0065st":91}}';
        $this->postJson('/clothing-masters/size-charts', $chart)->assertUnprocessable()->assertJsonValidationErrors('measurements');
    }

    public function test_legacy_size_deletion_preserves_chart_only_references(): void
    {
        $size = \App\Models\Size::create(['size_name' => 'Chart only', 'code' => 'CHART-ONLY', 'size_group_id' => $this->data['size_group_id'], 'status' => 1]);
        $chart = \App\Models\SizeChart::create(['name' => 'Chart only', 'size_group_id' => $this->data['size_group_id'], 'measurement_unit' => 'cm', 'definitions' => ['chest'], 'measurements' => [$size->size_id => ['chest' => 91]], 'status' => 1]);
        $this->deleteJson('/sizes/'.$size->size_id)->assertOk();
        $this->assertDatabaseHas('sizes', ['size_id' => $size->size_id, 'status' => 0]);
        $this->assertSame(91, $chart->fresh()->measurements[$size->size_id]['chest']);
    }

    public function test_size_master_code_uniqueness_and_mutation_permissions(): void
    {
        $admin = auth('web')->user();
        $data = ['name' => 'Fixture size', 'code' => 'FIXTURE-SIZE', 'size_group_id' => $this->data['size_group_id'], 'status' => 1, 'display_order' => 1];
        $this->postJson('/clothing-masters/sizes', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'code', 'status', 'display_order']);
        $this->post('/clothing-masters/sizes', $data)->assertRedirect();
        $size = \App\Models\Size::where('code', 'FIXTURE-SIZE')->firstOrFail();
        $this->postJson('/clothing-masters/sizes', $data)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/clothing-masters/sizes', array_replace($data, ['code' => 'OTHER-CODE']))->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/sizes', ['size_name' => 'Fixture size', 'size_status' => 1])->assertUnprocessable()->assertJsonValidationErrors('size_name');
        $this->postJson('/sizes', ['size_name' => 'Another size', 'size_status' => 7])->assertUnprocessable()->assertJsonValidationErrors('size_status');
        $this->putJson('/sizes/'.$size->size_id, ['size_name' => 'Fixture size', 'size_status' => 7])->assertUnprocessable()->assertJsonValidationErrors('size_status');
        $this->put('/clothing-masters/sizes/'.$size->size_id, $data)->assertRedirect();
        $this->actingAs(User::factory()->create(), 'web');
        $this->postJson('/clothing-masters/sizes', $data)->assertForbidden();
        $this->putJson('/clothing-masters/sizes/'.$size->size_id, $data)->assertForbidden();
        $this->putJson('/clothing-masters/sizes/'.$size->size_id, array_replace($data, ['status' => 0]))->assertForbidden();
        $this->deleteJson('/clothing-masters/sizes/'.$size->size_id)->assertForbidden();
        $this->actingAs($admin, 'web');
        $this->delete('/clothing-masters/sizes/'.$size->size_id)->assertRedirect();
        $this->assertDatabaseHas('sizes', ['size_id' => $size->size_id, 'status' => 0]);
    }

    public function test_size_chart_permissions_and_compatibility_with_products(): void
    {
        $admin = auth('web')->user();
        $chart = ['name' => 'Assigned chart', 'size_group_id' => $this->data['size_group_id'], 'status' => 1, 'display_order' => 0, 'measurement_unit' => 'cm', 'definitions' => ['chest'], 'measurements' => [$this->small => ['chest' => 90]]];
        $this->postJson('/clothing-masters/size-charts', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'size_group_id', 'definitions', 'measurements']);
        $this->post('/clothing-masters/size-charts', $chart)->assertRedirect();
        $record = \App\Models\SizeChart::where('name', 'Assigned chart')->firstOrFail();
        $this->put('/clothing-masters/size-charts/'.$record->id, $chart)->assertRedirect();
        $this->actingAs(User::factory()->create(), 'web');
        $this->postJson('/clothing-masters/size-charts', $chart)->assertForbidden();
        $this->putJson('/clothing-masters/size-charts/'.$record->id, $chart)->assertForbidden();
        $this->putJson('/clothing-masters/size-charts/'.$record->id, array_replace($chart, ['status' => 0]))->assertForbidden();
        $this->deleteJson('/clothing-masters/size-charts/'.$record->id)->assertForbidden();
        $this->actingAs($admin, 'web');
        $this->data['size_chart_id'] = $record->id;
        $p = $this->createProduct();
        $this->delete('/clothing-masters/size-charts/'.$record->id)->assertRedirect();
        $this->assertDatabaseHas('size_charts', ['id' => $record->id, 'status' => 0]);
        $this->put(route('products.update', $p), $this->updateData($p))->assertRedirect();
        $this->assertDatabaseHas('products', ['product_id' => $p->product_id, 'size_chart_id' => $record->id]);
        $new = $this->data;
        $new['style_code'] = 'INACTIVE-CHART';
        foreach ($new['variants'] as $i => &$variant) {
            $variant['sku'] = 'INACTIVE-CHART-'.$i;
        }
        unset($variant);
        $this->postJson('/products/store', $new)->assertUnprocessable()->assertJsonValidationErrors('size_chart_id');
        $record->update(['status' => true]);
        $new['size_group_id'] = ClothingMaster::where('kind', 'size-groups')->where('code', 'waist')->value('id');
        $this->postJson('/products/store', $new)->assertUnprocessable()->assertJsonValidationErrors('size_chart_id');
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

    public function test_existing_inactive_colour_and_size_are_preserved_but_not_allowed_for_new_variants(): void
    {
        $fabric = ClothingMaster::where('kind', 'fabrics')->firstOrFail();
        $this->data['fabric_id'] = $fabric->id;
        $p = $this->createProduct();
        $data = $this->updateData($p);
        $image = DB::table('product_images')->insertGetId(['product_id' => $p->product_id, 'image_path' => 'Products/fixture.png', 'is_primary' => 1, 'colour_id' => $this->colour, 'display_order' => 0, 'created_at' => now(), 'updated_at' => now()], 'image_id');
        $data['images_meta'] = [['image_id' => $image, 'colour_id' => $this->colour, 'alt_text' => 'Existing image', 'display_order' => 0]];
        ClothingMaster::whereKey($this->colour)->update(['status' => false]);
        $fabric->update(['status' => false]);
        \App\Models\Size::whereKey($this->small)->update(['status' => false]);
        $this->get(route('products.edit', $p))->assertOk()->assertSee('TEST-BLACK-S')->assertSee($fabric->name);
        $data['product_name'] = 'Existing colour retained';
        $this->put(route('products.update', $p), $data)->assertRedirect();
        $this->assertDatabaseHas('products', ['product_id' => $p->product_id, 'product_name' => 'Existing colour retained', 'stock' => 7]);
        $this->assertDatabaseHas('product_images', ['image_id' => $image, 'colour_id' => $this->colour]);
        $data['variants'][] = ['colour_id' => $this->colour, 'size_id' => null, 'sku' => 'NEW-INACTIVE-COLOUR', 'opening_stock' => 0, 'minimum_stock' => 0, 'status' => 1];
        $this->putJson(route('products.update', $p), $data)->assertUnprocessable()->assertJsonValidationErrors('variants.3.colour_id');
        $this->assertDatabaseMissing('product_variants', ['sku' => 'NEW-INACTIVE-COLOUR']);
        $data['variants'][3] = ['colour_id' => $this->otherColour, 'size_id' => $this->small, 'sku' => 'NEW-INACTIVE-SIZE', 'opening_stock' => 0, 'minimum_stock' => 0, 'status' => 1];
        $this->putJson(route('products.update', $p), $data)->assertUnprocessable()->assertJsonValidationErrors('variants.3.size_id');
    }

    public function test_editable_product_fields_round_trip_and_partial_updates_preserve_omitted_values(): void
    {
        $unit = DB::table('units')->insertGetId(['unit_name' => 'Fixture pieces', 'status' => 1], 'unit_id');
        $package = DB::table('packaging_types')->insertGetId(['package_type' => 'Fixture box', 'status' => 1], 'package_id');
        $weight = DB::table('weights')->insertGetId(['weight_name' => 'Fixture kg', 'status' => 1], 'weight_id');
        $sub = DB::table('sub_categories')->insertGetId(['cat_id' => $this->data['category'], 'subCat_name' => 'Fixture shirts', 'status' => 1], 'subCat_id');
        $chart = \App\Models\SizeChart::create(['name' => 'Fixture chart', 'size_group_id' => $this->data['size_group_id'], 'measurement_unit' => 'cm', 'definitions' => ['chest'], 'measurements' => [$this->small => ['chest' => 91]], 'status' => 1]);
        foreach (\App\Models\ClothingMaster::PRODUCT_FIELDS as $field => $kind) {
            $this->data[$field] = ClothingMaster::where('kind', $kind)->firstOrFail()->id;
        }
        $this->data = array_replace($this->data, ['subcategory' => $sub, 'product_unit' => $unit, 'package_type' => $package, 'product_weight' => $weight,
            'size_chart_id' => $chart->id, 'product_desc' => 'Distinct description', 'material_composition' => 'Distinct cotton',
            'care_instructions' => 'Distinct care', 'country_of_origin' => 'India', 'manufacturer_information' => 'Distinct maker',
            'clothing_specs' => ['waist' => '31 cm', 'rise' => '24 cm', 'inseam' => '76 cm', 'length' => '95 cm'],
            'package_dimensions' => ['length' => 11, 'width' => 22, 'height' => 33, 'unit' => 'inches'],
            'wholesale_price' => 75, 'special_price' => 90, 'discount_type' => 'percentage', 'product_discount' => 12, 'hsn_code' => '620520', 'package_weight' => 0.75]);
        $this->data['variants'][0] = array_replace($this->data['variants'][0], ['barcode' => 'BARCODE-1', 'mrp' => 140, 'retail' => 99, 'wholesale' => 70, 'special_price' => 88]);
        $p = $this->createProduct();
        foreach (['description' => 'Distinct description', 'material_composition' => 'Distinct cotton', 'care_instructions' => 'Distinct care', 'manufacturer_information' => 'Distinct maker'] as $field => $expected) {
            $this->assertSame($expected, $p->{$field}, $field);
        }
        $this->assertSame('fashion-test-shirt-'.$p->product_id, $p->slug);
        $this->assertSame('Soft test garment', $p->health_benefit);
        $this->assertSame($sub, $p->sub_category_id);
        $this->assertSame($chart->id, $p->size_chart_id);
        $this->assertDatabaseHas('products', ['product_id' => $p->product_id, 'product_name' => 'Fashion test shirt', 'style_code' => 'TEST-SHIRT', 'status' => 1,
            'category_id' => $this->data['category'], 'brand_id' => $this->data['product_brand'], 'sub_category_id' => $sub,
            'unit_id' => $unit, 'weight_id' => $weight, 'package_type_id' => $package, 'tax_schedule_id' => $this->data['tax_schedule'],
            'mrp' => 150, 'retail' => 100, 'wholesale' => 75, 'special_price' => 90, 'primary_price' => 'retail',
            'discount_type' => 'percentage', 'discount' => 12, 'hsn_code' => '620520', 'package_weight' => 0.75,
            'country_of_origin' => 'India', 'product_highlights' => 'Soft test garment']);
        foreach (ClothingMaster::PRODUCT_FIELDS as $field => $kind) {
            $this->assertDatabaseHas('products', ['product_id' => $p->product_id, $field => $this->data[$field]]);
        }
        $this->assertEquals(['length' => 11, 'width' => 22, 'height' => 33, 'unit' => 'inches'], $p->package_dimensions);
        $this->assertSame('31 cm', $p->clothing_specs['waist']);
        $this->assertEquals(99, $p->variants->first()->retail);
        $this->assertDatabaseHas('product_variants', ['variant_id' => $p->variants->first()->variant_id, 'barcode' => 'BARCODE-1', 'mrp' => 140, 'retail' => 99, 'wholesale' => 70, 'special_price' => 88, 'minimum_stock' => 1, 'stock' => 3]);
        $this->get(route('products.create'))->assertOk()
            ->assertDontSee('8. SEO Information')
            ->assertDontSee('id="section-seo"', false)
            ->assertDontSee('Stable URL slug')
            ->assertDontSee('Meta title')
            ->assertDontSee('Canonical product URL')
            ->assertDontSee('Meta description');
        $this->get(route('products.edit', $p))->assertOk()
            ->assertSee('Distinct description')
            ->assertSee('Distinct maker')
            ->assertDontSee('8. SEO Information')
            ->assertDontSee('id="section-seo"', false)
            ->assertDontSee('name="meta_title"', false);

        // Existing legacy DB SEO metadata columns remain untouched when saving edits without SEO inputs
        DB::table('products')->where('product_id', $p->product_id)->update([
            'meta_title' => 'Preserved legacy SEO title',
            'meta_description' => 'Preserved legacy SEO description',
            'canonical_url' => 'https://example.test/legacy-preserved',
        ]);

        $ids = $p->variants->pluck('variant_id')->all();
        $updated = array_replace($this->updateData($p), ['product_desc' => 'Updated description', 'product_highlights' => 'Updated highlights', 'material_composition' => 'Updated material', 'care_instructions' => 'Updated care',
            'country_of_origin' => 'Updated origin', 'manufacturer_information' => 'Updated maker', 'wholesale_price' => 74, 'special_price' => 89, 'product_discount' => 11,
            'hsn_code' => '620530', 'package_weight' => 0.85,
            'clothing_specs' => ['waist' => '30 cm', 'rise' => '25 cm', 'inseam' => '75 cm', 'length' => '96 cm'], 'package_dimensions' => ['length' => 15, 'width' => 25, 'height' => 35, 'unit' => 'cm']]);
        $newCategory = DB::table('categories')->insertGetId(['categ_name' => 'Updated category', 'return_days' => 7, 'status' => 1], 'categ_id');
        $newSub = DB::table('sub_categories')->insertGetId(['cat_id' => $newCategory, 'subCat_name' => 'Updated shirts', 'status' => 1], 'subCat_id');
        $newBrand = DB::table('brands')->insertGetId(['brand_name' => 'UPDATED', 'status' => 1], 'brand_id');
        $newUnit = DB::table('units')->insertGetId(['unit_name' => 'Updated pieces', 'status' => 1], 'unit_id');
        $newPackage = DB::table('packaging_types')->insertGetId(['package_type' => 'Updated box', 'status' => 1], 'package_id');
        $newWeight = DB::table('weights')->insertGetId(['weight_name' => 'Updated kg', 'status' => 1], 'weight_id');
        $newTax = DB::table('tax_schedules')->insertGetId(['tax_name' => 'Updated 12%', 'tax_percentage' => 12, 'cgst' => 6, 'sgst' => 6, 'igst' => 12, 'status' => 1], 'tax_id');
        $updated = array_replace($updated, ['category' => $newCategory, 'subcategory' => $newSub, 'product_brand' => $newBrand, 'product_unit' => $newUnit, 'package_type' => $newPackage, 'product_weight' => $newWeight, 'tax_schedule' => $newTax, 'status' => 0]);
        foreach (ClothingMaster::PRODUCT_FIELDS as $field => $kind) {
            if ($field !== 'size_group_id') {
                $updated[$field] = ClothingMaster::where('kind', $kind)->where('id', '!=', $this->data[$field])->firstOrFail()->id;
            }
        }
        $updated['variants'][0] = array_replace($updated['variants'][0], ['barcode' => 'BARCODE-2', 'mrp' => 145, 'retail' => 98, 'wholesale' => 69, 'special_price' => 87, 'minimum_stock' => 2]);
        $this->put(route('products.update', $p), $updated)->assertRedirect();
        $this->assertDatabaseHas('products', ['product_id' => $p->product_id, 'description' => 'Updated description', 'health_benefit' => 'Updated highlights', 'material_composition' => 'Updated material',
            'care_instructions' => 'Updated care', 'country_of_origin' => 'Updated origin', 'manufacturer_information' => 'Updated maker', 'wholesale' => 74, 'special_price' => 89,
            'discount' => 11, 'hsn_code' => '620530', 'package_weight' => 0.85, 'slug' => 'fashion-test-shirt-'.$p->product_id,
            'meta_title' => 'Preserved legacy SEO title', 'meta_description' => 'Preserved legacy SEO description', 'canonical_url' => 'https://example.test/legacy-preserved']);
        $this->assertDatabaseHas('products', ['product_id' => $p->product_id, 'category_id' => $newCategory, 'sub_category_id' => $newSub, 'brand_id' => $newBrand, 'unit_id' => $newUnit, 'package_type_id' => $newPackage, 'weight_id' => $newWeight, 'tax_schedule_id' => $newTax, 'status' => 0]);
        foreach (ClothingMaster::PRODUCT_FIELDS as $field => $kind) {
            $this->assertDatabaseHas('products', ['product_id' => $p->product_id, $field => $updated[$field]]);
        }
        $this->assertDatabaseHas('product_variants', ['variant_id' => $ids[0], 'barcode' => 'BARCODE-2', 'mrp' => 145, 'retail' => 98, 'wholesale' => 69, 'special_price' => 87, 'minimum_stock' => 2, 'stock' => 3]);
        $minimal = ['product_name' => 'Partial update', 'category' => $newCategory, 'product_brand' => $newBrand, 'product_mrp' => 150, 'retail_price' => 100, 'primary_price' => 'retail', 'clothing_specs' => ['waist' => '32 cm'], 'package_dimensions' => ['length' => 12]];
        $this->putJson(route('products.update', $p), array_replace($minimal, ['category' => $p->category_id]))->assertUnprocessable()->assertJsonValidationErrors('category');
        $this->put(route('products.update', $p), $minimal)->assertRedirect();
        $p->refresh();
        $this->assertSame('Updated care', $p->care_instructions);
        $this->assertSame('25 cm', $p->clothing_specs['rise']);
        $this->assertEquals(25, $p->package_dimensions['width']);
        $this->assertSame($ids, $p->variants()->pluck('variant_id')->all());
        $this->assertSame(7, $p->stock);
        $minimal['care_instructions'] = '';
        $minimal['clothing_specs'] = ['waist' => ''];
        $this->put(route('products.update', $p), $minimal)->assertRedirect();
        $p->refresh();
        $this->assertNull($p->care_instructions);
        $this->assertNull($p->clothing_specs['waist']);
        $this->assertSame('25 cm', $p->clothing_specs['rise']);
        DB::table('units')->insert(['unit_name' => 'Pieces', 'status' => 1]);
        foreach (['product_desc' => 'description', 'product_highlights' => 'product_highlights', 'material_composition' => 'material_composition', 'country_of_origin' => 'country_of_origin',
            'manufacturer_information' => 'manufacturer_information', 'subcategory' => 'sub_category_id', 'product_unit' => 'unit_id', 'package_type' => 'package_type_id',
            'product_weight' => 'weight_id', 'size_chart_id' => 'size_chart_id', 'wholesale_price' => 'wholesale', 'special_price' => 'special_price', 'discount_type' => 'discount_type', 'product_discount' => 'discount', 'tax_schedule' => 'tax_schedule_id',
            'hsn_code' => 'hsn_code', 'package_weight' => 'package_weight'] as $input => $column) {
            $payload = array_replace($minimal, [$input => '']);
            $this->put(route('products.update', $p), $payload)->assertRedirect();
            $this->assertNull($p->refresh()->{$column}, $input);
        }
        $dom = new \DOMDocument;
        @$dom->loadHTML($this->get(route('products.edit', $p))->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//select[@id="product_unit"]/option[@selected]')->length, 'A cleared unit must not be replaced by the create-form default.');
        $this->assertNull($p->health_benefit);
        $variants = $this->updateData($p);
        $variants['variants'][0]['retail'] = '';
        $this->put(route('products.update', $p), $variants)->assertRedirect();
        $this->assertDatabaseHas('product_variants', ['variant_id' => $ids[0], 'retail' => null, 'mrp' => 145, 'wholesale' => 69, 'special_price' => 87, 'barcode' => 'BARCODE-2', 'stock' => 3]);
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

    public function test_replacement_with_a_different_variant_is_rejected_without_stock_changes(): void
    {
        $p = $this->createProduct();
        [$original, $other] = $p->variants->values()->all();
        app(\App\Services\Catalogue\CartService::class)->mutate($this->customer, $p->product_id, $original->variant_id, 'add', 1);
        $checkout = app(CheckoutService::class);
        $quote = $checkout->quote($this->customer, $this->address, '', 'cod');
        $order = $checkout->place($this->customer, $quote['quote_id'], (string) Str::uuid());
        DB::table('orders')->where('order_id', $order['order_id'])->update(['status' => 'delivered', 'payment_status' => 'paid']);
        DB::table('order_status_logs')->insert(['order_id' => $order['order_id'], 'status' => 'delivered', 'changed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $returns = app(\App\Services\Storefront\ReturnService::class);
        $id = $returns->request($this->customer, ['order_id' => $order['order_id'], 'items' => [['product_id' => $p->product_id, 'variant_id' => $original->variant_id, 'quantity' => 1]], 'return_type' => 'replacement', 'return_reason' => 'Damaged garment', 'product_condition' => 'damaged', 'request_key' => (string) Str::uuid()]);
        foreach (['accepted', 'picked_up', 'collected'] as $status) {
            $returns->transition($id, $status);
        }
        DB::table('sales_return_items')->where('sales_return_id', $id)->update(['replacement_variant_id' => $other->variant_id]);
        try {
            $returns->transition($id, 'replaced');
            $this->fail('Different replacement variants must be rejected.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertSame(2, $original->refresh()->stock);
        $this->assertSame(4, $other->refresh()->stock);
        $this->assertSame(6, $p->refresh()->stock);
        $this->assertNull(DB::table('sales_returns')->where('return_id', $id)->value('reissued_order_id'));
    }

    private function legacyReturn(int $product): int
    {
        $stamp = ['created_at' => now(), 'updated_at' => now()];
        $order = DB::table('orders')->insertGetId(['customer_id' => $this->customer, 'total_amount' => 100, 'status' => 'delivered', 'payment_status' => 'paid'] + $stamp, 'order_id');
        $item = DB::table('order_items')->insertGetId(['order_id' => $order, 'product_id' => $product, 'quantity' => 1, 'price' => 100, 'total' => 100] + $stamp, 'order_item_id');
        $return = DB::table('sales_returns')->insertGetId(['order_id' => $order, 'customer_id' => $this->customer, 'return_date' => now(), 'status' => 'collected', 'return_type' => 'refund'] + $stamp, 'return_id');
        DB::table('sales_return_items')->insert(['sales_return_id' => $return, 'product_id' => $product, 'order_item_id' => $item, 'quantity' => 1, 'price' => 100, 'subtotal' => 100] + $stamp);

        return $return;
    }

    public function test_legacy_refund_rolls_back_status_and_stock_on_movement_failure_and_cannot_repeat(): void
    {
        $id = $this->legacyReturn($this->product);
        DB::unprepared("CREATE TRIGGER reject_test_stock BEFORE INSERT ON stock_management BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        $this->putJson('/update-return-status/'.$id, ['status' => 'refunded'])->assertStatus(500);
        DB::unprepared('DROP TRIGGER reject_test_stock');
        $this->assertDatabaseHas('sales_returns', ['return_id' => $id, 'status' => 'collected']);
        $this->assertDatabaseHas('products', ['product_id' => $this->product, 'stock' => 20]);
        $this->assertDatabaseCount('stock_management', 0);
        $this->assertDatabaseCount('storefront_financial_entries', 0);
        $this->putJson('/update-return-status/'.$id, ['status' => 'refunded'])->assertOk();
        $this->putJson('/update-return-status/'.$id, ['status' => 'refunded'])->assertStatus(409);
        $this->putJson('/update-return-status/'.$id, ['status' => 'collected'])->assertStatus(409);
        $this->assertDatabaseHas('products', ['product_id' => $this->product, 'stock' => 21]);
        $this->assertDatabaseCount('stock_management', 1);
        $this->assertDatabaseHas('sales_returns', ['return_id' => $id, 'status' => 'refunded']);
    }

    public function test_legacy_return_for_migrated_product_changes_nothing(): void
    {
        $p = $this->createProduct();
        $id = $this->legacyReturn($p->product_id);
        $before = DB::table('stock_management')->count();
        $this->putJson('/update-return-status/'.$id, ['status' => 'refunded'])->assertStatus(409);
        $this->assertDatabaseHas('sales_returns', ['return_id' => $id, 'status' => 'collected']);
        $this->assertSame(7, $p->refresh()->stock);
        $this->assertSame($before, DB::table('stock_management')->count());
        $this->assertDatabaseCount('storefront_financial_entries', 0);
    }

    public function test_legacy_replacements_are_blocked_without_payment_stock_or_order_changes(): void
    {
        $id = $this->legacyReturn($this->product);
        DB::table('sales_returns')->where('return_id', $id)->update(['return_type' => 'replacement']);
        $before = DB::table('orders')->first();
        $this->putJson('/update-return-status/'.$id, ['status' => 'replaced'])->assertStatus(409);
        $this->putJson('/update-return-status/'.$id, ['status' => 'replaced'])->assertStatus(409);
        $this->assertDatabaseHas('sales_returns', ['return_id' => $id, 'status' => 'collected', 'reissued_order_id' => null]);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('stock_management', 0);
        $this->assertDatabaseHas('products', ['product_id' => $this->product, 'stock' => 20]);
        $this->assertDatabaseCount('storefront_financial_entries', 0);
        $this->assertEquals($before, DB::table('orders')->first());
        $this->assertDatabaseCount('payments', 0);
        DB::table('sales_return_items')->where('sales_return_id', $id)->update(['quantity' => 2, 'subtotal' => 200]);
        $orderId = DB::table('sales_returns')->where('return_id', $id)->value('order_id');
        $stamp = ['created_at' => now(), 'updated_at' => now()];
        $item = DB::table('order_items')->insertGetId(['order_id' => $orderId, 'product_id' => $this->product, 'quantity' => 1, 'price' => 99.99, 'total' => 99.99] + $stamp, 'order_item_id');
        DB::table('sales_return_items')->insert(['sales_return_id' => $id, 'product_id' => $this->product, 'order_item_id' => $item, 'quantity' => 1, 'price' => 99.99, 'subtotal' => 99.99] + $stamp);
        DB::table('products')->where('product_id', $this->product)->update(['stock' => 0]);
        $this->putJson('/update-return-status/'.$id, ['status' => 'replaced'])->assertStatus(409);
        $this->assertDatabaseHas('products', ['product_id' => $this->product, 'stock' => 0]);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('stock_management', 0);
    }

    public function test_settled_multi_item_storefront_replacement_is_zero_charge_and_rolls_back_partial_failure(): void
    {
        $p = $this->createProduct();
        [$first, $second] = $p->variants->values()->all();
        app(ProductInventoryService::class)->move($p->product_id, $first->variant_id, 1, 'test:replacement-extra', 'Replacement fixture stock');
        $cart = app(\App\Services\Catalogue\CartService::class);
        $cart->mutate($this->customer, $p->product_id, $first->variant_id, 'add', 2);
        $cart->mutate($this->customer, $p->product_id, $second->variant_id, 'add', 1);
        $checkout = app(CheckoutService::class);
        $quote = $checkout->quote($this->customer, $this->address, 'TESTSAVE', 'cod');
        $this->assertSame(1000, $quote['discount_minor']);
        $this->assertSame(29000, $quote['total_minor']);
        $order = $checkout->place($this->customer, $quote['quote_id'], (string) Str::uuid());
        DB::table('orders')->where('order_id', $order['order_id'])->update(['status' => 'delivered']);
        DB::table('order_status_logs')->insert(['order_id' => $order['order_id'], 'status' => 'delivered', 'changed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $items = DB::table('order_items')->where('order_id', $order['order_id'])->orderBy('variant_id')->get();
        app(\App\Services\Storefront\CodAccounting::class)->record($order['order_id'], 29000, (string) Str::uuid(), 'test-cod-receipt', auth('web')->id());
        $this->assertDatabaseHas('orders', ['order_id' => $order['order_id'], 'payment_status' => 'paid']);
        $returns = app(\App\Services\Storefront\ReturnService::class);
        $id = $returns->request($this->customer, ['order_id' => $order['order_id'], 'items' => [
            ['product_id' => $p->product_id, 'order_item_id' => $items[0]->order_item_id, 'quantity' => 2],
            ['product_id' => $p->product_id, 'order_item_id' => $items[1]->order_item_id, 'quantity' => 1],
        ], 'return_type' => 'replacement', 'return_reason' => 'Damaged garment', 'product_condition' => 'damaged', 'request_key' => (string) Str::uuid()]);
        foreach (['accepted', 'picked_up', 'collected'] as $status) {
            $returns->transition($id, $status);
        }
        $before = DB::table('stock_management')->count();
        DB::unprepared('CREATE TRIGGER reject_replacement_test BEFORE INSERT ON stock_management WHEN NEW.variant_id = '.(int) $second->variant_id." BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $returns->transition($id, 'replaced');
            $this->fail('A failure on the second line must roll back the first.');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsString('test failure', $e->getMessage());
        }
        DB::unprepared('DROP TRIGGER reject_replacement_test');
        $this->assertSame(2, $first->refresh()->stock);
        $this->assertSame(3, $second->refresh()->stock);
        $this->assertSame($before, DB::table('stock_management')->count());
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('sales_returns', ['return_id' => $id, 'status' => 'collected', 'reissued_order_id' => null]);
        $returns->transition($id, 'replaced');
        $returns->transition($id, 'replaced');
        $replacement = DB::table('sales_returns')->where('return_id', $id)->value('reissued_order_id');
        $this->assertDatabaseHas('orders', ['order_id' => $replacement, 'total_amount' => 0, 'total_tax_amount' => 0, 'discount' => 0, 'payment_status' => 'not_required', 'paid_at' => null]);
        $this->assertSame(0, (int) DB::table('order_items')->where('order_id', $replacement)->sum('total'));
        $this->assertSame(3, (int) DB::table('order_items')->where('order_id', $replacement)->sum('quantity'));
        $this->assertSame(0, $first->refresh()->stock);
        $this->assertSame(2, $second->refresh()->stock);
        $this->assertDatabaseHas('storefront_financial_entries', ['order_id' => $order['order_id'], 'kind' => 'cod_collection', 'amount_minor' => 29000]);
        $this->assertSame(0, DB::table('storefront_financial_entries')->where('order_id', $replacement)->count());
    }
}
