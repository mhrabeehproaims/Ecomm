<?php

// CLI-only isolated Phase 2C clothing storefront fixture.
// Never connects to the normal application database.
if (PHP_SAPI !== 'cli' || ! str_starts_with(getenv('STOREFRONT_TEST_RUN') ?: '', 'clothing-storefront-')) {
    throw new RuntimeException('A dedicated clothing-storefront-* test run is required.');
}

$test = require __DIR__.'/environment.php';
require $test['root'].'/vendor/autoload.php';
$action = $argv[1] ?? 'setup';

if ($action === 'setup') {
    if (file_exists($test['database'])) {
        throw new RuntimeException('Use a fresh isolated test run.');
    }
    touch($test['database']);
}

$app = require $test['root'].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $test['database']) {
    throw new RuntimeException('Isolated database required.');
}
config(['filesystems.disks.public.root' => $test['directory'].'/public']);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

if ($action === 'setup') {
    Artisan::call('migrate', ['--force' => true]);
    Artisan::call('db:seed', ['--class' => 'ClothingMasterSeeder', '--force' => true]);

    $now = now();
    $stamp = ['created_at' => $now, 'updated_at' => $now];

    foreach (['Products', 'DescriptionImages', 'categories'] as $dir) {
        if (! is_dir($test['directory'].'/public/'.$dir)) {
            mkdir($test['directory'].'/public/'.$dir, 0777, true);
        }
    }
    // 2x2 distinct valid PNGs so image decoding and colour-specific src assertions work cleanly.
    $redPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAEElEQVR42mP8z8AARAwMDAAMAwMD/9o29AAAAABJRU5ErkJggg==');
    $bluePng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAEElEQVR42mNkYPjPwMDAwAAADQMD/wX0V2kAAAAASUVORK5CYII=');
    $greenPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAEElEQVR42mNk+M/AwMDAwAAADQMD/9L/h/wAAAAASUVORK5CYII=');
    file_put_contents($test['directory'].'/public/Products/parent-shirt.png', $redPng);
    file_put_contents($test['directory'].'/public/Products/black-shirt.png', $bluePng);
    file_put_contents($test['directory'].'/public/Products/default-tee.png', $greenPng);
    file_put_contents($test['directory'].'/public/Products/scarf-oos.png', $redPng);
    file_put_contents($test['directory'].'/public/Products/chino-trouser.png', $bluePng);
    file_put_contents($test['directory'].'/public/DescriptionImages/shirt-detail.png', $greenPng);

    $shirtsCat = DB::table('categories')->insertGetId(['categ_name' => 'Shirts & Tops', 'categ_desc' => 'Tailored shirts and tops', 'return_days' => 7, 'status' => 1] + $stamp, 'categ_id');
    $trousersCat = DB::table('categories')->insertGetId(['categ_name' => 'Trousers', 'categ_desc' => 'Tailored trousers', 'return_days' => 7, 'status' => 1] + $stamp, 'categ_id');
    $linenSub = DB::table('sub_categories')->insertGetId(['cat_id' => $shirtsCat, 'subCat_name' => 'Linen Shirts', 'return_days' => 7, 'status' => 1] + $stamp, 'subCat_id');
    $chinoSub = DB::table('sub_categories')->insertGetId(['cat_id' => $trousersCat, 'subCat_name' => 'Chinos', 'return_days' => 7, 'status' => 1] + $stamp, 'subCat_id');

    $studioBrand = DB::table('brands')->insertGetId(['brand_name' => 'Vanthara Studio', 'status' => 1] + $stamp, 'brand_id');
    $loomBrand = DB::table('brands')->insertGetId(['brand_name' => 'Heritage Loom', 'status' => 1] + $stamp, 'brand_id');
    $unit = DB::table('units')->insertGetId(['unit_name' => 'Pieces', 'status' => 1] + $stamp, 'unit_id');
    $pkg = DB::table('packaging_types')->insertGetId(['package_type' => 'Eco Box', 'status' => 1] + $stamp, 'package_id');
    $weight = DB::table('weights')->insertGetId(['weight_name' => 'Kilograms', 'status' => 1] + $stamp, 'weight_id');
    $tax = DB::table('tax_schedules')->insertGetId(['tax_name' => 'GST 12%', 'tax_percentage' => 12, 'cgst' => 6, 'sgst' => 6, 'igst' => 12, 'status' => 1] + $stamp, 'tax_id');

    $masterId = fn (string $kind, string $code) => DB::table('clothing_masters')->where('kind', $kind)->where('code', $code)->value('id');
    $sizeId = fn (string $code) => DB::table('sizes')->where('code', $code)->value('size_id');

    $alphaGroup = $masterId('size-groups', 'alphabetic');
    $sizeS = $sizeId('S');
    $sizeM = $sizeId('M');
    $chart = App\Models\SizeChart::create([
        'name' => 'Relaxed Shirt Chart',
        'size_group_id' => $alphaGroup,
        'measurement_unit' => 'cm',
        'definitions' => ['Chest', 'Length'],
        'measurements' => [
            $sizeS => ['Chest' => 98, 'Length' => 70],
            $sizeM => ['Chest' => 104, 'Length' => 73],
        ],
        'instructions' => 'Measure flat across chest 2 cm below armhole.',
        'status' => 1,
    ]);

    $black = $masterId('colours', 'black');
    $white = $masterId('colours', 'white');
    $navy = $masterId('colours', 'navy');
    $cotton = $masterId('fabrics', 'cotton');
    $linen = $masterId('fabrics', 'linen');
    $regular = $masterId('fit-types', 'regular');
    $slim = $masterId('fit-types', 'slim');

    $inventory = app(App\Services\Catalogue\ProductInventoryService::class);

    // 1) Multi-colour, multi-size product with price override, colour image + parent fallback, and size chart.
    $shirt = App\Models\Product::create([
        'product_name' => 'Linen Collar Shirt',
        'style_code' => 'VNT-LIN-SHIRT',
        'slug' => 'linen-collar-shirt',
        'public_id' => 'pub-linen-collar-shirt',
        'description' => 'Breathable tailored shirt with mother-of-pearl buttons.',
        'product_highlights' => 'Pre-washed linen blend; relaxed drape.',
        'care_instructions' => 'Cold gentle wash, line dry in shade.',
        'material_composition' => '100% Cotton',
        'country_of_origin' => 'India',
        'category_id' => $shirtsCat,
        'sub_category_id' => $linenSub,
        'brand_id' => $studioBrand,
        'fabric_id' => $cotton,
        'fit_type_id' => $regular,
        'size_group_id' => $alphaGroup,
        'size_chart_id' => $chart->id,
        'unit_id' => $unit,
        'package_type_id' => $pkg,
        'weight_id' => $weight,
        'tax_schedule_id' => $tax,
        'hsn_code' => '620520',
        'mrp' => 1500,
        'retail' => 1200,
        'primary_price' => 'retail',
        'variant_inventory' => true,
        'stock' => 0,
        'minimum_stock' => 0,
        'status' => 1,
    ]);
    $vBlkS = App\Models\ProductVariant::create(['product_id' => $shirt->product_id, 'colour_id' => $black, 'size_id' => $sizeS, 'sku' => 'VNT-LIN-BLK-S', 'stock' => 0, 'minimum_stock' => 0, 'status' => true]);
    $vBlkM = App\Models\ProductVariant::create(['product_id' => $shirt->product_id, 'colour_id' => $black, 'size_id' => $sizeM, 'sku' => 'VNT-LIN-BLK-M', 'stock' => 0, 'minimum_stock' => 0, 'status' => true]);
    $vWhtS = App\Models\ProductVariant::create(['product_id' => $shirt->product_id, 'colour_id' => $white, 'size_id' => $sizeS, 'sku' => 'VNT-LIN-WHT-S', 'stock' => 0, 'minimum_stock' => 0, 'status' => true]);
    $vWhtM = App\Models\ProductVariant::create(['product_id' => $shirt->product_id, 'colour_id' => $white, 'size_id' => $sizeM, 'sku' => 'VNT-LIN-WHT-M', 'retail' => 1350, 'stock' => 0, 'minimum_stock' => 0, 'status' => true]);
    $inventory->move($shirt->product_id, $vBlkS->variant_id, 5, 'seed:blk-s', 'Seed opening stock');
    $inventory->move($shirt->product_id, $vWhtM->variant_id, 4, 'seed:wht-m', 'Seed opening stock');

    DB::table('product_images')->insert([
        ['product_id' => $shirt->product_id, 'image_path' => 'Products/parent-shirt.png', 'colour_id' => null, 'alt_text' => 'Linen Collar Shirt parent view', 'display_order' => 0, 'is_primary' => 1] + $stamp,
        ['product_id' => $shirt->product_id, 'image_path' => 'Products/black-shirt.png', 'colour_id' => $black, 'alt_text' => 'Linen Collar Shirt in Black', 'display_order' => 1, 'is_primary' => 0] + $stamp,
    ]);
    DB::table('product_description_images')->insert(['product_id' => $shirt->product_id, 'image_name' => 'DescriptionImages/shirt-detail.png'] + $stamp);
    DB::table('featured_products')->insert(['product_id' => $shirt->product_id, 'status' => 1] + $stamp);

    // 2) Default-variant product (null colour, null size).
    $tee = App\Models\Product::create([
        'product_name' => 'Everyday Cotton Tee',
        'style_code' => 'VNT-COT-TEE',
        'slug' => 'everyday-cotton-tee',
        'public_id' => 'pub-everyday-cotton-tee',
        'description' => 'Essential single-variant crewneck tee.',
        'category_id' => $shirtsCat,
        'sub_category_id' => $linenSub,
        'brand_id' => $studioBrand,
        'fabric_id' => $cotton,
        'fit_type_id' => $regular,
        'tax_schedule_id' => $tax,
        'mrp' => 750,
        'retail' => 600,
        'primary_price' => 'retail',
        'variant_inventory' => true,
        'stock' => 0,
        'minimum_stock' => 0,
        'status' => 1,
    ]);
    $vTee = App\Models\ProductVariant::create(['product_id' => $tee->product_id, 'colour_id' => null, 'size_id' => null, 'sku' => 'VNT-TEE-DEF', 'stock' => 0, 'minimum_stock' => 0, 'status' => true]);
    $inventory->move($tee->product_id, $vTee->variant_id, 5, 'seed:tee', 'Seed opening stock');
    DB::table('product_images')->insert(['product_id' => $tee->product_id, 'image_path' => 'Products/default-tee.png', 'colour_id' => null, 'alt_text' => 'Everyday Cotton Tee', 'display_order' => 0, 'is_primary' => 1] + $stamp);

    // 3) Out-of-stock single-variant product.
    $scarf = App\Models\Product::create([
        'product_name' => 'Archival Silk Scarf',
        'style_code' => 'VNT-SLK-SCF',
        'slug' => 'archival-silk-scarf',
        'public_id' => 'pub-archival-silk-scarf',
        'description' => 'Limited run archival scarf.',
        'category_id' => $shirtsCat,
        'sub_category_id' => $linenSub,
        'brand_id' => $loomBrand,
        'tax_schedule_id' => $tax,
        'mrp' => 1000,
        'retail' => 900,
        'primary_price' => 'retail',
        'variant_inventory' => true,
        'stock' => 0,
        'minimum_stock' => 0,
        'status' => 1,
    ]);
    App\Models\ProductVariant::create(['product_id' => $scarf->product_id, 'colour_id' => $black, 'size_id' => $sizeS, 'sku' => 'VNT-SCF-BLK-S', 'stock' => 0, 'minimum_stock' => 0, 'status' => true]);
    DB::table('product_images')->insert(['product_id' => $scarf->product_id, 'image_path' => 'Products/scarf-oos.png', 'colour_id' => null, 'alt_text' => 'Archival Silk Scarf', 'display_order' => 0, 'is_primary' => 1] + $stamp);

    // 4) Distinct category/brand/fabric/fit/price product for filter checks.
    $chino = App\Models\Product::create([
        'product_name' => 'Tailored Chino Trouser',
        'style_code' => 'VNT-CHINO',
        'slug' => 'tailored-chino-trouser',
        'public_id' => 'pub-tailored-chino-trouser',
        'description' => 'Slim tailored linen-blend chinos.',
        'category_id' => $trousersCat,
        'sub_category_id' => $chinoSub,
        'brand_id' => $loomBrand,
        'fabric_id' => $linen,
        'fit_type_id' => $slim,
        'tax_schedule_id' => $tax,
        'mrp' => 2500,
        'retail' => 2200,
        'primary_price' => 'retail',
        'variant_inventory' => true,
        'stock' => 0,
        'minimum_stock' => 0,
        'status' => 1,
    ]);
    $vChino = App\Models\ProductVariant::create(['product_id' => $chino->product_id, 'colour_id' => $navy, 'size_id' => $sizeS, 'sku' => 'VNT-CHN-NVY-S', 'stock' => 0, 'minimum_stock' => 0, 'status' => true]);
    $inventory->move($chino->product_id, $vChino->variant_id, 2, 'seed:chino', 'Seed opening stock');
    DB::table('product_images')->insert(['product_id' => $chino->product_id, 'image_path' => 'Products/chino-trouser.png', 'colour_id' => null, 'alt_text' => 'Tailored Chino Trouser', 'display_order' => 0, 'is_primary' => 1] + $stamp);

    DB::table('coupons')->insert([
        'code' => 'CLOTH20', 'type' => 'fixed',
        'value' => 100, 'min_order_amount' => 500, 'max_uses' => 100, 'max_uses_per_user' => 20,
        'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDays(10)->toDateString(), 'is_active' => 1,
    ] + $stamp);

    DB::table('return_policies')->insert([
        'title' => 'Clothing 7-day return & replacement policy', 'return_days' => 7,
        'return_type' => 'refund_or_exchange', 'is_active' => 1,
    ] + $stamp);

    $customerId = DB::table('customers')->insertGetId([
        'first_name' => 'Asha', 'last_name' => 'Menon', 'phone' => '9000000022',
        'email' => 'asha@example.test', 'password' => Hash::make('ClothingPass123!'), 'status' => 1,
    ] + $stamp, 'customer_id');

    $addressId = DB::table('delivery_addresses')->insertGetId([
        'customer_id' => $customerId, 'phone' => '9000000022', 'email' => 'asha@example.test',
        'address_line1' => '14 Silk Street', 'address_line2' => 'Near Loom Square',
        'city' => 'Kozhikode', 'state' => 'kerala (KL)', 'country' => 'India', 'postal_code' => '673001',
        'is_default' => 1,
    ] + $stamp, 'address_id');

    $adminId = DB::table('users')->insertGetId([
        'name' => 'Phase 2C Admin', 'email' => 'phase2c-admin@example.test',
        'password' => Hash::make('Phase2CAdminPass123!'), 'manage_catalogue' => true,
    ] + $stamp);

    // Place a genuine variant-backed COD order (consuming 2 of 5 units of VNT-LIN-BLK-S, leaving 3 for browsing),
    // record full COD payment, generate invoice PDF, and mark delivered.
    app(App\Services\Catalogue\CartService::class)->mutate($customerId, $shirt->product_id, $vBlkS->variant_id, 'add', 2);
    $checkout = app(App\Services\Storefront\CheckoutService::class);
    $quote = $checkout->quote($customerId, $addressId, '', 'cod');
    $placed = $checkout->place($customerId, $quote['quote_id'], (string) Illuminate\Support\Str::uuid());
    $deliveredOrderId = $placed['order_id'];
    $deliveredAt = now()->addSecond();
    DB::table('orders')->where('order_id', $deliveredOrderId)->update(['status' => 'delivered', 'updated_at' => $deliveredAt]);
    DB::table('order_status_logs')->insert(['order_id' => $deliveredOrderId, 'status' => 'delivered', 'changed_at' => $deliveredAt, 'created_at' => $deliveredAt, 'updated_at' => $deliveredAt]);
    app(App\Services\Storefront\CodAccounting::class)->record($deliveredOrderId, $quote['total_minor'], (string) Illuminate\Support\Str::uuid(), 'phase2c-cod-receipt', $adminId);
    app(App\Services\Storefront\OrderDocuments::class)->generate($deliveredOrderId);

    echo json_encode([
        'environment' => 'isolated-clothing-storefront',
        'customer_phone' => '9000000022',
        'delivered_order_id' => $deliveredOrderId,
        'shirt_product_id' => $shirt->encrypted_product_id,
        'other_variant_id' => $vWhtM->variant_id,
    ]).PHP_EOL;
} elseif ($action === 'expire-latest-quote') {
    $quoteId = DB::table('storefront_quotes')->orderByDesc('created_at')->value('id');
    DB::table('storefront_quotes')->where('id', $quoteId)->update(['expires_at' => now()->subMinute()]);
    echo json_encode(['expired_quote' => $quoteId]).PHP_EOL;
} elseif ($action === 'deplete-chino') {
    $variant = App\Models\ProductVariant::where('sku', 'VNT-CHN-NVY-S')->firstOrFail();
    if ($variant->stock > 0) {
        app(App\Services\Catalogue\ProductInventoryService::class)->move($variant->product_id, $variant->variant_id, -$variant->stock, 'test-deplete:'.$variant->variant_id, 'Phase 2C insufficient stock check');
    }
    echo json_encode(['sku' => $variant->sku, 'stock' => $variant->fresh()->stock]).PHP_EOL;
} elseif ($action === 'restore-chino') {
    $variant = App\Models\ProductVariant::where('sku', 'VNT-CHN-NVY-S')->firstOrFail();
    $delta = 2 - $variant->stock;
    if ($delta !== 0) {
        app(App\Services\Catalogue\ProductInventoryService::class)->move($variant->product_id, $variant->variant_id, $delta, 'test-restore:'.$variant->variant_id.':'.time(), 'Phase 2C stock restore');
    }
    echo json_encode(['sku' => $variant->sku, 'stock' => $variant->fresh()->stock]).PHP_EOL;
} elseif ($action === 'deactivate-tee-variant') {
    DB::table('product_variants')->where('sku', 'VNT-TEE-DEF')->update(['status' => 0]);
    echo json_encode(['sku' => 'VNT-TEE-DEF', 'status' => 0]).PHP_EOL;
} elseif ($action === 'reactivate-tee-variant') {
    DB::table('product_variants')->where('sku', 'VNT-TEE-DEF')->update(['status' => 1]);
    echo json_encode(['sku' => 'VNT-TEE-DEF', 'status' => 1]).PHP_EOL;
} elseif ($action === 'verify-unsupported-replacement') {
    $returnRow = DB::table('sales_returns')->where('order_id', 1)->where('return_type', 'replacement')->latest('return_id')->first();
    if (! $returnRow) {
        throw new RuntimeException('Replacement return row not found.');
    }
    $service = app(App\Services\Storefront\ReturnService::class);
    foreach (['accepted', 'picked_up', 'collected'] as $stage) {
        $service->transition((int) $returnRow->return_id, $stage);
    }
    $otherVariantId = DB::table('product_variants')->where('sku', 'VNT-LIN-WHT-M')->value('variant_id');
    DB::table('sales_return_items')->where('sales_return_id', $returnRow->return_id)->update(['replacement_variant_id' => $otherVariantId]);
    $status = 200;
    $message = '';
    try {
        $service->transition((int) $returnRow->return_id, 'replaced');
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) {
        $status = $e->getStatusCode();
        $message = $e->getMessage();
    }
    echo json_encode(['status' => $status, 'message' => $message]).PHP_EOL;
} else {
    throw new InvalidArgumentException('Unknown action: '.$action);
}
