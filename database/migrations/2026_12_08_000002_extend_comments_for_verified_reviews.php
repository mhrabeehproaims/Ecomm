<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('comments')) {
            return;
        }

        Schema::table('comments', function (Blueprint $table) {
            if (! Schema::hasColumn('comments', 'product_id')) {
                $table->unsignedBigInteger('product_id')->nullable()->after('order_item_id');
                $table->foreign('product_id', 'comments_product_fk')
                    ->references('product_id')
                    ->on('products')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('comments', 'variant_id')) {
                $table->unsignedBigInteger('variant_id')->nullable()->after('product_id');
                $table->foreign('variant_id', 'comments_variant_fk')
                    ->references('variant_id')
                    ->on('product_variants')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('comments', 'unique_review_order_item_id')) {
                // Populated strictly for top-level verified reviews (is_review=true, parent_id=null);
                // left NULL for private order discussions and nested replies so SQL allows multiple messages
                // while enforcing one verified top-level review per order_item_id.
                $table->unsignedBigInteger('unique_review_order_item_id')->nullable()->after('variant_id');
                $table->unique('unique_review_order_item_id', 'comments_unique_review_order_item');
            }

            if (! Schema::hasColumn('comments', 'is_review')) {
                $table->boolean('is_review')->default(false)->after('unique_review_order_item_id');
            }

            if (! Schema::hasColumn('comments', 'title')) {
                $table->string('title', 120)->nullable()->after('rating');
            }

            if (! Schema::hasColumn('comments', 'fit_feedback')) {
                $table->string('fit_feedback', 24)->nullable()->after('title');
            }

            if (! Schema::hasColumn('comments', 'verified_purchase')) {
                $table->boolean('verified_purchase')->default(false)->after('fit_feedback');
            }

            if (! Schema::hasColumn('comments', 'moderation_status')) {
                $table->string('moderation_status', 24)->default('private')->after('verified_purchase');
            }

            if (! Schema::hasColumn('comments', 'published_at')) {
                $table->timestamp('published_at')->nullable()->after('moderation_status');
            }

            if (! Schema::hasColumn('comments', 'moderated_by')) {
                $table->unsignedBigInteger('moderated_by')->nullable()->after('published_at');
                $table->foreign('moderated_by', 'comments_moderated_by_fk')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('comments', 'moderated_at')) {
                $table->timestamp('moderated_at')->nullable()->after('moderated_by');
            }

            if (! Schema::hasColumn('comments', 'moderation_reason')) {
                $table->string('moderation_reason', 255)->nullable()->after('moderated_at');
            }

            if (! Schema::hasColumn('comments', 'moderation_history')) {
                $table->json('moderation_history')->nullable()->after('moderation_reason');
            }

            if (! Schema::hasColumn('comments', 'admin_reply')) {
                $table->text('admin_reply')->nullable()->after('moderation_history');
            }

            if (! Schema::hasColumn('comments', 'admin_replied_by')) {
                $table->unsignedBigInteger('admin_replied_by')->nullable()->after('admin_reply');
                $table->foreign('admin_replied_by', 'comments_admin_replied_by_fk')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('comments', 'admin_replied_at')) {
                $table->timestamp('admin_replied_at')->nullable()->after('admin_replied_by');
            }

            $table->index(['product_id', 'is_review', 'moderation_status', 'published_at'], 'comments_product_published_idx');
            $table->index(['is_review', 'moderation_status', 'created_at'], 'comments_moderation_queue_idx');
            $table->index(['order_item_id', 'is_review'], 'comments_order_item_scope_idx');
        });

        // Mark existing legacy rows explicitly private so prior discussions never leak as public reviews.
        DB::table('comments')->whereNull('moderation_status')->orWhere('moderation_status', '')->update([
            'is_review' => false,
            'moderation_status' => 'private',
            'unique_review_order_item_id' => null,
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('comments')) {
            return;
        }

        // Intentional additive schema: preserve historical comments and reviews cleanly.
    }
};
