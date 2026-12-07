<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_replacement_reservations', function (Blueprint $table) {
            $table->timestamp('next_expiry_attempt_at')->nullable()->index('srr_next_expiry_idx');
        });

        Schema::table('sales_returns', function (Blueprint $table) {
            $table->string('resolution_status', 48)->nullable()->index('sr_resolution_status_idx');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('return_abilities')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('return_abilities'));
        Schema::table('sales_returns', fn (Blueprint $table) => $table->dropColumn('resolution_status'));
        Schema::table('storefront_replacement_reservations', fn (Blueprint $table) => $table->dropColumn('next_expiry_attempt_at'));
    }
};
