<?php

namespace App\Services\Analytics;

use App\Support\Analytics\AnalyticsFilter;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

final class InventoryAnalyticsService
{
    public function __construct(private SalesAnalyticsService $sales) {}

    public function report(AnalyticsFilter $filter): array
    {
        $productQuery = DB::table('products as p')
            ->leftJoin('categories as c', 'c.categ_id', '=', 'p.category_id')
            ->leftJoin('brands as b', 'b.brand_id', '=', 'p.brand_id');

        if ($filter->categoryId !== null) {
            $productQuery->where('p.category_id', $filter->categoryId);
        }
        if ($filter->brandId !== null) {
            $productQuery->where('p.brand_id', $filter->brandId);
        }
        if ($filter->productId !== null) {
            $productQuery->where('p.product_id', $filter->productId);
        }

        $products = $productQuery->select([
            'p.product_id',
            'p.product_name',
            'p.style_code',
            'p.status',
            'p.variant_inventory',
            'p.stock',
            'p.category_id',
            'c.categ_name',
            'b.brand_name',
        ])->get()->keyBy('product_id');

        $variantsQuery = DB::table('product_variants as pv')
            ->join('products as p', 'p.product_id', '=', 'pv.product_id')
            ->leftJoin('clothing_masters as col', 'col.id', '=', 'pv.colour_id')
            ->leftJoin('sizes as sz', 'sz.size_id', '=', 'pv.size_id')
            ->leftJoin('categories as c', 'c.categ_id', '=', 'p.category_id');

        if ($filter->categoryId !== null) {
            $variantsQuery->where('p.category_id', $filter->categoryId);
        }
        if ($filter->brandId !== null) {
            $variantsQuery->where('p.brand_id', $filter->brandId);
        }
        if ($filter->productId !== null) {
            $variantsQuery->where('pv.product_id', $filter->productId);
        }
        if ($filter->variantId !== null) {
            $variantsQuery->where('pv.variant_id', $filter->variantId);
        }

        $variants = $variantsQuery->select([
            'pv.variant_id',
            'pv.product_id',
            'pv.sku',
            'pv.stock',
            'pv.minimum_stock',
            'pv.status as variant_status',
            'p.product_name',
            'p.status as product_status',
            'col.name as colour_name',
            'col.hex as colour_hex',
            'sz.size_name',
            'c.categ_name',
        ])->get();

        // Compute canonical ProductInventoryService quantities without double-counting parent & variant stock.
        $parentAggregateAvailable = (int) $products->sum('stock');
        $sellableVariantStock = 0;
        $inactiveVariantStock = 0;
        $lowStockVariants = [];
        $outOfStockVariants = [];
        $variantRows = [];

        foreach ($variants as $v) {
            $vActive = ((int) $v->variant_status === 1) && ((int) $v->product_status === 1);
            $vStock = (int) $v->stock;
            $vMin = (int) $v->minimum_stock;

            if ($vActive) {
                $sellableVariantStock += $vStock;
                if ($vStock <= 0) {
                    $outOfStockVariants[] = $this->formatVariantRow($v);
                } elseif ($vStock <= $vMin) {
                    $lowStockVariants[] = $this->formatVariantRow($v);
                }
            } else {
                $inactiveVariantStock += $vStock;
            }

            $variantRows[] = $this->formatVariantRow($v);
        }

        $legacyActiveStock = (int) $products
            ->filter(fn ($p) => ! $p->variant_inventory && (int) $p->status === 1)
            ->sum('stock');
        $legacyInactiveStock = (int) $products
            ->filter(fn ($p) => ! $p->variant_inventory && (int) $p->status !== 1)
            ->sum('stock');

        $sellableAvailable = $filter->variantId !== null
            ? $sellableVariantStock
            : ($sellableVariantStock + $legacyActiveStock);
        $totalAvailable = $filter->variantId !== null
            ? ($sellableVariantStock + $inactiveVariantStock)
            : $parentAggregateAvailable;

        // Reserved inventory from active checkout holds + replacement holds (neither double-counted against available stock).
        $reservedCheckout = $this->reservedCheckoutUnits($filter);
        $reservedExchange = $this->reservedExchangeUnits($filter);
        $totalReserved = $reservedCheckout + $reservedExchange;
        $physicalInventory = $totalAvailable + $totalReserved;

        // Stock by category
        $byCategory = [];
        foreach ($products as $p) {
            $catName = $p->categ_name ?: 'Uncategorised';
            if (! isset($byCategory[$catName])) {
                $byCategory[$catName] = ['category' => $catName, 'products_count' => 0, 'available_units' => 0];
            }
            $byCategory[$catName]['products_count']++;
            $byCategory[$catName]['available_units'] += (int) $p->stock;
        }
        usort($byCategory, fn ($a, $b) => $b['available_units'] <=> $a['available_units']);

        // Velocity / Slow-moving / Fast-moving using selected period sales
        $soldByProduct = $this->sales->scopedItemsBase($filter->start, $filter->end, $filter)
            ->selectRaw('oi.product_id, COALESCE(SUM(oi.quantity), 0) as units_sold')
            ->groupBy('oi.product_id')
            ->pluck('units_sold', 'product_id')
            ->all();

        $daysCount = max(1, $filter->daysCount());
        $productVelocity = [];
        foreach ($products as $p) {
            $pid = (int) $p->product_id;
            $avail = (int) $p->stock;
            $sold = (int) ($soldByProduct[$pid] ?? 0);
            $sellThrough = ($sold + $avail) > 0 ? round(($sold / ($sold + $avail)) * 100, 1) : 0.0;
            $dailyVelocity = $sold / $daysCount;
            $daysOfCover = ($dailyVelocity > 0 && $avail > 0) ? round($avail / $dailyVelocity, 1) : null;

            $productVelocity[] = [
                'product_id' => $pid,
                'name' => $p->product_name,
                'category' => $p->categ_name ?: 'Uncategorised',
                'brand' => $p->brand_name ?: 'Unbranded',
                'available_stock' => $avail,
                'units_sold' => $sold,
                'sell_through_rate' => $sellThrough,
                'days_of_cover' => $daysOfCover,
                'status' => (int) $p->status === 1 ? 'Active' : 'Inactive',
            ];
        }

        $fastMoving = collect($productVelocity)->filter(fn ($p) => $p['units_sold'] > 0)->sortByDesc('units_sold')->take(10)->values()->all();
        $slowMoving = collect($productVelocity)->filter(fn ($p) => $p['available_stock'] > 0 && $p['units_sold'] <= 1)->sortByDesc('available_stock')->take(10)->values()->all();
        $byProduct = collect($productVelocity)->sortByDesc('available_stock')->take(15)->values()->all();

        return [
            'summary' => [
                'total_available' => $totalAvailable,
                'sellable_available' => $sellableAvailable,
                'inactive_inventory' => $inactiveVariantStock + $legacyInactiveStock,
                'reserved_checkout' => $reservedCheckout,
                'reserved_exchange' => $reservedExchange,
                'total_reserved' => $totalReserved,
                'physical_inventory' => $physicalInventory,
                'low_stock_count' => count($lowStockVariants),
                'out_of_stock_count' => count($outOfStockVariants),
                'slow_moving_count' => collect($productVelocity)->filter(fn ($p) => $p['available_stock'] > 0 && $p['units_sold'] === 0)->count(),
                'overall_sell_through_rate' => ($totalAvailable + array_sum($soldByProduct)) > 0
                    ? round((array_sum($soldByProduct) / (array_sum($soldByProduct) + $totalAvailable)) * 100, 1)
                    : 0.0,
            ],
            'by_category' => array_values($byCategory),
            'by_product' => $byProduct,
            'by_variant' => collect($variantRows)->sortBy('stock')->take(25)->values()->all(),
            'low_stock_variants' => $lowStockVariants,
            'out_of_stock_variants' => $outOfStockVariants,
            'fast_moving' => $fastMoving,
            'slow_moving' => $slowMoving,
            'movement_trend' => $this->movementTrend($filter),
        ];
    }

