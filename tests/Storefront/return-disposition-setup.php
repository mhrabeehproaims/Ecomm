<?php

// CLI-only isolated fixture for Phase 2D.1 return receipt, inspection, restock & customer progress browser verification.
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
    'name' => 'Phase 2D Admin',
    'email' => 'clothing-admin@example.test',
    'password' => Illuminate\Support\Facades\Hash::make('IsolatedClothingTest123!'),
]);
$admin->forceFill(['manage_catalogue' => true])->save();

$black = App\Models\ClothingMaster::where('kind', 'colours')->where('code', 'black')->value('id');
$small = App\Models\Size::where('code', 'S')->value('size_id');
$base = App\Models\Product::findOrFail(1);
$product = App\Models\Product::create([
    'product_name' => 'Phase 2D Browser Shirt',
    'style_code' => 'P2D-BRW-01',
    'slug' => 'phase-2d-browser-shirt',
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
$variant = App\Models\ProductVariant::create([
    'product_id' => $product->product_id,
    'colour_id' => $black,
    'size_id' => $small,
    'sku' => 'P2D-BRW-BLK-S',
    'stock' => 0,
    'minimum_stock' => 0,
    'status' => true,
]);
app(App\Services\Catalogue\ProductInventoryService::class)->move($product->product_id, $variant->variant_id, 5, 'p2d-browser-open', 'Opening stock');

$customer = Illuminate\Support\Facades\DB::table('customers')->first();
$address = Illuminate\Support\Facades\DB::table('delivery_addresses')->where('customer_id', $customer->customer_id)->first();
app(App\Services\Catalogue\CartService::class)->mutate($customer->customer_id, $product->product_id, $variant->variant_id, 'add', 2);
$checkout = app(App\Services\Storefront\CheckoutService::class);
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
app(App\Services\Storefront\CodAccounting::class)->record($order['order_id'], $quote['total_minor'], (string) Illuminate\Support\Str::uuid(), 'cod-p2d-browser', $admin->id);

$orderItem = Illuminate\Support\Facades\DB::table('order_items')->where('order_id', $order['order_id'])->first();
$returnId = app(App\Services\Storefront\ReturnService::class)->request($customer->customer_id, [
    'order_id' => $order['order_id'],
    'items' => [['product_id' => $product->product_id, 'order_item_id' => $orderItem->order_item_id, 'quantity' => 2]],
    'return_type' => 'refund',
    'return_reason' => 'Browser verification return',
    'product_condition' => 'unused',
    'request_key' => (string) Illuminate\Support\Str::uuid(),
]);

echo json_encode([
    'environment' => 'isolated-phase2d-browser',
    'order_id' => $order['order_id'],
    'return_id' => $returnId,
    'variant_id' => $variant->variant_id,
    'customer_phone' => $customer->phone,
]).PHP_EOL;
