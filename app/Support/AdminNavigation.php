<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Centralized, permission-filtered admin sidebar navigation registry.
 *
 * Desktop, collapsed flyouts, mobile drawer, and quick-search all read from
 * the exact same server-authorized structure built here.
 */
class AdminNavigation
{
    public const STOREFRONT_URL = 'https://www.vanthara.com';

    /**
     * Build the complete navigation structure authorized for the given user.
     *
     * @return array{
     *     sections: array<int, array<string, mixed>>,
     *     utilities: array<string, mixed>,
     *     search: array<int, array<string, string>>,
     * }
     */
    public static function forUser(?User $user, ?Request $request = null, int $unreadNotificationCount = 0): array
    {
        $request ??= request();
        $gate = $user ? Gate::forUser($user) : null;

        $sections = [];
        foreach (self::definitions() as $section) {
            $items = self::filterItems($section['items'], $gate, $request);
            if ($items === []) {
                continue;
            }

            $sections[] = [
                'id' => $section['id'],
                'label' => $section['label'],
                'items' => $items,
            ];
        }

        $canNotifications = $gate !== null && $gate->allows('manage-notifications');
        $utilities = [
            'notifications' => $canNotifications ? [
                'id' => 'utility-notifications',
                'label' => 'Notifications',
                'icon' => 'bx bx-bell',
                'url' => route('notification.index'),
                'active' => self::matches($request, ['notification.*']),
                'badge' => $unreadNotificationCount > 0 ? $unreadNotificationCount : null,
                'sectionLabel' => 'Utility',
                'keywords' => 'alerts inbox unread notifications',
            ] : null,
            'storefront' => [
                'id' => 'utility-storefront',
                'label' => 'Visit Storefront',
                'icon' => 'bx bx-store-alt',
                'url' => self::STOREFRONT_URL,
                'external' => true,
                'active' => false,
                'sectionLabel' => 'Utility',
                'keywords' => 'live store website storefront customer site',
            ],
            'profile' => $user ? [
                'id' => 'utility-profile',
                'label' => 'Administrator Profile',
                'icon' => 'bx bx-user',
                'url' => route('admin.profile'),
                'active' => self::matches($request, ['admin.profile']),
                'sectionLabel' => 'Account',
                'keywords' => 'account settings profile password security',
            ] : null,
        ];

        return [
            'sections' => $sections,
            'utilities' => $utilities,
            'search' => self::buildSearchIndex($sections, $utilities),
        ];
    }

