<?php

// CLI & HTTP router strictly for isolated Phase 2E browser verification against the migrated MySQL 3339 schema.
$schema = getenv('STOREFRONT_MYSQL_TEST_DATABASE') ?: '';
if (! preg_match('/^vanthara_checkout_test_\d{14}$/D', $schema)) {
    throw new RuntimeException('Isolated rehearsal schema required.');
}

$root = dirname(__DIR__, 2);
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
if (str_starts_with($path, '/assets/') && ! str_contains($path, '..') && is_file($root.'/public'.$path)) {
    return false;
}
if (str_starts_with($path, '/storage/') && ! str_contains($path, '..')) {
    $real = $root.'/storage/app/public/'.substr($path, strlen('/storage/'));
    if (is_file($real)) {
        header('Content-Type: '.(mime_content_type($real) ?: 'application/octet-stream'));
        readfile($real);

        return;
    }
    header('Content-Type: image/png');
    echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO7Z0X8AAAAASUVORK5CYII=');

    return;
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::capture());

$sessDir = $root.'/storage/framework/testing/rehearsal-sessions-'.$schema;
if (! is_dir($sessDir)) {
    mkdir($sessDir, 0777, true);
}

$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) use ($schema, $sessDir) {
    $app['config']->set([
        'app.url' => 'http://127.0.0.1:8153',
        'database.default' => 'mysql',
        'database.connections.mysql.host' => '127.0.0.1',
        'database.connections.mysql.port' => 3339,
        'database.connections.mysql.database' => $schema,
        'database.connections.mysql.username' => 'root',
        'database.connections.mysql.password' => '',
        'database.connections.mysql.url' => '',
        'session.driver' => 'file',
        'session.files' => $sessDir,
        'session.cookie' => 'isolated_rehearsal_admin',
        'session.domain' => null,
        'session.secure' => false,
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

$datadir = strtolower(str_replace('\\', '/', Illuminate\Support\Facades\DB::selectOne('SELECT @@datadir as d')->d));
$expected = strtolower(str_replace('\\', '/', $root.'/storage/framework/testing/mysql-checkout-20261113/'));
if (rtrim($datadir, '/') !== rtrim($expected, '/') || Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== $schema) {
    throw new RuntimeException('Refusing non-isolated MySQL rehearsal target.');
}

if ($path === '/__rehearsal/identity') {
    header('Content-Type: application/json');
    echo json_encode(['environment' => 'isolated-rehearsal-mysql', 'schema' => $schema]);

    return;
}

$request = Illuminate\Http\Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
