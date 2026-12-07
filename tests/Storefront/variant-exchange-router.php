<?php

if (! str_starts_with(getenv('STOREFRONT_TEST_RUN') ?: '', 'clothing-admin-')) {
    throw new RuntimeException('A dedicated clothing-admin-* test run is required.');
}
$test = require __DIR__.'/environment.php';
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
if (str_starts_with($path, '/assets/') && ! str_contains($path, '..') && is_file($test['root'].'/public'.$path)) {
    return false;
}
if (str_starts_with($path, '/storage/') && ! str_contains($path, '..')) {
    $file = $test['directory'].'/public/'.substr($path, strlen('/storage/'));
    if (is_file($file)) {
        header('Content-Type: '.mime_content_type($file));
        readfile($file);

        return;
    }
}
require $test['root'].'/vendor/autoload.php';
$app = require $test['root'].'/bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::capture());
if (! is_dir($test['directory'].'/sessions')) {
    mkdir($test['directory'].'/sessions', 0777, true);
}
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) use ($test) {
    $app['config']->set([
        'app.url' => 'http://127.0.0.1:8151',
        'session.driver' => 'file',
        'session.files' => $test['directory'].'/sessions',
        'session.cookie' => 'isolated_clothing_admin',
        'session.domain' => null,
        'session.secure' => false,
        'filesystems.disks.public.root' => $test['directory'].'/public',
        'cache.default' => 'array',
        'storefront.test_checkout' => true,
        'storefront.cod_enabled' => true,
        'storefront.variant_exchange_enabled' => true,
        'storefront.shipping_minor' => ['kerala (KL)' => 0],
        'storefront.shipping_tax_basis_points' => 0,
        'broadcasting.connections.pusher.key' => null,
    ]);
});
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $test['database']) {
    throw new RuntimeException('Isolated database required.');
}
if ($path === '/__clothing-admin-test/identity') {
    header('Content-Type: application/json');
    echo json_encode([
        'environment' => 'isolated-phase2d2-browser',
        'run' => getenv('STOREFRONT_TEST_RUN'),
        'variant_exchange_enabled' => (bool) config('storefront.variant_exchange_enabled'),
    ]);

    return;
}
$request = Illuminate\Http\Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
