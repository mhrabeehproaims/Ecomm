<?php

namespace App\Services\Analytics;

use App\Support\Analytics\AnalyticsFilter;
use Illuminate\Support\Facades\DB;

final class OverviewAnalyticsService
{
    public function __construct(
        private SalesAnalyticsService $sales,
        private ProductAnalyticsService $products,
        private InventoryAnalyticsService $inventory,
        private ReturnsAnalyticsService $returns,
        private VisitorAnalyticsService $visitors,
        private ConversionAnalyticsService $conversion,
        private MarketingAnalyticsService $marketing,
    ) {}

    public function build(AnalyticsFilter $filter, array $caps): array
    {
        $visitorCurrent = $this->visitors->periodMetrics($filter->start, $filter->end);
        $visitorPrev = $filter->compare ? $this->visitors->periodMetrics($filter->prevStart, $filter->prevEnd) : null;
        $funnel = $this->conversion->funnel($filter, $caps['financials']);
        $live = $this->visitors->liveSnapshot($caps['financials']);
        $marketing = $this->marketing->report($filter, $caps['marketing_revenue']);
        $productData = $this->products->report($filter, $caps['financials'], $caps['returns']);

        $salesSummary = $caps['financials'] ? $this->sales->summary($filter) : null;
        $salesTrend = $caps['financials'] ? $this->sales->trendSeries($filter) : [];
        $inventorySummary = $caps['inventory'] ? $this->inventory->report($filter)['summary'] : null;
        $returnsSummary = $caps['returns'] ? $this->returns->report($filter) : null;

        $activeProductsCount = DB::table('products')->where('status', 1)->count();
        $availableVariantsCount = DB::table('product_variants as pv')
            ->join('products as p', 'p.product_id', '=', 'pv.product_id')
            ->where('p.status', 1)
            ->where('pv.status', 1)
            ->where('pv.stock', '>', 0)
            ->count();

        $visitorsDelta = AnalyticsMetricDefinitions::percentChange(
            $visitorCurrent['sessions'],
            $visitorPrev['sessions'] ?? null
        );

        return [
            'caps' => $caps,
            'visitors' => [
                'current' => $visitorCurrent,
                'previous' => $visitorPrev,
                'delta' => $visitorsDelta,
            ],
            'sales' => $salesSummary,
            'sales_trend' => $salesTrend,
            'funnel' => $funnel,
            'live' => $live,
            'products' => $productData,
            'inventory' => $inventorySummary,
            'returns' => $returnsSummary,
            'marketing' => $marketing,
            'catalogue_counts' => [
                'active_products' => $activeProductsCount,
                'available_variants' => $availableVariantsCount,
            ],
            'definitions' => AnalyticsMetricDefinitions::definitions(),
        ];
    }
}
