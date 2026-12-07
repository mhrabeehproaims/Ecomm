<?php

$test = require __DIR__.'/mysql-environment.php';
require $test['root'].'/vendor/autoload.php';
$app = require $test['root'].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;

DB::statement('SET SESSION innodb_lock_wait_timeout=5');
[$script, $barrier, $mode, $customer, $reference, $key] = $argv;
if (getenv('STOREFRONT_RACE_READY')) {
    file_put_contents($barrier.'.'.getmypid().'.ready', 'ready');
}
$deadline = microtime(true) + 10;
while (! is_file($barrier) && microtime(true) < $deadline) {
    usleep(10000);
}
if (! is_file($barrier)) {
    throw new RuntimeException('Concurrency barrier timed out.');
}
try {
    $service = app(App\Services\Storefront\CheckoutService::class);
    if ($mode === 'snapshot-adjust') {
        $data = json_decode($key, true, flags: JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($barrier, $reference, $data) {
            DB::table('product_variants')->where('product_id', $reference)->get();
            file_put_contents($barrier.'.snapshot', 'ready');
            $deadline = microtime(true) + 15;
            while (! is_file($barrier.'.continue') && microtime(true) < $deadline) {
                usleep(10000);
            }
            if (! is_file($barrier.'.continue')) {
                throw new RuntimeException('Snapshot synchronization timed out.');
            }
            app(App\Services\Catalogue\ProductInventoryService::class)->move((int) $reference, (int) $data['variant'], (int) $data['delta'], $data['key'], 'Snapshot race adjustment');
        }, 5);
        $result = [];
    } elseif ($mode === 'timeout-rollback') {
        DB::statement('SET SESSION innodb_lock_wait_timeout=2');
        try {
            DB::transaction(function () use ($customer, $reference) {
                DB::table('customers')->where('customer_id', $customer)->update(['first_name' => 'Must roll back']);
                DB::table('products')->where('product_id', $reference)->lockForUpdate()->first();
            });
            $result = ['timed_out' => false];
        } catch (Illuminate\Database\QueryException $e) {
            if (($e->errorInfo[1] ?? null) !== 1205) {
                throw $e;
            }
            $result = ['timed_out' => true];
        }
    } elseif ($mode === 'legacy-refund' || $mode === 'legacy-replacement') {
        $request = Illuminate\Http\Request::create('/update-return-status/'.$reference, 'PUT', ['status' => $mode === 'legacy-refund' ? 'refunded' : 'replaced']);
        $response = app(App\Http\Controllers\SalesReturnController::class)->update_status((int) $reference, $request);
        $result = ['http_status' => $response->getStatusCode()];
    } elseif ($mode === 'aggregate-multi') {
        $ids = json_decode($key, true, flags: JSON_THROW_ON_ERROR);
        sort($ids, SORT_NUMERIC);
        DB::transaction(function () use ($ids) {
            foreach ($ids as $id) {
                app(App\Services\Catalogue\ProductInventoryService::class)->aggregate((int) $id);
            }
        }, 5);
        $result = [];
    } elseif ($mode === 'aggregate') {
        app(App\Services\Catalogue\ProductInventoryService::class)->aggregate((int) $reference);
        $result = [];
    } elseif ($mode === 'deactivate-product') {
        app(App\Http\Controllers\ProductController::class)->destroy(App\Models\Product::findOrFail($reference));
        $result = [];
    } elseif ($mode === 'edit-product') {
        $data = json_decode($key, true, flags: JSON_THROW_ON_ERROR);
        $request = new class($data) extends Illuminate\Foundation\Http\FormRequest
        {
            public function __construct(private array $fixture)
            {
                parent::__construct();
            }

            public function validated($key = null, $default = null)
            {
                return data_get($this->fixture, $key, $default);
            }
        };
        app(App\Services\Catalogue\ProductService::class)->save($request, App\Models\Product::findOrFail($reference));
        $result = [];
    } elseif ($mode === 'adjust') {
        $data = json_decode($key, true, flags: JSON_THROW_ON_ERROR);
        app(App\Services\Catalogue\ProductInventoryService::class)->move((int) $reference, (int) $data['variant'], (int) $data['delta'], $data['key'], 'Isolated race adjustment');
        $result = [];
    } elseif ($mode === 'place') {
        $result = $service->place((int) $customer, $reference, $key);
    } elseif ($mode === 'release') {
        $service->release((int) $customer, (int) $reference, true);
        $result = ['released' => true];
    } elseif ($mode === 'replace') {
        app(App\Services\Storefront\ReturnService::class)->transition((int) $reference, 'replaced');
        $result = ['order_id' => DB::table('sales_returns')->where('return_id', $reference)->value('reissued_order_id')];
    } elseif ($mode === 'exchange-approve') {
        $res = app(App\Services\Storefront\ReplacementService::class)->approveAndReserve((int) $reference, (int) $customer, $key ?: null);
        $result = ['duplicate' => $res['duplicate'] ?? false];
    } elseif ($mode === 'exchange-cancel') {
        $res = app(App\Services\Storefront\ReplacementService::class)->cancelExchange((int) $reference, (int) $customer, 'Concurrent cancel', $key ?: null);
        $result = ['duplicate' => $res['duplicate'] ?? false];
    } elseif ($mode === 'exchange-expire') {
        $res = app(App\Services\Storefront\ReplacementService::class)->releaseExpiredReservation((int) $reference, (int) $customer);
        $result = ['duplicate' => $res['duplicate'] ?? false];
    } elseif ($mode === 'exchange-expire-batch') {
        [$done, $errors] = app(App\Services\Storefront\FinancialOperations::class)->expireExchangeReservations(50);
        $result = ['expired' => $done, 'errors' => $errors];
    } elseif ($mode === 'return-inspect') {
        $data = json_decode($key, true, flags: JSON_THROW_ON_ERROR);
        $res = app(App\Services\Storefront\ReturnDispositionService::class)->recordInspection((int) $reference, (int) $customer, $data);
        $result = ['duplicate' => $res['duplicate'] ?? false];
    } elseif ($mode === 'exchange-request') {
        $data = json_decode($key, true, flags: JSON_THROW_ON_ERROR);
        $id = app(App\Services\Storefront\ReturnService::class)->request((int) $customer, $data);
        $result = ['order_id' => $id];
    } elseif ($mode === 'return-restock') {
        $data = json_decode($key, true, flags: JSON_THROW_ON_ERROR);
        $res = app(App\Services\Storefront\ReturnDispositionService::class)->restockSellable((int) $reference, (int) $customer, $data);
        $result = ['duplicate' => $res['duplicate'] ?? false];
    } elseif ($mode === 'deactivate-variant') {
        $data = json_decode($key, true, flags: JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($reference, $data) {
            DB::table('products')->where('product_id', (int) $reference)->lockForUpdate()->first();
            DB::table('product_variants')->where('product_id', (int) $reference)->where('variant_id', (int) $data['variant'])->lockForUpdate()->update(['status' => 0, 'updated_at' => now()]);
            app(App\Services\Catalogue\ProductInventoryService::class)->aggregate((int) $reference);
        }, 5);
        $result = [];
    } elseif ($mode === 'refund-observe') {
        $attempt = DB::table('storefront_payment_attempts')->where('order_id', $reference)->first();
        $data = json_decode($key, true, flags: JSON_THROW_ON_ERROR);
        $fake = new Tests\Support\FakeStorefrontGateway;
        $fake->refunds[$data['id']] = ['id' => $data['id'], 'payment_id' => $attempt->provider_payment_id, 'amount' => $data['amount'], 'currency' => 'INR', 'status' => 'processed'];
        $app->instance(App\Services\Storefront\PaymentGateway::class, $fake);
        $result = app(App\Services\Storefront\ProviderRefunds::class)->observe($data['id']);
    } elseif ($mode === 'cod-collect') {
        $data = json_decode($key, true, flags: JSON_THROW_ON_ERROR);
        app(App\Services\Storefront\CodAccounting::class)->record((int) $reference, $data['amount'], $data['key'], $data['evidence'], $data['actor']);
        $result = ['order_id' => (int) $reference];
    } else {
        $attempt = DB::table('storefront_payment_attempts')->where('order_id', $reference)->first();
        $fake = new Tests\Support\FakeStorefrontGateway;
        $fake->orders[$attempt->provider_order_id] = ['id' => $attempt->provider_order_id, 'amount' => (int) $attempt->amount_minor,
            'currency' => 'INR', 'receipt' => $attempt->id, 'status' => 'paid', 'amount_paid' => (int) $attempt->amount_minor, 'amount_due' => 0];
        $fake->paymentState($attempt->provider_order_id, 'captured', 'pay_MySql'.$reference);
        $app->instance(App\Services\Storefront\PaymentGateway::class, $fake);
        $result = app(App\Services\Storefront\PaymentService::class)->verify($attempt, 'pay_MySql'.$reference, 'concurrency-test');
    }
    echo json_encode(['ok' => true, 'order_id' => $result['order_id'] ?? null, 'duplicate' => $result['duplicate'] ?? null, 'timed_out' => $result['timed_out'] ?? null, 'http_status' => $result['http_status'] ?? null]), PHP_EOL;
} catch (Illuminate\Validation\ValidationException $e) {
    echo json_encode(['ok' => false, 'status' => 422, 'message' => $e->getMessage()]), PHP_EOL;
} catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
    echo json_encode(['ok' => false, 'status' => $e->getStatusCode(), 'message' => $e->getMessage()]), PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage());
    exit(1);
}
