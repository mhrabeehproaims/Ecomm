<?php

namespace App\Services\Analytics;

use App\Support\Analytics\AnalyticsFilter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ConversionAnalyticsService
{
    public const ABANDONMENT_MINUTES = 30;

    public function funnel(AnalyticsFilter $filter, bool $includeRevenueOrders = true): array
    {
        $firstEventRaw = DB::table('storefront_analytics_events')->min('occurred_at');
        $firstEventAt = $firstEventRaw
            ? CarbonImmutable::parse($firstEventRaw)->setTimezone(AnalyticsFilter::TIMEZONE)
            : null;

        // Cohort: distinct non-bot sessions with at least one event in the selected date window.
        // Stage progression checks strictly within the same cohort, excluding rejected/cancelled/replacement purchase events.
        $counts = DB::table('storefront_analytics_events as sae')
            ->join('storefront_analytics_sessions as sas', 'sas.session_id', '=', 'sae.session_id')
            ->leftJoin('orders as o', 'o.order_id', '=', 'sae.order_id')
            ->where('sas.is_bot', false)
            ->whereBetween('sae.occurred_at', [$filter->start, $filter->end])
            ->selectRaw("
                COUNT(DISTINCT CASE WHEN sae.event_name IN ('session_start', 'page_view', 'view_item', 'search', 'search_no_results', 'add_to_cart', 'begin_checkout', 'purchase') THEN sae.session_id END) as visited_sessions,
                COUNT(DISTINCT CASE WHEN sae.event_name = 'view_item' THEN sae.session_id END) as viewed_sessions,
                COUNT(DISTINCT CASE WHEN sae.event_name = 'add_to_cart' THEN sae.session_id END) as cart_sessions,
                COUNT(DISTINCT CASE WHEN sae.event_name = 'begin_checkout' THEN sae.session_id END) as checkout_sessions,
                COUNT(DISTINCT CASE WHEN sae.event_name = 'purchase'
                    AND (sae.order_id IS NULL OR (o.order_id IS NOT NULL AND o.status != 'rejected' AND COALESCE(o.payment_status, '') NOT IN ('cancelled', 'expired', 'failed') AND o.reference_order_id IS NULL))
                    THEN sae.session_id END) as purchase_sessions
            ")
            ->first();

        $visited = (int) ($counts->visited_sessions ?? 0);
        $viewed = (int) ($counts->viewed_sessions ?? 0);
        $cart = (int) ($counts->cart_sessions ?? 0);
        $checkout = (int) ($counts->checkout_sessions ?? 0);
        $purchased = (int) ($counts->purchase_sessions ?? 0);

        $cutoff = CarbonImmutable::now(AnalyticsFilter::TIMEZONE)->subMinutes(self::ABANDONMENT_MINUTES);
        $abandonedSessions = DB::table('storefront_analytics_events as sae')
            ->join('storefront_analytics_sessions as sas', 'sas.session_id', '=', 'sae.session_id')
            ->where('sas.is_bot', false)
            ->where('sae.event_name', 'add_to_cart')
            ->whereBetween('sae.occurred_at', [$filter->start, $filter->end])
            ->where('sas.last_active_at', '<=', $cutoff)
            ->whereNotExists(function ($q) use ($filter) {
                $q->selectRaw('1')
                    ->from('storefront_analytics_events as p')
                    ->leftJoin('orders as po', 'po.order_id', '=', 'p.order_id')
                    ->whereColumn('p.session_id', 'sae.session_id')
                    ->where('p.event_name', 'purchase')
                    ->whereBetween('p.occurred_at', [$filter->start, $filter->end])
                    ->whereRaw("(p.order_id IS NULL OR (po.order_id IS NOT NULL AND po.status != 'rejected' AND COALESCE(po.payment_status, '') NOT IN ('cancelled', 'expired', 'failed') AND po.reference_order_id IS NULL))");
            })
            ->distinct('sae.session_id')
            ->count('sae.session_id');

        $stages = [
            ['key' => 'store_visited', 'label' => 'Store visited', 'sessions' => $visited],
            ['key' => 'product_viewed', 'label' => 'Product viewed', 'sessions' => $viewed],
            ['key' => 'added_to_cart', 'label' => 'Added to cart', 'sessions' => $cart],
            ['key' => 'checkout_initiated', 'label' => 'Checkout initiated', 'sessions' => $checkout],
            ['key' => 'order_completed', 'label' => 'Order completed', 'sessions' => $purchased],
        ];

        $prevSessions = null;
        foreach ($stages as $idx => $stage) {
            $s = $stage['sessions'];
            $pctOfVisited = $visited > 0 ? round(($s / $visited) * 100, 1) : 0.0;
            $dropOff = ($prevSessions !== null && $prevSessions > 0)
                ? round(max(0, (($prevSessions - $s) / $prevSessions) * 100), 1)
                : 0.0;
            $stages[$idx]['percent_of_store_visited'] = $pctOfVisited;
            $stages[$idx]['stage_drop_off_percent'] = $idx === 0 ? 0.0 : $dropOff;
            $prevSessions = $s;
        }

        $overallRate = $visited > 0 ? round(($purchased / $visited) * 100, 2) : 0.0;
        $abandonedRate = $cart > 0 ? round(($abandonedSessions / $cart) * 100, 1) : null;

        $historyNote = null;
        if (! $firstEventAt) {
            $historyNote = 'First-party session funnel tracking is ready and awaiting incoming storefront events from deployment.';
        } elseif ($firstEventAt->greaterThan($filter->start)) {
            $historyNote = 'Session funnel instrumentation begins on '.$firstEventAt->format('d M Y, h:i A').' IST; earlier dates in this range lack raw event history.';
        }

        return [
            'cohort_visited_sessions' => $visited,
            'converted_sessions' => $purchased,
            'stages' => $stages,
            'overall_conversion_rate' => $overallRate,
            'abandoned_cart_sessions' => $abandonedSessions,
            'abandoned_cart_rate' => $abandonedRate,
            'abandonment_window_minutes' => self::ABANDONMENT_MINUTES,
            'instrumentation_started_at' => $firstEventAt?->format('d M Y, h:i A').($firstEventAt ? ' IST' : ''),
            'history_note' => $historyNote,
        ];
    }
}
