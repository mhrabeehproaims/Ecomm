<?php

namespace Tests\Feature;

use App\Models\ClothingMaster;
use App\Models\Comment;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Analytics\ReviewAnalyticsService;
use App\Support\Analytics\AnalyticsFilter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductReviewTest extends TestCase
{
    use RefreshDatabase;

    private function seedFixture(): array
    {
        $now = now();
        $stamp = ['created_at' => $now, 'updated_at' => $now];

        $catId = DB::table('categories')->insertGetId(['categ_name' => 'Shirts', 'return_days' => 7, 'status' => 1] + $stamp, 'categ_id');
        $subId = DB::table('sub_categories')->insertGetId(['cat_id' => $catId, 'subCat_name' => 'Linen', 'return_days' => 7, 'status' => 1] + $stamp, 'subCat_id');
        $brandId = DB::table('brands')->insertGetId(['brand_name' => 'Vanthara', 'status' => 1] + $stamp, 'brand_id');
        $unitId = DB::table('units')->insertGetId(['unit_name' => 'Pieces', 'status' => 1] + $stamp, 'unit_id');
        $pkgId = DB::table('packaging_types')->insertGetId(['package_type' => 'Box', 'status' => 1] + $stamp, 'package_id');
        $wtId = DB::table('weights')->insertGetId(['weight_name' => 'Kg', 'status' => 1] + $stamp, 'weight_id');
        $taxId = DB::table('tax_schedules')->insertGetId(['tax_name' => 'GST 12', 'tax_percentage' => 12, 'cgst' => 6, 'sgst' => 6, 'igst' => 12, 'status' => 1] + $stamp, 'tax_id');

        $colour = ClothingMaster::create(['kind' => 'colours', 'name' => 'Indigo Blue', 'code' => 'indigo', 'hex' => '#1e3a8a', 'status' => 1]);
        $sizeId = DB::table('sizes')->insertGetId(['size_name' => 'M', 'code' => 'M', 'status' => 1] + $stamp, 'size_id');

        $product = Product::create([
            'product_name' => 'Indigo Linen Overshirt',
            'style_code' => 'VNT-IND-01',
            'slug' => 'indigo-linen-overshirt',
            'public_id' => 'pub-indigo-linen-overshirt',
            'category_id' => $catId,
            'sub_category_id' => $subId,
            'brand_id' => $brandId,
            'unit_id' => $unitId,
            'package_type_id' => $pkgId,
            'weight_id' => $wtId,
            'tax_schedule_id' => $taxId,
            'mrp' => 2400,
            'retail' => 1900,
            'primary_price' => 'retail',
            'variant_inventory' => true,
            'stock' => 10,
            'minimum_stock' => 1,
            'status' => 1,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->product_id,
            'sku' => 'VNT-IND-01-BLU-M',
            'colour_id' => $colour->id,
            'size_id' => $sizeId,
            'retail' => 1900,
            'stock' => 10,
            'minimum_stock' => 0,
            'status' => 1,
        ]);

        $buyer = Customer::create([
            'first_name' => 'Asha',
            'last_name' => 'Menon',
            'phone' => '9000010001',
            'email' => 'asha-secret@example.test',
            'password' => Hash::make('Password123!'),
            'status' => 1,
        ]);

        $otherCustomer = Customer::create([
            'first_name' => 'Rohan',
            'last_name' => 'Nair',
            'phone' => '9000010002',
            'email' => 'rohan-secret@example.test',
            'password' => Hash::make('Password123!'),
            'status' => 1,
        ]);

        return compact('product', 'variant', 'colour', 'sizeId', 'buyer', 'otherCustomer');
    }

    private function createOrderWithItem(int $customerId, Product $product, ProductVariant $variant, array $orderOverrides = [], bool $withDeliveryEvidence = true): array
    {
        $now = now();
        $orderData = array_merge([
            'customer_id' => $customerId,
            'total_amount' => 1900,
            'discount' => 0,
            'total_tax_amount' => 200,
            'status' => 'delivered',
            'payment_method' => 'online',
            'payment_status' => 'paid',
            'paid_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], $orderOverrides);

        $orderId = DB::table('orders')->insertGetId($orderData, 'order_id');
        if ($withDeliveryEvidence && ($orderData['status'] ?? '') === 'delivered') {
            DB::table('order_status_logs')->insert([
                'order_id' => $orderId,
                'status' => 'delivered',
                'changed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $itemId = DB::table('order_items')->insertGetId([
            'order_id' => $orderId,
            'product_id' => $product->product_id,
            'variant_id' => $variant->variant_id,
            'variant_snapshot' => json_encode([
                'name' => $product->product_name,
                'sku' => $variant->sku,
                'size' => 'M',
                'colour' => 'Indigo Blue',
            ]),
            'quantity' => 1,
            'price' => 1900,
            'total' => 1900,
            'created_at' => $now,
            'updated_at' => $now,
        ], 'order_item_id');

        return ['order_id' => $orderId, 'order_item_id' => $itemId];
    }

    public function test_verified_purchase_eligibility_rules_and_server_authority(): void
    {
        $fx = $this->seedFixture();

        // 1. Delivered paid online order -> eligible
        $deliveredOnline = $this->createOrderWithItem($fx['buyer']->customer_id, $fx['product'], $fx['variant']);

        // 2. Delivered COD order -> eligible
        $deliveredCod = $this->createOrderWithItem($fx['buyer']->customer_id, $fx['product'], $fx['variant'], [
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
            'paid_at' => null,
        ]);

        // 3. Undelivered order -> NOT eligible
        $processing = $this->createOrderWithItem($fx['buyer']->customer_id, $fx['product'], $fx['variant'], [
            'status' => 'processing',
        ], false);

        // 4. Order marked delivered without delivery log/followup evidence -> NOT eligible
        $unverifiedDelivered = $this->createOrderWithItem($fx['buyer']->customer_id, $fx['product'], $fx['variant'], [
            'status' => 'delivered',
        ], false);

        // 5. Cancelled/rejected order -> NOT eligible
        $cancelled = $this->createOrderWithItem($fx['buyer']->customer_id, $fx['product'], $fx['variant'], [
            'status' => 'rejected',
            'payment_status' => 'cancelled',
        ], false);

        // 6. Replacement zero-charge order -> NOT eligible
        $replacement = $this->createOrderWithItem($fx['buyer']->customer_id, $fx['product'], $fx['variant'], [
            'reference_order_id' => $deliveredOnline['order_id'],
            'total_amount' => 0,
        ]);

        // 7. Returned item after delivery -> STILL eligible (genuine negative review allowed!)
        $returnedOrder = $this->createOrderWithItem($fx['buyer']->customer_id, $fx['product'], $fx['variant']);
        $retId = DB::table('sales_returns')->insertGetId([
            'order_id' => $returnedOrder['order_id'],
            'customer_id' => $fx['buyer']->customer_id,
            'status' => 'refunded',
            'return_type' => 'refund',
            'return_reason' => 'Colour looked darker',
            'total_amount' => 1900,
            'return_date' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], 'return_id');
        DB::table('sales_return_items')->insert([
            'sales_return_id' => $retId,
            'product_id' => $fx['product']->product_id,
            'order_item_id' => $returnedOrder['order_item_id'],
            'quantity' => 1,
            'price' => 1900,
            'subtotal' => 1900,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 8. Another customer's delivered item
        $otherItem = $this->createOrderWithItem($fx['otherCustomer']->customer_id, $fx['product'], $fx['variant']);

        Sanctum::actingAs($fx['buyer'], ['*']);

        // Other customer's order item -> 403
        $this->postJson("/api/order-items/{$otherItem['order_item_id']}/review", [
            'rating' => 5,
            'comment' => 'Trying to review someone else purchase.',
        ])->assertStatus(403);

        // Undelivered / unverified / cancelled / replacement -> 422
        $this->postJson("/api/order-items/{$processing['order_item_id']}/review", [
            'rating' => 5,
            'comment' => 'Too early to review before delivery.',
        ])->assertStatus(422);

        $this->postJson("/api/order-items/{$unverifiedDelivered['order_item_id']}/review", [
            'rating' => 5,
            'comment' => 'No delivery evidence recorded in system.',
        ])->assertStatus(422);

        $this->postJson("/api/order-items/{$cancelled['order_item_id']}/review", [
            'rating' => 1,
            'comment' => 'Never received this cancelled item.',
        ])->assertStatus(422);

        $this->postJson("/api/order-items/{$replacement['order_item_id']}/review", [
            'rating' => 5,
            'comment' => 'Trying to double rate via replacement order.',
        ])->assertStatus(422);

        // Invalid product / variant tampering -> 422
        $this->postJson("/api/order-items/{$deliveredOnline['order_item_id']}/review", [
            'rating' => 5,
            'comment' => 'Wrong product reference supplied.',
            'product_id' => 999999,
        ])->assertStatus(422);

        $this->postJson("/api/order-items/{$deliveredOnline['order_item_id']}/review", [
            'rating' => 5,
            'comment' => 'Wrong variant reference supplied.',
            'variant_id' => 999999,
        ])->assertStatus(422);

        // Prohibited server-authoritative fields -> 422
        $this->postJson("/api/order-items/{$deliveredOnline['order_item_id']}/review", [
            'rating' => 5,
            'comment' => 'Trying to self-approve and forge moderation status.',
            'moderation_status' => 'published',
        ])->assertStatus(422);

        // Invalid rating / missing comment -> 422
        $this->postJson("/api/order-items/{$deliveredOnline['order_item_id']}/review", [
            'rating' => 6,
            'comment' => 'Invalid rating value six stars.',
        ])->assertStatus(422);

        $this->postJson("/api/order-items/{$deliveredOnline['order_item_id']}/review", [
            'rating' => 5,
            'comment' => '',
        ])->assertStatus(422);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.3'])->postJson("/api/order-items/{$deliveredOnline['order_item_id']}/review", [
            'rating' => 5,
            'comment' => '   ',
        ])->assertStatus(422);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.3'])->postJson("/api/order-items/{$deliveredOnline['order_item_id']}/review", [
            'rating' => 5,
            'comment' => null,
        ])->assertStatus(422);

        // Reset per-minute throttle bucket before testing valid customer review submissions
        \Illuminate\Support\Facades\RateLimiter::clear('customer-reviews:'.$fx['buyer']->customer_id.'|127.0.0.1');
        \Illuminate\Support\Facades\RateLimiter::clear('customer-reviews|'.$fx['buyer']->customer_id.'|127.0.0.1');
        app(\Illuminate\Cache\RateLimiter::class)->resetAttempts(md5('customer-reviews'.$fx['buyer']->customer_id.'|127.0.0.1'));

        // Actually switch acting IP for valid submissions so rate limiter throttling stays tested cleanly above
        // Delivered online purchase succeeds -> created as pending, verified_purchase = true
        $resOnline = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->postJson("/api/order-items/{$deliveredOnline['order_item_id']}/review", [
            'rating' => 5,
            'title' => 'Crisp indigo linen',
            'comment' => 'Breathable fabric and clean French seams.',
            'fit_feedback' => 'true_to_size',
        ])->assertStatus(201);
        $resOnline->assertJsonPath('review.verified_purchase', true)
            ->assertJsonPath('review.moderation_status', 'pending')
            ->assertJsonPath('review.purchased_size', 'M')
            ->assertJsonPath('review.purchased_colour', 'Indigo Blue');

        // Delivered COD purchase succeeds
        $this->postJson("/api/order-items/{$deliveredCod['order_item_id']}/review", [
            'rating' => 4,
            'comment' => 'Comfortable linen shirt paid upon delivery.',
            'fit_feedback' => 'runs_small',
        ])->assertStatus(201);

        // Delivered returned item still allowed to post genuine critical short review (< 10 chars)
        $this->postJson("/api/order-items/{$returnedOrder['order_item_id']}/review", [
            'rating' => 2,
            'comment' => 'super bad',
            'fit_feedback' => 'runs_large',
        ])->assertStatus(201);

        // Order history batches eligibility cleanly
        $history = $this->getJson('/api/purchase/history')->assertOk()->json('data');
        $byOrderId = collect($history)->keyBy('order_id');
        $this->assertFalse($byOrderId[$processing['order_id']]['items'][0]['review_eligibility']['eligible']);
        $this->assertSame('not_delivered', $byOrderId[$processing['order_id']]['items'][0]['review_eligibility']['reason']);
        $this->assertSame('already_reviewed', $byOrderId[$deliveredOnline['order_id']]['items'][0]['review_eligibility']['reason']);
        $this->assertNotNull($byOrderId[$deliveredOnline['order_id']]['items'][0]['review']);
    }

    public function test_duplicate_concurrent_constraint_ownership_editing_and_private_comment_isolation(): void
    {
        $fx = $this->seedFixture();
        $delivered = $this->createOrderWithItem($fx['buyer']->customer_id, $fx['product'], $fx['variant']);

        // Legacy private order discussion via CommentController must never expose publicly
        Sanctum::actingAs($fx['buyer'], ['*']);
        $this->postJson("/api/order-items/{$delivered['order_item_id']}/comments", [
            'comment' => 'Private courier delivery note: please call gate security.',
        ])->assertOk();

        // Submit top-level verified review
        $created = $this->postJson("/api/order-items/{$delivered['order_item_id']}/review", [
            'rating' => 4,
            'title' => 'Well made overshirt',
            'comment' => 'Solid stitching and vibrant indigo tone.',
            'fit_feedback' => 'true_to_size',
        ])->assertStatus(201);
        $reviewId = $created->json('review.review_id');

        // Second submission via API for same order item fails with 409 Conflict
        $this->postJson("/api/order-items/{$delivered['order_item_id']}/review", [
            'rating' => 5,
            'comment' => 'Trying to submit a duplicate review on the same item.',
        ])->assertStatus(409);

        // Direct DB concurrent duplicate insert fails unique index
        $this->expectException(QueryException::class);
        try {
            DB::table('comments')->insert([
                'customer_id' => $fx['buyer']->customer_id,
                'order_item_id' => $delivered['order_item_id'],
                'product_id' => $fx['product']->product_id,
                'unique_review_order_item_id' => $delivered['order_item_id'],
                'is_review' => true,
                'comment' => 'Race second review',
                'rating' => 5,
                'verified_purchase' => true,
                'moderation_status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } finally {
            // Confirm private comment stays isolated from public product endpoints
            $detail = $this->getJson('/api/api-products/'.encrypt($fx['product']->product_id))->assertOk()->json('0');
            $this->assertSame([], $detail['comments']);
            $this->assertSame(0, $detail['rating_summary']['review_count']);
            $this->assertSame([], $detail['reviews']);

            // Other customer cannot edit buyer's review -> 403
            Sanctum::actingAs($fx['otherCustomer'], ['*']);
            $this->patchJson("/api/reviews/{$reviewId}", [
                'rating' => 1,
                'comment' => 'Unauthorized edit attempt by another shopper.',
            ])->assertStatus(403);

            // Owner can edit their own review cleanly (including concise < 10 char text, while rejecting whitespace-only)
            Sanctum::actingAs($fx['buyer'], ['*']);
            $this->patchJson("/api/reviews/{$reviewId}", [
                'rating' => 5,
                'comment' => '   ',
            ])->assertStatus(422);
            $this->patchJson("/api/reviews/{$reviewId}", [
                'rating' => 5,
                'title' => 'Even better after wash',
                'comment' => 'Nice',
                'fit_feedback' => 'true_to_size',
            ])->assertOk()->assertJsonPath('review.rating', 5)->assertJsonPath('review.moderation_status', 'pending');
        }
    }

    public function test_admin_moderation_authorization_snapshots_pii_escaping_and_analytics(): void
    {
        $fx = $this->seedFixture();
        $orderA = $this->createOrderWithItem($fx['buyer']->customer_id, $fx['product'], $fx['variant']);
        $orderB = $this->createOrderWithItem($fx['otherCustomer']->customer_id, $fx['product'], $fx['variant']);

        Sanctum::actingAs($fx['buyer'], ['*']);
        $revA = $this->postJson("/api/order-items/{$orderA['order_item_id']}/review", [
            'rating' => 5,
            'title' => 'Amazing weave <script>alert(1)</script>',
            'comment' => 'Loved the texture! Never faded <img src=x onerror=alert(2)>.',
            'fit_feedback' => 'true_to_size',
        ])->assertStatus(201)->json('review.review_id');

        Sanctum::actingAs($fx['otherCustomer'], ['*']);
        $revB = $this->postJson("/api/order-items/{$orderB['order_item_id']}/review", [
            'rating' => 2,
            'title' => 'Slightly tight shoulders',
            'comment' => 'Honest negative fit critique around the upper sleeve seam.',
            'fit_feedback' => 'runs_small',
        ])->assertStatus(201)->json('review.review_id');

        // Rename live masters to prove published reviews retain historical variant snapshot attributes
        $fx['colour']->update(['name' => 'Renamed Navy']);
        DB::table('sizes')->where('size_id', $fx['sizeId'])->update(['size_name' => 'XXL-Renamed']);

        // Restricted admin WITHOUT manage-reviews gets 403 and hidden sidebar link
        Auth::forgetGuards();
        $restrictedAdmin = User::factory()->create([
            'manage_catalogue' => false,
            'admin_abilities' => ['view-dashboard', 'manage-orders'],
            'return_abilities' => [],
        ]);
        $this->actingAs($restrictedAdmin, 'web');
        $this->get('/admin/reviews')->assertStatus(403);
        $this->patch("/admin/reviews/{$revA}/moderate", ['decision' => 'publish'])->assertStatus(403);
        $this->post("/admin/reviews/{$revA}/reply", ['admin_reply' => 'Blocked'])->assertStatus(403);
        $this->get('/dashboard')->assertOk()->assertDontSee('Product Reviews');

        // Authorized admin WITH manage-reviews
        $moderator = User::factory()->create([
            'manage_catalogue' => false,
            'admin_abilities' => ['view-dashboard', 'manage-reviews'],
            'return_abilities' => [],
        ]);
        $this->actingAs($moderator, 'web');
        $index = $this->get('/admin/reviews')->assertOk();
        // Verify Blade HTML escapes raw script tag rather than executing XSS
        $index->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        $index->assertDontSee('<script>alert(1)</script>', false);

        // Reject without policy reason is rejected cleanly (policy prevents rejecting purely negative feedback)
        $this->patchJson("/admin/reviews/{$revB}/moderate", [
            'decision' => 'reject',
            'reason' => 'negative_rating',
        ])->assertStatus(422);

        // Tampering customer rating/comment from moderation endpoint is prohibited
        $this->patchJson("/admin/reviews/{$revA}/moderate", [
            'decision' => 'publish',
            'rating' => 1,
        ])->assertStatus(422);

        // Publish both revA (5★) and revB (2★), plus post official admin reply on revB
        $this->patch("/admin/reviews/{$revA}/moderate", ['decision' => 'publish'])->assertRedirect();
        $this->patch("/admin/reviews/{$revB}/moderate", ['decision' => 'publish'])->assertRedirect();
        $this->post("/admin/reviews/{$revB}/reply", [
            'admin_reply' => 'Thank you for sharing sizing feedback; we recommend sizing up for broader shoulders.',
        ])->assertRedirect();

        // Check public product detail & paginated review sorting/filtering + zero PII exposure
        $publicEndpoint = $this->getJson('/api/products/'.encrypt($fx['product']->product_id).'/reviews?sort=highest')->assertOk();
        $publicEndpoint->assertJsonPath('summary.review_count', 2)
            ->assertJsonPath('summary.average_rating', 3.5)
            ->assertJsonPath('summary.fit_breakdown.true_to_size', 1)
            ->assertJsonPath('summary.fit_breakdown.runs_small', 1)
            ->assertJsonPath('reviews.0.rating', 5)
            ->assertJsonPath('reviews.0.author_name', 'Asha M.')
            ->assertJsonPath('reviews.0.purchased_size', 'M')
            ->assertJsonPath('reviews.0.purchased_colour', 'Indigo Blue')
            ->assertJsonPath('reviews.1.rating', 2)
            ->assertJsonPath('reviews.1.admin_reply', 'Thank you for sharing sizing feedback; we recommend sizing up for broader shoulders.');

        $rawPayload = json_encode($publicEndpoint->json());
        $this->assertStringNotContainsString('asha-secret@example.test', $rawPayload);
        $this->assertStringNotContainsString('rohan-secret@example.test', $rawPayload);
        $this->assertStringNotContainsString('9000010001', $rawPayload);

        // Star filter works accurately
        $this->getJson('/api/products/'.encrypt($fx['product']->product_id).'/reviews?rating=2')
            ->assertOk()
            ->assertJsonCount(1, 'reviews')
            ->assertJsonPath('reviews.0.review_id', $revB);

        // Catalog listing also returns batched rating summary
        $catalogProduct = collect($this->getJson('/api/api-products')->assertOk()->json('data'))
            ->firstWhere('style_code', 'VNT-IND-01');
        $this->assertSame(2, $catalogProduct['rating_summary']['review_count']);
        $this->assertSame(3.5, $catalogProduct['rating_summary']['average_rating']);

        // Reject revB -> immediately excluded from public rating count (drops to 1 review / 5.0★)
        $this->patch("/admin/reviews/{$revB}/moderate", [
            'decision' => 'reject',
            'reason' => 'spam_or_promotional',
        ])->assertRedirect();

        $afterReject = $this->getJson('/api/products/'.encrypt($fx['product']->product_id).'/reviews')->assertOk();
        $afterReject->assertJsonPath('summary.review_count', 1)->assertJsonPath('summary.average_rating', 5);

        // Analytics ReviewAnalyticsService counts ONLY published reviews, never pending/rejected/admin replies
        $analytics = app(ReviewAnalyticsService::class)->summary(AnalyticsFilter::fromArray(['preset' => 'last_30_days']));
        $this->assertSame(1, $analytics['total_published']);
        $this->assertSame(5.0, $analytics['average_rating']);
        $this->assertSame(1, $analytics['rating_distribution']['5']['count']);
        $this->assertSame(0, $analytics['rating_distribution']['2']['count']);
    }

    public function test_published_edit_moderation_script_closing_xss_private_isolation_and_analytics_consistency(): void
    {
        $fx = $this->seedFixture();
        $orderA = $this->createOrderWithItem($fx['buyer']->customer_id, $fx['product'], $fx['variant']);
        $orderB = $this->createOrderWithItem($fx['otherCustomer']->customer_id, $fx['product'], $fx['variant']);

        // Private order discussions on the same order_item with rating = 5 must NEVER surface publicly
        Sanctum::actingAs($fx['buyer'], ['*']);
        $this->postJson("/api/order-items/{$orderA['order_item_id']}/comments", [
            'comment' => 'PRIVATE_DISCUSSION_DO_NOT_LEAK',
            'rating' => 5,
        ])->assertOk();

        // Submit two verified reviews, including script-closing XSS payload
        $revA = $this->postJson("/api/order-items/{$orderA['order_item_id']}/review", [
            'rating' => 5,
            'title' => 'Safe? </script><script>window.__xss=1</script>',
            'comment' => 'Great drape! Closing tag attempt </script><img src=x onerror=alert(9)> done.',
            'fit_feedback' => 'true_to_size',
        ])->assertStatus(201)->json('review.review_id');

        Sanctum::actingAs($fx['otherCustomer'], ['*']);
        $revB = $this->postJson("/api/order-items/{$orderB['order_item_id']}/review", [
            'rating' => 3,
            'title' => 'Midweight feel',
            'comment' => 'Good everyday fabric weight, slightly textured.',
            'fit_feedback' => 'runs_small',
        ])->assertStatus(201)->json('review.review_id');

        // Unauthenticated requests to admin moderation routes must be redirected/blocked
        Auth::forgetGuards();
        $this->get('/admin/reviews')->assertRedirect();
        $this->patch("/admin/reviews/{$revA}/moderate", ['decision' => 'publish'])->assertRedirect();
        $this->post("/admin/reviews/{$revA}/reply", ['admin_reply' => 'Blocked'])->assertRedirect();

        // Moderator approves both (average = 4.0, count = 2)
        $moderator = User::factory()->create([
            'manage_catalogue' => false,
            'admin_abilities' => ['view-dashboard', 'manage-reviews'],
            'return_abilities' => [],
        ]);
        $this->actingAs($moderator, 'web');

        $beforeVersion = (int) \Illuminate\Support\Facades\Cache::get('analytics:reviews_version', 0);
        $this->patch("/admin/reviews/{$revA}/moderate", ['decision' => 'publish'])->assertRedirect();
        $this->patch("/admin/reviews/{$revB}/moderate", ['decision' => 'publish'])->assertRedirect();
        $afterPublishVer = (int) \Illuminate\Support\Facades\Cache::get('analytics:reviews_version', 0);
        $this->assertGreaterThan($beforeVersion, $afterPublishVer);

        // Admin Blade escapes </script> cleanly
        $adminHtml = $this->get('/admin/reviews')->assertOk()->getContent();
        $this->assertStringNotContainsString('</script><script>window.__xss=1</script>', $adminHtml);
        $this->assertStringContainsString('&lt;/script&gt;&lt;script&gt;window.__xss=1&lt;/script&gt;', $adminHtml);
        $this->assertStringNotContainsString('PRIVATE_DISCUSSION_DO_NOT_LEAK', $adminHtml);

        $summary1 = $this->getJson('/api/products/'.encrypt($fx['product']->product_id).'/reviews')->assertOk()->json('summary');
        $analytics1 = app(ReviewAnalyticsService::class)->summary(AnalyticsFilter::fromArray(['preset' => 'last_30_days']));
        $this->assertSame(2, $summary1['review_count']);
        $this->assertSame(4.0, (float) $summary1['average_rating']);
        $this->assertSame(2, $analytics1['total_published']);
        $this->assertSame(4.0, $analytics1['average_rating']);

        // Customer edits published review A (rating 5 -> 2): cannot bypass moderation!
        // Attempting to forge moderation_status='published' on PATCH is blocked (422)
        Sanctum::actingAs($fx['buyer'], ['*']);
        $this->patchJson("/api/reviews/{$revA}", [
            'rating' => 2,
            'comment' => 'Bypass attempt to publish edit without review.',
            'moderation_status' => 'published',
        ])->assertStatus(422);

        $editResp = $this->patchJson("/api/reviews/{$revA}", [
            'rating' => 2,
            'title' => 'Edited review text',
            'comment' => 'Updated review after wearing several times; shrunk slightly.',
            'fit_feedback' => 'runs_small',
        ])->assertOk();
        $editResp->assertJsonPath('review.moderation_status', 'pending')
            ->assertJsonPath('review.published_at', null);

        // Immediately excluded from BOTH public API/summary AND Analytics until re-approved
        $afterEditVer = (int) \Illuminate\Support\Facades\Cache::get('analytics:reviews_version', 0);
        $this->assertGreaterThan($afterPublishVer, $afterEditVer);

        $summary2 = $this->getJson('/api/products/'.encrypt($fx['product']->product_id).'/reviews')->assertOk()->json('summary');
        $analytics2 = app(ReviewAnalyticsService::class)->summary(AnalyticsFilter::fromArray(['preset' => 'last_30_days']));
        $this->assertSame(1, $summary2['review_count']);
        $this->assertSame(3.0, (float) $summary2['average_rating']);
        $this->assertSame(1, $analytics2['total_published']);
        $this->assertSame(3.0, $analytics2['average_rating']);

        // Re-approve edited review A (avg becomes (2 + 3) / 2 = 2.5, count = 2), then reject revB (avg = 2.0, count = 1)
        $this->actingAs($moderator, 'web');
        $this->patch("/admin/reviews/{$revA}/moderate", ['decision' => 'publish'])->assertRedirect();
        $summary3 = $this->getJson('/api/products/'.encrypt($fx['product']->product_id).'/reviews')->assertOk()->json('summary');
        $analytics3 = app(ReviewAnalyticsService::class)->summary(AnalyticsFilter::fromArray(['preset' => 'last_30_days']));
        $this->assertSame(2, $summary3['review_count']);
        $this->assertSame(2.5, (float) $summary3['average_rating']);
        $this->assertSame(2, $analytics3['total_published']);
        $this->assertSame(2.5, $analytics3['average_rating']);

        $this->patch("/admin/reviews/{$revB}/moderate", ['decision' => 'reject', 'reason' => 'off_topic'])->assertRedirect();
        $summary4 = $this->getJson('/api/products/'.encrypt($fx['product']->product_id).'/reviews')->assertOk()->json('summary');
        $analytics4 = app(ReviewAnalyticsService::class)->summary(AnalyticsFilter::fromArray(['preset' => 'last_30_days']));
        $this->assertSame(1, $summary4['review_count']);
        $this->assertSame(2.0, (float) $summary4['average_rating']);
        $this->assertSame(1, $analytics4['total_published']);
        $this->assertSame(2.0, $analytics4['average_rating']);

        // Confirm private discussion still absent from all public product endpoints
        $prodDetailRaw = json_encode($this->getJson('/api/api-products/'.encrypt($fx['product']->product_id))->assertOk()->json());
        $prodIndexRaw = json_encode($this->getJson('/api/api-products')->assertOk()->json());
        $this->assertStringNotContainsString('PRIVATE_DISCUSSION_DO_NOT_LEAK', $prodDetailRaw);
        $this->assertStringNotContainsString('PRIVATE_DISCUSSION_DO_NOT_LEAK', $prodIndexRaw);
    }
}
