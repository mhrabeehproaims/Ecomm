<?php

namespace App\Services\Analytics;

use App\Models\ClothingMaster;
use App\Models\Product;
use App\Support\Analytics\AnalyticsFilter;
use Illuminate\Support\Facades\DB;

final class ProductAnalyticsService
{
    public function __construct(private SalesAnalyticsService $sales) {}

    public function report(AnalyticsFilter $filter, bool $canFinancials, bool $canReturns): array
    {
        $rawItems = $this->sales->scopedItemsBase($filter->start, $filter->end, $filter)
            ->leftJoin('product_variants as pv', 'pv.variant_id', '=', 'oi.variant_id')
            ->select([
                'oi.order_id',
                'oi.product_id',
                'oi.variant_id',
                'oi.quantity',
                'oi.total',
                'oi.variant_snapshot',
                'p.product_name',
                'p.style_code',
                'pv.sku as live_sku',
            ])
            ->get();

        $colourHexMap = ClothingMaster::where('kind', 'colours')
            ->get(['name', 'hex'])
            ->mapWithKeys(fn ($c) => [strtolower(trim((string) $c->name)) => $c->hex ?: '#800B45'])
            ->all();

        $byProduct = [];
        $byVariant = [];
        $byColour = [];
        $bySize = [];

        foreach ($rawItems as $row) {
            $snapshot = is_string($row->variant_snapshot) ? json_decode($row->variant_snapshot, true) : null;
            $hasSnapshot = is_array($snapshot) && $snapshot !== [];

            $pid = (int) $row->product_id;
            $qty = (int) $row->quantity;
            $rev = (float) $row->total;

            if (! isset($byProduct[$pid])) {
                $byProduct[$pid] = [
                    'product_id' => $pid,
                    'name' => $hasSnapshot && ! empty($snapshot['name']) ? (string) $snapshot['name'] : (string) $row->product_name,
                    'style_code' => $row->style_code,
                    'units_sold' => 0,
                    'revenue' => 0.0,
                    'order_ids' => [],
                ];
            }
            $byProduct[$pid]['units_sold'] += $qty;
            $byProduct[$pid]['revenue'] += $rev;
            $byProduct[$pid]['order_ids'][(int) $row->order_id] = true;

            $colourLabel = $hasSnapshot && ! empty($snapshot['colour']) ? trim((string) $snapshot['colour']) : 'Legacy / Unspecified';
            $sizeLabel = $hasSnapshot && ! empty($snapshot['size']) ? trim((string) $snapshot['size']) : 'Legacy / Unspecified';
            $skuLabel = $hasSnapshot && ! empty($snapshot['sku']) ? trim((string) $snapshot['sku']) : ($row->variant_id ? ($row->live_sku ?: 'VAR-'.$row->variant_id) : 'LEGACY-'.$pid);

            $variantKey = $pid.'::'.($row->variant_id ?? 'legacy').'::'.$skuLabel;
            if (! isset($byVariant[$variantKey])) {
                $byVariant[$variantKey] = [
                    'product_id' => $pid,
                    'variant_id' => $row->variant_id ? (int) $row->variant_id : null,
                    'product_name' => $byProduct[$pid]['name'],
                    'sku' => $skuLabel,
                    'colour' => $colourLabel,
                    'size' => $sizeLabel,
                    'snapshot_backed' => $hasSnapshot,
                    'units_sold' => 0,
                    'revenue' => 0.0,
                ];
            }
            $byVariant[$variantKey]['units_sold'] += $qty;
            $byVariant[$variantKey]['revenue'] += $rev;

            if (! isset($byColour[$colourLabel])) {
                $byColour[$colourLabel] = [
                    'colour' => $colourLabel,
                    'hex' => $colourHexMap[strtolower($colourLabel)] ?? ($colourLabel === 'Legacy / Unspecified' ? '#81767C' : '#800B45'),
                    'units_sold' => 0,
                    'revenue' => 0.0,
                ];
            }
            $byColour[$colourLabel]['units_sold'] += $qty;
            $byColour[$colourLabel]['revenue'] += $rev;

            if (! isset($bySize[$sizeLabel])) {
                $bySize[$sizeLabel] = [
                    'size' => $sizeLabel,
                    'units_sold' => 0,
                    'revenue' => 0.0,
                ];
            }
            $bySize[$sizeLabel]['units_sold'] += $qty;
            $bySize[$sizeLabel]['revenue'] += $rev;
        }

        // First-party event engagement grouped cleanly by product_id
        $eventQuery = DB::table('storefront_analytics_events as sae')
            ->join('storefront_analytics_sessions as sas', 'sas.session_id', '=', 'sae.session_id')
            ->where('sas.is_bot', false)
            ->whereBetween('sae.occurred_at', [$filter->start, $filter->end])
            ->whereNotNull('sae.product_id')
            ->whereIn('sae.event_name', ['view_item', 'add_to_cart']);

        if ($filter->hasScopedCatalogueFilters()) {
            $eventQuery->join('products as p_ev', 'p_ev.product_id', '=', 'sae.product_id');
            if ($filter->categoryId !== null) {
                $eventQuery->where('p_ev.category_id', $filter->categoryId);
            }
            if ($filter->brandId !== null) {
                $eventQuery->where('p_ev.brand_id', $filter->brandId);
            }
            if ($filter->productId !== null) {
                $eventQuery->where('sae.product_id', $filter->productId);
            }
        }

        $engagementRows = $eventQuery
            ->selectRaw("sae.product_id,
                SUM(CASE WHEN sae.event_name = 'view_item' THEN 1 ELSE 0 END) as view_count,
                COUNT(DISTINCT CASE WHEN sae.event_name = 'view_item' THEN sae.session_id END) as view_sessions,
                SUM(CASE WHEN sae.event_name = 'add_to_cart' THEN 1 ELSE 0 END) as cart_adds")
            ->groupBy('sae.product_id')
            ->get()
            ->keyBy('product_id');

        // Session-cohort product conversions: distinct sessions that viewed product_id AND completed a valid non-replacement order containing that product_id
        $convertedSessionRows = DB::table('storefront_analytics_events as view_ev')
            ->join('storefront_analytics_sessions as sas', 'sas.session_id', '=', 'view_ev.session_id')
            ->join('storefront_analytics_events as pur_ev', function ($join) use ($filter) {
                $join->on('pur_ev.session_id', '=', 'view_ev.session_id')
                    ->where('pur_ev.event_name', '=', 'purchase')
                    ->whereBetween('pur_ev.occurred_at', [$filter->start, $filter->end]);
            })
            ->join('orders as o', 'o.order_id', '=', 'pur_ev.order_id')
            ->join('order_items as oi', function ($join) {
                $join->on('oi.order_id', '=', 'o.order_id')
                    ->on('oi.product_id', '=', 'view_ev.product_id');
            })
            ->where('sas.is_bot', false)
            ->where('view_ev.event_name', 'view_item')
            ->whereNotNull('view_ev.product_id')
            ->whereBetween('view_ev.occurred_at', [$filter->start, $filter->end])
            ->whereNull('o.reference_order_id')
            ->where('o.status', '!=', 'rejected')
            ->whereNotIn(DB::raw("COALESCE(o.payment_status, '')"), ['cancelled', 'expired', 'failed'])
            ->selectRaw('view_ev.product_id, COUNT(DISTINCT view_ev.session_id) as converted_sessions')
            ->groupBy('view_ev.product_id')
            ->pluck('converted_sessions', 'product_id')
            ->all();

        $returnedQtyMap = [];
        if ($canReturns) {
            $returnedQtyMap = DB::table('sales_return_items as sri')
                ->join('sales_returns as sr', 'sr.return_id', '=', 'sri.sales_return_id')
                ->whereBetween('sr.return_date', [$filter->start, $filter->end])
                ->selectRaw('sri.product_id, COALESCE(SUM(sri.quantity), 0) as returned_qty')
                ->groupBy('sri.product_id')
                ->pluck('returned_qty', 'product_id')
                ->all();
        }

        $allProductIds = array_values(array_unique(array_merge(
            array_keys($byProduct),
            $engagementRows->keys()->map(fn ($id) => (int) $id)->all()
        )));

        $productModels = $allProductIds === []
            ? collect()
            : Product::with(['primaryImage', 'category', 'brand'])
                ->whereIn('product_id', $allProductIds)
                ->get()
                ->keyBy('product_id');

        $catalogMetrics = [];
        foreach ($allProductIds as $pid) {
            $model = $productModels->get($pid);
            $sold = $byProduct[$pid]['units_sold'] ?? 0;
            $ordersCount = isset($byProduct[$pid]['order_ids']) ? count($byProduct[$pid]['order_ids']) : 0;
            $rev = $byProduct[$pid]['revenue'] ?? 0.0;
            $eng = $engagementRows->get($pid);
            $views = (int) ($eng->view_count ?? 0);
            $viewSessions = (int) ($eng->view_sessions ?? 0);
            $cartAdds = (int) ($eng->cart_adds ?? 0);
            $convertedSessions = (int) ($convertedSessionRows[$pid] ?? 0);
            $returned = $canReturns ? (int) ($returnedQtyMap[$pid] ?? 0) : null;

            $catalogMetrics[$pid] = [
                'product_id' => $pid,
                'name' => $model?->product_name ?? ($byProduct[$pid]['name'] ?? 'Product #'.$pid),
                'style_code' => $model?->style_code,
                'category' => $model?->category?->categ_name ?? 'Uncategorised',
                'brand' => $model?->brand?->brand_name ?? 'Unbranded',
                'thumbnail_url' => $model?->primaryImage?->image_url,
                'orders_count' => $ordersCount,
                'units_sold' => $sold,
                'revenue' => $canFinancials ? round($rev, 2) : null,
                'views' => $views,
                'view_sessions' => $viewSessions,
                'converted_sessions' => $convertedSessions,
                'cart_adds' => $cartAdds,
                'conversion_rate' => $viewSessions > 0 ? round(($convertedSessions / $viewSessions) * 100, 1) : null,
                'returned_qty' => $returned,
                'return_rate' => ($canReturns && $sold > 0) ? round(($returned / $sold) * 100, 1) : null,
            ];
        }

        $bestByQuantity = collect($catalogMetrics)->filter(fn ($p) => $p['units_sold'] > 0)->sortByDesc('units_sold')->take(12)->values()->all();
        $bestByRevenue = $canFinancials ? collect($catalogMetrics)->filter(fn ($p) => ($p['revenue'] ?? 0) > 0)->sortByDesc('revenue')->take(12)->values()->all() : [];
        $mostViewed = collect($catalogMetrics)->filter(fn ($p) => $p['views'] > 0)->sortByDesc('views')->take(10)->values()->all();
        $mostAdded = collect($catalogMetrics)->filter(fn ($p) => $p['cart_adds'] > 0)->sortByDesc('cart_adds')->take(10)->values()->all();
        $highViewsLowSales = collect($catalogMetrics)
            ->filter(fn ($p) => $p['views'] >= 3 && ($p['units_sold'] === 0 || ($p['conversion_rate'] !== null && $p['conversion_rate'] < 5)))
            ->sortByDesc('views')
            ->take(10)
            ->values()
            ->all();
        $highReturnProducts = $canReturns
            ? collect($catalogMetrics)->filter(fn ($p) => ($p['returned_qty'] ?? 0) > 0)->sortByDesc('return_rate')->take(10)->values()->all()
            : [];

        $variantsSorted = collect($byVariant)->map(function ($v) use ($canFinancials) {
            $v['revenue'] = $canFinancials ? round($v['revenue'], 2) : null;

            return $v;
        })->sortByDesc('units_sold')->take(15)->values()->all();

        $coloursSorted = collect($byColour)->map(function ($c) use ($canFinancials) {
            $c['revenue'] = $canFinancials ? round($c['revenue'], 2) : null;

            return $c;
        })->sortByDesc('units_sold')->values()->all();

        $sizesSorted = collect($bySize)->map(function ($s) use ($canFinancials) {
            $s['revenue'] = $canFinancials ? round($s['revenue'], 2) : null;

            return $s;
        })->sortByDesc('units_sold')->values()->all();

        return [
            'can_financials' => $canFinancials,
            'best_selling_qty' => $bestByQuantity,
            'best_selling_revenue' => $bestByRevenue,
            'most_viewed' => $mostViewed,
            'most_added_to_cart' => $mostAdded,
            'high_views_low_sales' => $highViewsLowSales,
            'high_return_rate' => $highReturnProducts,
            'best_variants' => $variantsSorted,
            'best_colours' => $coloursSorted,
            'best_sizes' => $sizesSorted,
            'best_categories' => $this->sales->salesByCategory($filter),
            'best_brands' => $this->sales->salesByBrand($filter),
        ];
    }
}
