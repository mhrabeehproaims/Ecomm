<?php

namespace App\Services\Analytics;

use App\Models\User;

final class AnalyticsPermissions
{
    public static function forUser(?User $user): array
    {
        if (! $user || ! $user->can('view-analytics')) {
            return [
                'analytics' => false,
                'financials' => false,
                'sales' => false,
                'products' => false,
                'inventory' => false,
                'returns' => false,
                'customers' => false,
                'marketing' => false,
                'marketing_revenue' => false,
                'export' => false,
            ];
        }

        $canOrders = $user->can('manage-orders');
        $canInventory = $user->can('manage-inventory');
        $canReturns = $user->can('view-returns');
        $canCustomers = $user->can('manage-customers');
        $canCouponsOrOffers = $user->can('manage-coupons') || $user->can('manage-offers');

        return [
            'analytics' => true,
            'financials' => $canOrders,
            'sales' => $canOrders,
            'products' => true,
            'inventory' => $canInventory,
            'returns' => $canReturns,
            'customers' => $canCustomers,
            'marketing' => true,
            'marketing_revenue' => $canOrders && $canCouponsOrOffers,
            'export' => $canOrders || $canInventory || $canReturns || $canCustomers,
        ];
    }

    public static function canAccessTab(?User $user, string $tab): bool
    {
        $caps = self::forUser($user);
        if (! $caps['analytics']) {
            return false;
        }

        return match ($tab) {
            'overview', 'live', 'products', 'marketing' => true,
            'sales' => $caps['sales'],
            'inventory' => $caps['inventory'],
            'customers' => $caps['customers'],
            default => false,
        };
    }
}