    private function formatVariantRow(object $v): array
    {
        return [
            'variant_id' => (int) $v->variant_id,
            'product_id' => (int) $v->product_id,
            'product_name' => $v->product_name,
            'sku' => $v->sku,
            'colour' => $v->colour_name ?: 'Default',
            'colour_hex' => $v->colour_hex ?: '#81767C',
            'size' => $v->size_name ?: 'Default',
            'stock' => (int) $v->stock,
            'minimum_stock' => (int) $v->minimum_stock,
            'status' => ((int) $v->variant_status === 1 && (int) $v->product_status === 1) ? 'Active' : 'Inactive',
        ];
    }

    private function reservedCheckoutUnits(AnalyticsFilter $filter): int
    {
        $rows = DB::table('storefront_checkouts')
            ->where('state', 'reserved')
            ->get(['breakdown']);

        $total = 0;
        foreach ($rows as $row) {
            $breakdown = json_decode((string) $row->breakdown, true);
            foreach ($breakdown['items'] ?? [] as $item) {
                if ($filter->productId !== null && (int) ($item['product_id'] ?? 0) !== $filter->productId) {
                    continue;
                }
                if ($filter->variantId !== null && (int) ($item['variant_id'] ?? 0) !== $filter->variantId) {
                    continue;
                }
                $total += (int) ($item['quantity'] ?? 0);
            }
        }

        return $total;
    }

