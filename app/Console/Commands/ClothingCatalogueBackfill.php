<?php

namespace App\Console\Commands;

use App\Services\Catalogue\CatalogueBackfill;
use Illuminate\Console\Command;

class ClothingCatalogueBackfill extends Command
{
    protected $signature = 'catalogue:backfill {--apply : Transfer legacy inventory in maintenance mode} {--dry-run : Read-only report (the default)} {--json : Machine-readable reconciliation output}';

    protected $description = 'Audit and safely transfer each legacy product into one default sellable variant';

    public function handle(CatalogueBackfill $service): int
    {
        if ($this->option('apply') && $this->option('dry-run')) {
            $this->error('Choose --apply or --dry-run.');

            return self::FAILURE;
        }
        try {
            $report = $this->option('apply') ? $service->apply() : $service->report();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT));
        } else {
            $this->table(['Reconciliation', 'Count'], collect($report)->map(fn ($v, $k) => [$k, $v])->values()->all());
        }

        return self::SUCCESS;
    }
}
