<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\ShipmentBatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Start the cargo book again from empty.
 *
 * The owner, 30 September 2026, before the system went live for real:
 * *"Delete all packages from the system, let's start fresh."* Nothing in the
 * book was real yet — thirteen demonstration cartons, one container, one group.
 *
 * WHY A COMMAND AND NOT A DELETE STATEMENT
 * A package is not one row. Deleting it has to take its status history, its
 * photos, the notices already sent about it, its place on a container and inside
 * a group, and any customs record that exists only because that container
 * shipped. Missing one leaves an orphan that surfaces weeks later as a total on
 * a dashboard that cannot be explained. So the deletion order and the scope live
 * in one place, they are counted before they run, and the run writes down what
 * it did.
 *
 * THE ORDER IS THE SAFETY NET, NOT THE TRANSACTION
 * The statements run inside DB::transaction(), but on this host the tables are
 * MyISAM: MySQL does not roll those back. The first live run of this command
 * proved it — it stopped on a wrong column name after deleting one problem
 * report, and that delete stayed. Nothing was lost that mattered (no packages
 * had been reached) and the run was finished after the fix, but a reader must
 * not be told a transaction protects them when it does not.
 *
 * So the order is chosen so that a failure part-way through leaves the system
 * CONSISTENT, never half-moved: the rows that only exist because of cargo go
 * first, the cargo itself after them, and the containers and groups on which
 * nothing any more depends last. Re-running the command finishes an interrupted
 * run. The real protection is the backup taken immediately before.
 *
 * WHAT IS DELETED
 *   packages, their attachments (and the files), status_histories, notices about
 *   them, problem reports filed against them and the notices those reports
 *   produced, replies left stranded by an interrupted run, customs clearances
 *   and their events, consolidations, shipment batches.
 *
 * WHAT IS KEPT, ALWAYS
 *   companies, staff accounts, importer accounts and their sign-in codes and
 *   invitations, warehouses and company settings, loading schedules, sales
 *   enquiries, the platform's own monitoring, and the activity log — an audit
 *   trail records what happened, including this purge. Deleting an importer's
 *   account to clear their cartons would take their login with it, which is not
 *   what "start fresh" means.
 *
 * USAGE
 *   php artisan cargo:purge                 plan only; changes nothing
 *   php artisan cargo:purge --force         do it
 *   php artisan cargo:purge --company=4 --force
 */
class PurgeCargo extends Command
{
    protected $signature = 'cargo:purge
        {--company= : only this company\'s cargo (default: every company)}
        {--force : actually delete; without it this command only reports what it would do}';

    protected $description = 'Delete cargo — packages, shipments, groups and everything that exists only because of them — keeping companies, staff and importers.';

    /**
     * Notices about a support reply whose report no longer exists.
     *
     * A notification's idempotency key is a hash of the scope, so nothing in the
     * row points back at the report it announced; the only link kept is the
     * subject quoted inside the message text. The match is therefore per
     * customer and per quoted subject, and it is applied to problem_reply rows
     * only — the one event type whose message quotes a report subject.
     *
     * @return array<int>
     */
    private function orphanProblemNotices(?int $companyId): array
    {
        $orphans = [];

        DB::table('notifications')
            ->where('event_type', 'problem_reply')
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
            ->orderBy('id')
            ->get(['id', 'customer_id', 'rendered_message'])
            ->each(function ($notice) use (&$orphans) {
                preg_match('/"([^"]+)"/', (string) $notice->rendered_message, $m);
                $subject = $m[1] ?? '';

                if ($subject === '') {
                    return;
                }

                $alive = DB::table('customer_problem_reports')
                    ->where('customer_id', $notice->customer_id)
                    ->where('subject', $subject)
                    ->exists();

                if (! $alive) {
                    $orphans[] = $notice->id;
                }
            });

        return $orphans;
    }

    /** Does this database's engine roll a failed transaction back? (MySQL only.) */
    private function tablesRollBack(): bool
    {
        try {
            if (DB::getDriverName() !== 'mysql') {
                return true;
            }

            $engine = DB::selectOne(
                'select engine as e from information_schema.tables where table_schema = database() and table_name = ?',
                ['packages']
            );

            return strcasecmp((string) ($engine->e ?? 'InnoDB'), 'InnoDB') === 0;
        } catch (\Throwable) {
            return true;
        }
    }

    public function handle(): int
    {
        $companyId = $this->option('company') !== null ? (int) $this->option('company') : null;
        $force = (bool) $this->option('force');

        $scope = fn ($query) => $query->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId));

        $packageIds = $scope(DB::table('packages'))->pluck('id')->all();
        $batchIds = $scope(DB::table('shipment_batches'))->pluck('id')->all();
        $groupIds = $scope(DB::table('consolidations'))->pluck('id')->all();

        $plan = [
            'packages' => count($packageIds),
            'package_attachments' => DB::table('package_attachments')->whereIn('package_id', $packageIds ?: [0])->count(),
            'status_histories' => DB::table('status_histories')
                ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
                ->count(),
            'notifications (about this cargo)' => DB::table('notifications')
                ->where(fn ($q) => $q
                    ->whereIn('package_id', $packageIds ?: [0])
                    ->orWhereIn('shipment_batch_id', $batchIds ?: [0]))
                ->count(),
            'problem reports (filed against it)' => DB::table('customer_problem_reports')
                ->whereIn('package_id', $packageIds ?: [0])
                ->count(),
            'orphan replies (their report is already gone)' => DB::table('customer_problem_replies as r')
                ->leftJoin('customer_problem_reports as p', 'p.id', '=', 'r.report_id')
                ->whereNull('p.id')
                ->when($companyId !== null, fn ($q) => $q->where('r.company_id', $companyId))
                ->count(),
            'orphan notices (their report is already gone)' => count($this->orphanProblemNotices($companyId)),
            'customs clearances' => DB::table('customs_clearances')
                ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
                ->count(),
            'consolidations' => count($groupIds),
            'shipment batches' => count($batchIds),
        ];

