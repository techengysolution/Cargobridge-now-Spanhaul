<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The weight the importer expects.
 *
 * The owner, 29 September 2026, on the importer's bulk paste: "The bulk paste
 * cannot have one quantity same description … the table has editable spaces by
 * each one item the importer can input instant what the item is and maybe some
 * other details shown in a row to each tracking number." Asked what belongs in
 * a row, he chose item, cartons, weight and how it travels.
 *
 * Weight needs a column of its own. `actual_weight` is what the CHINA WAREHOUSE
 * measures when the carton lands — the figure the air rate is charged on — and
 * letting an importer write into it would be letting the buyer set the bill.
 * This is the other fact: what the importer believes the box weighs, on the
 * record before it has been anywhere near a scale. Two facts, two columns, and
 * the measured one still wins.
 *
 * Nullable on purpose: a paste that says nothing about weight registers exactly
 * as it always did, and a blank is honest where a zero would be a claim.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->decimal('expected_weight', 10, 2)->nullable()->after('expected_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropColumn('expected_weight');
        });
    }
};
