<?php

namespace App\Services\Analytics;

use App\Models\ClothingMaster;
use App\Support\Analytics\AnalyticsFilter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ReturnsAnalyticsService
{
    public function __construct(private SalesAnalyticsService $sales) {}

    public function report(AnalyticsFilter $filter): array
    {
        $current = $this->periodMetrics($filter->start, $filter->end, $filter);
        $previous = $filter->compare
            ? $this->periodMetrics($filter->prevStart, $filter->prevEnd, $filter)
            : null;

        $itemsQuery = DB::table('sales_return_items as sri')
            ->join('sales_returns as sr', 'sr.return_id', '=', 'sri.sales_return_id')
            ->join('products as p', 'p.product_id', '=', 'sri.product_id')
            ->leftJoin('product_variants as pv', 'pv.variant_id', '=', 'sri.variant_id')
            ->whereBetween('sr.return_date', [$filter->start, $filter->end]);

        if ($filter->categoryId !== null) {
            $itemsQuery->where('p.category_id', $filter->categoryId);
        }
        if ($filter->brandId !== null) {
            $itemsQuery->where('p.brand_id', $filter->brandId);
        }
        if ($filter->productId !== null) {
            $itemsQuery->where('sri.product_id', $filter->productId);
        }
        if ($filter->variantId !== null) {
            $itemsQuery->where('sri.variant_id', $filter->variantId);
        }

        $items = $itemsQuery->select([
            'sri.product_id',
            'sri.variant_id',
            'sri.quantity',
            'sri.received_quantity',
            'sri.sellable_quantity',
            'sri.damaged_quantity',
            'sri.rejected_quantity',
            'sri.restocked_quantity',
            'sri.original_variant_snapshot',
            'sri.commercial_eligibility_status',
            'p.product_name',
            'pv.sku as live_sku',
        ])->get();

        $colourHexMap = ClothingMaster::where('kind', 'colours')
            ->get(['name', 'hex'])
            ->mapWithKeys(fn ($c) => [strtolower(trim((string) $c->name)) => $c->hex ?: '#800B45'])
            ->all();

        $byProduct = [];
        $byVariant = [];
        $bySize = [];
        $byColour = [];
        $sellableTotal = 0;
        $damagedTotal = 0;
        $rejectedTotal = 0;
        $restockedTotal = 0;
        $pendingCommercialReview = 0;

        foreach ($items as $item) {
            $snap = is_string($item->original_variant_snapshot) ? json_decode($item->original_variant_snapshot, true) : null;
            $hasSnap = is_array($snap) && $snap !== [];
            $qty = (int) $item->quantity;

            $sellableTotal += (int) $item->sellable_quantity;
            $damagedTotal += (int) $item->damaged_quantity;
            $rejectedTotal += (int) $item->rejected_quantity;
            $restockedTotal += (int) $item->restocked_quantity;

            if (in_array((string) $item->commercial_eligibility_status, ['pending_review', 'manual_review', 'requires_approval'], true)) {
                $pendingCommercialReview++;
            }

            $pid = (int) $item->product_id;
            $pName = $hasSnap && ! empty($snap['name']) ? (string) $snap['name'] : (string) $item->product_name;
            $size = $hasSnap && ! empty($snap['size']) ? trim((string) $snap['size']) : 'Legacy / Unspecified';
            $colour = $hasSnap && ! empty($snap['colour']) ? trim((string) $snap['colour']) : 'Legacy / Unspecified';
            $sku = $hasSnap && ! empty($snap['sku']) ? trim((string) $snap['sku']) : ($item->variant_id ? ($item->live_sku ?: 'VAR-'.$item->variant_id) : 'LEGACY-'.$pid);

            if (! isset($byProduct[$pid])) {
                $byProduct[$pid] = ['product_id' => $pid, 'name' => $pName, 'returned_qty' => 0, 'sellable_qty' => 0, 'damaged_qty' => 0];
            }
            $byProduct[$pid]['returned_qty'] += $qty;
            $byProduct[$pid]['sellable_qty'] += (int) $item->sellable_quantity;
            $byProduct[$pid]['damaged_qty'] += (int) $item->damaged_quantity;

            $vKey = $pid.'::'.($item->variant_id ?? 'legacy').'::'.$sku;
            if (! isset($byVariant[$vKey])) {
                $byVariant[$vKey] = ['product_id' => $pid, 'name' => $pName, 'sku' => $sku, 'size' => $size, 'colour' => $colour, 'returned_qty' => 0];
            }
            $byVariant[$vKey]['returned_qty'] += $qty;

            $bySize[$size] = ($bySize[$size] ?? 0) + $qty;
            if (! isset($byColour[$colour])) {
                $byColour[$colour] = ['colour' => $colour, 'hex' => $colourHexMap[strtolower($colour)] ?? '#81767C', 'returned_qty' => 0];
            }
            $byColour[$colour]['returned_qty'] += $qty;
        }

        arsort($bySize);
        usort($byProduct, fn ($a, $b) => $b['returned_qty'] <=> $a['returned_qty']);
        usort($byVariant, fn ($a, $b) => $b['returned_qty'] <=> $a['returned_qty']);
        usort($byColour, fn ($a, $b) => $b['returned_qty'] <=> $a['returned_qty']);

        $reasons = DB::table('sales_returns as sr')
            ->whereBetween('sr.return_date', [$filter->start, $filter->end])
            ->selectRaw("COALESCE(NULLIF(TRIM(sr.return_reason), ''), 'Unspecified') as reason, COUNT(*) as count")
            ->groupBy('reason')
            ->orderByDesc('count')
            ->limit(8)
            ->get()
            ->map(fn ($r) => ['reason' => $r->reason, 'count' => (int) $r->count])
            ->all();

        $expiredReservations = DB::table('storefront_replacement_reservations')
            ->where('state', 'expired')
            ->whereBetween('expires_at', [$filter->start, $filter->end])
            ->count();

        return [
            'summary' => array_merge($current, [
                'sellable_returned_qty' => $sellableTotal,
                'damaged_returned_qty' => $damagedTotal,
                'rejected_returned_qty' => $rejectedTotal,
                'restocked_qty' => $restockedTotal,
                'expired_exchange_reservations' => $expiredReservations,
                'pending_commercial_review' => $pendingCommercialReview,
            ]),
            'previous' => $previous,
            'return_rate_delta' => AnalyticsMetricDefinitions::percentChange($current['return_rate'], $previous['return_rate'] ?? null),
            'by_product' => array_slice($byProduct, 0, 12),
            'by_variant' => array_slice($byVariant, 0, 12),
            'most_returned_sizes' => array_map(fn ($k, $v) => ['size' => $k, 'returned_qty' => $v], array_keys($bySize), $bySize),
            'most_returned_colours' => array_values($byColour),
            'reasons' => $reasons,
        ];
    }

    public function periodMetrics(CarbonImmutable $start, CarbonImmutable $end, AnalyticsFilter $filter): array
    {
        $returnsQuery = DB::table('sales_returns as sr')
            ->whereBetween('sr.return_date', [$start, $end]);

        if ($filter->hasScopedCatalogueFilters()) {
            $returnsQuery->whereExists(function ($sub) use ($filter) {
                $sub->selectRaw('1')
                    ->from('sales_return_items as sri_f')
                    ->join('products as p_f', 'p_f.product_id', '=', 'sri_f.product_id')
                    ->whereColumn('sri_f.sales_return_id', 'sr.return_id');
                if ($filter->categoryId !== null) {
                    $sub->where('p_f.category_id', $filter->categoryId);
                }
                if ($filter->brandId !== null) {
                    $sub->where('p_f.brand_id', $filter->brandId);
                }
                if ($filter->productId !== null) {
                    $sub->where('sri_f.product_id', $filter->productId);
                }
                if ($filter->variantId !== null) {
                    $sub->where('sri_f.variant_id', $filter->variantId);
                }
            });
        }

        $agg = $returnsQuery->selectRaw("
            COUNT(*) as requested_count,
            SUM(CASE WHEN sr.approved_at IS NOT NULL THEN 1 ELSE 0 END) as approved_count,
            SUM(CASE WHEN sr.received_at IS NOT NULL THEN 1 ELSE 0 END) as received_count,
            SUM(CASE WHEN sr.status IN ('refunded', 'collected', 'replaced') THEN 1 ELSE 0 END) as completed_count,
            SUM(CASE WHEN sr.return_type = 'replacement' OR sr.is_variant_exchange = 1 THEN 1 ELSE 0 END) as exchange_request_count,
            SUM(CASE WHEN (sr.return_type = 'replacement' OR sr.is_variant_exchange = 1) AND (sr.status = 'replaced' OR sr.exchange_status = 'fulfilled') THEN 1 ELSE 0 END) as completed_exchange_count
        ")->first();

        $returnedUnits = (int) (DB::table('sales_return_items as sri')
            ->join('sales_returns as sr', 'sr.return_id', '=', 'sri.sales_return_id')
            ->whereBetween('sr.return_date', [$start, $end])
            ->whereNotIn(DB::raw("COALESCE(sr.status, '')"), ['rejected', 'cancelled'])
            ->sum('sri.quantity') ?? 0);

        $unitsSold = (int) ($this->sales->scopedItemsBase($start, $end, $filter)->sum('oi.quantity') ?? 0);

        return [
            'requested_count' => (int) ($agg->requested_count ?? 0),
            'approved_count' => (int) ($agg->approved_count ?? 0),
            'received_count' => (int) ($agg->received_count ?? 0),
            'completed_count' => (int) ($agg->completed_count ?? 0),
            'exchange_request_count' => (int) ($agg->exchange_request_count ?? 0),
            'completed_exchange_count' => (int) ($agg->completed_exchange_count ?? 0),
            'returned_units' => $returnedUnits,
            'return_rate' => $unitsSold > 0 ? round(($returnedUnits / $unitsSold) * 100, 1) : null,
        ];
    }
}
