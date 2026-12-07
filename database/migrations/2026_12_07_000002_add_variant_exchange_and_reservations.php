<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_returns', function (Blueprint $table) {
            $table->boolean('is_variant_exchange')->default(false)->index();
            $table->string('exchange_status', 32)->nullable()->index();
            $table->timestamp('rejected_at')->nullable();
            $table->unsignedBigInteger('rejected_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->text('cancel_reason')->nullable();
        });

        Schema::table('sales_return_items', function (Blueprint $table) {
            $table->unsignedInteger('approved_quantity')->nullable();
            $table->unsignedBigInteger('original_unit_minor')->nullable();
            $table->unsignedBigInteger('original_actual_minor')->nullable();
            $table->unsignedBigInteger('original_net_unit_minor')->nullable();
            $table->unsignedBigInteger('replacement_unit_minor')->nullable();
            $table->unsignedBigInteger('replacement_actual_minor')->nullable();
            $table->bigInteger('price_difference_minor')->default(0);
            $table->string('commercial_eligibility_status', 40)->nullable();
            $table->json('original_variant_snapshot')->nullable();
            $table->json('replacement_variant_snapshot')->nullable();
        });

        Schema::create('storefront_replacement_reservations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('sales_return_id')->index('srr_return_idx');
            $table->unsignedBigInteger('sales_return_item_id')->unique('srr_return_item_unique');
            $table->unsignedBigInteger('customer_id')->index('srr_customer_idx');
            $table->unsignedBigInteger('order_id')->index('srr_order_idx');
            $table->unsignedBigInteger('product_id')->index('srr_product_idx');
            $table->unsignedBigInteger('original_variant_id')->nullable()->index('srr_orig_variant_idx');
            $table->unsignedBigInteger('replacement_variant_id')->index('srr_repl_variant_idx');
            $table->unsignedInteger('quantity');
            $table->string('state', 30)->index('srr_state_idx');
            $table->string('request_key', 120);
            $table->char('fingerprint', 64);
            $table->unsignedBigInteger('reserved_by')->nullable();
            $table->timestamp('reserved_at');
            $table->timestamp('expires_at')->index('srr_expires_idx');
            $table->timestamp('committed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->unsignedBigInteger('released_by')->nullable();
            $table->string('release_reason', 64)->nullable();
            $table->unsignedBigInteger('reissued_order_id')->nullable()->index('srr_reissued_order_idx');
            $table->timestamps();

            $table->foreign('sales_return_id', 'srr_return_fk')->references('return_id')->on('sales_returns')->restrictOnDelete();
            $table->foreign('sales_return_item_id', 'srr_return_item_fk')->references('return_item_id')->on('sales_return_items')->restrictOnDelete();
            $table->foreign('order_id', 'srr_order_fk')->references('order_id')->on('orders')->restrictOnDelete();
            $table->foreign(['product_id', 'replacement_variant_id'], 'srr_prod_repl_variant_fk')->references(['product_id', 'variant_id'])->on('product_variants')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_replacement_reservations');

        Schema::table('sales_return_items', function (Blueprint $table) {
            $table->dropColumn([
                'approved_quantity',
                'original_unit_minor',
                'original_actual_minor',
                'original_net_unit_minor',
                'replacement_unit_minor',
                'replacement_actual_minor',
                'price_difference_minor',
                'commercial_eligibility_status',
                'original_variant_snapshot',
                'replacement_variant_snapshot',
            ]);
        });

        Schema::table('sales_returns', function (Blueprint $table) {
            $table->dropColumn([
                'is_variant_exchange',
                'exchange_status',
                'rejected_at',
                'rejected_by',
                'cancelled_at',
                'cancelled_by',
                'cancel_reason',
            ]);
        });
    }
};
