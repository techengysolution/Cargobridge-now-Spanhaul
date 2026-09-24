<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When money last came in against a bill.
 *
 * `paid_at` only answers a different question — the day a bill was *fully*
 * settled — so a part payment left no date anywhere: the collection list and the
 * CSV could show money received with no idea when. This column is stamped by
 * every path that moves a recorded payment: a Paystack settlement, a refund
 * taking money back out, and a settlement keyed in by hand at the counter.
 *
 * Existing rows are backfilled with the best date that exists for them: the day
 * they were settled if that is known, otherwise the day the record was last
 * changed, which for a recorded payment is the day it was recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('consolidations', 'last_payment_at')) {
            return;
        }

        Schema::table('consolidations', function (Blueprint $table): void {
            // After amount_paid, where a reader looking for money will look.
            $table->timestamp('last_payment_at')->nullable()->after('amount_paid');
        });

        DB::table('consolidations')
            ->where('amount_paid', '>', 0)
            ->update(['last_payment_at' => DB::raw('coalesce(paid_at, updated_at)')]);
    }

    public function down(): void
    {
        Schema::table('consolidations', function (Blueprint $table): void {
            $table->dropColumn('last_payment_at');
        });
    }
};
