<?php

use App\Services\UsageBillingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-time data backfill for the consolidation-billing and annual-prepay
 * columns added to usage_statements and credit_topups.
 *
 * It is non-destructive: no statement total, amount, credit or status is
 * changed, and no top-up bonus figure is altered. It only populates the new
 * breakdown columns so history reads consistently with the current metering.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(UsageBillingService::class)->backfillLegacyHistory();
    }

    public function down(): void
    {
        // Restore the pre-backfill defaults. The statement `shipments` total is
        // left alone (it was never changed), so clearing the breakdown back to
        // 0/0 is a faithful reversal of this job.
        if (Schema::hasColumn('usage_statements', 'packages_count')) {
            DB::table('usage_statements')->update([
                'packages_count' => 0,
                'consolidations_count' => 0,
            ]);
        }
        if (Schema::hasColumn('credit_topups', 'is_annual')) {
            DB::table('credit_topups')->update(['is_annual' => false]);
        }
    }
};
