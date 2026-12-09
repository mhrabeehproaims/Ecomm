<?php

namespace App\Services\Analytics;

final class AnalyticsMetricDefinitions
{
    public static function percentChange(float|int|null $current, float|int|null $previous): ?float
    {
        if ($current === null || $previous === null) {
            return null;
        }

        $prev = (float) $previous;
        if (abs($prev) < 0.00001) {
            return null;
        }

        return round((((float) $current - $prev) / abs($prev)) * 100, 1);
    }

    public static function definitions(): array
    {
        return [
            'gross_sales' => 'Sum of tax-inclusive item-level merchandise value before order discounts across valid non-cancelled, non-replacement orders.',
            'discounts' => 'Sum of order-level discounts (including coupon discounts) across valid non-cancelled, non-replacement orders.',
            'net_order_value' => 'Gross order value minus order discounts across valid non-cancelled, non-replacement orders (accrual basis, including pending COD).',
            'refunds' => 'Verified processed refunds recorded in storefront_financial_entries (kind = refund) during the selected period.',
            'net_collections' => 'Ledger net_received_minor from FinancialLedger (capture + cod_collection - refund; bank_settlement_verified = false). Reports Unavailable when paid orders lack ledger entries.',
            'orders' => 'Valid storefront and admin orders excluding rejected, cancelled, expired, failed, and zero-charge replacement orders.',
            'completed_orders' => 'Valid non-replacement orders in delivered status (or committed and paid).',
            'pending_orders' => 'Valid non-replacement orders awaiting confirmation, payment capture, dispatch, or delivery.',
            'visitors' => 'Unique non-bot storefront sessions recorded in storefront_analytics_sessions or visits during the selected period.',
            'conversion_rate' => 'Percentage of valid non-bot storefront sessions resulting in a confirmed/paid purchase.',
            'average_order_value' => 'Total payable order value across valid orders divided by valid orders count.',
            'return_rate' => 'Returned item units requested on valid non-replacement orders divided by units sold in the period.',
            'abandoned_cart_rate' => 'Sessions with add_to_cart inactive for at least 30 minutes without initiating purchase in the same session.',
            'available_stock' => 'Canonical ProductInventoryService aggregate stock (parent aggregate equals variant sum including inactive variants; sellable excludes inactive).',
        ];
    }
}
