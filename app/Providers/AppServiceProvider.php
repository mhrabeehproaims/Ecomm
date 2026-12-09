<?php

namespace App\Providers;

use App\Models\Product;
use App\Observers\ProductObserver;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Services\Storefront\CatalogInvalidation::class);
        $this->app->bind(\App\Services\Storefront\PaymentGateway::class, \App\Services\Storefront\RazorpayTestGateway::class);
        $this->app->bind(\App\Services\Delivery\DistanceCalculator::class, \App\Services\Delivery\RoadDistanceCalculator::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Illuminate\Support\Facades\Gate::define('manage-catalogue', fn ($user) => $user instanceof \App\Models\User && $user->manage_catalogue === true);
        foreach ([
            'view-dashboard',
            'manage-orders',
            'manage-customers',
            'manage-inventory',
            'manage-coupons',
            'manage-offers',
            'manage-delivery',
            'manage-delivery-charges',
            'manage-policies',
            'manage-content',
            'manage-notifications',
            'manage-reviews',
            'view-analytics',
            'manage-admins',
        ] as $moduleAbility) {
            \Illuminate\Support\Facades\Gate::define($moduleAbility, fn ($user) => $user instanceof \App\Models\User && $user->hasAdminAbility($moduleAbility));
        }
        foreach ([
            'view-returns',
            'approve-returns',
            'receive-returns',
            'inspect-returns',
            'restock-returns',
            'reserve-exchanges',
            'fulfill-exchanges',
            'cancel-exchanges',
            'process-refunds',
        ] as $returnAbility) {
            \Illuminate\Support\Facades\Gate::define($returnAbility, function ($user) use ($returnAbility) {
                if (! $user instanceof \App\Models\User) {
                    return false;
                }
                if (is_array($user->return_abilities)) {
                    return in_array($returnAbility, $user->return_abilities, true);
                }

                return $user->manage_catalogue === true;
            });
        }
        foreach ([\App\Models\Category::class, \App\Models\SubCategory::class, \App\Models\Brand::class, \App\Models\Size::class] as $master) {
            $master::deleting(function ($record) {
                if ($record->products()->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['master' => 'This master is used by products. Deactivate it instead.']);
                }
            });
        }
        Product::deleting(function ($product) {
            if ($product->orderItems()->exists() || $product->variants()->exists() || $product->stock()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['product' => 'Preserve inventory and transaction history by deactivating this product.']);
            }
        });
        \Illuminate\Support\Facades\RateLimiter::for('admin-auth', fn ($request) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by(hash('sha256', $request->ip().'|'.strtolower((string) $request->input('username')))),
            \Illuminate\Cache\RateLimiting\Limit::perMinute(60)->by($request->ip()),
        ]);
        \Illuminate\Support\Facades\RateLimiter::for('customer-auth', fn ($request) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by(hash('sha256', $request->ip().'|'.json_encode($request->input('mobile') ?? $request->input('phone')))),
            \Illuminate\Cache\RateLimiting\Limit::perMinute(60)->by($request->ip()),
        ]);
        \Illuminate\Support\Facades\RateLimiter::for('customer-api', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(300)->by($request->user()?->customer_id ?? $request->ip()));
        \Illuminate\Support\Facades\RateLimiter::for('customer-reviews', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by(($request->user()?->customer_id ?? 'anon').'|'.$request->ip()));
        \Illuminate\Support\Facades\RateLimiter::for('customer-checkout', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by($request->user()?->customer_id ?? $request->ip()));
        \Illuminate\Support\Facades\RateLimiter::for('analytics-ingest', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(90)->by(hash('sha256', ($request->input('session_id') ?? '').'|'.$request->ip())));
        Schema::defaultStringLength(200);
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        Paginator::useBootstrapFive();
        Product::observe(ProductObserver::class);
        foreach ([Product::class, \App\Models\ProductImage::class, \App\Models\ProductDescriptionImage::class,
            \App\Models\Category::class, \App\Models\SubCategory::class, \App\Models\Brand::class,
            \App\Models\FeaturedProduct::class, \App\Models\OfferZone::class, \App\Models\Size::class,
            \App\Models\Unit::class, \App\Models\weight::class, \App\Models\PackagingType::class,
            \App\Models\ProductVariant::class, \App\Models\ClothingMaster::class, \App\Models\Colour::class, \App\Models\SizeChart::class] as $model) {
            $model::observe(\App\Observers\CatalogChangeObserver::class);
        }
    }
}
