<?php

namespace App\Services\Analytics;

use App\Services\Reviews\ProductReviewService;
use App\Support\Analytics\AnalyticsFilter;
use Illuminate\Support\Facades\DB;

final class ReviewAnalyticsService
{
    public function summary(AnalyticsFilter $filter): array
    {
        if (! ProductReviewService::hasReviewSchema()) {
            return $this->empty();
        }

        $base = DB::table('comments as c')
            ->join('products as p', 'p.product_id', '=', 'c.product_id')
            ->where('c.is_review', true)
            ->whereNull('c.parent_id')
            ->where('c.moderation_status', 'published')
            ->whereNotNull('c.rating')
            ->whereBetween(DB::raw('COALESCE(c.published_at, c.created_at)'), [
                $filter->start->toDateTimeString(),
                $filter->end->toDateTimeString(),
            ]);

        if ($filter->categoryId !== null) {
            $base->where('p.category_id', $filter->categoryId);
        }
        if ($filter->brandId !== null) {
            $base->where('p.brand_id', $filter->brandId);
        }
        if ($filter->productId !== null) {
            $base->where('p.product_id', $filter->productId);
        }

        $totals = (clone $base)
            ->selectRaw('COUNT(*) as total_reviews, AVG(c.rating) as avg_rating')
            ->first();

        $totalReviews = (int) ($totals->total_reviews ?? 0);
        if ($totalReviews === 0) {
            return $this->empty();
        }

        $starsRaw = (clone $base)
            ->selectRaw('c.rating, COUNT(*) as cnt')
            ->groupBy('c.rating')
            ->pluck('cnt', 'rating')
            ->all();

        $ratingDistribution = [];
        for ($s = 5; $s >= 1; $s--) {
            $count = (int) ($starsRaw[$s] ?? 0);
            $ratingDistribution[(string) $s] = [
                'count' => $count,
                'share' => round(($count / $totalReviews) * 100, 1),
            ];
        }

        $fitRaw = (clone $base)
            ->whereNotNull('c.fit_feedback')
            ->selectRaw('c.fit_feedback, COUNT(*) as cnt')
            ->groupBy('c.fit_feedback')
            ->pluck('cnt', 'fit_feedback')
            ->all();

        $fitDistribution = [
            'runs_small' => (int) ($fitRaw['runs_small'] ?? 0),
            'true_to_size' => (int) ($fitRaw['true_to_size'] ?? 0),
            'runs_large' => (int) ($fitRaw['runs_large'] ?? 0),
        ];

        $productAggs = (clone $base)
            ->selectRaw('p.product_id, p.product_name, p.style_code, COUNT(*) as review_count, AVG(c.rating) as avg_rating')
            ->groupBy('p.product_id', 'p.product_name', 'p.style_code')
            ->get()
            ->map(fn ($row) => [
                'product_id' => (int) $row->product_id,
                'name' => (string) $row->product_name,
                'style_code' => $row->style_code,
                'review_count' => (int) $row->review_count,
                'average_rating' => round((float) $row->avg_rating, 1),
            ]);

        $mostReviewed = $productAggs->sortByDesc('review_count')->take(5)->values()->all();
        $lowRated = $productAggs
            ->filter(fn ($p) => $p['average_rating'] < 3.5)
            ->sortBy('average_rating')
            ->take(5)
            ->values()
            ->all();

        return [
            'total_published' => $totalReviews,
            'average_rating' => $totals->avg_rating !== null ? round((float) $totals->avg_rating, 1) : null,
            'rating_distribution' => $ratingDistribution,
            'fit_distribution' => $fitDistribution,
            'most_reviewed' => $mostReviewed,
            'low_rated' => $lowRated,
        ];
    }

    private function empty(): array
    {
        return [
            'total_published' => 0,
            'average_rating' => null,
            'rating_distribution' => [
                '5' => ['count' => 0, 'share' => 0.0],
                '4' => ['count' => 0, 'share' => 0.0],
                '3' => ['count' => 0, 'share' => 0.0],
                '2' => ['count' => 0, 'share' => 0.0],
                '1' => ['count' => 0, 'share' => 0.0],
            ],
            'fit_distribution' => ['runs_small' => 0, 'true_to_size' => 0, 'runs_large' => 0],
            'most_reviewed' => [],
            'low_rated' => [],
        ];
    }
}
