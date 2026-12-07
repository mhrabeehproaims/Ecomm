<?php

if (PHP_SAPI !== 'cli' || ! str_starts_with(getenv('STOREFRONT_TEST_RUN') ?: '', 'clothing-admin-')) {
    throw new RuntimeException('A dedicated clothing-admin-* test run is required.');
}
$test = require __DIR__.'/environment.php';
if (file_exists($test['database'])) {
    throw new RuntimeException('Use a fresh isolated test run.');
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
$db = Illuminate\Support\Facades\DB::class;
$category = $db::table('categories')->value('categ_id');
$db::table('sub_categories')->insert(['cat_id' => $category, 'subCat_name' => 'Browser Shirts', 'status' => 1]);
$db::table('units')->insert(['unit_name' => 'Browser Pieces', 'status' => 1]);
$db::table('units')->insert(['unit_name' => 'Pieces', 'status' => 1]);
$db::table('packaging_types')->insert(['package_type' => 'Browser Box', 'status' => 1]);
$db::table('weights')->insert(['weight_name' => 'Browser Kilograms', 'status' => 1]);
$group = $db::table('clothing_masters')->where('kind', 'size-groups')->where('code', 'alphabetic')->value('id');
$size = $db::table('sizes')->where('code', 'S')->value('size_id');
App\Models\SizeChart::create(['name' => 'Browser Initial Chart', 'size_group_id' => $group, 'measurement_unit' => 'cm', 'definitions' => ['chest'], 'measurements' => [$size => ['chest' => 91]], 'status' => 1]);
App\Models\User::create(['name' => 'Isolated admin', 'email' => 'clothing-admin@example.test', 'password' => Illuminate\Support\Facades\Hash::make('IsolatedClothingTest123!')])->forceFill(['manage_catalogue' => true])->save();
App\Models\User::create(['name' => 'Restricted admin', 'email' => 'clothing-restricted@example.test', 'password' => Illuminate\Support\Facades\Hash::make('IsolatedClothingTest123!')]);
echo "Isolated clothing admin fixtures ready.\n";
