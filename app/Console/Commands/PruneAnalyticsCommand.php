<?php

namespace App\Console\Commands;

use App\Support\Analytics\AnalyticsFilter;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneAnalyticsCommand extends Command
{
    protected $signature = 'analytics:prune {--days=90 : Retain raw events for this many days}';

    protected $description = 'Prune expired storefront raw analytics events and stale anonymous sessions';

    public function handle(): int
    {
        $days = max(7, (int) $this->option('days'));
        $now = CarbonImmutable::now(AnalyticsFilter::TIMEZONE);
        $eventCutoff = $now->subDays($days);
        $sessionCutoff = $now->subDays(max($days, 180));

        $deletedEvents = DB::table('storefront_analytics_events')
            ->where('occurred_at', '<', $eventCutoff)
            ->delete();

        $deletedSessions = DB::table('storefront_analytics_sessions')
            ->whereNull('customer_id')
            ->where('last_active_at', '<', $sessionCutoff)
            ->delete();

        $this->info("Pruned {$deletedEvents} analytics events and {$deletedSessions} stale anonymous sessions.");

        return self::SUCCESS;
    }
}
