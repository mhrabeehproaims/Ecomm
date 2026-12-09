<?php

namespace App\Http\Controllers;

use App\Http\Requests\AnalyticsFilterRequest;
use App\Models\CheckoutEvent;
use App\Models\Visit;
use App\Services\Analytics\AnalyticsPermissions;
use App\Services\Analytics\ConversionAnalyticsService;
use App\Services\Analytics\CsvExportService;
use App\Services\Analytics\CustomerAnalyticsService;
use App\Services\Analytics\InventoryAnalyticsService;
use App\Services\Analytics\MarketingAnalyticsService;
use App\Services\Analytics\OverviewAnalyticsService;
use App\Services\Analytics\ProductAnalyticsService;
use App\Services\Analytics\ReturnsAnalyticsService;
use App\Services\Analytics\ReviewAnalyticsService;
use App\Services\Analytics\SalesAnalyticsService;
use App\Services\Analytics\StorefrontEventTracker;
use App\Services\Analytics\VisitorAnalyticsService;
use App\Support\Analytics\AnalyticsFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AnalyticsController extends Controller
{
    public function __construct(
        private OverviewAnalyticsService $overview,
        private SalesAnalyticsService $sales,
        private ProductAnalyticsService $products,
        private InventoryAnalyticsService $inventory,
        private ReturnsAnalyticsService $returns,
        private CustomerAnalyticsService $customers,
        private VisitorAnalyticsService $visitors,
        private ConversionAnalyticsService $conversion,
        private MarketingAnalyticsService $marketing,
        private ReviewAnalyticsService $reviews,
        private CsvExportService $csv,
        private StorefrontEventTracker $tracker,
    ) {}

    public function index(AnalyticsFilterRequest $request)
    {
        $filter = $request->filter();
        $caps = AnalyticsPermissions::forUser($request->user());

        $activeTab = $filter->tab;
        if (! AnalyticsPermissions::canAccessTab($request->user(), $activeTab)) {
            $activeTab = 'overview';
        }

        $filterOptions = $this->filterDropdownOptions();
        $tabData = $this->resolveTabData($activeTab, $filter, $caps);

        return response()
            ->view('Analytics.index', [
                'filter' => $filter,
                'activeTab' => $activeTab,
                'caps' => $caps,
                'filterOptions' => $filterOptions,
                'tabData' => $tabData,
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function tab(AnalyticsFilterRequest $request, string $tab)
    {
        abort_unless(AnalyticsPermissions::canAccessTab($request->user(), $tab), 403);

        $filter = $request->filter();
        $caps = AnalyticsPermissions::forUser($request->user());
        $data = $this->resolveTabData($tab, $filter, $caps);

        return response()
            ->view('Analytics.partials.'.$tab, [
                'filter' => $filter,
                'caps' => $caps,
                'data' => $data,
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function liveData(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->can('view-analytics'), 403);

        $caps = AnalyticsPermissions::forUser($user);

        return response()
            ->json($this->visitors->liveSnapshot($caps['financials']))
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(AnalyticsFilterRequest $request, string $report)
    {
        $user = $request->user();
        $caps = AnalyticsPermissions::forUser($user);
        $filter = $request->filter();
        $suffix = $filter->start->format('Ymd').'-'.$filter->end->format('Ymd');

        switch ($report) {
            case 'sales':
                abort_unless($caps['sales'], 403);
                $trend = $this->sales->trendSeries($filter);
                $rows = array_map(fn ($r) => [
                    $r['label'],
                    $r['orders_count'],
                    number_format($r['order_total'], 2, '.', ''),
                    number_format($r['discounts'], 2, '.', ''),
                    number_format($r['ledger_net'], 2, '.', ''),
                    number_format($r['refunds'], 2, '.', ''),
                ], $trend);

                return $this->csv->download(
                    "vanthara-sales-{$suffix}.csv",
                    ['Period (IST)', 'Orders', 'Net Order Value (INR)', 'Discounts (INR)', 'Net Collections Ledger (INR)', 'Refunds (INR)'],
                    $rows
                );

            case 'products':
                abort_unless($caps['products'], 403);
                $reportData = $this->products->report($filter, $caps['financials'], $caps['returns']);
                $list = $caps['financials'] && $reportData['best_selling_revenue'] !== []
                    ? $reportData['best_selling_revenue']
                    : ($reportData['best_selling_qty'] !== [] ? $reportData['best_selling_qty'] : $reportData['most_viewed']);

                $headers = ['Product', 'Style Code', 'Category', 'Brand', 'Units Sold', 'Views', 'Cart Adds', 'Conversion %'];
                if ($caps['financials']) {
                    $headers[] = 'Net Revenue (INR)';
                }
                if ($caps['returns']) {
                    $headers[] = 'Return Rate %';
                }

                $rows = array_map(function ($p) use ($caps) {
                    $row = [
                        $p['name'],
                        $p['style_code'] ?? '',
                        $p['category'],
                        $p['brand'],
                        $p['units_sold'],
                        $p['views'],
                        $p['cart_adds'],
                        $p['conversion_rate'] !== null ? $p['conversion_rate'] : 'N/A',
                    ];
                    if ($caps['financials']) {
                        $row[] = number_format((float) ($p['revenue'] ?? 0), 2, '.', '');
                    }
                    if ($caps['returns']) {
                        $row[] = $p['return_rate'] !== null ? $p['return_rate'] : '0';
                    }

                    return $row;
                }, $list);

                return $this->csv->download("vanthara-products-{$suffix}.csv", $headers, $rows);

            case 'inventory':
                abort_unless($caps['inventory'], 403);
                $inv = $this->inventory->report($filter);
                $rows = array_map(fn ($v) => [
                    $v['sku'],
                    $v['product_name'],
                    $v['colour'],
                    $v['size'],
                    $v['stock'],
                    $v['minimum_stock'],
                    $v['status'],
                ], $inv['by_variant']);

                return $this->csv->download(
                    "vanthara-inventory-{$suffix}.csv",
                    ['SKU', 'Product', 'Colour', 'Size', 'Available Stock', 'Minimum Stock', 'Status'],
                    $rows
                );

            case 'returns':
                abort_unless($caps['returns'], 403);
                $ret = $this->returns->report($filter);
                $rows = array_map(fn ($r) => [
                    $r['name'],
                    $r['returned_qty'],
                    $r['sellable_qty'],
                    $r['damaged_qty'],
                ], $ret['by_product']);

                return $this->csv->download(
                    "vanthara-returns-{$suffix}.csv",
                    ['Product', 'Returned Qty', 'Sellable Qty', 'Damaged Qty'],
                    $rows
                );

            case 'customers':
                abort_unless($caps['customers'], 403);
                $cust = $this->customers->report($filter);
                $rows = array_map(fn ($s) => [
                    $s['segment'],
                    $s['definition'],
                    $s['customers'],
                    $s['orders'],
                    number_format((float) $s['aov'], 2, '.', ''),
                ], $cust['segments']);

                return $this->csv->download(
                    "vanthara-customers-{$suffix}.csv",
                    ['Segment', 'Definition', 'Customers', 'Orders', 'AOV (INR)'],
                    $rows
                );

            case 'marketing':
                abort_unless($caps['marketing'], 403);
                $mkt = $this->marketing->report($filter, $caps['marketing_revenue']);
                $rows = array_map(fn ($s) => [
                    $s['source'],
                    $s['sessions'],
                    $s['share'].'%',
                ], $mkt['traffic_sources']);

                return $this->csv->download(
                    "vanthara-marketing-sources-{$suffix}.csv",
                    ['Traffic Source', 'Sessions', 'Share %'],
                    $rows
                );

            case 'funnel':
                abort_unless($caps['analytics'], 403);
                $funnel = $this->conversion->funnel($filter, $caps['financials']);
                $rows = array_map(fn ($s) => [
                    $s['label'],
                    $s['sessions'],
                    $s['percent_of_store_visited'].'%',
                    $s['stage_drop_off_percent'].'%',
                ], $funnel['stages']);

                return $this->csv->download(
                    "vanthara-funnel-{$suffix}.csv",
                    ['Stage', 'Unique Sessions', '% of Store Visited', 'Stage Drop-off %'],
                    $rows
                );

            default:
                abort(404);
        }
    }

    public function trackVisit(Request $request)
    {
        $sessionId = trim((string) $request->input('session_id', ''));
        if ($sessionId === '') {
            $sessionId = (string) Str::uuid();
        }
        $pageUrl = substr((string) ($request->input('page_url') ?? '/'), 0, 255);

        $result = $this->tracker->recordFromRequest($request, [
            'session_id' => $sessionId,
            'event_name' => 'page_view',
            'page_path' => $pageUrl,
            'referrer' => $request->headers->get('Referer'),
        ]);

        // Keep legacy visits summary compatible without storing full raw IP or deleting customer visit history
        if (($result['reason'] ?? null) !== 'excluded_internal') {
            $user = $request->user();
            Visit::updateOrCreate(
                ['session_id' => substr($sessionId, 0, 64)],
                [
                    'user_id' => $user ? $user->customer_id : null,
                    'ip_address' => null,
                    'user_agent' => null,
                    'page_url' => parse_url($pageUrl, PHP_URL_PATH) ?: '/',
                    'visited_at' => now(),
                    'last_active_at' => now(),
                ]
            );
        }

        return response()->json(['status' => true, ...$result]);
    }

    public function getCheckoutHistory()
    {
        $allCheckouts = CheckoutEvent::paginate(10);

        return view('Analytics.checkoutHistory', compact('allCheckouts'));
    }

    public function getCheckoutHistorybyUser(Request $request)
    {
        $sessionId = $request->input('session_id');
        $user = $request->user();

        CheckoutEvent::where('session_id', $sessionId)->get();
        if ($user) {
            $user->update(['last_seen_at' => now()]);
        }

        return response()->json(['status' => true]);
    }

    private function resolveTabData(string $tab, AnalyticsFilter $filter, array $caps): array
    {
        if ($tab === 'live') {
            return $this->visitors->liveSnapshot($caps['financials']);
        }

        $resolver = fn (): array => match ($tab) {
            'sales' => [
                'sales' => $this->sales->report($filter),
                'returns' => $caps['returns'] ? $this->returns->report($filter) : null,
            ],
            'products' => [
                'products' => $this->products->report($filter, $caps['financials'], $caps['returns']),
                'returns' => $caps['returns'] ? $this->returns->report($filter) : null,
                'reviews' => $this->reviews->summary($filter),
            ],
            'customers' => [
                'customers' => $this->customers->report($filter),
            ],
            'inventory' => [
                'inventory' => $this->inventory->report($filter),
            ],
            'marketing' => [
                'marketing' => $this->marketing->report($filter, $caps['marketing_revenue']),
            ],
            default => $this->overview->build($filter, $caps),
        };

        // Never share cache keys across different user permission sets; bypass cache in tests.
        if (app()->environment('testing')) {
            return $resolver();
        }

        $permHash = hash('sha256', json_encode($caps));
        $revVer = $tab === 'products' ? ':rv'.(int) Cache::get('analytics:reviews_version', 1) : '';
        $cacheKey = 'analytics:v1:'.$tab.':'.$permHash.':'.$filter->cacheKeySuffix().$revVer;

        return Cache::remember($cacheKey, now()->addSeconds(30), $resolver);
    }

    private function filterDropdownOptions(): array
    {
        return [
            'categories' => DB::table('categories')->orderBy('categ_name')->get(['categ_id', 'categ_name']),
            'brands' => DB::table('brands')->orderBy('brand_name')->get(['brand_id', 'brand_name']),
            'products' => DB::table('products')->orderBy('product_name')->limit(200)->get(['product_id', 'product_name']),
        ];
    }
}
