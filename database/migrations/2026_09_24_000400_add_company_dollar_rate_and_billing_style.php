<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A company's own dollar rate.
 *
 * Many Ghanaian freight companies quote their importers in dollars per cubic
 * metre and take payment in cedis at a rate they set themselves — the rate they
 * actually bought dollars at, not somebody else's published figure. Until now a
 * bill could only be typed in the currency it was owed in, so that conversion
 * happened on a calculator beside the screen and nothing recorded which rate was
 * used.
 *
 * A company now chooses how it prices: in cedis (what everyone has had until
 * now), or in dollars converted at its own rate. Each bill keeps the rate it was
 * worked out with, so an old bill never moves when the rate does.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('companies', 'billing_style')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->string('billing_style', 10)->default('cedis')->after('cargo_detail_stage');
                // Quoted rate per CBM in US dollars, and the company's own rate
                // for turning that into cedis. Both are defaults for a new bill:
                // the bill itself keeps the figures it was priced with.
                $table->decimal('usd_rate_per_cbm', 12, 2)->nullable()->after('billing_style');
                $table->decimal('ghs_per_usd', 12, 4)->nullable()->after('usd_rate_per_cbm');
            });
        }

        if (! Schema::hasColumn('consolidations', 'rate_currency')) {
            Schema::table('consolidations', function (Blueprint $table): void {
                // The currency the per-CBM rate is quoted in, and — when that is
                // USD — the rate used to convert the charge into the currency
                // the importer actually owes.
                $table->string('rate_currency', 3)->default('GHS')->after('rate_per_cbm');
                $table->decimal('fx_rate', 12, 4)->nullable()->after('rate_currency');
            });
        }
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['billing_style', 'usd_rate_per_cbm', 'ghs_per_usd']);
        });

        Schema::table('consolidations', function (Blueprint $table): void {
            $table->dropColumn(['rate_currency', 'fx_rate']);
        });
    }
};
