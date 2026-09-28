<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who collected the cargo, and when.
 *
 * The owner, 28 September 2026, on the proof of delivery: "date and time of
 * collection, who collected (name + contact)". Until now a package simply
 * became "collected" and the answer to "who took this carton?" was a shrug
 * three months later.
 *
 * The collector is recorded against the CARTON, not the shipment: cargo is
 * often booked out in two visits, and a POD that names one person for goods
 * another person carried away is worse than no POD at all. The document reads
 * the column, so what it prints is what the desk recorded.
 *
 * The relationship is nullable on purpose. The importer himself needs no
 * explanation; a driver, a brother or a colleague does, and the blank is
 * honest rather than guessed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->string('collected_by_name')->nullable()->after('details_source');
            $table->string('collected_by_phone')->nullable()->after('collected_by_name');
            $table->string('collected_by_relation')->nullable()->after('collected_by_phone');
            $table->timestamp('collected_at')->nullable()->after('collected_by_relation');
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropColumn(['collected_by_name', 'collected_by_phone', 'collected_by_relation', 'collected_at']);
        });
    }
};