    private function reservedExchangeUnits(AnalyticsFilter $filter): int
    {
        $q = DB::table('storefront_replacement_reservations as srr')
            ->join('products as p', 'p.product_id', '=', 'srr.product_id')
            ->where('srr.state', 'reserved');

        if ($filter->categoryId !== null) {
            $q->where('p.category_id', $filter->categoryId);
        }
        if ($filter->brandId !== null) {
            $q->where('p.brand_id', $filter->brandId);
        }
        if ($filter->productId !== null) {
            $q->where('srr.product_id', $filter->productId);
        }
        if ($filter->variantId !== null) {
            $q->where('srr.replacement_variant_id', $filter->variantId);
        }

        return (int) ($q->sum('srr.quantity') ?? 0);
    }

    private function movementTrend(AnalyticsFilter $filter): array
    {
        $q = DB::table('stock_management as sm')
            ->join('products as p', 'p.product_id', '=', 'sm.product_id')
            ->whereBetween('sm.created_at', [$filter->start, $filter->end]);

        if ($filter->categoryId !== null) {
            $q->where('p.category_id', $filter->categoryId);
        }
        if ($filter->brandId !== null) {
            $q->where('p.brand_id', $filter->brandId);
        }
        if ($filter->productId !== null) {
            $q->where('sm.product_id', $filter->productId);
        }
        if ($filter->variantId !== null) {
            $q->where('sm.variant_id', $filter->variantId);
        }

        $daily = $q->selectRaw("DATE(sm.created_at) as day,
            COALESCE(SUM(CASE WHEN sm.stock_status = 'in_stock' THEN sm.quantity ELSE 0 END), 0) as units_in,
            COALESCE(SUM(CASE WHEN sm.stock_status != 'in_stock' THEN sm.quantity ELSE 0 END), 0) as units_out")
            ->groupByRaw('DATE(sm.created_at)')
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $buckets = [];
        foreach (CarbonPeriod::create($filter->start->startOfDay(), '1 day', $filter->end->startOfDay()) as $date) {
            $tzDate = CarbonImmutable::instance($date)->setTimezone(AnalyticsFilter::TIMEZONE);
            $dayKey = $tzDate->toDateString();
            [$bucketKey, $label] = match ($filter->granularity) {
                'monthly' => [$tzDate->format('Y-m'), $tzDate->format('M Y')],
                'weekly' => [$tzDate->format('o-\WW'), 'W'.$tzDate->format('W · d M')],
                default => [$dayKey, $tzDate->format('d M')],
            };

            if (! isset($buckets[$bucketKey])) {
                $buckets[$bucketKey] = ['key' => $bucketKey, 'label' => $label, 'units_in' => 0, 'units_out' => 0];
            }
            $row = $daily->get($dayKey);
            if ($row) {
                $buckets[$bucketKey]['units_in'] += (int) $row->units_in;
                $buckets[$bucketKey]['units_out'] += (int) $row->units_out;
            }
        }

        return array_values($buckets);
    }
}
