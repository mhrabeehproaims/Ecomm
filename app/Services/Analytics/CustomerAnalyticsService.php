<?php

namespace App\Services\Analytics;

use App\Support\Analytics\AnalyticsFilter;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

final class CustomerAnalyticsService
{
    public function report(AnalyticsFilter $filter): array
    {
        $totalRegistered = DB::table('customers')->count();
        $newRegistered = DB::table('customers')->whereBetween('created_at', [$filter->start, $filter->end])->count();
        $prevNewRegistered = $filter->compare
            ? DB::table('customers')->whereBetween('created_at', [$filter->prevStart, $filter->prevEnd])->count()
            : null;

        // First lifetime valid non-replacement order timestamp + lifetime orders count per purchasing customer
        $lifetimeOrderStats = DB::table('orders as o')
            ->whereNull('o.reference_order_id')
            ->where('o.status', '!=', 'rejected')
            ->whereNotIn(DB::raw("COALESCE(o.payment_status, '')"), ['cancelled', 'expired', 'failed'])
            ->selectRaw('o.customer_id, MIN(o.created_at) as first_order_at, COUNT(*) as lifetime_orders, COALESCE(SUM(o.total_amount), 0) as lifetime_spend')
            ->groupBy('o.customer_id')
            ->get()
            ->keyBy('customer_id');

        $periodOrdersByCustomer = DB::table('orders as o')
            ->whereBetween('o.created_at', [$filter->start, $filter->end])
            ->whereNull('o.reference_order_id')
            ->where('o.status', '!=', 'rejected')
            ->whereNotIn(DB::raw("COALESCE(o.payment_status, '')"), ['cancelled', 'expired', 'failed'])
            ->selectRaw('o.customer_id, COUNT(*) as period_orders, COALESCE(SUM(o.total_amount), 0) as period_spend')
            ->groupBy('o.customer_id')
            ->get();

        $firstTimePurchasers = 0;
        $returningPurchasers = 0;
        $periodOrdersTotal = 0;
        $firstTimeSpend = 0.0;
        $firstTimeOrders = 0;
        $returningSpend = 0.0;
        $returningOrders = 0;
        $loyalCustomers = 0;
        $loyalOrders = 0;
        $loyalSpend = 0.0;

        foreach ($periodOrdersByCustomer as $row) {
            $life = $lifetimeOrderStats->get($row->customer_id);
            $firstAt = $life && $life->first_order_at
                ? CarbonImmutable::parse($life->first_order_at)->setTimezone(AnalyticsFilter::TIMEZONE)
                : null;
            $lifeOrders = (int) ($life->lifetime_orders ?? $row->period_orders);
            $periodOrders = (int) $row->period_orders;
            $periodSpend = (float) $row->period_spend;

            $periodOrdersTotal += $periodOrders;

            $isFirstTime = $firstAt && $firstAt->greaterThanOrEqualTo($filter->start) && $firstAt->lessThanOrEqualTo($filter->end) && $lifeOrders === $periodOrders && $periodOrders === 1;
            if ($firstAt && $firstAt->lessThan($filter->start)) {
                $returningPurchasers++;
                $returningOrders += $periodOrders;
                $returningSpend += $periodSpend;
            } elseif ($periodOrders > 1) {
                $returningPurchasers++;
                $returningOrders += $periodOrders;
                $returningSpend += $periodSpend;
            } else {
                $firstTimePurchasers++;
                $firstTimeOrders += $periodOrders;
                $firstTimeSpend += $periodSpend;
            }

            if ($lifeOrders >= 3) {
                $loyalCustomers++;
                $loyalOrders += $periodOrders;
                $loyalSpend += $periodSpend;
            }
        }

        $activePurchasers = $firstTimePurchasers + $returningPurchasers;
        $repeatRate = $activePurchasers > 0 ? round(($returningPurchasers / $activePurchasers) * 100, 1) : 0.0;
        $ordersPerCustomer = $activePurchasers > 0 ? round($periodOrdersTotal / $activePurchasers, 2) : 0.0;

        $segments = [
            [
                'segment' => 'First-time buyers',
                'definition' => 'Single lifetime valid order placed in period',
                'customers' => $firstTimePurchasers,
                'orders' => $firstTimeOrders,
                'aov' => $firstTimeOrders > 0 ? round($firstTimeSpend / $firstTimeOrders, 2) : 0.0,
            ],
            [
                'segment' => 'Returning buyers',
                'definition' => 'Previously purchased or placed multiple orders',
                'customers' => $returningPurchasers,
                'orders' => $returningOrders,
                'aov' => $returningOrders > 0 ? round($returningSpend / $returningOrders, 2) : 0.0,
            ],
            [
                'segment' => 'Loyal buyers (3+ orders)',
                'definition' => '3 or more lifetime valid orders',
                'customers' => $loyalCustomers,
                'orders' => $loyalOrders,
                'aov' => $loyalOrders > 0 ? round($loyalSpend / $loyalOrders, 2) : 0.0,
            ],
        ];

        $dailyRegs = DB::table('customers')
            ->whereBetween('created_at', [$filter->start, $filter->end])
            ->selectRaw('DATE(created_at) as day, COUNT(*) as count')
            ->groupByRaw('DATE(created_at)')
            ->pluck('count', 'day')
            ->all();

        $trend = [];
        foreach (CarbonPeriod::create($filter->start->startOfDay(), '1 day', $filter->end->startOfDay()) as $date) {
            $tzDate = CarbonImmutable::instance($date)->setTimezone(AnalyticsFilter::TIMEZONE);
            $dayKey = $tzDate->toDateString();
            [$bKey, $label] = match ($filter->granularity) {
                'monthly' => [$tzDate->format('Y-m'), $tzDate->format('M Y')],
                'weekly' => [$tzDate->format('o-\WW'), 'W'.$tzDate->format('W · d M')],
                default => [$dayKey, $tzDate->format('d M')],
            };
            if (! isset($trend[$bKey])) {
                $trend[$bKey] = ['key' => $bKey, 'label' => $label, 'registrations' => 0];
            }
            $trend[$bKey]['registrations'] += (int) ($dailyRegs[$dayKey] ?? 0);
        }

        $totalLifetimeCustomers = $lifetimeOrderStats->count();
        $totalLifetimeSpend = (float) $lifetimeOrderStats->sum('lifetime_spend');
        $missingLedgerPaidOrders = DB::table('orders as o')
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

        $clvAvailable = $totalLifetimeCustomers > 0 && $missingLedgerPaidOrders === 0;
        $clvValue = $clvAvailable ? round($totalLifetimeSpend / $totalLifetimeCustomers, 2) : null;

        return [
            'summary' => [
                'total_registered' => $totalRegistered,
                'new_registered' => $newRegistered,
                'new_registered_delta' => AnalyticsMetricDefinitions::percentChange($newRegistered, $prevNewRegistered),
                'active_purchasers' => $activePurchasers,
                'first_time_purchasers' => $firstTimePurchasers,
                'returning_purchasers' => $returningPurchasers,
                'repeat_purchase_rate' => $repeatRate,
                'orders_per_customer' => $ordersPerCustomer,
                'clv_available' => $clvAvailable,
                'average_clv' => $clvValue,
                'clv_note' => $clvAvailable
                    ? 'Average lifetime valid order value across paying customers.'
                    : ($totalLifetimeCustomers === 0
                        ? 'Unavailable: no lifetime valid customer orders recorded yet.'
                        : 'Unavailable: legacy paid orders lack ledger verification.'),
            ],
            'segments' => $segments,
            'registration_trend' => array_values($trend),
        ];
    }
}
