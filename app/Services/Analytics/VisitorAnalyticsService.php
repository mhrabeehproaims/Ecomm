<?php

namespace App\Services\Analytics;

use App\Support\Analytics\AnalyticsFilter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class VisitorAnalyticsService
{
    public const LIVE_WINDOW_MINUTES = 5;

    public const SHOPPING_WINDOW_MINUTES = 30;

    public const CART_INACTIVITY_MINUTES = 60;

    public function periodMetrics(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $sessionQuery = DB::table('storefront_analytics_sessions')
            ->where('is_bot', false)
            ->whereBetween('last_active_at', [$start, $end]);

        $sessions = (int) $sessionQuery->count('session_id');
        $pageViews = (int) (clone $sessionQuery)->sum('page_views_count');
        $authCustomers = (int) (clone $sessionQuery)->whereNotNull('customer_id')->distinct('customer_id')->count('customer_id');

        if ($sessions === 0) {
            // Fall back cleanly to legacy visits table when new session table has not yet collected traffic
            $legacySessions = (int) DB::table('visits')
                ->whereBetween('visited_at', [$start, $end])
                ->distinct('session_id')
                ->count('session_id');
            if ($legacySessions > 0) {
                $sessions = $legacySessions;
                $pageViews = $legacySessions;
            }
        }

        return [
            'sessions' => $sessions,
            'page_views' => $pageViews,
            'authenticated_customers' => $authCustomers,
        ];
    }

    public function liveSnapshot(bool $canFinancials = false): array
    {
        $now = CarbonImmutable::now(AnalyticsFilter::TIMEZONE);
        $liveCutoff = $now->subMinutes(self::LIVE_WINDOW_MINUTES);
        $shopCutoff = $now->subMinutes(self::SHOPPING_WINDOW_MINUTES);
        $todayStart = $now->startOfDay();

        $activeVisitors = DB::table('storefront_analytics_sessions')
            ->where('is_bot', false)
            ->where('last_active_at', '>=', $liveCutoff)
            ->distinct('session_id')
            ->count('session_id');

        $activeAuthFromSessions = DB::table('storefront_analytics_sessions')
            ->where('is_bot', false)
            ->where('last_active_at', '>=', $liveCutoff)
            ->whereNotNull('customer_id')
            ->distinct('customer_id')
            ->count('customer_id');

        $activeAuthFromCustomers = DB::table('customers')
            ->where('last_seen_at', '>=', $liveCutoff)
            ->count();

        $activeAuthenticatedCustomers = max($activeAuthFromSessions, $activeAuthFromCustomers);

        $visitorsToday = DB::table('storefront_analytics_sessions')
            ->where('is_bot', false)
            ->where('last_active_at', '>=', $todayStart)
            ->distinct('session_id')
            ->count('session_id');

        if ($visitorsToday === 0) {
            $visitorsToday = DB::table('visits')
                ->where('visited_at', '>=', $todayStart)
                ->distinct('session_id')
                ->count('session_id');
        }

        $activeShoppingSessions = DB::table('storefront_analytics_events as sae')
            ->join('storefront_analytics_sessions as sas', 'sas.session_id', '=', 'sae.session_id')
            ->where('sas.is_bot', false)
            ->where('sae.occurred_at', '>=', $shopCutoff)
            ->whereIn('sae.event_name', ['view_item', 'add_to_cart'])
            ->distinct('sae.session_id')
            ->count('sae.session_id');

        $activeCarts = DB::table('carts')
            ->where('updated_at', '>=', $now->subMinutes(self::CART_INACTIVITY_MINUTES))
            ->distinct('user_id')
            ->count('user_id');

        $totalOpenCarts = DB::table('carts')->distinct('user_id')->count('user_id');

        $reservedCheckouts = DB::table('storefront_checkouts')
            ->where('state', 'reserved')
            ->where('expires_at', '>', $now)
            ->count();

        $recentBeginCheckout = DB::table('storefront_analytics_events as sae')
            ->join('storefront_analytics_sessions as sas', 'sas.session_id', '=', 'sae.session_id')
            ->where('sas.is_bot', false)
            ->where('sae.event_name', 'begin_checkout')
            ->where('sae.occurred_at', '>=', $shopCutoff)
            ->distinct('sae.session_id')
            ->count('sae.session_id');

        $checkingOut = max($reservedCheckouts, $recentBeginCheckout);

        $purchasesToday = DB::table('orders')
            ->whereBetween('created_at', [$todayStart, $now])
            ->whereNull('reference_order_id')
            ->where('status', '!=', 'rejected')
            ->whereNotIn(DB::raw("COALESCE(payment_status, '')"), ['cancelled', 'expired', 'failed'])
            ->count();

        $recentPages = DB::table('storefront_analytics_events as sae')
            ->join('storefront_analytics_sessions as sas', 'sas.session_id', '=', 'sae.session_id')
            ->where('sas.is_bot', false)
            ->whereIn('sae.event_name', ['page_view', 'view_item', 'search'])
            ->where('sae.occurred_at', '>=', $now->subMinutes(60))
            ->whereNotNull('sae.page_path')
            ->selectRaw('sae.page_path, COUNT(*) as views, COUNT(DISTINCT sae.session_id) as sessions, MAX(sae.occurred_at) as last_seen')
            ->groupBy('sae.page_path')
            ->orderByDesc('views')
            ->limit(8)
            ->get()
            ->map(fn ($r) => [
                'path' => $r->page_path,
                'views' => (int) $r->views,
                'sessions' => (int) $r->sessions,
                'last_seen' => CarbonImmutable::parse($r->last_seen)->setTimezone(AnalyticsFilter::TIMEZONE)->format('h:i A'),
            ])
            ->all();

        $recentProducts = DB::table('storefront_analytics_events as sae')
            ->join('storefront_analytics_sessions as sas', 'sas.session_id', '=', 'sae.session_id')
            ->join('products as p', 'p.product_id', '=', 'sae.product_id')
            ->where('sas.is_bot', false)
            ->where('sae.event_name', 'view_item')
            ->where('sae.occurred_at', '>=', $now->subMinutes(60))
            ->selectRaw('p.product_id, p.product_name, COUNT(*) as views, MAX(sae.occurred_at) as last_seen')
            ->groupBy('p.product_id', 'p.product_name')
            ->orderByDesc('views')
            ->limit(6)
            ->get()
            ->map(fn ($r) => [
                'product_id' => (int) $r->product_id,
                'name' => $r->product_name,
                'views' => (int) $r->views,
                'last_seen' => CarbonImmutable::parse($r->last_seen)->setTimezone(AnalyticsFilter::TIMEZONE)->format('h:i A'),
            ])
            ->all();

        $recentAnonymous = DB::table('storefront_analytics_events as sae')
            ->join('storefront_analytics_sessions as sas', 'sas.session_id', '=', 'sae.session_id')
            ->where('sas.is_bot', false)
            ->whereNull('sae.customer_id')
            ->orderByDesc('sae.occurred_at')
            ->limit(12)
            ->get(['sae.event_name', 'sae.page_path', 'sae.device_category', 'sae.occurred_at', 'sae.product_id'])
            ->map(fn ($r) => [
                'event_name' => $r->event_name,
                'page_path' => $r->page_path ?: '/',
                'device' => ucfirst((string) ($r->device_category ?: 'unknown')),
                'product_id' => $r->product_id ? (int) $r->product_id : null,
                'time' => CarbonImmutable::parse($r->occurred_at)->setTimezone(AnalyticsFilter::TIMEZONE)->format('h:i:s A'),
            ])
            ->all();

        return [
            'live_window_minutes' => self::LIVE_WINDOW_MINUTES,
            'shopping_window_minutes' => self::SHOPPING_WINDOW_MINUTES,
            'active_visitors' => $activeVisitors,
            'active_authenticated_customers' => $activeAuthenticatedCustomers,
            'visitors_today' => $visitorsToday,
            'active_shopping_sessions' => $activeShoppingSessions,
            'active_carts' => $activeCarts,
            'total_open_carts' => $totalOpenCarts,
            'checking_out' => $checkingOut,
            'purchases_today' => $canFinancials ? $purchasesToday : null,
            'recent_pages' => $recentPages,
            'recent_products' => $recentProducts,
            'recent_anonymous_activity' => $recentAnonymous,
            'geo_available' => false,
            'geo_note' => 'Geographical activity requires consent-approved CDN country headers or privacy-safe GeoIP; no approximate locations are fabricated.',
            'refreshed_at' => $now->format('d M Y, h:i:s A').' IST',
            'refreshed_at_iso' => $now->toIso8601String(),
        ];
    }
}
