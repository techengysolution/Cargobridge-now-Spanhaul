<?php

namespace App\Console\Commands;

use App\Services\DeadlineAlertService;
use Illuminate\Console\Command;

class SendDeadlineAlerts extends Command
{
    protected $signature = 'spanhaul:deadline-alerts
        {--rule= : Run a single rule (loading_cutoff_72h, loading_cutoff_24h, loading_cutoff_missed, customs_stalled, collection_dwell)}
        {--dry-run : Report how many inbox rows each rule would create without writing}';

    protected $description = 'Staff deadline, cutoff and exception alerts (loading cutoffs, stalled customs files, collection dwell)';

    public function handle(DeadlineAlertService $alerts): int
    {
        $results = $alerts->sweep($this->option('rule') ?: null, (bool) $this->option('dry-run'));

        if ($results === []) {
            $this->error('Unknown rule. Use --rule with one of: loading_cutoff_72h, loading_cutoff_24h, loading_cutoff_missed, customs_stalled, collection_dwell.');
            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->warn('Dry run — nothing was written. Counts show new inbox rows each rule would create.');
        }

        foreach ($results as $rule => $count) {
            $this->info(sprintf('%-24s %d alert(s)', $rule, $count));
        }

        return self::SUCCESS;
    }
}
