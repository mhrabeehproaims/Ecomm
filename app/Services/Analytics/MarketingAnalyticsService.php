<?php

namespace App\Services\Analytics;

use App\Support\Analytics\AnalyticsFilter;
use Illuminate\Support\Facades\DB;

final class MarketingAnalyticsService
{
    public function report(AnalyticsFilter $filter, bool $canMarketingRevenue): array
    {
        $sessions = DB::table('storefront_analytics_sessions')
            ->where('is_bot', false)
            ->whereBetween('last_active_at', [$filter->start, $filter->end])
            ->get(['session_id', 'referrer_domain', 'utm_source', 'utm_medium', 'utm_campaign', 'entry_path', 'device_category']);

        $totalSessions = $sessions->count();
        $sources = [];
        $referrers = [];
        $utms = [];
        $landingPages = [];
        $devices = ['mobile' => 0, 'desktop' => 0, 'tablet' => 0, 'unknown' => 0];

        foreach ($sessions as $s) {
            $sourceChannel = $this->classifyChannel($s->utm_source, $s->utm_medium, $s->referrer_domain);
            $sources[$sourceChannel] = ($sources[$sourceChannel] ?? 0) + 1;

            $ref = $s->referrer_domain ?: 'Direct / None';
            $referrers[$ref] = ($referrers[$ref] ?? 0) + 1;

            if ($s->utm_source || $s->utm_medium || $s->utm_campaign) {
                $uKey = ($s->utm_source ?: '(none)').'|'.($s->utm_medium ?: '(none)').'|'.($s->utm_campaign ?: '(none)');
                if (! isset($utms[$uKey])) {
                    $utms[$uKey] = [
                        'utm_source' => $s->utm_source ?: '—',
                        'utm_medium' => $s->utm_medium ?: '—',
                        'utm_campaign' => $s->utm_campaign ?: '—',
                        'sessions' => 0,
                    ];
                }
                $utms[$uKey]['sessions']++;
            }

            $entry = $s->entry_path ?: '/';
            $landingPages[$entry] = ($landingPages[$entry] ?? 0) + 1;

            $dev = in_array($s->device_category, ['mobile', 'desktop', 'tablet'], true) ? $s->device_category : 'unknown';
            $devices[$dev]++;
        }

        arsort($sources);
        arsort($referrers);
        arsort($landingPages);
        usort($utms, fn ($a, $b) => $b['sessions'] <=> $a['sessions']);

        $trafficSources = [];
        foreach ($sources as $label => $cnt) {
            $trafficSources[] = [
                'source' => $label,
                'sessions' => $cnt,
                'share' => $totalSessions > 0 ? round(($cnt / $totalSessions) * 100, 1) : 0.0,
            ];
        }

        $deviceBreakdown = [];
        foreach ($devices as $dev => $cnt) {
            if ($cnt === 0 && $dev === 'unknown') {
                continue;
            }
            $deviceBreakdown[] = [
                'device' => ucfirst($dev),
                'sessions' => $cnt,
                'share' => $totalSessions > 0 ? round(($cnt / $totalSessions) * 100, 1) : 0.0,
            ];
        }

        // Storefront searches
        $searchRows = DB::table('storefront_analytics_events as sae')
            ->join('storefront_analytics_sessions as sas', 'sas.session_id', '=', 'sae.session_id')
            ->where('sas.is_bot', false)
            ->whereIn('sae.event_name', ['search', 'search_no_results'])
            ->whereBetween('sae.occurred_at', [$filter->start, $filter->end])
            ->whereNotNull('sae.search_term')
            ->selectRaw("LOWER(TRIM(sae.search_term)) as term, COUNT(*) as searches,
                SUM(CASE WHEN sae.event_name = 'search_no_results' OR COALESCE(sae.results_count, 0) = 0 THEN 1 ELSE 0 END) as zero_results_hits,
                AVG(COALESCE(sae.results_count, 0)) as avg_results")
            ->groupByRaw('LOWER(TRIM(sae.search_term))')
            ->orderByDesc('searches')
            ->limit(25)
            ->get();

        $popularSearches = $searchRows->take(12)->map(fn ($r) => [
            'term' => $r->term,
            'searches' => (int) $r->searches,
            'avg_results' => round((float) $r->avg_results, 1),
        ])->all();

        $zeroResultSearches = $searchRows
            ->filter(fn ($r) => (int) $r->zero_results_hits > 0)
            ->sortByDesc('zero_results_hits')
            ->take(12)
            ->map(fn ($r) => [
                'term' => $r->term,
                'zero_hits' => (int) $r->zero_results_hits,
                'total_searches' => (int) $r->searches,
            ])
            ->values()
            ->all();

        // Coupon and Offer attribution (revenue gated by permissions)
        $coupons = [];
        $offers = [];
        if ($canMarketingRevenue) {
            $coupons = DB::table('orders as o')
                ->whereBetween('o.created_at', [$filter->start, $filter->end])
                ->whereNull('o.reference_order_id')
                ->where('o.status', '!=', 'rejected')
                ->whereNotIn(DB::raw("COALESCE(o.payment_status, '')"), ['cancelled', 'expired', 'failed'])
                ->whereNotNull('o.coupon_code')
                ->where('o.coupon_code', '!=', '')
                ->selectRaw('o.coupon_code as code, COUNT(*) as uses, COALESCE(SUM(o.total_amount), 0) as attributed_order_value, COALESCE(SUM(o.discount), 0) as total_discount')
                ->groupBy('o.coupon_code')
                ->orderByDesc('attributed_order_value')
                ->limit(15)
                ->get()
                ->map(fn ($r) => [
                    'code' => $r->code,
                    'uses' => (int) $r->uses,
                    'attributed_order_value' => round((float) $r->attributed_order_value, 2),
                    'total_discount' => round((float) $r->total_discount, 2),
                ])
                ->all();

            $offers = DB::table('order_items as oi')
                ->join('orders as o', 'o.order_id', '=', 'oi.order_id')
                ->whereBetween('o.created_at', [$filter->start, $filter->end])
                ->whereNull('o.reference_order_id')
                ->where('o.status', '!=', 'rejected')
                ->whereNotIn(DB::raw("COALESCE(o.payment_status, '')"), ['cancelled', 'expired', 'failed'])
                ->where('oi.offer_applied', 1)
                ->selectRaw('COUNT(DISTINCT oi.order_id) as orders_count, COALESCE(SUM(oi.quantity), 0) as units_sold, COALESCE(SUM(oi.total), 0) as attributed_item_value')
                ->first();

            $offers = [
                'orders_count' => (int) ($offers->orders_count ?? 0),
                'units_sold' => (int) ($offers->units_sold ?? 0),
                'attributed_item_value' => round((float) ($offers->attributed_item_value ?? 0), 2),
                'active_offers_count' => DB::table('offer_zones')->where('status', 1)->count(),
            ];
        }

        return [
            'total_sessions' => $totalSessions,
            'can_marketing_revenue' => $canMarketingRevenue,
            'traffic_sources' => $trafficSources,
            'referring_domains' => collect($referrers)->map(fn ($cnt, $dom) => ['domain' => $dom, 'sessions' => $cnt])->take(10)->values()->all(),
            'utm_campaigns' => array_slice($utms, 0, 15),
            'landing_pages' => collect($landingPages)->map(fn ($cnt, $path) => ['path' => $path, 'sessions' => $cnt])->take(10)->values()->all(),
            'device_breakdown' => $deviceBreakdown,
            'popular_searches' => $popularSearches,
            'zero_result_searches' => $zeroResultSearches,
            'coupons' => $coupons,
            'offers' => $offers,
            'roas_cac_available' => false,
            'attribution_note' => 'Attributed sales reflect orders placed with a coupon/offer/UTM during the session and do not prove causal advertising lift. Ad spend & ROAS are unavailable.',
        ];
    }

    private function classifyChannel(?string $utmSource, ?string $utmMedium, ?string $refDomain): string
    {
        $src = strtolower((string) $utmSource);
        $med = strtolower((string) $utmMedium);
        $ref = strtolower((string) $refDomain);

        if ($src !== '' || $med !== '') {
            if (str_contains($med, 'cpc') || str_contains($med, 'paid') || str_contains($med, 'social') || in_array($src, ['instagram', 'facebook', 'meta'], true)) {
                return 'Campaign / Social';
            }
            if ($src === 'google' || $med === 'organic') {
                return 'Search';
            }

            return 'UTM / '.ucfirst($utmSource ?: $utmMedium);
        }

        if ($ref === '') {
            return 'Direct';
        }
        if (str_contains($ref, 'google.') || str_contains($ref, 'bing.') || str_contains($ref, 'duckduckgo.') || str_contains($ref, 'yahoo.')) {
            return 'Google / Search';
        }
        if (str_contains($ref, 'instagram.') || str_contains($ref, 'facebook.') || str_contains($ref, 'l.instagram.') || str_contains($ref, 't.co') || str_contains($ref, 'pinterest.')) {
            return 'Instagram / Social';
        }

        return 'Referral';
    }
}
