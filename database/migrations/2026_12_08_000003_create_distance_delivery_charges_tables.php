<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_settings', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->boolean('is_enabled')->default(false);
            $table->string('calculation_method', 32)->default('haversine');
            $table->string('dispatch_name', 120)->nullable();
            $table->string('dispatch_address', 500)->nullable();
            $table->decimal('dispatch_latitude', 10, 7)->nullable();
            $table->decimal('dispatch_longitude', 10, 7)->nullable();
            $table->timestamps();
        });

        Schema::create('delivery_charge_rates', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 120);
            $table->unsignedBigInteger('min_distance_m');
            $table->unsignedBigInteger('max_distance_m');
            $table->unsignedBigInteger('charge_minor');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'min_distance_m', 'max_distance_m'], 'delivery_charge_rates_active_range_idx');
        });

        Schema::table('delivery_addresses', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable()->after('postal_code');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->string('location_source', 32)->nullable()->after('longitude');
            $table->timestamp('location_confirmed_at')->nullable()->after('location_source');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('delivery_distance_m')->nullable()->after('delivery_charge');
            $table->string('delivery_method', 32)->nullable()->after('delivery_distance_m');
            $table->unsignedBigInteger('delivery_rate_id')->nullable()->after('delivery_method');
            $table->string('delivery_rate_name', 120)->nullable()->after('delivery_rate_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'delivery_distance_m',
                'delivery_method',
                'delivery_rate_id',
                'delivery_rate_name',
            ]);
        });

        Schema::table('delivery_addresses', function (Blueprint $table) {
            $table->dropColumn([
                'latitude',
                'longitude',
                'location_source',
                'location_confirmed_at',
            ]);
        });

        Schema::dropIfExists('delivery_charge_rates');
        Schema::dropIfExists('delivery_settings');
    }
};
