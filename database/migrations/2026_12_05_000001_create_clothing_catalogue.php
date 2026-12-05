<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->boolean('manage_catalogue')->default(false));
        // All existing web administrators retain their existing catalogue privileges.
        DB::table('users')->update(['manage_catalogue' => true]);
        Schema::create('clothing_masters', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 30);
            $t->string('name', 100);
            $t->string('code', 80);
            $t->boolean('status')->default(true)->index();
            $t->unsignedInteger('display_order')->default(0);
            $t->string('hex', 7)->nullable();
            $t->string('swatch_image')->nullable();
            $t->timestamps();
            $t->unique(['kind', 'code']);
            $t->index(['kind', 'status', 'display_order']);
        });
        Schema::table('sizes', function (Blueprint $t) {
            $t->foreignId('size_group_id')->nullable()->constrained('clothing_masters')->restrictOnDelete();
            $t->string('code', 80)->nullable()->unique();
            $t->unsignedInteger('display_order')->default(0);
        });
        Schema::table('categories', fn (Blueprint $t) => $t->json('clothing_fields')->nullable());
        Schema::create('size_charts', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->foreignId('size_group_id')->constrained('clothing_masters')->restrictOnDelete();
            $t->unsignedBigInteger('category_id')->nullable();
            $t->foreign('category_id')->references('categ_id')->on('categories')->restrictOnDelete();
            $t->unsignedBigInteger('sub_category_id')->nullable();
            $t->foreign('sub_category_id')->references('subCat_id')->on('sub_categories')->restrictOnDelete();
            $t->string('measurement_unit', 6)->default('cm');
            $t->json('definitions');
            $t->json('measurements');
            $t->text('instructions')->nullable();
            $t->boolean('status')->default(true);
            $t->unsignedInteger('display_order')->default(0);
            $t->timestamps();
        });
        Schema::table('products', function (Blueprint $t) {
            $t->uuid('public_id')->nullable()->unique();
            $t->string('style_code', 80)->nullable()->unique();
            $t->string('slug', 180)->nullable()->unique();
            $t->boolean('variant_inventory')->default(false)->index();
            foreach (['fabric', 'pattern', 'fit_type', 'sleeve_type', 'neck_type', 'occasion', 'target_group', 'size_group'] as $field) {
                $t->foreignId($field.'_id')->nullable()->constrained('clothing_masters')->restrictOnDelete();
            }
            $t->foreignId('size_chart_id')->nullable()->constrained('size_charts')->restrictOnDelete();
            $t->text('product_highlights')->nullable();
            $t->text('material_composition')->nullable();
            $t->text('care_instructions')->nullable();
            $t->string('country_of_origin', 100)->nullable();
            $t->text('manufacturer_information')->nullable();
            $t->json('clothing_specs')->nullable();
            $t->json('package_dimensions')->nullable();
            $t->string('meta_title', 160)->nullable();
            $t->string('meta_description', 320)->nullable();
            $t->string('canonical_url', 500)->nullable();
        });
        Schema::create('product_variants', function (Blueprint $t) {
            $t->bigIncrements('variant_id');
            $t->unsignedBigInteger('product_id');
            $t->foreign('product_id')->references('product_id')->on('products')->restrictOnDelete();
            $t->foreignId('colour_id')->nullable()->constrained('clothing_masters')->restrictOnDelete();
            $t->unsignedBigInteger('size_id')->nullable();
            $t->foreign('size_id')->references('size_id')->on('sizes')->restrictOnDelete();
            // NULL combinations must also be unique on MySQL, MariaDB and SQLite.
            $t->unsignedBigInteger('colour_key')->storedAs('COALESCE(colour_id, 0)');
            $t->unsignedBigInteger('size_key')->storedAs('COALESCE(size_id, 0)');
            $t->string('sku', 100)->unique();
            $t->string('barcode', 100)->nullable()->unique();
            $t->unsignedInteger('stock')->default(0);
            $t->unsignedInteger('minimum_stock')->default(0);
            foreach (['mrp', 'retail', 'wholesale', 'special_price'] as $field) {
                $t->decimal($field, 8, 2)->nullable();
            }
            $t->boolean('status')->default(true);
            $t->timestamps();
            $t->unique(['product_id', 'colour_key', 'size_key'], 'variant_combination_unique');
            $t->unique(['product_id', 'variant_id']);
            $t->index(['status', 'size_id', 'colour_id', 'stock'], 'variant_catalogue_index');
        });
        $check = 'stock >= 0 AND minimum_stock >= 0 AND (mrp IS NULL OR mrp >= 0) AND (retail IS NULL OR retail >= 0) AND (wholesale IS NULL OR wholesale >= 0) AND (special_price IS NULL OR special_price >= 0)';
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $event) {
                $condition = preg_replace('/\b(stock|minimum_stock|mrp|retail|wholesale|special_price)\b/', 'NEW.$1', $check);
                DB::unprepared('CREATE TRIGGER variant_nonnegative_'.strtolower($event).' BEFORE '.$event.' ON product_variants WHEN NOT ('.$condition.") BEGIN SELECT RAISE(ABORT, 'Negative variant stock or price'); END");
            }
        } else {
            DB::statement('ALTER TABLE product_variants ADD CONSTRAINT variant_nonnegative CHECK ('.$check.')');
        }
        foreach (['carts', 'order_items', 'stock_management', 'sales_return_items'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->unsignedBigInteger('variant_id')->nullable()->index();
                $t->foreign(['product_id', 'variant_id'])->references(['product_id', 'variant_id'])->on('product_variants')->restrictOnDelete();
            });
        }
        Schema::table('carts', fn (Blueprint $t) => $t->unique(['user_id', 'variant_id'], 'cart_customer_variant_unique'));
        Schema::table('stock_management', fn (Blueprint $t) => $t->string('event_key', 160)->nullable()->unique());
        Schema::table('order_items', fn (Blueprint $t) => $t->json('variant_snapshot')->nullable());
        Schema::table('sales_return_items', function (Blueprint $t) {
            $t->unsignedBigInteger('replacement_variant_id')->nullable();
            $t->foreign(['product_id', 'replacement_variant_id'])->references(['product_id', 'variant_id'])->on('product_variants')->restrictOnDelete();
        });
        Schema::table('product_images', function (Blueprint $t) {
            $t->foreignId('colour_id')->nullable()->constrained('clothing_masters')->restrictOnDelete();
            $t->unsignedInteger('display_order')->default(0);
            $t->string('alt_text', 200)->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Catalogue rollback is data-preserving: roll back application code only after reconciling variants; do not drop inventory or snapshots. See docs/CLOTHING-CATALOGUE-UPGRADE.md.');
    }
};