    /**
     * Filter items and groups strictly against the user's Gate permissions.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private static function filterItems(array $items, ?\Illuminate\Contracts\Auth\Access\Gate $gate, Request $request): array
    {
        $resolved = [];

        foreach ($items as $item) {
            if (($item['type'] ?? 'link') === 'group') {
                $children = [];
                $groupActive = false;

                foreach ($item['children'] as $child) {
                    if (! self::allowed($gate, $child['ability'] ?? ($item['ability'] ?? null))) {
                        continue;
                    }

                    $childEntry = self::resolveLink($child, $request);
                    if ($childEntry['active']) {
                        $groupActive = true;
                    }
                    $children[] = $childEntry;
                }

                if ($children === []) {
                    continue;
                }

                if (! $groupActive && ! empty($item['active'])) {
                    $groupActive = self::matches($request, $item['active']);
                }

                $resolved[] = [
                    'type' => 'group',
                    'id' => $item['id'],
                    'label' => $item['label'],
                    'icon' => $item['icon'],
                    'active' => $groupActive,
                    'children' => $children,
                ];

                continue;
            }

            if (! self::allowed($gate, $item['ability'] ?? null)) {
                continue;
            }

            $resolved[] = self::resolveLink($item, $request);
        }

        return $resolved;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private static function resolveLink(array $item, Request $request): array
    {
        $params = $item['params'] ?? [];
        $active = self::matches($request, $item['active'] ?? [], $item['routeParams'] ?? []);

        return [
            'type' => 'link',
            'id' => $item['id'],
            'label' => $item['label'],
            'icon' => $item['icon'] ?? null,
            'subgroup' => $item['subgroup'] ?? null,
            'url' => route($item['route'], $params),
            'active' => $active,
            'keywords' => $item['keywords'] ?? '',
        ];
    }

    private static function allowed(?\Illuminate\Contracts\Auth\Access\Gate $gate, ?string $ability): bool
    {
        if ($ability === null) {
            return true;
        }

        return $gate !== null && $gate->allows($ability);
    }

    /**
     * Match current request against named route patterns and optional route parameter constraints.
     *
     * @param  array<int, string>  $patterns
     * @param  array<int, array<string, mixed>>  $paramRules
     */
    private static function matches(Request $request, array $patterns, array $paramRules = []): bool
    {
        foreach ($patterns as $pattern) {
            if ($request->routeIs($pattern)) {
                if ($paramRules === []) {
                    return true;
                }

                foreach ($paramRules as $rule) {
                    $routePattern = $rule['pattern'] ?? null;
                    if ($routePattern && ! $request->routeIs($routePattern)) {
                        continue;
                    }

                    $allMatch = true;
                    foreach ($rule['params'] ?? [] as $key => $expected) {
                        if ((string) $request->route($key) !== (string) $expected) {
                            $allMatch = false;
                            break;
                        }
                    }

                    if ($allMatch) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Flatten strictly authorized links for the quick navigation search widget.
     *
     * @param  array<int, array<string, mixed>>  $sections
     * @param  array<string, mixed>  $utilities
     * @return array<int, array<string, string>>
     */
    private static function buildSearchIndex(array $sections, array $utilities): array
    {
        $entries = [];

        foreach ($sections as $section) {
            foreach ($section['items'] as $item) {
                if ($item['type'] === 'link') {
                    $entries[] = [
                        'id' => $item['id'],
                        'label' => $item['label'],
                        'context' => $section['label'],
                        'icon' => $item['icon'] ?? 'bx bx-right-arrow-alt',
                        'url' => $item['url'],
                        'keywords' => trim($section['label'].' '.$item['label'].' '.($item['keywords'] ?? '')),
                        'external' => '0',
                    ];

                    continue;
                }

                foreach ($item['children'] as $child) {
                    $contextParts = array_filter([$section['label'], $item['label'], $child['subgroup'] ?? null]);
                    $context = implode(' · ', $contextParts);
                    $entries[] = [
                        'id' => $child['id'],
                        'label' => $child['label'],
                        'context' => $context,
                        'icon' => $child['icon'] ?? $item['icon'],
                        'url' => $child['url'],
                        'keywords' => trim(implode(' ', $contextParts).' '.$child['label'].' '.($child['keywords'] ?? '')),
                        'external' => '0',
                    ];
                }
            }
        }

        foreach (['notifications', 'storefront', 'profile'] as $key) {
            $util = $utilities[$key] ?? null;
            if (! $util) {
                continue;
            }

            $entries[] = [
                'id' => $util['id'],
                'label' => $util['label'],
                'context' => $util['sectionLabel'],
                'icon' => $util['icon'],
                'url' => $util['url'],
                'keywords' => trim($util['sectionLabel'].' '.$util['label'].' '.($util['keywords'] ?? '')),
                'external' => ! empty($util['external']) ? '1' : '0',
            ];
        }

        return $entries;
    }

    /**
     * Master navigation hierarchy mapped strictly to existing named routes & gates.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function definitions(): array
    {
        return [
            [
                'id' => 'overview',
                'label' => 'Overview',
                'items' => [
                    [
                        'type' => 'link',
                        'id' => 'dashboard',
                        'label' => 'Dashboard',
                        'icon' => 'bx bx-home-alt',
                        'route' => 'home',
                        'active' => ['home'],
                        'ability' => 'view-dashboard',
                        'keywords' => 'home overview summary metrics',
                    ],
                    [
                        'type' => 'link',
                        'id' => 'analytics',
                        'label' => 'Analytics',
                        'icon' => 'bx bx-line-chart',
                        'route' => 'admin.analytics',
                        'active' => ['admin.analytics', 'admin.checkoutHistory'],
                        'ability' => 'view-analytics',
                        'keywords' => 'reports checkout history insights traffic',
                    ],
                ],
            ],
            [
                'id' => 'commerce',
                'label' => 'Commerce',
                'items' => [
                    [
                        'type' => 'group',
                        'id' => 'orders',
                        'label' => 'Orders',
                        'icon' => 'bx bx-shopping-bag',
                        'children' => [
                            [
                                'id' => 'orders-all',
                                'label' => 'All Orders',
                                'route' => 'orders.index',
                                'active' => ['orders.index', 'order.show'],
                                'ability' => 'manage-orders',
                                'keywords' => 'order list invoices packing slip cod',
                            ],
                            [
                                'id' => 'orders-deliveries',
                                'label' => "Today's Deliveries",
                                'route' => 'orders.today_deliveries',
                                'active' => ['orders.today_deliveries', 'today_deliveries.*'],
                                'ability' => 'manage-orders',
                                'keywords' => 'dispatch shipment follow up deliveries',
                            ],
                        ],
                    ],
                    [
                        'type' => 'group',
                        'id' => 'products',
                        'label' => 'Products',
                        'icon' => 'bx bx-box',
                        'children' => [
                            [
                                'id' => 'products-all',
                                'label' => 'All Products',
                                'route' => 'products.index',
                                'active' => ['products.index', 'products.show', 'products.edit'],
                                'ability' => 'manage-catalogue',
                                'keywords' => 'catalog catalogue clothing garments sku',
                            ],
                            [
                                'id' => 'products-create',
                                'label' => 'Add Product',
                                'route' => 'products.create',
                                'active' => ['products.create'],
                                'ability' => 'manage-catalogue',
                                'keywords' => 'new product create garment variants',
                            ],
                            [
                                'id' => 'products-featured',
                                'label' => 'Featured Products',
                                'route' => 'featured-products.index',
                                'active' => ['featured-products.*'],
                                'ability' => 'manage-catalogue',
                                'keywords' => 'spotlight homepage showcase curated',
                            ],
                            [
                                'id' => 'products-units',
                                'label' => 'Units',
                                'route' => 'units.index',
                                'active' => ['units.*'],
                                'ability' => 'manage-catalogue',
                                'keywords' => 'piece pack measurement',
                            ],
                            [
                                'id' => 'products-packages',
                                'label' => 'Packages',
                                'route' => 'packages.index',
                                'active' => ['packages.*'],
                                'ability' => 'manage-catalogue',
                                'keywords' => 'packaging box pouch wrapping',
                            ],
                        ],
                    ],
                    [
                        'type' => 'link',
                        'id' => 'inventory',
                        'label' => 'Inventory',
                        'icon' => 'bx bx-archive',
                        'route' => 'stocks.index',
                        'active' => ['stocks.*'],
                        'ability' => 'manage-inventory',
                        'keywords' => 'product stock variants ledger adjustments',
                    ],
                    [
                        'type' => 'group',
                        'id' => 'returns',
                        'label' => 'Returns & Exchanges',
                        'icon' => 'bx bx-revision',
                        'children' => [
                            [
                                'id' => 'returns-all',
                                'label' => 'Sales Returns',
                                'route' => 'sales-return.index',
                                'active' => ['sales-return.*'],
                                'ability' => 'view-returns',
                                'keywords' => 'refunds replacements exchanges inspection restock receipt',
                            ],
                            [
                                'id' => 'returns-policy',
                                'label' => 'Return Policy',
                                'route' => 'policies.index',
                                'active' => ['policies.*'],
                                'ability' => 'manage-policies',
                                'keywords' => 'return rules window terms policy',
                            ],
                        ],
                    ],
                    [
                        'type' => 'group',
                        'id' => 'customers',
                        'label' => 'Customers',
                        'icon' => 'bx bx-group',
                        'children' => [
                            [
                                'id' => 'customers-all',
                                'label' => 'All Customers',
                                'route' => 'customers.index',
                                'active' => ['customers.*'],
                                'ability' => 'manage-customers',
                                'keywords' => 'directory accounts purchase history',
                            ],
                            [
                                'id' => 'customers-wishlist',
                                'label' => 'Wishlisted Items',
                                'route' => 'web.wishlist.index',
                                'active' => ['web.wishlist.*'],
                                'ability' => 'manage-customers',
                                'keywords' => 'saved favourites wishlist',
                            ],
                            [
                                'id' => 'customers-carts',
                                'label' => 'Cart Items',
                                'route' => 'web.carts.index',
                                'active' => ['web.carts.*'],
                                'ability' => 'manage-customers',
                                'keywords' => 'active shopping bags abandoned carts',
                            ],
                            [
                                'id' => 'customers-wholesale',
                                'label' => 'Wholesale Enquiries',
                                'route' => 'wholsale.enquiry',
                                'active' => ['wholsale.*'],
                                'ability' => 'manage-customers',
                                'keywords' => 'b2b bulk leads enquiries',
                            ],
                            [
                                'id' => 'customers-reviews',
                                'label' => 'Product Reviews',
                                'route' => 'admin.reviews.index',
                                'active' => ['admin.reviews.*'],
                                'ability' => 'manage-reviews',
                                'keywords' => 'reviews ratings moderation fit feedback customer comments',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'id' => 'catalogue',
                'label' => 'Catalogue',
                'items' => [
                    [
                        'type' => 'group',
                        'id' => 'clothing-masters',
                        'label' => 'Clothing Masters',
                        'icon' => 'bx bx-closet',
                        'ability' => 'manage-catalogue',
                        'children' => [
                            [
                                'id' => 'cm-colours',
                                'subgroup' => 'Product Attributes',
                                'label' => 'Colour',
                                'route' => 'clothing-masters.index',
                                'params' => ['kind' => 'colours'],
                                'active' => ['clothing-masters.*'],
                                'routeParams' => [['pattern' => 'clothing-masters.*', 'params' => ['kind' => 'colours']]],
                                'keywords' => 'colors swatches hex shades',
                            ],
                            [
                                'id' => 'cm-fabrics',
                                'subgroup' => 'Product Attributes',
                                'label' => 'Fabric',
                                'route' => 'clothing-masters.index',
                                'params' => ['kind' => 'fabrics'],
                                'active' => ['clothing-masters.*'],
                                'routeParams' => [['pattern' => 'clothing-masters.*', 'params' => ['kind' => 'fabrics']]],
                                'keywords' => 'cotton linen silk material weave',
                            ],
                            [
                                'id' => 'cm-patterns',
                                'subgroup' => 'Style & Design',
                                'label' => 'Pattern',
                                'route' => 'clothing-masters.index',
                                'params' => ['kind' => 'patterns'],
                                'active' => ['clothing-masters.*'],
                                'routeParams' => [['pattern' => 'clothing-masters.*', 'params' => ['kind' => 'patterns']]],
                                'keywords' => 'solid striped checked printed',
                            ],
                            [
                                'id' => 'cm-fit-types',
                                'subgroup' => 'Style & Design',
                                'label' => 'Fit Type',
                                'route' => 'clothing-masters.index',
                                'params' => ['kind' => 'fit-types'],
                                'active' => ['clothing-masters.*'],
                                'routeParams' => [['pattern' => 'clothing-masters.*', 'params' => ['kind' => 'fit-types']]],
                                'keywords' => 'regular slim relaxed oversized',
                            ],
                            [
                                'id' => 'cm-sleeve-types',
                                'subgroup' => 'Style & Design',
                                'label' => 'Sleeve Type',
                                'route' => 'clothing-masters.index',
                                'params' => ['kind' => 'sleeve-types'],
                                'active' => ['clothing-masters.*'],
                                'routeParams' => [['pattern' => 'clothing-masters.*', 'params' => ['kind' => 'sleeve-types']]],
                                'keywords' => 'full short sleeveless',
                            ],
                            [
                                'id' => 'cm-neck-types',
                                'subgroup' => 'Style & Design',
                                'label' => 'Neck / Collar Type',
                                'route' => 'clothing-masters.index',
                                'params' => ['kind' => 'neck-types'],
                                'active' => ['clothing-masters.*'],
                                'routeParams' => [['pattern' => 'clothing-masters.*', 'params' => ['kind' => 'neck-types']]],
                                'keywords' => 'collar round v neck neckline',
                            ],
                            [
                                'id' => 'cm-occasions',
                                'subgroup' => 'Style & Design',
                                'label' => 'Occasion',
                                'route' => 'clothing-masters.index',
                                'params' => ['kind' => 'occasions'],
                                'active' => ['clothing-masters.*'],
                                'routeParams' => [['pattern' => 'clothing-masters.*', 'params' => ['kind' => 'occasions']]],
                                'keywords' => 'casual formal festive',
                            ],
                            [
                                'id' => 'cm-target-groups',
                                'subgroup' => 'Style & Design',
                                'label' => 'Target Group',
                                'route' => 'clothing-masters.index',
                                'params' => ['kind' => 'target-groups'],
                                'active' => ['clothing-masters.*'],
                                'routeParams' => [['pattern' => 'clothing-masters.*', 'params' => ['kind' => 'target-groups']]],
                                'keywords' => 'women men unisex kids gender',
                            ],
                            [
                                'id' => 'cm-size-groups',
                                'subgroup' => 'Sizes & Measurements',
                                'label' => 'Size Group',
                                'route' => 'clothing-masters.index',
                                'params' => ['kind' => 'size-groups'],
                                'active' => ['clothing-masters.*'],
                                'routeParams' => [['pattern' => 'clothing-masters.*', 'params' => ['kind' => 'size-groups']]],
                                'keywords' => 'alphabetic numeric waist free size',
                            ],
                            [
                                'id' => 'cm-sizes',
                                'subgroup' => 'Sizes & Measurements',
                                'label' => 'Sizes',
                                'route' => 'clothing-masters.index',
                                'params' => ['kind' => 'sizes'],
                                'active' => ['clothing-masters.*', 'sizes.*'],
                                'routeParams' => [
                                    ['pattern' => 'clothing-masters.*', 'params' => ['kind' => 'sizes']],
                                    ['pattern' => 'sizes.*'],
                                ],
                                'keywords' => 'xs s m l xl xxl size master',
                            ],
                            [
                                'id' => 'cm-size-charts',
                                'subgroup' => 'Sizes & Measurements',
                                'label' => 'Size Charts',
                                'route' => 'clothing-masters.index',
                                'params' => ['kind' => 'size-charts'],
                                'active' => ['clothing-masters.*'],
                                'routeParams' => [['pattern' => 'clothing-masters.*', 'params' => ['kind' => 'size-charts']]],
                                'keywords' => 'chest waist guide measurements',
                            ],
                            [
                                'id' => 'cm-category-profiles',
                                'subgroup' => 'Category Setup',
                                'label' => 'Category Fields',
                                'route' => 'clothing-masters.index',
                                'params' => ['kind' => 'category-profiles'],
                                'active' => ['clothing-masters.*'],
                                'routeParams' => [['pattern' => 'clothing-masters.*', 'params' => ['kind' => 'category-profiles']]],
                                'keywords' => 'category fields garment profiles',
                            ],
                        ],
                    ],
                    [
                        'type' => 'group',
                        'id' => 'categories-brands',
                        'label' => 'Categories & Brands',
                        'icon' => 'bx bx-purchase-tag',
                        'ability' => 'manage-catalogue',
                        'children' => [
                            [
                                'id' => 'categories',
                                'label' => 'Categories',
                                'route' => 'categories.index',
                                'active' => ['categories.*'],
                                'keywords' => 'departments collections top level',
                            ],
                            [
                                'id' => 'sub-categories',
                                'label' => 'Sub-Categories',
                                'route' => 'sub-categories.index',
                                'active' => ['sub-categories.*'],
                                'keywords' => 'subcategories garment types',
                            ],
                            [
                                'id' => 'brands',
                                'label' => 'Brands',
                                'route' => 'brands.index',
                                'active' => ['brands.*'],
                                'keywords' => 'labels designers house brands',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'id' => 'marketing',
                'label' => 'Marketing',
                'items' => [
                    [
                        'type' => 'group',
                        'id' => 'offers-coupons',
                        'label' => 'Offers & Coupons',
                        'icon' => 'bx bx-gift',
                        'children' => [
                            [
                                'id' => 'coupons',
                                'label' => 'Coupons',
                                'route' => 'coupons.index',
                                'active' => ['coupons.*'],
                                'ability' => 'manage-coupons',
                                'keywords' => 'promo codes discount vouchers',
                            ],
                            [
                                'id' => 'offers',
                                'label' => 'Offer Zone',
                                'route' => 'offers.index',
                                'active' => ['offers.*'],
                                'ability' => 'manage-offers',
                                'keywords' => 'promotions campaigns seasonal deals',
                            ],
                        ],
                    ],
                    [
                        'type' => 'link',
                        'id' => 'storefront-banners',
                        'label' => 'Storefront Content',
                        'icon' => 'bx bx-images',
                        'route' => 'banner.index',
                        'active' => ['banner.*'],
                        'ability' => 'manage-content',
                        'keywords' => 'banners editorial hero sliders content',
                    ],
                ],
            ],
            [
                'id' => 'settings',
                'label' => 'Settings',
                'items' => [
                    [
                        'type' => 'group',
                        'id' => 'shipping-delivery',
                        'label' => 'Shipping & Delivery',
                        'icon' => 'bx bx-car',
                        'children' => [
                            [
                                'id' => 'delivery-partners',
                                'label' => 'Courier Services',
                                'route' => 'delivery_partners.index',
                                'active' => ['delivery_partners.*'],
                                'ability' => 'manage-delivery',
                                'keywords' => 'delivery partners carriers logistics',
                            ],
                            [
                                'id' => 'weights',
                                'label' => 'Weights',
                                'route' => 'weight.index',
                                'active' => ['weight.*'],
                                'ability' => 'manage-catalogue',
                                'keywords' => 'shipping weight parcels units',
                            ],
                            [
                                'id' => 'delivery-charges',
                                'label' => 'Delivery Charges',
                                'route' => 'delivery_charges.index',
                                'active' => ['delivery_charges.*'],
                                'ability' => 'manage-delivery-charges',
                                'keywords' => 'delivery charges distance shipping rates dispatch location',
                            ],
                        ],
                    ],
                    [
                        'type' => 'link',
                        'id' => 'tax-configuration',
                        'label' => 'Tax & Configuration',
                        'icon' => 'bx bx-calculator',
                        'route' => 'tax-master.index',
                        'active' => ['tax-master.*'],
                        'ability' => 'manage-catalogue',
                        'keywords' => 'tax master gst cgst sgst igst schedules',
                    ],
                ],
            ],
        ];
    }
}
