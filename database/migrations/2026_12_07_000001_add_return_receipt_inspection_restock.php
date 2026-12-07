<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_returns', function (Blueprint $table) {
            $table->timestamp('approved_at')->nullable()->after('status');
            $table->unsignedBigInteger('approved_by')->nullable()->after('approved_at');
            $table->timestamp('received_at')->nullable()->after('approved_by');
            $table->unsignedBigInteger('received_by')->nullable()->after('received_at');
            $table->timestamp('inspected_at')->nullable()->after('received_by');
            $table->unsignedBigInteger('inspected_by')->nullable()->after('inspected_at');
            $table->string('inspection_status', 32)->default('pending_inspection')->after('inspected_by');
        });

        Schema::table('sales_return_items', function (Blueprint $table) {
            $table->unsignedInteger('received_quantity')->default(0)->after('quantity');
            $table->timestamp('received_at')->nullable()->after('received_quantity');
            $table->unsignedBigInteger('received_by')->nullable()->after('received_at');
            $table->text('receipt_notes')->nullable()->after('received_by');
            $table->string('inspection_status', 32)->default('pending_inspection')->after('receipt_notes');
            $table->unsignedInteger('sellable_quantity')->default(0)->after('inspection_status');
            $table->unsignedInteger('damaged_quantity')->default(0)->after('sellable_quantity');
            $table->unsignedInteger('rejected_quantity')->default(0)->after('damaged_quantity');
            $table->unsignedInteger('restocked_quantity')->default(0)->after('rejected_quantity');
            $table->timestamp('inspected_at')->nullable()->after('restocked_quantity');
            $table->unsignedBigInteger('inspected_by')->nullable()->after('inspected_at');
            $table->text('inspection_notes')->nullable()->after('inspected_by');
            $table->timestamp('restocked_at')->nullable()->after('inspection_notes');
            $table->unsignedBigInteger('restocked_by')->nullable()->after('restocked_at');
        });

        Schema::create('sales_return_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('sales_return_id');
            $table->foreign('sales_return_id')->references('return_id')->on('sales_returns')->onDelete('cascade');
            $table->unsignedBigInteger('sales_return_item_id')->nullable();
            $table->foreign('sales_return_item_id')->references('return_item_id')->on('sales_return_items')->onDelete('cascade');
            $table->string('action', 50);
            $table->string('request_key', 120)->nullable();
            $table->string('fingerprint', 64)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('summary', 255);
            $table->json('details')->nullable();
            $table->timestamps();
            $table->unique(['sales_return_id', 'action', 'request_key'], 'return_events_idempotency_unique');
            $table->index(['sales_return_id', 'created_at'], 'return_events_timeline_index');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Return receipt, inspection and restock history is data-preserving; roll back application code only.');
    }
};
