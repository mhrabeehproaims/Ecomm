<?php

$test = require __DIR__.'/mysql-environment.php';
require $test['root'].'/vendor/autoload.php';
$app = require $test['root'].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage().PHP_EOL);
    exit(1);
});
use App\Services\Storefront\CheckoutService;
use App\Services\Storefront\PaymentGateway;
use App\Services\Storefront\PaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$fixture = new class
{
    use Tests\Support\StorefrontFixtures;

    public function seed()
    {
        $this->fixtures();

        return [$this->customer, $this->other, $this->product, $this->address];
    }
};
if (DB::table('customers')->exists()) {
    throw new RuntimeException('Use a fresh isolated MySQL test DB; no existing sample data will be overwritten.');
}
[$customer, $other, $product, $address] = $fixture->seed();
$checkout = app(CheckoutService::class);
$stamp = ['created_at' => now(), 'updated_at' => now()];
$results = [];
$assert = function ($condition, $message) {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$newProduct = function (int $stock) use ($product, $stamp) {
    $copy = (array) DB::table('products')->where('product_id', $product)->first();
    unset($copy['product_id']);
    $copy['stock'] = $stock;
    $copy['variant_inventory'] = 1;
    $copy['product_name'] = 'Concurrent test '.Str::uuid();

    $id = DB::table('products')->insertGetId($copy + $stamp, 'product_id');
    DB::table('product_variants')->insert(['product_id' => $id, 'sku' => 'RACE-'.$id, 'stock' => $stock, 'status' => 1] + $stamp);

    return $id;
};
$newCustomer = function () use ($stamp) {
    return DB::table('customers')->insertGetId(['first_name' => 'Concurrent test', 'phone' => '93'.random_int(10000000, 99999999),
        'password' => Illuminate\Support\Facades\Hash::make('IsolatedPassword123!'), 'status' => 1] + $stamp, 'customer_id');
};
$prepare = function ($c, $p, $method = 'cod', $coupon = '') use ($checkout, $stamp) {
    $a = DB::table('delivery_addresses')->insertGetId(['customer_id' => $c, 'phone' => '9000000011', 'address_line1' => 'Concurrent sample lane',
        'city' => 'Test', 'state' => 'kerala (KL)', 'country' => 'India', 'postal_code' => '673001', 'is_default' => true] + $stamp, 'address_id');
    DB::table('carts')->insert(['user_id' => $c, 'product_id' => $p, 'variant_id' => DB::table('product_variants')->where('product_id', $p)->value('variant_id'), 'quantity' => 1, 'price' => 1] + $stamp);

    return $checkout->quote($c, $a, $coupon, $method);
};
putenv('STOREFRONT_RACE_READY=1');
$race = function (array $calls, ?int $heldProduct = null) use ($test, $assert) {
    $barrier = $test['directory'].'/barrier-'.Str::uuid();
    $processes = [];
    if ($heldProduct !== null) {
        DB::beginTransaction();
        DB::table('products')->where('product_id', $heldProduct)->lockForUpdate()->first();
    }
    foreach ($calls as [$mode, $c, $reference, $key]) {
        $proc = proc_open([PHP_BINARY, __DIR__.'/concurrency-worker.php', $barrier, $mode, (string) $c, (string) $reference, $key],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $test['root'], null, ['bypass_shell' => true]);
        $assert(is_resource($proc), 'Could not launch concurrency worker');
        fclose($pipes[0]);
        $processes[] = [$proc, $pipes];
    }
    $deadline = microtime(true) + 30;
    while (count(glob($barrier.'.*.ready')) < count($calls) && microtime(true) < $deadline) {
        usleep(10000);
    }
    $assert(count(glob($barrier.'.*.ready')) === count($calls), 'Workers did not reach the barrier');
    file_put_contents($barrier, 'go');
    if ($heldProduct !== null) {
        $deadline = microtime(true) + 4;
        do {
            $waiting = (int) DB::table('performance_schema.data_lock_waits')->count();
            if ($waiting >= count($calls)) {
                break;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        DB::commit();
        $assert($waiting >= count($calls), 'Both worker transactions did not overlap on database locks');
    }
    $output = [];
    foreach ($processes as [$proc, $pipes]) {
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($proc);
        $assert($status === 0, 'Worker failed: '.$stderr);
        $output[] = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
    }

    return $output;
};

// Last unit of stock, two customers, two independent MySQL transactions.
$p = $newProduct(1);
$q1 = $prepare($customer, $p);
$q2 = $prepare($other, $p);
$raceResult = $race([['place', $customer, $q1['quote_id'], (string) Str::uuid()], ['place', $other, $q2['quote_id'], (string) Str::uuid()]]);
$assert(count(array_filter($raceResult, fn ($r) => $r['ok'])) === 1 && (int) DB::table('products')->where('product_id', $p)->value('stock') === 0, 'Stock oversold or no successful checkout');
$results['last_unit_stock'] = $raceResult;

// Same quote/key submitted simultaneously produces precisely one order/deduction.
$c = $newCustomer();
$p = $newProduct(2);
$q = $prepare($c, $p);
$key = (string) Str::uuid();
$before = DB::table('orders')->count();
$raceResult = $race([['place', $c, $q['quote_id'], $key], ['place', $c, $q['quote_id'], $key]]);
$assert($raceResult[0]['ok'] && $raceResult[1]['ok'] && $raceResult[0]['order_id'] === $raceResult[1]['order_id']
    && DB::table('orders')->count() === $before + 1 && (int) DB::table('products')->where('product_id', $p)->value('stock') === 1, 'Idempotency race failed');
$results['duplicate_order'] = $raceResult;

// Last global coupon use with enough stock for both; only one discount may be committed.
$c1 = $newCustomer();
$c2 = $newCustomer();
$p = $newProduct(2);
$coupon = DB::table('coupons')->insertGetId(['code' => 'RACEONCE', 'type' => 'fixed', 'value' => 10, 'min_order_amount' => 0, 'max_uses' => 1,
    'max_uses_per_user' => 1, 'is_active' => 1] + $stamp);
$q1 = $prepare($c1, $p, 'cod', 'RACEONCE');
$q2 = $prepare($c2, $p, 'cod', 'RACEONCE');
$raceResult = $race([['place', $c1, $q1['quote_id'], (string) Str::uuid()], ['place', $c2, $q2['quote_id'], (string) Str::uuid()]]);
$assert(count(array_filter($raceResult, fn ($r) => $r['ok'])) === 1 && (int) DB::table('coupon_usages')->where('coupon_id', $coupon)->sum('usage_count') === 1, 'Coupon overused');
$results['last_coupon_use'] = $raceResult;

// Callback/webhook-style simultaneous capture reconciliation.
$fake = new Tests\Support\FakeStorefrontGateway;
$app->instance(PaymentGateway::class, $fake);
$c = $newCustomer();
$p = $newProduct(1);
$q = $prepare($c, $p, 'online');
$order = $checkout->place($c, $q['quote_id'], (string) Str::uuid());
app(PaymentService::class)->start($c, $order['order_id']);
$raceResult = $race([['capture', $c, $order['order_id'], ''], ['capture', $c, $order['order_id'], '']]);
$assert($raceResult[0]['ok'] && $raceResult[1]['ok'] && DB::table('storefront_payment_events')->count() === 1
    && DB::table('storefront_checkouts')->where('order_id', $order['order_id'])->value('state') === 'committed', 'Capture reconciliation race failed: '.json_encode($raceResult));
$assert(DB::table('storefront_financial_entries')->where('order_id', $order['order_id'])->where('kind', 'capture')->count() === 1
    && (int) DB::table('storefront_financial_entries')->where('order_id', $order['order_id'])->where('kind', 'capture')->sum('amount_minor') === 10000
    && DB::table('orders')->where('order_id', $order['order_id'])->value('payment_status') === 'paid'
    && (int) DB::table('product_variants')->where('product_id', $p)->value('stock') === 0
    && DB::table('stock_management')->where('product_id', $p)->where('stock_status', 'out_stock')->sum('quantity') == 1, 'Capture financial or inventory state failed');
$captureOrderId = $order['order_id'];
$results['duplicate_capture'] = $raceResult;

// Expiry racing a capture must either keep reserved stock committed or flag refund review.
$c = $newCustomer();
$p = $newProduct(1);
$q = $prepare($c, $p, 'online');
$order = $checkout->place($c, $q['quote_id'], (string) Str::uuid());
app(PaymentService::class)->start($c, $order['order_id']);
DB::table('storefront_checkouts')->where('order_id', $order['order_id'])->update(['expires_at' => now()->subSecond()]);
$raceResult = $race([['capture', $c, $order['order_id'], ''], ['release', $c, $order['order_id'], '']]);
$state = DB::table('storefront_checkouts')->where('order_id', $order['order_id'])->value('state');
$stock = (int) DB::table('products')->where('product_id', $p)->value('stock');
$assert(in_array($state, ['committed', 'refund_required']) && $stock === ($state === 'committed' ? 0 : 1)
    && DB::table('orders')->where('order_id', $order['order_id'])->value('payment_status') === 'paid', 'Expiry/capture inventory invariant failed');
$assert((int) DB::table('product_variants')->where('product_id', $p)->value('stock') === $stock
    && DB::table('storefront_financial_entries')->where('order_id', $order['order_id'])->where('kind', 'capture')->count() === 1
    && (int) DB::table('storefront_financial_entries')->where('order_id', $order['order_id'])->where('kind', 'capture')->sum('amount_minor') === 10000
    && DB::table('stock_management')->where('product_id', $p)->where('stock_status', 'in_stock')->count() === ($state === 'refund_required' ? 1 : 0), 'Expiry/capture movement or financial state failed');
$results['expiry_vs_capture'] = ['workers' => $raceResult, 'state' => $state, 'stock' => $stock];
// Two repeated admin confirmations cannot create or deduct two replacement orders.
$c = $newCustomer();
$p = $newProduct(3);
$q = $prepare($c, $p, 'cod');
$order = $checkout->place($c, $q['quote_id'], (string) Str::uuid());
DB::table('orders')->where('order_id', $order['order_id'])->update(['status' => 'delivered', 'payment_status' => 'paid']);
DB::table('order_status_logs')->insert(['order_id' => $order['order_id'], 'status' => 'delivered', 'changed_at' => now()] + $stamp);
$returnId = app(App\Services\Storefront\ReturnService::class)->request($c, ['order_id' => $order['order_id'], 'items' => [['product_id' => $p, 'quantity' => 1]],
    'return_type' => 'replacement', 'return_reason' => 'Sample replacement test', 'product_condition' => 'damaged', 'request_key' => (string) Str::uuid()]);
foreach (['accepted', 'picked_up', 'collected'] as $status) {
    app(App\Services\Storefront\ReturnService::class)->transition($returnId, $status);
}
$before = DB::table('orders')->count();
$raceResult = $race([['replace', $c, $returnId, ''], ['replace', $c, $returnId, '']]);
$assert($raceResult[0]['ok'] && $raceResult[1]['ok'] && $raceResult[0]['order_id'] === $raceResult[1]['order_id']
    && DB::table('orders')->count() === $before + 1 && (int) DB::table('products')->where('product_id', $p)->value('stock') === 1, 'Replacement idempotency race failed');
$assert((int) DB::table('product_variants')->where('product_id', $p)->value('stock') === 1
    && DB::table('stock_management')->where('product_id', $p)->where('stock_status', 'out_stock')->sum('quantity') == 2
    && DB::table('sales_returns')->where('return_id', $returnId)->value('status') === 'replaced'
    && DB::table('orders')->where('order_id', $raceResult[0]['order_id'])->value('payment_status') === 'not_required'
    && DB::table('storefront_financial_entries')->where('order_id', $raceResult[0]['order_id'])->count() === 0, 'Replacement movement or financial state failed');
$results['duplicate_replacement'] = $raceResult;
// Concurrent idempotent stock adjustments must record and apply the key once.
$p = $newProduct(1);
$v = DB::table('product_variants')->where('product_id', $p)->value('variant_id');
$adjustment = json_encode(['variant' => $v, 'delta' => 2, 'key' => 'race-adjust:'.Str::uuid()]);
$r = $race([['adjust', 0, $p, $adjustment], ['adjust', 0, $p, $adjustment]]);
$assert($r[0]['ok'] && $r[1]['ok'] && (int) DB::table('product_variants')->where('variant_id', $v)->value('stock') === 3, 'Duplicate variant adjustment was applied more than once');
$results['duplicate_adjustment'] = $r;

// Separate variants share a parent aggregate, and their updates must both survive.
Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => 'ClothingMasterSeeder', '--force' => true]);
$size = DB::table('sizes')->where('code', 'S')->value('size_id');
$v2 = DB::table('product_variants')->insertGetId(['product_id' => $p, 'size_id' => $size, 'sku' => 'RACE-SECOND-'.$p, 'stock' => 0, 'status' => 1] + $stamp, 'variant_id');
$r = $race([['adjust', 0, $p, json_encode(['variant' => $v, 'delta' => 1, 'key' => 'race-a:'.Str::uuid()])],
    ['adjust', 0, $p, json_encode(['variant' => $v2, 'delta' => 2, 'key' => 'race-b:'.Str::uuid()])]]);
$assert($r[0]['ok'] && $r[1]['ok'] && (int) DB::table('product_variants')->where('variant_id', $v)->value('stock') === 4
    && (int) DB::table('product_variants')->where('variant_id', $v2)->value('stock') === 2
    && (int) DB::table('products')->where('product_id', $p)->value('stock') === 6, 'Concurrent sibling adjustments lost stock');
$results['sibling_adjustments'] = $r;

// Hold the parent until both independent transactions are visibly waiting in MySQL.
foreach ([-1, 1] as $delta) {
    $p = $newProduct(1);
    $v = DB::table('product_variants')->where('product_id', $p)->value('variant_id');
    $c = $newCustomer();
    $q = $prepare($c, $p, 'online');
    $key = 'cross-adjust:'.Str::uuid();
    $r = $race([['place', $c, $q['quote_id'], (string) Str::uuid()],
        ['adjust', 0, $p, json_encode(['variant' => $v, 'delta' => $delta, 'key' => $key])]], $p);
    $sold = (int) $r[0]['ok'];
    $adjusted = (int) $r[1]['ok'];
    $expected = 1 - $sold + $delta * $adjusted;
    $assert($expected >= 0 && (int) DB::table('product_variants')->where('variant_id', $v)->value('stock') === $expected
        && (int) DB::table('products')->where('product_id', $p)->value('stock') === $expected, 'Checkout versus adjustment stock invariant failed');
    $assert(DB::table('stock_management')->where('event_key', $key)->count() === $adjusted, 'Duplicate adjustment movement');
    $assert(DB::table('order_items')->where('product_id', $p)->count() === $sold, 'Checkout rollback or duplicate order failed');
    $results[$delta < 0 ? 'checkout_vs_deduction' : 'checkout_vs_addition'] = $r;
}

$p = $newProduct(1);
$v = DB::table('product_variants')->where('product_id', $p)->value('variant_id');
$v2 = DB::table('product_variants')->insertGetId(['product_id' => $p, 'size_id' => $size, 'sku' => 'RACE-CHECKOUT-SECOND-'.$p, 'stock' => 1, 'status' => 1] + $stamp, 'variant_id');
DB::table('products')->where('product_id', $p)->update(['stock' => 2]);
$c1 = $newCustomer();
$c2 = $newCustomer();
$q1 = $prepare($c1, $p, 'online');
$a = DB::table('delivery_addresses')->insertGetId(['customer_id' => $c2, 'phone' => '9000000011', 'address_line1' => 'Sibling lane', 'city' => 'Test', 'state' => 'kerala (KL)', 'country' => 'India', 'postal_code' => '673001', 'is_default' => 1] + $stamp, 'address_id');
DB::table('carts')->insert(['user_id' => $c2, 'product_id' => $p, 'variant_id' => $v2, 'quantity' => 1, 'price' => 1] + $stamp);
$q2 = $checkout->quote($c2, $a, '', 'online');
$r = $race([['place', $c1, $q1['quote_id'], (string) Str::uuid()], ['place', $c2, $q2['quote_id'], (string) Str::uuid()]], $p);
$assert($r[0]['ok'] && $r[1]['ok'] && (int) DB::table('products')->where('product_id', $p)->value('stock') === 0
    && (int) DB::table('product_variants')->where('product_id', $p)->sum('stock') === 0
    && DB::table('order_items')->where('product_id', $p)->distinct()->count('variant_id') === 2, 'Sibling checkout invariant failed');
$results['sibling_checkouts'] = $r;

foreach (['metadata', 'product_status', 'variant_status'] as $case) {
    $p = $newProduct(2);
    $v = DB::table('product_variants')->where('product_id', $p)->first();
    $c = $newCustomer();
    $q = $prepare($c, $p, 'online');
    $data = $case === 'metadata' ? ['product_name' => 'Concurrent metadata'] : ['variants' => [['variant_id' => $v->variant_id, 'sku' => $v->sku, 'colour_id' => null, 'size_id' => null, 'status' => false]]];
    $mode = $case === 'product_status' ? 'deactivate-product' : 'edit-product';
    $r = $race([['place', $c, $q['quote_id'], (string) Str::uuid()], [$mode, 0, $p, json_encode($data)]], $p);
    $sold = (int) $r[0]['ok'];
    $assert((int) DB::table('products')->where('product_id', $p)->value('stock') === 2 - $sold
        && (int) DB::table('product_variants')->where('variant_id', $v->variant_id)->value('stock') === 2 - $sold
        && DB::table('order_items')->where('product_id', $p)->count() === $sold, 'Metadata/status race violated inventory');
    if ($case === 'variant_status' && $sold) {
        $assert((int) DB::table('product_variants')->where('variant_id', $v->variant_id)->value('status') === 1, 'Outstanding order variant was deactivated');
    }
    $results[$case.'_vs_checkout'] = $r;
}

$p = $newProduct(2);
$v = DB::table('product_variants')->where('product_id', $p)->value('variant_id');
$r = $race([['aggregate', 0, $p, ''], ['adjust', 0, $p, json_encode(['variant' => $v, 'delta' => 2, 'key' => 'aggregate-race:'.Str::uuid()])]], $p);
$assert($r[0]['ok'] && $r[1]['ok'] && (int) DB::table('products')->where('product_id', $p)->value('stock') === 4, 'Aggregate versus adjustment failed');
$results['aggregate_vs_adjustment'] = $r;
$r = $race([['aggregate', 0, $p, ''], ['aggregate', 0, $p, '']], $p);
$assert($r[0]['ok'] && $r[1]['ok'] && (int) DB::table('products')->where('product_id', $p)->value('stock') === 4, 'Concurrent aggregate synchronization failed');
$results['concurrent_aggregates'] = $r;

$p = $newProduct(2);
$v = DB::table('product_variants')->where('product_id', $p)->value('variant_id');
$key = 'conflict-adjust:'.Str::uuid();
$r = $race([['adjust', 0, $p, json_encode(['variant' => $v, 'delta' => 1, 'key' => $key])],
    ['adjust', 0, $p, json_encode(['variant' => $v, 'delta' => 2, 'key' => $key])]], $p);
$assert((int) $r[0]['ok'] + (int) $r[1]['ok'] === 1
    && (int) DB::table('products')->where('product_id', $p)->value('stock') === ($r[0]['ok'] ? 3 : 4)
    && DB::table('stock_management')->where('event_key', $key)->count() === 1, 'Conflicting adjustment retry must be rejected');
$results['conflicting_adjustments'] = $r;

// Release one reservation while another customer reserves the same variant.
$p = $newProduct(2);
$v = DB::table('product_variants')->where('product_id', $p)->value('variant_id');
$c1 = $newCustomer();
$c2 = $newCustomer();
$q1 = $prepare($c1, $p, 'online');
$order = $checkout->place($c1, $q1['quote_id'], (string) Str::uuid());
DB::table('storefront_checkouts')->where('order_id', $order['order_id'])->update(['expires_at' => now()->subMinute()]);
$q2 = $prepare($c2, $p, 'online');
$r = $race([['release', $c1, $order['order_id'], ''], ['place', $c2, $q2['quote_id'], (string) Str::uuid()]], $p);
$assert($r[0]['ok'] && $r[1]['ok'] && (int) DB::table('product_variants')->where('variant_id', $v)->value('stock') === 1
    && (int) DB::table('products')->where('product_id', $p)->value('stock') === 1
    && DB::table('storefront_checkouts')->where('order_id', $order['order_id'])->value('state') === 'released'
    && DB::table('storefront_checkouts')->where('order_id', $r[1]['order_id'])->value('state') === 'reserved', 'Release versus checkout invariant failed');
$results['release_vs_checkout'] = $r;

$makeReturn = function ($customer, $product) use ($checkout, $prepare, $stamp) {
    $q = $prepare($customer, $product, 'cod');
    $order = $checkout->place($customer, $q['quote_id'], (string) Str::uuid());
    DB::table('orders')->where('order_id', $order['order_id'])->update(['status' => 'delivered', 'payment_status' => 'paid']);
    DB::table('order_status_logs')->insert(['order_id' => $order['order_id'], 'status' => 'delivered', 'changed_at' => now()] + $stamp);
    $id = app(App\Services\Storefront\ReturnService::class)->request($customer, ['order_id' => $order['order_id'], 'items' => [['product_id' => $product, 'quantity' => 1]],
        'return_type' => 'replacement', 'return_reason' => 'Sample replacement test', 'product_condition' => 'damaged', 'request_key' => (string) Str::uuid()]);
    foreach (['accepted', 'picked_up', 'collected'] as $status) {
        app(App\Services\Storefront\ReturnService::class)->transition($id, $status);
    }

    return $id;
};
$p = $newProduct(3);
$v = DB::table('product_variants')->where('product_id', $p)->value('variant_id');
$c1 = $newCustomer();
$c2 = $newCustomer();
$return = $makeReturn($c1, $p);
$q = $prepare($c2, $p, 'online');
$order = $checkout->place($c2, $q['quote_id'], (string) Str::uuid());
DB::table('storefront_checkouts')->where('order_id', $order['order_id'])->update(['expires_at' => now()->subMinute()]);
$r = $race([['release', $c2, $order['order_id'], ''], ['replace', $c1, $return, '']], $p);
$assert($r[0]['ok'] && $r[1]['ok'] && (int) DB::table('product_variants')->where('variant_id', $v)->value('stock') === 1
    && (int) DB::table('products')->where('product_id', $p)->value('stock') === 1
    && DB::table('sales_returns')->where('return_id', $return)->value('reissued_order_id') == $r[1]['order_id']
    && DB::table('storefront_checkouts')->where('order_id', $order['order_id'])->value('state') === 'released', 'Release versus replacement invariant failed');
$results['release_vs_replacement'] = $r;

$p = $newProduct(3);
$v = DB::table('product_variants')->where('product_id', $p)->value('variant_id');
$c1 = $newCustomer();
$c2 = $newCustomer();
$return1 = $makeReturn($c1, $p);
$return2 = $makeReturn($c2, $p);
$r = $race([['replace', $c1, $return1, ''], ['replace', $c2, $return2, '']], $p);
$assert((int) $r[0]['ok'] + (int) $r[1]['ok'] === 1 && (int) DB::table('product_variants')->where('variant_id', $v)->value('stock') === 0
    && (int) DB::table('products')->where('product_id', $p)->value('stock') === 0
    && DB::table('sales_returns')->whereIn('return_id', [$return1, $return2])->whereNotNull('reissued_order_id')->count() === 1, 'Competing replacements violated stock or rollback');
$results['competing_replacements'] = $r;

$p = $newProduct(3);
$v = DB::table('product_variants')->where('product_id', $p)->value('variant_id');
$v2 = DB::table('product_variants')->insertGetId(['product_id' => $p, 'size_id' => $size, 'sku' => 'SNAPSHOT-SECOND-'.$p, 'stock' => 2, 'status' => 1] + $stamp, 'variant_id');
DB::table('products')->where('product_id', $p)->update(['stock' => 5]);
// A transaction starts a repeatable-read snapshot before a sibling changes.
$barrier = $test['directory'].'/snapshot-'.Str::uuid();
$payload = json_encode(['variant' => $v, 'delta' => 1, 'key' => 'snapshot-a:'.Str::uuid()]);
$proc = proc_open([PHP_BINARY, __DIR__.'/concurrency-worker.php', $barrier, 'snapshot-adjust', '0', (string) $p, $payload],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $test['root'], null, ['bypass_shell' => true]);
$assert(is_resource($proc), 'Could not launch snapshot worker');
fclose($pipes[0]);
$deadline = microtime(true) + 30;
while (count(glob($barrier.'.*.ready')) < 1 && microtime(true) < $deadline) {
    usleep(10000);
}
$assert(count(glob($barrier.'.*.ready')) === 1, 'Snapshot worker did not start');
file_put_contents($barrier, 'go');
while (! is_file($barrier.'.snapshot') && microtime(true) < $deadline) {
    usleep(10000);
}
$assert(is_file($barrier.'.snapshot'), 'Snapshot worker did not establish its transaction');
app(App\Services\Catalogue\ProductInventoryService::class)->move($p, $v2, 2, 'snapshot-b:'.Str::uuid(), 'Snapshot sibling adjustment');
file_put_contents($barrier.'.continue', 'go');
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$assert(proc_close($proc) === 0, 'Snapshot worker failed: '.$stderr);
$assert(json_decode($stdout, true, flags: JSON_THROW_ON_ERROR)['ok'], 'Snapshot adjustment failed');
$assert((int) DB::table('products')->where('product_id', $p)->value('stock') === 8, 'Stale snapshot corrupted aggregate');
$results['snapshot_sibling_adjustments'] = 'passed';

// An idempotent retry in an old snapshot must observe the already committed key.
$p = $newProduct(1);
$v = DB::table('product_variants')->where('product_id', $p)->value('variant_id');
$barrier = $test['directory'].'/snapshot-key-'.Str::uuid();
$key = 'snapshot-retry:'.Str::uuid();
$payload = json_encode(['variant' => $v, 'delta' => 1, 'key' => $key]);
$proc = proc_open([PHP_BINARY, __DIR__.'/concurrency-worker.php', $barrier, 'snapshot-adjust', '0', (string) $p, $payload],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $test['root'], null, ['bypass_shell' => true]);
$assert(is_resource($proc), 'Could not launch snapshot retry worker');
fclose($pipes[0]);
$deadline = microtime(true) + 30;
while (count(glob($barrier.'.*.ready')) < 1 && microtime(true) < $deadline) {
    usleep(10000);
}
$assert(count(glob($barrier.'.*.ready')) === 1, 'Snapshot retry worker did not start');
file_put_contents($barrier, 'go');
while (! is_file($barrier.'.snapshot') && microtime(true) < $deadline) {
    usleep(10000);
}
$assert(is_file($barrier.'.snapshot'), 'Snapshot retry did not start transaction');
app(App\Services\Catalogue\ProductInventoryService::class)->move($p, $v, 1, $key, 'Snapshot retry');
file_put_contents($barrier.'.continue', 'go');
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$assert(proc_close($proc) === 0 && json_decode($stdout, true, flags: JSON_THROW_ON_ERROR)['ok'], 'Snapshot retry failed: '.$stderr);
$assert(DB::table('stock_management')->where('event_key', $key)->count() === 1
    && (int) DB::table('products')->where('product_id', $p)->value('stock') === 2, 'Snapshot retry duplicated movement');
$results['snapshot_idempotent_retry'] = 'passed';

// Insert the same two products and two variants in opposite cart order.
$multiProducts = [$newProduct(2), $newProduct(2)];
$multiVariants = [];
foreach ($multiProducts as $id) {
    $first = DB::table('product_variants')->where('product_id', $id)->value('variant_id');
    $second = DB::table('product_variants')->insertGetId(['product_id' => $id, 'size_id' => $size, 'sku' => 'MULTI-'.$id, 'stock' => 2, 'status' => 1] + $stamp, 'variant_id');
    DB::table('products')->where('product_id', $id)->update(['stock' => 4]);
    $multiVariants[$id] = [$first, $second];
}
$multiQuote = function (int $c, array $products, array $variants) use ($checkout, $stamp) {
    $address = DB::table('delivery_addresses')->insertGetId(['customer_id' => $c, 'phone' => '9000000011', 'address_line1' => 'Multi race', 'city' => 'Test', 'state' => 'kerala (KL)', 'country' => 'India', 'postal_code' => '673001', 'is_default' => 1] + $stamp, 'address_id');
    foreach ($products as $p) {
        foreach ($variants[$p] as $v) {
            DB::table('carts')->insert(['user_id' => $c, 'product_id' => $p, 'variant_id' => $v, 'quantity' => 1, 'price' => 1] + $stamp);
        }
    }

    return $checkout->quote($c, $address, '', 'online');
};
$c1 = $newCustomer();
$c2 = $newCustomer();
$q1 = $multiQuote($c1, $multiProducts, $multiVariants);
$q2 = $multiQuote($c2, array_reverse($multiProducts), $multiVariants);
$r = $race([['place', $c1, $q1['quote_id'], (string) Str::uuid()], ['place', $c2, $q2['quote_id'], (string) Str::uuid()]], $multiProducts[0]);
$assert($r[0]['ok'] && $r[1]['ok'], 'Opposite-order multi-product checkouts failed');
foreach ($multiProducts as $id) {
    $assert((int) DB::table('products')->where('product_id', $id)->value('stock') === 0
        && DB::table('product_variants')->where('product_id', $id)->where('stock', '!=', 0)->count() === 0
        && DB::table('stock_management')->where('product_id', $id)->where('stock_status', 'out_stock')->sum('quantity') == 4
        && DB::table('stock_management')->where('product_id', $id)->where('stock_status', 'out_stock')->count() === 4, 'Multi-product reservation stock or movements failed');
}
foreach ($r as $row) {
    $assert(DB::table('storefront_checkouts')->where('order_id', $row['order_id'])->value('state') === 'reserved'
        && DB::table('orders')->where('order_id', $row['order_id'])->value('payment_status') === 'unpaid'
        && DB::table('order_items')->where('order_id', $row['order_id'])->count() === 4
        && DB::table('storefront_financial_entries')->where('order_id', $row['order_id'])->count() === 0, 'Multi-product order or financial state failed');
}
$results['opposite_order_multi_checkout'] = $r;

$multiProducts = [$newProduct(2), $newProduct(2)];
$multiVariants = [];
foreach ($multiProducts as $id) {
    $multiVariants[$id] = [DB::table('product_variants')->where('product_id', $id)->value('variant_id')];
}
$c1 = $newCustomer();
$c2 = $newCustomer();
$q1 = $multiQuote($c1, $multiProducts, $multiVariants);
$order = $checkout->place($c1, $q1['quote_id'], (string) Str::uuid());
DB::table('storefront_checkouts')->where('order_id', $order['order_id'])->update(['expires_at' => now()->subMinute()]);
$q2 = $multiQuote($c2, array_reverse($multiProducts), $multiVariants);
$r = $race([['release', $c1, $order['order_id'], ''], ['place', $c2, $q2['quote_id'], (string) Str::uuid()]], $multiProducts[0]);
$assert($r[0]['ok'] && $r[1]['ok'] && DB::table('storefront_checkouts')->where('order_id', $order['order_id'])->value('state') === 'released'
    && DB::table('storefront_checkouts')->where('order_id', $r[1]['order_id'])->value('state') === 'reserved', 'Multi-product release state failed');
foreach ($multiProducts as $id) {
    $assert((int) DB::table('products')->where('product_id', $id)->value('stock') === 1
        && (int) DB::table('product_variants')->where('product_id', $id)->sum('stock') === 1
        && DB::table('stock_management')->where('product_id', $id)->where('stock_status', 'out_stock')->sum('quantity') == 2
        && DB::table('stock_management')->where('product_id', $id)->where('stock_status', 'in_stock')->sum('quantity') == 1, 'Multi-product release movement failed');
}
$results['multi_release_vs_checkout'] = $r;
$r = $race([['aggregate-multi', 0, 0, json_encode($multiProducts)], ['aggregate-multi', 0, 0, json_encode(array_reverse($multiProducts))]], $multiProducts[0]);
$assert($r[0]['ok'] && $r[1]['ok'], 'Multi-product aggregate contention failed');
foreach ($multiProducts as $id) {
    $assert((int) DB::table('products')->where('product_id', $id)->value('stock') === 1, 'Multi-product aggregate was lost');
}
$results['multi_aggregate'] = $r;

// Hold a product lock longer than a worker's bounded wait; its preceding write must roll back.
$p = $newProduct(1);
$c = $newCustomer();
$barrier = $test['directory'].'/timeout-'.Str::uuid();
DB::beginTransaction();
DB::table('products')->where('product_id', $p)->lockForUpdate()->first();
$proc = proc_open([PHP_BINARY, __DIR__.'/concurrency-worker.php', $barrier, 'timeout-rollback', (string) $c, (string) $p, ''], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $test['root'], null, ['bypass_shell' => true]);
$assert(is_resource($proc), 'Timeout worker failed to start');
fclose($pipes[0]);
$deadline = microtime(true) + 30;
while (count(glob($barrier.'.*.ready')) < 1 && microtime(true) < $deadline) {
    usleep(10000);
}
$assert(count(glob($barrier.'.*.ready')) === 1, 'Timeout worker not ready');
file_put_contents($barrier, 'go');
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exit = proc_close($proc);
DB::commit();
$result = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
$assert($exit === 0 && $result['timed_out'] === true && DB::table('customers')->where('customer_id', $c)->value('first_name') === 'Concurrent test'
    && (int) DB::table('products')->where('product_id', $p)->value('stock') === 1
    && DB::table('stock_management')->where('product_id', $p)->count() === 0, 'Lock timeout did not roll back all writes: '.$stderr);
$results['lock_timeout_rollback'] = $result;

// Competing legacy refund submissions must not double-restock an unmigrated product.
$copy = (array) DB::table('products')->where('product_id', $product)->first();
unset($copy['product_id']);
$copy['product_name'] = 'Legacy return '.Str::uuid();
$copy['stock'] = 3;
$legacyProduct = DB::table('products')->insertGetId($copy, 'product_id');
$legacyCustomer = $newCustomer();
if (! DB::table('users')->where('id', 1)->exists()) {
    DB::table('users')->insert(['id' => 1, 'name' => 'Test admin', 'email' => 'legacy-admin@example.invalid', 'password' => 'not-a-real-password'] + $stamp);
}
$legacyOrder = DB::table('orders')->insertGetId(['customer_id' => $legacyCustomer, 'total_amount' => 100, 'status' => 'delivered', 'payment_status' => 'paid'] + $stamp, 'order_id');
$legacyItem = DB::table('order_items')->insertGetId(['order_id' => $legacyOrder, 'product_id' => $legacyProduct, 'quantity' => 1, 'price' => 100, 'total' => 100] + $stamp, 'order_item_id');
$legacyReturn = DB::table('sales_returns')->insertGetId(['order_id' => $legacyOrder, 'customer_id' => $legacyCustomer, 'return_date' => now(), 'status' => 'collected', 'return_type' => 'refund'] + $stamp, 'return_id');
DB::table('sales_return_items')->insert(['sales_return_id' => $legacyReturn, 'product_id' => $legacyProduct, 'order_item_id' => $legacyItem, 'quantity' => 1, 'price' => 100, 'subtotal' => 100] + $stamp);
$r = $race([['legacy-refund', 0, $legacyReturn, ''], ['legacy-refund', 0, $legacyReturn, '']], $legacyProduct);
$statuses = [$r[0]['http_status'], $r[1]['http_status']];
sort($statuses);
$assert($statuses === [200, 409] && (int) DB::table('products')->where('product_id', $legacyProduct)->value('stock') === 4
    && DB::table('stock_management')->where('product_id', $legacyProduct)->where('stock_status', 'refunded')->count() === 1
    && DB::table('sales_returns')->where('return_id', $legacyReturn)->value('status') === 'refunded'
    && DB::table('storefront_financial_entries')->where('order_id', $legacyOrder)->count() === 0, 'Concurrent legacy returns double-restocked or partially committed');
$results['duplicate_legacy_refund'] = $r;

// A separate legacy refund and a checkout serialize on the same product row.
$legacyOrder2 = DB::table('orders')->insertGetId(['customer_id' => $legacyCustomer, 'total_amount' => 100, 'status' => 'delivered', 'payment_status' => 'paid'] + $stamp, 'order_id');
$legacyItem2 = DB::table('order_items')->insertGetId(['order_id' => $legacyOrder2, 'product_id' => $legacyProduct, 'quantity' => 1, 'price' => 100, 'total' => 100] + $stamp, 'order_item_id');
$legacyReturn2 = DB::table('sales_returns')->insertGetId(['order_id' => $legacyOrder2, 'customer_id' => $legacyCustomer, 'return_date' => now(), 'status' => 'collected', 'return_type' => 'refund'] + $stamp, 'return_id');
DB::table('sales_return_items')->insert(['sales_return_id' => $legacyReturn2, 'product_id' => $legacyProduct, 'order_item_id' => $legacyItem2, 'quantity' => 1, 'price' => 100, 'subtotal' => 100] + $stamp);
$buyer = $newCustomer();
$quote = $prepare($buyer, $legacyProduct, 'online');
$r = $race([['legacy-refund', 0, $legacyReturn2, ''], ['place', $buyer, $quote['quote_id'], (string) Str::uuid()]], $legacyProduct);
$assert($r[0]['http_status'] === 200 && $r[1]['ok'] && (int) DB::table('products')->where('product_id', $legacyProduct)->value('stock') === 4
    && DB::table('sales_returns')->where('return_id', $legacyReturn2)->value('status') === 'refunded'
    && DB::table('storefront_checkouts')->where('order_id', $r[1]['order_id'])->value('state') === 'reserved'
    && DB::table('stock_management')->where('product_id', $legacyProduct)->where('stock_status', 'refunded')->count() === 2, 'Legacy refund versus checkout lost an update');
$results['legacy_refund_vs_checkout'] = $r;

// A blocked legacy replacement cannot alter a concurrent checkout of the final unit.
DB::table('products')->where('product_id', $legacyProduct)->update(['stock' => 1]);
$legacyOrder3 = DB::table('orders')->insertGetId(['customer_id' => $legacyCustomer, 'total_amount' => 100, 'status' => 'delivered', 'payment_status' => 'paid'] + $stamp, 'order_id');
$legacyItem3 = DB::table('order_items')->insertGetId(['order_id' => $legacyOrder3, 'product_id' => $legacyProduct, 'quantity' => 1, 'price' => 100, 'total' => 100] + $stamp, 'order_item_id');
$legacyReturn3 = DB::table('sales_returns')->insertGetId(['order_id' => $legacyOrder3, 'customer_id' => $legacyCustomer, 'return_date' => now(), 'status' => 'collected', 'return_type' => 'replacement'] + $stamp, 'return_id');
DB::table('sales_return_items')->insert(['sales_return_id' => $legacyReturn3, 'product_id' => $legacyProduct, 'order_item_id' => $legacyItem3, 'quantity' => 1, 'price' => 100, 'subtotal' => 100] + $stamp);
$buyer = $newCustomer();
$quote = $prepare($buyer, $legacyProduct, 'online');
$r = $race([['legacy-replacement', 0, $legacyReturn3, ''], ['place', $buyer, $quote['quote_id'], (string) Str::uuid()]], $legacyProduct);
$legacyReturnRow = DB::table('sales_returns')->where('return_id', $legacyReturn3)->first();
$assert($r[0]['http_status'] === 409 && $r[1]['ok'] && (int) DB::table('products')->where('product_id', $legacyProduct)->value('stock') === 0
    && $legacyReturnRow->status === 'collected' && $legacyReturnRow->reissued_order_id === null
    && DB::table('stock_management')->where('event_key', 'legacy-replacement:'.$legacyReturn3.':'.DB::table('sales_return_items')->where('sales_return_id', $legacyReturn3)->value('return_item_id'))->count() === 0, 'Blocked legacy replacement changed stock or return state');
$results['legacy_replacement_vs_checkout'] = $r;

$drift = DB::table('products as p')->where('p.variant_inventory', 1)
    ->whereRaw('p.stock != (SELECT COALESCE(SUM(v.stock),0) FROM product_variants v WHERE v.product_id = p.product_id)')->count();
$assert($drift === 0, 'Variant and parent stock diverged');
$assert(DB::table('order_items')->whereNotNull('variant_id')->count() > 0, 'No variant orders were created');
$assert(DB::table('product_variants')->where('stock', '<', 0)->count() === 0, 'Negative variant stock');
$assert(DB::table('storefront_financial_entries')->select('reference')->groupBy('reference')->havingRaw('COUNT(*) > 1')->get()->isEmpty(), 'Duplicate financial reference');
foreach (DB::table('storefront_checkouts')->get() as $record) {
    $orderRow = DB::table('orders')->where('order_id', $record->order_id)->first();
    $breakdown = json_decode($record->breakdown, true, flags: JSON_THROW_ON_ERROR);
    foreach ($breakdown['items'] as $line) {
        $identity = $line['variant_id'] ?? 'p'.$line['product_id'];
        $prefix = $orderRow->payment_method === 'replacement' ? 'replacement:' : 'reserve:';
        $movement = DB::table('stock_management')->where('event_key', $prefix.$record->order_id.':'.$identity)->first();
        $assert($movement && (int) $movement->quantity === (int) $line['quantity'] && $movement->stock_status === 'out_stock', 'Missing or incorrect order inventory movement');
        $release = DB::table('stock_management')->where('event_key', 'release:'.$record->order_id.':'.$identity)->first();
        $released = in_array($record->state, ['released', 'refund_required'], true);
        $assert($released ? ($release && (int) $release->quantity === (int) $line['quantity'] && $release->stock_status === 'in_stock') : ! $release, 'Release movement and checkout state disagree');
    }
    if ($record->state === 'reserved') {
        $assert($orderRow->payment_status !== 'paid' && $orderRow->status === 'ordered', 'Reserved order has inconsistent status');
    }
    if ($record->state === 'released') {
        $assert($orderRow->status === 'rejected' && in_array($orderRow->payment_status, ['expired', 'cancelled']), 'Released order has inconsistent status');
    }
    if ($orderRow->payment_method === 'replacement') {
        $assert($record->state === 'committed' && $orderRow->status === 'reissued' && $orderRow->payment_status === 'not_required'
            && DB::table('storefront_financial_entries')->where('order_id', $record->order_id)->count() === 0, 'Replacement order has inconsistent financial or checkout state');
    }
}
file_put_contents($test['directory'].'/mysql-variant-concurrency-results-'.$databaseName.'.json', json_encode($results, JSON_PRETTY_PRINT));
echo 'PASS: '.count($results).' isolated variant MySQL races; parent stock matches variants.', PHP_EOL;
