<?php

// CLI-only isolated fixture for Phase 2D.2 customer + admin variant exchange browser verification.
if (PHP_SAPI !== 'cli' || ! str_starts_with(getenv('STOREFRONT_TEST_RUN') ?: '', 'clothing-admin-')) {
    throw new RuntimeException('A dedicated clothing-admin-* test run is required.');
}

$test = require __DIR__.'/environment.php';
if (file_exists($test['database'])) {
    unlink($test['database']);
}
touch($test['database']);
require $test['root'].'/vendor/autoload.php';
$app = require $test['root'].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $test['database']) {
    throw new RuntimeException('Isolated database required.');
}

Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
$fixture = new class
{
    use Tests\Support\StorefrontFixtures;

    public function seed(): void
    {
        $this->fixtures();
    }
};
$fixture->seed();
Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => 'ClothingMasterSeeder', '--force' => true]);

$admin = App\Models\User::create([
    'name' => 'Phase 2D2 Admin',
    'email' => 'clothing-admin@example.test',
    'password' => Illuminate\Support\Facades\Hash::make('IsolatedClothingTest123!'),
]);
$admin->forceFill(['manage_catalogue' => true])->save();

$black = App\Models\ClothingMaster::where('kind', 'colours')->where('code', 'black')->value('id');
$white = App\Models\ClothingMaster::where('kind', 'colours')->where('code', 'white')->value('id');
$small = App\Models\Size::where('code', 'S')->value('size_id');
$medium = App\Models\Size::where('code', 'M')->value('size_id');
$large = App\Models\Size::where('code', 'L')->value('size_id');

$base = App\Models\Product::findOrFail(1);
$product = App\Models\Product::create([
    'product_name' => 'Phase 2D2 Exchange Tunic',
    'style_code' => 'P2D2-TUNIC',
    'slug' => 'phase-2d2-exchange-tunic',
    'public_id' => (string) Illuminate\Support\Str::uuid(),
    'category_id' => $base->category_id,
    'brand_id' => $base->brand_id,
    'tax_schedule_id' => $base->tax_schedule_id,
    'mrp' => 1500,
    'retail' => 1200,
    'primary_price' => 'retail',
    'size_group_id' => App\Models\Size::find($small)->size_group_id,
    'stock' => 0,
    'status' => 1,
    'variant_inventory' => true,
]);

$blkS = App\Models\ProductVariant::create(['product_id' => $product->product_id, 'colour_id' => $black, 'size_id' => $small, 'sku' => 'P2D2-BLK-S', 'stock' => 0, 'minimum_stock' => 0, 'status' => true]);
$whtM = App\Models\ProductVariant::create(['product_id' => $product->product_id, 'colour_id' => $white, 'size_id' => $medium, 'sku' => 'P2D2-WHT-M', 'stock' => 0, 'minimum_stock' => 0, 'status' => true]);
$whtOos = App\Models\ProductVariant::create(['product_id' => $product->product_id, 'colour_id' => $white, 'size_id' => $small, 'sku' => 'P2D2-WHT-S', 'stock' => 0, 'minimum_stock' => 0, 'status' => true]);
$whtHigh = App\Models\ProductVariant::create(['product_id' => $product->product_id, 'colour_id' => $white, 'size_id' => $large, 'sku' => 'P2D2-WHT-L', 'retail' => 1500, 'stock' => 0, 'minimum_stock' => 0, 'status' => true]);

$inv = app(App\Services\Catalogue\ProductInventoryService::class);
$inv->move($product->product_id, $blkS->variant_id, 5, 'p2d2-open-blks', 'Opening stock');
$inv->move($product->product_id, $whtM->variant_id, 3, 'p2d2-open-whtm', 'Opening stock');
$inv->move($product->product_id, $whtHigh->variant_id, 2, 'p2d2-open-whtl', 'Opening stock');

$customer = Illuminate\Support\Facades\DB::table('customers')->first();
$address = Illuminate\Support\Facades\DB::table('delivery_addresses')->where('customer_id', $customer->customer_id)->first();
$cart = app(App\Services\Catalogue\CartService::class);
$checkout = app(App\Services\Storefront\CheckoutService::class);
$cod = app(App\Services\Storefront\CodAccounting::class);

$placeDelivered = function () use ($customer, $product, $blkS, $address, $cart, $checkout, $cod, $admin) {
    $cart->mutate($customer->customer_id, $product->product_id, $blkS->variant_id, 'add', 1);
    $quote = $checkout->quote($customer->customer_id, $address->address_id, '', 'cod');
    $order = $checkout->place($customer->customer_id, $quote['quote_id'], (string) Illuminate\Support\Str::uuid());
    Illuminate\Support\Facades\DB::table('orders')->where('order_id', $order['order_id'])->update(['status' => 'delivered']);
    Illuminate\Support\Facades\DB::table('order_status_logs')->insert([
        'order_id' => $order['order_id'],
        'status' => 'delivered',
        'changed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $cod->record($order['order_id'], $quote['total_minor'], (string) Illuminate\Support\Str::uuid(), 'cod-p2d2-'.$order['order_id'], $admin->id);

    return (int) $order['order_id'];
};

$orderId = $placeDelivered();
$cancelOrderId = $placeDelivered();

$cancelOrderItem = Illuminate\Support\Facades\DB::table('order_items')->where('order_id', $cancelOrderId)->first();
$cancelReturnId = app(App\Services\Storefront\ReturnService::class)->request($customer->customer_id, [
    'order_id' => $cancelOrderId,
    'items' => [['product_id' => $product->product_id, 'order_item_id' => $cancelOrderItem->order_item_id, 'replacement_variant_id' => $whtM->variant_id, 'quantity' => 1]],
    'return_type' => 'replacement',
    'return_reason' => 'Browser cancel & release test',
    'product_condition' => 'unused',
    'request_key' => (string) Illuminate\Support\Str::uuid(),
]);

echo json_encode([
    'environment' => 'isolated-phase2d2-browser',
    'customer_phone' => $customer->phone,
    'order_id' => $orderId,
    'cancel_return_id' => $cancelReturnId,
    'target_variant_id' => $whtM->variant_id,
    'oos_variant_id' => $whtOos->variant_id,
    'higher_variant_id' => $whtHigh->variant_id,
], JSON_THROW_ON_ERROR), PHP_EOL;