        if (! $this->tablesRollBack()) {
            $this->newLine();
            $this->warn('Heads up: these tables are MyISAM — a failure part-way is NOT rolled back. Take a backup first; re-run to finish.')
                ;
        }

        $this->newLine();
        $this->line($companyId !== null ? "Company #{$companyId} only" : 'Every company');
        $this->table(['what', 'rows'], collect($plan)->map(fn ($rows, $what) => [$what, number_format($rows)])->all());

        if (array_sum($plan) === 0) {
            $this->info('Nothing to delete — the cargo book is already empty.');

            return self::SUCCESS;
        }

        if (! $force) {
            $this->newLine();
            $this->line('The deleted count can come out higher than this plan: a notice names the subject of');
            $this->line('the report it is about, never the report itself, so notices about the reports this');
            $this->line('run removes are found and swept as it goes.');
            $this->newLine();
            $this->warn('Plan only. Nothing was deleted. Re-run with --force to do it.');
            $this->line('Kept whatever happens: companies, staff, importers, warehouses, schedules, sign-in codes, the activity log.');

            return self::SUCCESS;
        }

        /* The attachment rows carry the only record of where a photo lives, so
           the files are removed from their own disk before the rows go — a row
           deleted first is a file nobody can find again to delete. */
        $files = DB::table('package_attachments')
            ->whereIn('package_id', $packageIds ?: [0])
            ->get(['disk', 'path']);

        foreach ($files as $file) {
            try {
                Storage::disk($file->disk ?: 'public')->delete($file->path);
            } catch (\Throwable $e) {
                $this->warn("Could not remove file {$file->path}: {$e->getMessage()}");
            }
        }

        $deleted = DB::transaction(function () use ($packageIds, $batchIds, $groupIds, $companyId): array {
            $count = [];

            // Leaves first, then the records they hang from.
            $reportIds = DB::table('customer_problem_reports')->whereIn('package_id', $packageIds ?: [0])->pluck('id')->all();

            $count['problem reports'] = DB::table('customer_problem_reports')->whereIn('id', $reportIds ?: [0])->delete();
            /* The replies cascade from the report, but they are counted and
               deleted explicitly so the summary tells the whole truth about what
               went. Column checked against the migration: report_id, not
               problem_report_id — the first run of this command failed here. */
            $count['problem replies'] = DB::table('customer_problem_replies')
                ->whereIn('report_id', $reportIds ?: [0])
                ->delete();
            $count['notifications'] = DB::table('notifications')
                ->where(fn ($q) => $q
                    ->whereIn('package_id', $packageIds ?: [0])
                    ->orWhereIn('shipment_batch_id', $batchIds ?: [0]))
                ->delete();
            /* Two things the ordinary scope cannot see, and the reason they are
               swept here rather than assumed away: a report deleted in an
               interrupted run takes its replies out of reach (they are found by
               their report), and a notice about a reply has no link back at all
               — its idempotency key is a hash. Both would otherwise sit in the
               importer's portal and the office list for ever, pointing at
               nothing. */
            $count['orphan problem replies'] = DB::table('customer_problem_replies')
                ->whereNotIn('report_id', DB::table('customer_problem_reports')->select('id'))
                ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
                ->delete();

            $orphanNotices = $this->orphanProblemNotices($companyId);
            $count['orphan problem notices'] = $orphanNotices
                ? DB::table('notifications')->whereIn('id', $orphanNotices)->delete()
                : 0;
            $count['clearance events'] = DB::table('customs_clearance_events')
                ->whereIn('customs_clearance_id', DB::table('customs_clearances')->select('id'))
                ->delete();
            $count['clearances'] = DB::table('customs_clearances')
                ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
                ->delete();
            $count['status histories'] = DB::table('status_histories')
                ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
                ->delete();
            $count['attachments'] = DB::table('package_attachments')->whereIn('package_id', $packageIds ?: [0])->delete();
            $count['packages'] = DB::table('packages')->whereIn('id', $packageIds ?: [0])->delete();
            $count['consolidations'] = DB::table('consolidations')->whereIn('id', $groupIds ?: [0])->delete();
            $count['shipment batches'] = DB::table('shipment_batches')->whereIn('id', $batchIds ?: [0])->delete();

            return $count;
        });

        /* Written down like every other decision in this system: who emptied the
           book, when, and how much went. The activity log is kept for exactly
           this reason. */
        ActivityLog::create([
            'user_id' => null,
            'action' => 'cargo.purged',
            'description' => 'Cargo book emptied from the command line'
                .($companyId !== null ? " for company #{$companyId}" : '')
                .': '.collect($deleted)->map(fn ($rows, $what) => "{$rows} {$what}")->implode(', ').'.',
            'company_id' => $companyId,
        ]);

        $this->newLine();
        $this->table(['deleted', 'rows'], collect($deleted)->map(fn ($rows, $what) => [$what, number_format($rows)])->all());
        $this->info('Cargo book is empty. Companies, staff, importers and settings are untouched.');

        return self::SUCCESS;
    }
}
