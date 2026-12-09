<?php

namespace App\Support\Analytics;

use Carbon\CarbonImmutable;

final class AnalyticsFilter
{
    public const TIMEZONE = 'Asia/Kolkata';

    public const MAX_DAYS = 366;

    public const PRESETS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        'last_7_days' => 'Last 7 days',
        'last_30_days' => 'Last 30 days',
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'this_year' => 'This year',
        'custom' => 'Custom date range',
    ];

    public function __construct(
        public readonly string $preset,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        public readonly bool $compare,
        public readonly CarbonImmutable $prevStart,
        public readonly CarbonImmutable $prevEnd,
        public readonly ?int $categoryId = null,
        public readonly ?int $brandId = null,
        public readonly ?int $productId = null,
        public readonly ?int $variantId = null,
        public readonly string $granularity = 'daily',
        public readonly string $tab = 'overview',
    ) {}

    public static function fromArray(array $input): self
    {
        $now = CarbonImmutable::now(self::TIMEZONE);
        $preset = array_key_exists((string) ($input['preset'] ?? ''), self::PRESETS)
            ? (string) $input['preset']
            : 'last_30_days';

        [$start, $end, $prevStart, $prevEnd] = match ($preset) {
            'today' => [
                $now->startOfDay(),
                $now->endOfDay(),
                $now->subDay()->startOfDay(),
                $now->subDay()->endOfDay(),
            ],
            'yesterday' => [
                $now->subDay()->startOfDay(),
                $now->subDay()->endOfDay(),
                $now->subDays(2)->startOfDay(),
                $now->subDays(2)->endOfDay(),
            ],
            'last_7_days' => [
                $now->subDays(6)->startOfDay(),
                $now->endOfDay(),
                $now->subDays(13)->startOfDay(),
                $now->subDays(7)->endOfDay(),
            ],
            'this_month' => [
                $now->startOfMonth()->startOfDay(),
                $now->endOfDay(),
                $now->subMonthNoOverflow()->startOfMonth()->startOfDay(),
                $now->subMonthNoOverflow()->endOfMonth()->endOfDay(),
            ],
            'last_month' => [
                $now->subMonthNoOverflow()->startOfMonth()->startOfDay(),
                $now->subMonthNoOverflow()->endOfMonth()->endOfDay(),
                $now->subMonthsNoOverflow(2)->startOfMonth()->startOfDay(),
                $now->subMonthsNoOverflow(2)->endOfMonth()->endOfDay(),
            ],
            'this_year' => [
                $now->startOfYear()->startOfDay(),
                $now->endOfDay(),
                $now->subYear()->startOfYear()->startOfDay(),
                $now->subYear()->endOfDay(),
            ],
            'custom' => self::customBounds($input, $now),
            default => [
                $now->subDays(29)->startOfDay(),
                $now->endOfDay(),
                $now->subDays(59)->startOfDay(),
                $now->subDays(30)->endOfDay(),
            ],
        };

        $compare = filter_var($input['compare'] ?? true, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        $compare = $compare ?? true;

        $daysSpan = $start->startOfDay()->diffInDays($end->startOfDay()) + 1;
        $granularity = in_array((string) ($input['granularity'] ?? ''), ['daily', 'weekly', 'monthly'], true)
            ? (string) $input['granularity']
            : ($daysSpan > 90 ? 'monthly' : ($daysSpan > 45 ? 'weekly' : 'daily'));

        $tab = in_array((string) ($input['tab'] ?? ''), ['overview', 'live', 'sales', 'products', 'customers', 'inventory', 'marketing'], true)
            ? (string) $input['tab']
            : 'overview';

        return new self(
            preset: $preset,
            start: $start,
            end: $end,
            compare: $compare,
            prevStart: $prevStart,
            prevEnd: $prevEnd,
            categoryId: isset($input['category_id']) && (int) $input['category_id'] > 0 ? (int) $input['category_id'] : null,
            brandId: isset($input['brand_id']) && (int) $input['brand_id'] > 0 ? (int) $input['brand_id'] : null,
            productId: isset($input['product_id']) && (int) $input['product_id'] > 0 ? (int) $input['product_id'] : null,
            variantId: isset($input['variant_id']) && (int) $input['variant_id'] > 0 ? (int) $input['variant_id'] : null,
            granularity: $granularity,
            tab: $tab,
        );
    }

    private static function customBounds(array $input, CarbonImmutable $now): array
    {
        $rawStart = $input['start_date'] ?? $now->subDays(29)->toDateString();
        $rawEnd = $input['end_date'] ?? $now->toDateString();

        $start = CarbonImmutable::parse((string) $rawStart, self::TIMEZONE)->startOfDay();
        $end = CarbonImmutable::parse((string) $rawEnd, self::TIMEZONE)->endOfDay();

        if ($end->lessThan($start)) {
            [$start, $end] = [$end->startOfDay(), $start->endOfDay()];
        }

        if ($start->startOfDay()->diffInDays($end->startOfDay()) + 1 > self::MAX_DAYS) {
            $start = $end->subDays(self::MAX_DAYS - 1)->startOfDay();
        }

        $spanDays = max(1, (int) $start->startOfDay()->diffInDays($end->startOfDay()) + 1);
        $prevEnd = $start->subDay()->endOfDay();
        $prevStart = $prevEnd->subDays($spanDays - 1)->startOfDay();

        return [$start, $end, $prevStart, $prevEnd];
    }

    public function daysCount(): int
    {
        return (int) $this->start->startOfDay()->diffInDays($this->end->startOfDay()) + 1;
    }

    public function presetLabel(): string
    {
        return self::PRESETS[$this->preset] ?? 'Last 30 days';
    }

    public function rangeLabel(): string
    {
        if ($this->start->isSameDay($this->end)) {
            return $this->start->format('d M Y');
        }

        return $this->start->format('d M Y').' – '.$this->end->format('d M Y');
    }

    public function prevRangeLabel(): string
    {
        if ($this->prevStart->isSameDay($this->prevEnd)) {
            return $this->prevStart->format('d M Y');
        }

        return $this->prevStart->format('d M Y').' – '.$this->prevEnd->format('d M Y');
    }

    public function hasScopedCatalogueFilters(): bool
    {
        return $this->categoryId !== null || $this->brandId !== null || $this->productId !== null || $this->variantId !== null;
    }

    public function toQueryArray(): array
    {
        return array_filter([
            'tab' => $this->tab,
            'preset' => $this->preset,
            'start_date' => $this->preset === 'custom' ? $this->start->toDateString() : null,
            'end_date' => $this->preset === 'custom' ? $this->end->toDateString() : null,
            'compare' => $this->compare ? '1' : '0',
            'category_id' => $this->categoryId,
            'brand_id' => $this->brandId,
            'product_id' => $this->productId,
            'variant_id' => $this->variantId,
            'granularity' => $this->granularity,
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function cacheKeySuffix(): string
    {
        return hash('sha256', json_encode([
            $this->preset,
            $this->start->toIso8601String(),
            $this->end->toIso8601String(),
            $this->prevStart->toIso8601String(),
            $this->prevEnd->toIso8601String(),
            $this->compare,
            $this->categoryId,
            $this->brandId,
            $this->productId,
            $this->variantId,
            $this->granularity,
        ]));
    }
}
