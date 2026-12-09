<?php

namespace App\Services\Analytics;

use App\Support\Analytics\AnalyticsFilter;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

final class SalesAnalyticsService
{
    public function summary(AnalyticsFilter $filter): array
    {
        $current = $this->periodMetrics($filter->start, $filter->end, $filter);
        $previous = $filter->compare
            ? $this->periodMetrics($filter->prevStart, $filter->prevEnd, $filter)
            : null;

        return [
            'current' => $current,
            'previous' => $previous,
            'deltas' => [
                'gross_sales' => AnalyticsMetricDefinitions::percentChange($current['gross_sales'], $previous['gross_sales'] ?? null),
                'discounts' => AnalyticsMetricDefinitions::percentChange($current['discounts'], $previous['discounts'] ?? null),
                'refunds' => AnalyticsMetricDefinitions::percentChange($current['refunds'], $previous['refunds'] ?? null),
                'order_value' => AnalyticsMetricDefinitions::percentChange($current['order_value'], $previous['order_value'] ?? null),
                'net_collections' => ($current['net_collections_available'] && ($previous['net_collections_available'] ?? false))
                    ? AnalyticsMetricDefinitions::percentChange($current['net_collections'], $previous['net_collections'] ?? null)
                    : null,
                'orders_count' => AnalyticsMetricDefinitions::percentChange($current['orders_count'], $previous['orders_count'] ?? null),
                'average_order_value' => AnalyticsMetricDefinitions::percentChange($current['average_order_value'], $previous['average_order_value'] ?? null),
            ],
            'profit_margin' => [
                'available' => false,
                'reason' => 'Cost of goods (COGS) and supplier purchase costs are not stored in the catalogue schema.',
            ],
        ];
    }

    public function report(AnalyticsFilter $filter): array
    {
        $summary = $this->summary($filter);

        return [
            'summary' => $summary,
            'trend' => $this->trendSeries($filter),
            'by_category' => $this->salesByCategory($filter),
            'by_brand' => $this->salesByBrand($filter),
            'by_product' => $this->salesByProduct($filter),
            'by_payment_method' => $this->salesByPaymentMethod($filter),
            'status_distribution' => $this->statusDistribution($filter),
            'return_adjustments' => $this->returnAdjustments($filter),
        ];
    }

