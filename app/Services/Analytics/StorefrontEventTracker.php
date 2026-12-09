<?php

namespace App\Services\Analytics;

use App\Support\Analytics\AnalyticsFilter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class StorefrontEventTracker
{
    public const CLIENT_ALLOWED_EVENTS = [
        'session_start',
        'page_view',
        'view_item',
        'search',
        'search_no_results',
        'add_to_cart',
        'remove_from_cart',
        'begin_checkout',
    ];

    public const BOT_UA_PATTERN = '/googlebot|bingbot|yandexbot|baiduspider|duckduckbot|slurp|facebookexternalhit|twitterbot|linkedinbot|semrushbot|ahrefsbot|mj12bot|dotbot|petalbot|pingdom|uptimerobot|kube-probe|elb-healthchecker|curl\/|wget\/|python-requests|go-http-client|mediapartners-google|adsbot-google|applebot/i';

    public function recordFromRequest(Request $request, array $payload): array
    {
        if ($this->isAdminOrInternalTraffic($request, $payload['page_path'] ?? null)) {
            return ['recorded' => false, 'reason' => 'excluded_internal'];
        }

        $sessionId = $this->sanitizeSessionId((string) $payload['session_id']);
        $eventUuid = $this->sanitizeEventUuid((string) ($payload['event_uuid'] ?? Str::uuid()->toString()));
        $eventName = (string) $payload['event_name'];

        if (! in_array($eventName, self::CLIENT_ALLOWED_EVENTS, true)) {
            return ['recorded' => false, 'reason' => 'disallowed_event'];
        }

        $ua = (string) ($request->userAgent() ?? '');
        $isBot = $this->isBotTraffic($request, $ua);
        $now = CarbonImmutable::now(AnalyticsFilter::TIMEZONE);

        $pagePath = $this->sanitizePath($payload['page_path'] ?? null);
        $referrerDomain = $this->extractReferrerDomain($payload['referrer'] ?? null, $request->headers->get('Origin'));
        $utmSource = $this->sanitizeTag($payload['utm_source'] ?? null, 100);
        $utmMedium = $this->sanitizeTag($payload['utm_medium'] ?? null, 100);
        $utmCampaign = $this->sanitizeTag($payload['utm_campaign'] ?? null, 120);
        $device = $this->classifyDevice($ua, $payload['device_category'] ?? null);
        $actor = $request->user('sanctum') ?? $request->user();
        $customerId = $actor instanceof \App\Models\Customer ? (int) $actor->customer_id : null;
        $productId = $this->resolveProductId($payload['product_id'] ?? null, $payload['product_ref'] ?? null);
        $variantId = isset($payload['variant_id']) ? (int) $payload['variant_id'] : null;
        $searchTerm = $this->sanitizeSearchTerm($payload['search_term'] ?? null);
        $resultsCount = isset($payload['results_count']) ? max(0, (int) $payload['results_count']) : null;
        $quantity = isset($payload['quantity']) ? max(1, min(999, (int) $payload['quantity'])) : null;

        if ($eventName === 'search' && $resultsCount === 0) {
            $eventName = 'search_no_results';
        }

        if ($this->isDuplicateRapidEvent($sessionId, $eventName, $pagePath, $productId, $searchTerm, $now)) {
            $this->touchSession($sessionId, $customerId, $pagePath, $referrerDomain, $utmSource, $utmMedium, $utmCampaign, $device, $isBot, false, false, $now);

            return ['recorded' => false, 'reason' => 'deduplicated'];
        }

        $inserted = DB::table('storefront_analytics_events')->insertOrIgnore([
            'event_uuid' => $eventUuid,
            'dedupe_key' => null,
            'session_id' => $sessionId,
            'customer_id' => $customerId,
            'event_name' => $eventName,
            'page_path' => $pagePath,
            'product_id' => $productId,
            'variant_id' => $variantId,
            'order_id' => null,
            'search_term' => $searchTerm,
            'results_count' => $resultsCount,
            'quantity' => $quantity,
            'referrer_domain' => $referrerDomain,
            'utm_source' => $utmSource,
            'utm_medium' => $utmMedium,
            'utm_campaign' => $utmCampaign,
            'device_category' => $device,
            'metadata' => isset($payload['metadata']) && is_array($payload['metadata'])
                ? json_encode($this->sanitizeMetadata($payload['metadata']))
                : null,
            'occurred_at' => $now,
            'created_at' => $now,
        ]);

        if ($inserted === 0) {
            return ['recorded' => false, 'reason' => 'duplicate_uuid'];
        }

        $isPageView = in_array($eventName, ['page_view', 'view_item'], true);
        $this->touchSession($sessionId, $customerId, $pagePath, $referrerDomain, $utmSource, $utmMedium, $utmCampaign, $device, $isBot, $isPageView, true, $now);

        if ($customerId) {
            DB::table('customers')->where('customer_id', $customerId)->update(['last_seen_at' => $now]);
        }

        return ['recorded' => true, 'session_id' => $sessionId, 'event_uuid' => $eventUuid];
    }

    public function recordServerEvent(
        string $eventName,
        ?int $customerId = null,
        ?string $sessionId = null,
        ?int $productId = null,
        ?int $variantId = null,
        ?int $orderId = null,
        ?int $quantity = null,
        ?string $dedupeKey = null,
        ?string $pagePath = null,
    ): void {
        try {
            $now = CarbonImmutable::now(AnalyticsFilter::TIMEZONE);
            $resolvedSession = $this->resolveSessionIdForCustomer($sessionId, $customerId, $now);
            $eventUuid = (string) Str::uuid();

            $inserted = DB::table('storefront_analytics_events')->insertOrIgnore([
                'event_uuid' => $eventUuid,
                'dedupe_key' => $dedupeKey,
                'session_id' => $resolvedSession,
                'customer_id' => $customerId,
                'event_name' => $eventName,
                'page_path' => $pagePath,
                'product_id' => $productId,
                'variant_id' => $variantId,
                'order_id' => $orderId,
                'search_term' => null,
                'results_count' => null,
                'quantity' => $quantity,
                'referrer_domain' => null,
                'utm_source' => null,
                'utm_medium' => null,
                'utm_campaign' => null,
                'device_category' => null,
                'metadata' => null,
                'occurred_at' => $now,
                'created_at' => $now,
            ]);

            if ($inserted > 0) {
                $this->touchSession($resolvedSession, $customerId, $pagePath, null, null, null, null, null, false, false, true, $now);
            }
        } catch (\Throwable) {
            // Analytics instrumentation must never break storefront shopping, cart, or checkout commits.
        }
    }

    private function resolveSessionIdForCustomer(?string $sessionId, ?int $customerId, CarbonImmutable $now): string
    {
        if ($sessionId !== null && preg_match('/^[A-Za-z0-9_-]{12,64}$/', $sessionId)) {
            return $sessionId;
        }

        if ($customerId) {
            $recentSession = DB::table('storefront_analytics_sessions')
                ->where('customer_id', $customerId)
                ->where('is_bot', false)
                ->where('last_active_at', '>=', $now->subHours(24))
                ->orderByDesc('last_active_at')
                ->value('session_id');
            if ($recentSession) {
                return (string) $recentSession;
            }
        }

        return 'srv-'.($customerId ?: 'anon').'-'.$now->format('YmdH');
    }

    private function touchSession(
        string $sessionId,
        ?int $customerId,
        ?string $pagePath,
        ?string $referrerDomain,
        ?string $utmSource,
        ?string $utmMedium,
        ?string $utmCampaign,
        ?string $device,
        bool $isBot,
        bool $incrementPageView,
        bool $incrementEvent,
        CarbonImmutable $now
    ): void {
        $existing = DB::table('storefront_analytics_sessions')->where('session_id', $sessionId)->first();

        if (! $existing) {
            DB::table('storefront_analytics_sessions')->insertOrIgnore([
                'session_id' => $sessionId,
                'customer_id' => $customerId,
                'started_at' => $now,
                'last_active_at' => $now,
                'entry_path' => $pagePath ?: '/',
                'last_path' => $pagePath ?: '/',
                'referrer_domain' => $referrerDomain,
                'utm_source' => $utmSource,
                'utm_medium' => $utmMedium,
                'utm_campaign' => $utmCampaign,
                'device_category' => $device ?: 'unknown',
                'is_bot' => $isBot,
                'page_views_count' => $incrementPageView ? 1 : 0,
                'events_count' => $incrementEvent ? 1 : 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return;
        }

        $updates = [
            'last_active_at' => $now,
            'updated_at' => $now,
        ];
        if ($pagePath) {
            $updates['last_path'] = $pagePath;
        }
        if ($customerId && ! $existing->customer_id) {
            $updates['customer_id'] = $customerId;
        }
        if ($utmSource && ! $existing->utm_source) {
            $updates['utm_source'] = $utmSource;
        }
        if ($utmMedium && ! $existing->utm_medium) {
            $updates['utm_medium'] = $utmMedium;
        }
        if ($utmCampaign && ! $existing->utm_campaign) {
            $updates['utm_campaign'] = $utmCampaign;
        }
        if ($referrerDomain && ! $existing->referrer_domain) {
            $updates['referrer_domain'] = $referrerDomain;
        }
        if ($incrementPageView) {
            $updates['page_views_count'] = DB::raw('page_views_count + 1');
        }
        if ($incrementEvent) {
            $updates['events_count'] = DB::raw('events_count + 1');
        }

        DB::table('storefront_analytics_sessions')->where('session_id', $sessionId)->update($updates);
    }

    private function isDuplicateRapidEvent(
        string $sessionId,
        string $eventName,
        ?string $pagePath,
        ?int $productId,
        ?string $searchTerm,
        CarbonImmutable $now
    ): bool {
        if (! in_array($eventName, ['session_start', 'page_view', 'view_item', 'search', 'search_no_results'], true)) {
            return false;
        }

        $windowSeconds = $eventName === 'session_start' ? 1800 : 2;
        $q = DB::table('storefront_analytics_events')
            ->where('session_id', $sessionId)
            ->where('event_name', $eventName)
            ->where('occurred_at', '>=', $now->subSeconds($windowSeconds));

        if ($eventName !== 'session_start') {
            $q->where('page_path', $pagePath)
                ->where('product_id', $productId)
                ->where('search_term', $searchTerm);
        }

        return $q->exists();
    }

    private function isAdminOrInternalTraffic(Request $request, ?string $pagePath): bool
    {
        if (Auth::guard('web')->user() instanceof \App\Models\User) {
            return true;
        }

        if ($request->headers->has('X-Vanthara-Internal-Check')) {
            return true;
        }

        $path = strtolower((string) ($pagePath ?? ''));
        foreach (['/admin', '/api', '/up', '/_next', '/sanctum', '/storage'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function isBotTraffic(Request $request, string $ua): bool
    {
        if ($request->headers->has('X-Vanthara-Test-Traffic')) {
            return true;
        }

        if ($ua === '') {
            return true;
        }

        return (bool) preg_match(self::BOT_UA_PATTERN, $ua);
    }

    private function sanitizeSessionId(string $raw): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_-]/', '', $raw) ?? '';
        if (strlen($clean) < 12) {
            return 'ses-'.hash('sha256', $raw.'|'.Str::uuid());
        }

        return substr($clean, 0, 64);
    }

    private function sanitizeEventUuid(string $raw): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_-]/', '', $raw) ?? '';

        return strlen($clean) >= 12 ? substr($clean, 0, 64) : (string) Str::uuid();
    }

    private function sanitizePath(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return '/';
        }
        $parsed = parse_url(trim($raw), PHP_URL_PATH);
        $path = $parsed ?: '/';
        $path = '/'.ltrim(preg_replace('/[^\x20-\x7E]/', '', $path) ?? '', '/');

        return substr($path, 0, 255);
    }

    private function extractReferrerDomain(?string $rawReferrer, ?string $requestOrigin): ?string
    {
        if ($rawReferrer === null || trim($rawReferrer) === '') {
            return null;
        }
        $host = parse_url(trim($rawReferrer), PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }
        $ownHost = $requestOrigin ? parse_url($requestOrigin, PHP_URL_HOST) : null;
        if ($ownHost && strcasecmp($host, $ownHost) === 0) {
            return null;
        }

        return substr(strtolower($host), 0, 191);
    }

    private function sanitizeTag(?string $raw, int $max): ?string
    {
        if ($raw === null) {
            return null;
        }
        $clean = trim(preg_replace('/[^A-Za-z0-9._\-\s]/', '', $raw) ?? '');

        return $clean !== '' ? substr($clean, 0, $max) : null;
    }

    private function resolveProductId(mixed $productId, mixed $productRef): ?int
    {
        if (is_numeric($productId) && (int) $productId > 0) {
            return (int) $productId;
        }
        if (is_string($productRef) && trim($productRef) !== '') {
            if (is_numeric($productRef) && (int) $productRef > 0) {
                return (int) $productRef;
            }
            try {
                $decrypted = decrypt($productRef);
                if (is_numeric($decrypted) && (int) $decrypted > 0) {
                    return (int) $decrypted;
                }
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function sanitizeSearchTerm(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $clean = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $raw) ?? '');
        if ($clean === '' || str_contains($clean, '@') || preg_match('/\b\d{10,}\b/', $clean)) {
            return null;
        }

        return substr($clean, 0, 120);
    }

    private function classifyDevice(string $ua, ?string $hint): string
    {
        if (in_array($hint, ['mobile', 'tablet', 'desktop'], true)) {
            return $hint;
        }
        if (preg_match('/ipad|tablet|playbook|silk/i', $ua)) {
            return 'tablet';
        }
        if (preg_match('/mobile|iphone|android.*mobile|ipod|blackberry|opera mini|iemobile/i', $ua)) {
            return 'mobile';
        }
        if ($ua !== '') {
            return 'desktop';
        }

        return 'unknown';
    }

    private function sanitizeMetadata(array $metadata): array
    {
        $allowedKeys = ['size', 'colour', 'category', 'list_name'];
        $clean = [];
        foreach ($allowedKeys as $key) {
            if (isset($metadata[$key]) && is_scalar($metadata[$key])) {
                $clean[$key] = substr(trim((string) $metadata[$key]), 0, 80);
            }
        }

        return $clean;
    }
}
