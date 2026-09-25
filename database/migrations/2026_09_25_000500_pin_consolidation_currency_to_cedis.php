<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the importer pays is always cedis.
 *
 * The consolidations table has always had `currency` defaulting to GHS, and a
 * separate `rate_currency` recording what the per-CBM rate was *quoted* in.
 * The staff form exposed both, so a bill quoted in cedis at 240/CBM could be
 * labelled USD in the customer's panel — a 144-cedi bill printed as
 * "USD 144.00". The two fields answer different questions and only one of them
 * may ever drive a customer-facing amount, so this corrects any row that
 * drifted and pins the column.
 *
 * rate_currency and fx_rate are untouched: the dollar arithmetic on a bill is
 * real and the importer should see it. What changes is that it is shown as the
 * working, never as the amount owed.
 */
return new class extends Migration
{
    public function up(): void
    {
        $drifted = DB::table('consolidations')->where('currency', '!=', 'GHS')->count();

        DB::table('consolidations')->where('currency', '!=', 'GHS')->update(['currency' => 'GHS']);
        DB::table('consolidations')->whereNull('currency')->update(['currency' => 'GHS']);

        if ($drifted > 0) {
            // Not silent: if this ever reports a number on a fresh install,
            // something wrote a customer-facing amount in another currency.
            logger()->warning('Pinned consolidation currency to GHS', ['rows_corrected' => $drifted]);
        }

        Schema::table('consolidations', function (Blueprint $table) {
            $table->string('currency', 3)->default('GHS')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('consolidations', function (Blueprint $table) {
            $table->string('currency', 3)->default('GHS')->nullable()->change();
        });
    }
};