    public function periodMetrics(CarbonImmutable $start, CarbonImmutable $end, AnalyticsFilter $filter): array
    {
        $validBase = $this->validOrdersBase($start, $end, $filter);
        $allNonReplBase = $this->allNonReplacementOrdersBase($start, $end, $filter);

        $orderAgg = (clone $validBase)->selectRaw("
            COUNT(*) as orders_count,
            SUM(CASE WHEN o.status = 'delivered' THEN 1 ELSE 0 END) as completed_orders,
            SUM(CASE WHEN o.status NOT IN ('delivered', 'rejected', 'reissued') THEN 1 ELSE 0 END) as pending_orders,
            COALESCE(SUM(o.total_amount), 0) as order_total,
            COALESCE(SUM(o.discount), 0) as discounts_total,
            COALESCE(SUM(COALESCE(o.total_tax_amount, 0)), 0) as tax_total,
            COALESCE(SUM(COALESCE(o.delivery_charge, 0)), 0) as shipping_total
        ")->first();

        $cancelledCount = (clone $allNonReplBase)
            ->where(function ($q) {
                $q->where('o.status', 'rejected')
                    ->orWhereIn(DB::raw("COALESCE(o.payment_status, '')"), ['cancelled', 'expired', 'failed']);
            })
            ->count();

        if ($filter->hasScopedCatalogueFilters()) {
            $itemAgg = $this->scopedItemsBase($start, $end, $filter)
                ->selectRaw('
                    COALESCE(SUM(oi.total), 0) as item_total,
                    COALESCE(SUM(COALESCE(oi.discountPerUnit, 0) * oi.quantity), 0) as item_discount,
                    COALESCE(SUM(oi.quantity), 0) as units_sold
                ')
                ->first();

            $orderTotal = round((float) ($itemAgg->item_total ?? 0), 2);
            $discounts = round((float) ($itemAgg->item_discount ?? 0), 2);
            $grossSales = round($orderTotal + $discounts, 2);
            $ordersCount = (int) ($orderAgg->orders_count ?? 0);

            return [
                'orders_count' => $ordersCount,
                'completed_orders' => (int) ($orderAgg->completed_orders ?? 0),
                'pending_orders' => (int) ($orderAgg->pending_orders ?? 0),
                'cancelled_orders' => $cancelledCount,
                'units_sold' => (int) ($itemAgg->units_sold ?? 0),
                'gross_sales' => $grossSales,
                'discounts' => $discounts,
                'order_value' => $orderTotal,
                'tax_total' => round((float) ($orderAgg->tax_total ?? 0), 2),
                'shipping_total' => round((float) ($orderAgg->shipping_total ?? 0), 2),
                'collected_payments' => null,
                'refunds' => null,
                'net_collections' => null,
                'net_collections_available' => false,
                'net_collections_label' => 'Filtered Item Order Value',
                'net_collections_note' => 'Ledger captures/refunds are order-level; clear catalogue filters to inspect cash collections.',
                'average_order_value' => $ordersCount > 0 ? round($orderTotal / $ordersCount, 2) : 0.0,
            ];
        }

        $ordersCount = (int) ($orderAgg->orders_count ?? 0);
        $orderTotal = round((float) ($orderAgg->order_total ?? 0), 2);
        $discounts = round((float) ($orderAgg->discounts_total ?? 0), 2);
        $grossSales = round($orderTotal + $discounts, 2);
        $unitsSold = (int) ($this->scopedItemsBase($start, $end, $filter)->sum('oi.quantity') ?? 0);

        $ledgerRows = DB::table('storefront_financial_entries')
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw("
                COALESCE(SUM(CASE WHEN kind IN ('capture', 'cod_collection') THEN amount_minor ELSE 0 END), 0) as received_minor,
                COALESCE(SUM(CASE WHEN kind = 'refund' THEN amount_minor ELSE 0 END), 0) as refund_minor
            ")
            ->first();

        $receivedMinor = (int) ($ledgerRows->received_minor ?? 0);
        $refundMinor = (int) ($ledgerRows->refund_minor ?? 0);

        $missingLedgerPaidOrders = DB::table('orders as o')
            ->whereBetween('o.created_at', [$start, $end])
            ->where('o.payment_status', 'paid')
            ->whereNull('o.reference_order_id')
            ->where('o.status', '!=', 'rejected')
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('storefront_financial_entries as sfe')
                    ->whereColumn('sfe.order_id', 'o.order_id')
                    ->whereIn('sfe.kind', ['capture', 'cod_collection']);
            })
            ->count();

        $ledgerAvailable = $missingLedgerPaidOrders === 0;
        $netCollections = $ledgerAvailable ? round(($receivedMinor - $refundMinor) / 100, 2) : null;

        return [
            'orders_count' => $ordersCount,
            'completed_orders' => (int) ($orderAgg->completed_orders ?? 0),
            'pending_orders' => (int) ($orderAgg->pending_orders ?? 0),
            'cancelled_orders' => $cancelledCount,
            'units_sold' => $unitsSold,
            'gross_sales' => $grossSales,
            'discounts' => $discounts,
            'order_value' => $orderTotal,
            'tax_total' => round((float) ($orderAgg->tax_total ?? 0), 2),
            'shipping_total' => round((float) ($orderAgg->shipping_total ?? 0), 2),
            'collected_payments' => round($receivedMinor / 100, 2),
            'refunds' => round($refundMinor / 100, 2),
            'net_collections' => $netCollections,
            'net_collections_available' => $ledgerAvailable,
            'net_collections_label' => 'Net Collections (Ledger)',
            'net_collections_note' => $ledgerAvailable
                ? 'Verified captures + COD collections minus ledger refunds (bank_settlement_verified: false).'
                : 'Unavailable: '.$missingLedgerPaidOrders.' paid order(s) in range lack storefront_financial_entries rows.',
            'average_order_value' => $ordersCount > 0 ? round($orderTotal / $ordersCount, 2) : 0.0,
        ];
    }

    public function trendSeries(AnalyticsFilter $filter): array
    {
        $dailyOrders = $this->validOrdersBase($filter->start, $filter->end, $filter)
            ->selectRaw('DATE(o.created_at) as day, COUNT(*) as orders_count, COALESCE(SUM(o.total_amount), 0) as order_total, COALESCE(SUM(o.discount), 0) as discount_total')
            ->groupByRaw('DATE(o.created_at)')
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $dailyLedger = $filter->hasScopedCatalogueFilters()
            ? collect()
            : DB::table('storefront_financial_entries')
                ->whereBetween('created_at', [$filter->start, $filter->end])
                ->selectRaw("DATE(created_at) as day,
                    COALESCE(SUM(CASE WHEN kind IN ('capture', 'cod_collection') THEN amount_minor ELSE 0 END), 0) as received_minor,
                    COALESCE(SUM(CASE WHEN kind = 'refund' THEN amount_minor ELSE 0 END), 0) as refund_minor")
                ->groupByRaw('DATE(created_at)')
                ->orderBy('day')
                ->get()
                ->keyBy('day');

        $buckets = [];
        $period = CarbonPeriod::create($filter->start->startOfDay(), '1 day', $filter->end->startOfDay());

        foreach ($period as $date) {
            $tzDate = CarbonImmutable::instance($date)->setTimezone(AnalyticsFilter::TIMEZONE);
            $dayKey = $tzDate->toDateString();

            [$bucketKey, $bucketLabel] = match ($filter->granularity) {
                'monthly' => [$tzDate->format('Y-m'), $tzDate->format('M Y')],
                'weekly' => [$tzDate->format('o-\WW'), 'W'.$tzDate->format('W · d M')],
                default => [$dayKey, $tzDate->format('d M')],
            };

            if (! isset($buckets[$bucketKey])) {
                $buckets[$bucketKey] = [
                    'key' => $bucketKey,
                    'label' => $bucketLabel,
                    'order_total' => 0.0,
                    'discounts' => 0.0,
                    'ledger_net' => 0.0,
                    'refunds' => 0.0,
                    'orders_count' => 0,
                ];
            }

            $ord = $dailyOrders->get($dayKey);
            if ($ord) {
                $buckets[$bucketKey]['order_total'] += (float) $ord->order_total;
                $buckets[$bucketKey]['discounts'] += (float) $ord->discount_total;
                $buckets[$bucketKey]['orders_count'] += (int) $ord->orders_count;
            }

            $led = $dailyLedger->get($dayKey);
            if ($led) {
                $buckets[$bucketKey]['ledger_net'] += ((int) $led->received_minor - (int) $led->refund_minor) / 100;
                $buckets[$bucketKey]['refunds'] += ((int) $led->refund_minor) / 100;
            }
        }

        return array_values(array_map(function ($row) {
            $row['order_total'] = round($row['order_total'], 2);
            $row['discounts'] = round($row['discounts'], 2);
            $row['ledger_net'] = round($row['ledger_net'], 2);
            $row['refunds'] = round($row['refunds'], 2);

            return $row;
        }, $buckets));
    }

    public function salesByCategory(AnalyticsFilter $filter, int $limit = 10): array
    {
        return $this->scopedItemsBase($filter->start, $filter->end, $filter)
            ->leftJoin('categories as c', 'c.categ_id', '=', 'p.category_id')
            ->selectRaw("COALESCE(c.categ_id, 0) as category_id, COALESCE(c.categ_name, 'Uncategorised') as category_name,
                COUNT(DISTINCT oi.order_id) as orders_count,
                COALESCE(SUM(oi.quantity), 0) as units_sold,
                COALESCE(SUM(oi.total), 0) as net_revenue")
            ->groupBy('c.categ_id', 'c.categ_name')
            ->orderByDesc('net_revenue')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                'category_id' => (int) $r->category_id,
                'name' => $r->category_name,
                'orders_count' => (int) $r->orders_count,
                'units_sold' => (int) $r->units_sold,
                'revenue' => round((float) $r->net_revenue, 2),
            ])
            ->all();
    }

    public function salesByBrand(AnalyticsFilter $filter, int $limit = 10): array
    {
        return $this->scopedItemsBase($filter->start, $filter->end, $filter)
            ->leftJoin('brands as b', 'b.brand_id', '=', 'p.brand_id')
            ->selectRaw("COALESCE(b.brand_id, 0) as brand_id, COALESCE(b.brand_name, 'Unbranded') as brand_name,
                COUNT(DISTINCT oi.order_id) as orders_count,
                COALESCE(SUM(oi.quantity), 0) as units_sold,
                COALESCE(SUM(oi.total), 0) as net_revenue")
            ->groupBy('b.brand_id', 'b.brand_name')
            ->orderByDesc('net_revenue')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                'brand_id' => (int) $r->brand_id,
                'name' => $r->brand_name,
                'orders_count' => (int) $r->orders_count,
                'units_sold' => (int) $r->units_sold,
                'revenue' => round((float) $r->net_revenue, 2),
            ])
            ->all();
    }

