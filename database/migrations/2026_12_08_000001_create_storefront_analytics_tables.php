<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('storefront_analytics_sessions')) {
            Schema::create('storefront_analytics_sessions', function (Blueprint $table) {
                $table->string('session_id', 64)->primary();
                $table->unsignedBigInteger('customer_id')->nullable()->index('sas_customer_idx');
                $table->timestamp('started_at')->index('sas_started_idx');
                $table->timestamp('last_active_at')->index('sas_last_active_idx');
                $table->string('entry_path', 255)->nullable();
                $table->string('last_path', 255)->nullable();
                $table->string('referrer_domain', 191)->nullable()->index('sas_ref_domain_idx');
                $table->string('utm_source', 100)->nullable()->index('sas_utm_source_idx');
                $table->string('utm_medium', 100)->nullable()->index('sas_utm_medium_idx');
                $table->string('utm_campaign', 120)->nullable()->index('sas_utm_campaign_idx');
                $table->string('device_category', 24)->default('unknown')->index('sas_device_idx');
                $table->boolean('is_bot')->default(false)->index('sas_bot_idx');
                $table->unsignedInteger('page_views_count')->default(0);
                $table->unsignedInteger('events_count')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('storefront_analytics_events')) {
            Schema::create('storefront_analytics_events', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('event_uuid', 64)->unique('sae_uuid_unique');
                $table->string('dedupe_key', 120)->nullable()->unique('sae_dedupe_unique');
                $table->string('session_id', 64)->index('sae_session_idx');
                $table->unsignedBigInteger('customer_id')->nullable()->index('sae_customer_idx');
                $table->string('event_name', 48)->index('sae_event_idx');
                $table->string('page_path', 255)->nullable();
                $table->unsignedBigInteger('product_id')->nullable()->index('sae_product_idx');
                $table->unsignedBigInteger('variant_id')->nullable()->index('sae_variant_idx');
                $table->unsignedBigInteger('order_id')->nullable()->index('sae_order_idx');
                $table->string('search_term', 120)->nullable()->index('sae_search_idx');
                $table->unsignedInteger('results_count')->nullable();
                $table->unsignedInteger('quantity')->nullable();
                $table->string('referrer_domain', 191)->nullable();
                $table->string('utm_source', 100)->nullable();
                $table->string('utm_medium', 100)->nullable();
                $table->string('utm_campaign', 120)->nullable();
                $table->string('device_category', 24)->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('occurred_at')->index('sae_occurred_idx');
                $table->timestamp('created_at')->nullable();

                $table->index(['event_name', 'occurred_at'], 'sae_event_occurred_idx');
                $table->index(['session_id', 'event_name', 'occurred_at'], 'sae_session_event_occurred_idx');
                $table->index(['product_id', 'event_name', 'occurred_at'], 'sae_product_event_occurred_idx');
            });
        }

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasIndex('orders', 'orders_created_status_analytics_idx')) {
                $table->index(['created_at', 'status'], 'orders_created_status_analytics_idx');
            }
            if (! Schema::hasIndex('orders', 'orders_payment_created_analytics_idx')) {
                $table->index(['payment_status', 'created_at'], 'orders_payment_created_analytics_idx');
            }
        });

        Schema::table('order_items', function (Blueprint $table) {
            if (! Schema::hasIndex('order_items', 'order_items_order_prod_analytics_idx')) {
                $table->index(['order_id', 'product_id'], 'order_items_order_prod_analytics_idx');
            }
        });

        Schema::table('stock_management', function (Blueprint $table) {
            if (! Schema::hasIndex('stock_management', 'stock_mgmt_prod_created_analytics_idx')) {
                $table->index(['product_id', 'created_at'], 'stock_mgmt_prod_created_analytics_idx');
            }
            if (! Schema::hasIndex('stock_management', 'stock_mgmt_variant_created_analytics_idx')) {
                $table->index(['variant_id', 'created_at'], 'stock_mgmt_variant_created_analytics_idx');
            }
        });

        Schema::table('sales_returns', function (Blueprint $table) {
            if (! Schema::hasIndex('sales_returns', 'sales_returns_date_status_analytics_idx')) {
                $table->index(['return_date', 'status'], 'sales_returns_date_status_analytics_idx');
            }
        });

        Schema::table('storefront_financial_entries', function (Blueprint $table) {
            if (! Schema::hasIndex('storefront_financial_entries', 'sfe_kind_created_analytics_idx')) {
                $table->index(['kind', 'created_at'], 'sfe_kind_created_analytics_idx');
            }
        });

        Schema::table('visits', function (Blueprint $table) {
            if (! Schema::hasIndex('visits', 'visits_session_active_analytics_idx')) {
                $table->index(['session_id', 'last_active_at'], 'visits_session_active_analytics_idx');
            }
            if (! Schema::hasIndex('visits', 'visits_visited_analytics_idx')) {
                $table->index(['visited_at'], 'visits_visited_analytics_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_analytics_events');
        Schema::dropIfExists('storefront_analytics_sessions');
    }
};
