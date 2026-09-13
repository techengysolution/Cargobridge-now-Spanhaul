<?php

namespace App\Console\Commands;

use App\Models\PageView;
use App\Models\SalesEnquiry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ShowAnalytics extends Command
{
    protected $signature = 'spanhaul:analytics {--days=14 : window to summarise}';

    protected $description = 'Summarise first-party page analytics and enquiry attribution for the public hosts';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $since = now()->subDays($days)->toDateString();

        $totals = PageView::where('viewed_on', '>=', $since)
            ->selectRaw('COUNT(DISTINCT viewed_on) AS active_days, COALESCE(SUM(views),0) AS views')
            ->first();

        $this->info("Public-host page views — last {$days} day(s): {$totals->views} across {$totals->active_days} active day(s)");

        $byPath = PageView::where('viewed_on', '>=', $since)
            ->selectRaw('path, SUM(views) AS views')
            ->groupBy('path')
            ->orderByDesc('views')
            ->limit(10)
            ->get();
        $this->table(['Page', 'Views'], $byPath->map(fn ($r) => [$r->path, $r->views])->all());

        $byCampaign = PageView::where('viewed_on', '>=', $since)
            ->where('utm_source', '!=', '')
            ->selectRaw("utm_source, utm_medium, utm_campaign, SUM(views) AS views")
            ->groupBy(['utm_source', 'utm_medium', 'utm_campaign'])
            ->orderByDesc('views')
            ->limit(10)
            ->get();
        if ($byCampaign->isNotEmpty()) {
            $this->line('Campaigns bringing traffic:');
            $this->table(
                ['source', 'medium', 'campaign', 'Views'],
                $byCampaign->map(fn ($r) => [$r->utm_source, $r->utm_medium ?: '-', $r->utm_campaign ?: '-', $r->views])->all()
            );
        }

        $conversions = SalesEnquiry::where('created_at', '>=', $since)
            ->selectRaw('COALESCE(NULLIF(landing_page, ""), "(unattributed)") AS landing_page, COUNT(*) AS enquiries')
            ->groupBy('landing_page')
            ->orderByDesc('enquiries')
            ->get();
        $this->line('Sales enquiries formed by landing page:');
        $this->table(['Landing page', 'Enquiries'], $conversions->map(fn ($r) => [$r->landing_page, $r->enquiries])->all());

        if ($byPath->isEmpty()) {
            $this->warn('No recorded views yet: the counter starts with the deploy that ships this table.');
        }

        return self::SUCCESS;
    }
}