    public function salesByProduct(AnalyticsFilter $filter, int $limit = 15): array
    {
        return $this->scopedItemsBase($filter->start, $filter->end, $filter)
            ->selectRaw('p.product_id, p.product_name, p.style_code,
                COUNT(DISTINCT oi.order_id) as orders_count,
                COALESCE(SUM(oi.quantity), 0) as units_sold,
                COALESCE(SUM(oi.total), 0) as revenue')
            ->groupBy('p.product_id', 'p.product_name', 'p.style_code')
            ->orderByDesc('revenue')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                'product_id' => (int) $r->product_id,
                'name' => $r->product_name,
                'style_code' => $r->style_code,
                'orders_count' => (int) $r->orders_count,
                'units_sold' => (int) $r->units_sold,
                'revenue' => round((float) $r->revenue, 2),
            ])
            ->all();
    }

    public function salesByPaymentMethod(AnalyticsFilter $filter): array
    {
        return $this->validOrdersBase($filter->start, $filter->end, $filter)
            ->selectRaw("COALESCE(NULLIF(o.payment_method, ''), 'unspecified') as method,
                COUNT(*) as orders_count,
                COALESCE(SUM(o.total_amount), 0) as order_total")
            ->groupBy('method')
            ->orderByDesc('order_total')
            ->get()
            ->map(fn ($r) => [
                'method' => strtoupper((string) $r->method),
                'orders_count' => (int) $r->orders_count,
                'order_total' => round((float) $r->order_total, 2),
            ])
            ->all();
    }

    public function statusDistribution(AnalyticsFilter $filter): array
    {
        return $this->allNonReplacementOrdersBase($filter->start, $filter->end, $filter)
            ->selectRaw('o.status, COUNT(*) as orders_count, COALESCE(SUM(o.total_amount), 0) as order_total')
            ->groupBy('o.status')
            ->orderByDesc('orders_count')
            ->get()
            ->map(fn ($r) => [
                'status' => (string) $r->status,
                'orders_count' => (int) $r->orders_count,
                'order_total' => round((float) $r->order_total, 2),
            ])
            ->all();
    }

    public function returnAdjustments(AnalyticsFilter $filter): array
    {
        $requestedTotal = (float) DB::table('sales_returns as sr')
            ->whereBetween('sr.return_date', [$filter->start, $filter->end])
            ->whereNotIn(DB::raw("COALESCE(sr.status, '')"), ['rejected', 'cancelled'])
            ->sum('sr.total_amount');

        $exchangeDiffMinor = (int) DB::table('sales_return_items as sri')
            ->join('sales_returns as sr', 'sr.return_id', '=', 'sri.sales_return_id')
            ->whereBetween('sr.return_date', [$filter->start, $filter->end])
            ->where('sr.return_type', 'replacement')
            ->sum('sri.price_difference_minor');

        $verifiedRefundMinor = (int) DB::table('storefront_financial_entries')
            ->where('kind', 'refund')
            ->whereBetween('created_at', [$filter->start, $filter->end])
            ->sum('amount_minor');

        return [
            'requested_return_value' => round($requestedTotal, 2),
            'verified_ledger_refunds' => round($verifiedRefundMinor / 100, 2),
            'exchange_price_difference' => round($exchangeDiffMinor / 100, 2),
        ];
    }

    public function validOrdersBase(CarbonImmutable $start, CarbonImmutable $end, AnalyticsFilter $filter)
    {
        return $this->allNonReplacementOrdersBase($start, $end, $filter)
            ->where('o.status', '!=', 'rejected')
            ->whereNotIn(DB::raw("COALESCE(o.payment_status, '')"), ['cancelled', 'expired', 'failed']);
    }

    private function allNonReplacementOrdersBase(CarbonImmutable $start, CarbonImmutable $end, AnalyticsFilter $filter)
    {
        $query = DB::table('orders as o')
            ->whereBetween('o.created_at', [$start, $end])
            ->whereNull('o.reference_order_id')
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('sales_returns as sr_reissue')
                    ->whereColumn('sr_reissue.reissued_order_id', 'o.order_id');
            });

        if ($filter->hasScopedCatalogueFilters()) {
            $query->whereExists(function ($sub) use ($filter) {
                $sub->selectRaw('1')
                    ->from('order_items as oi_f')
                    ->join('products as p_f', 'p_f.product_id', '=', 'oi_f.product_id')
                    ->whereColumn('oi_f.order_id', 'o.order_id');
                if ($filter->categoryId !== null) {
                    $sub->where('p_f.category_id', $filter->categoryId);
                }
                if ($filter->brandId !== null) {
                    $sub->where('p_f.brand_id', $filter->brandId);
                }
                if ($filter->productId !== null) {
                    $sub->where('oi_f.product_id', $filter->productId);
                }
                if ($filter->variantId !== null) {
                    $sub->where('oi_f.variant_id', $filter->variantId);
                }
            });
        }

        return $query;
    }

    public function scopedItemsBase(CarbonImmutable $start, CarbonImmutable $end, AnalyticsFilter $filter)
    {
        $query = DB::table('order_items as oi')
            ->join('orders as o', 'o.order_id', '=', 'oi.order_id')
            ->join('products as p', 'p.product_id', '=', 'oi.product_id')
            ->whereBetween('o.created_at', [$start, $end])
            ->whereNull('o.reference_order_id')
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('sales_returns as sr_reissue')
                    ->whereColumn('sr_reissue.reissued_order_id', 'o.order_id');
            })
            ->where('o.status', '!=', 'rejected')
            ->whereNotIn(DB::raw("COALESCE(o.payment_status, '')"), ['cancelled', 'expired', 'failed']);

        if ($filter->categoryId !== null) {
            $query->where('p.category_id', $filter->categoryId);
        }
        if ($filter->brandId !== null) {
            $query->where('p.brand_id', $filter->brandId);
        }
        if ($filter->productId !== null) {
            $query->where('oi.product_id', $filter->productId);
        }
        if ($filter->variantId !== null) {
            $query->where('oi.variant_id', $filter->variantId);
        }

        return $query;
    }
}
