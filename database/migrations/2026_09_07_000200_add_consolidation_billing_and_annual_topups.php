<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The +10% prepay bonus is earned only on a full-year prepay, so a
        // top-up records whether it was annual. One-off top-ups get 0 bonus.
        Schema::table('credit_topups', function (Blueprint $table) {
            $table->boolean('is_annual')->default(false)->after('bonus');
        });

        // A monthly statement's billable shipment count is now built from
        // unconsolidated packages plus each confirmed consolidation (which
        // counts as a single unit). Keep the two components so the bill is
        // transparent about where the count came from.
        Schema::table('usage_statements', function (Blueprint $table) {
            $table->unsignedInteger('packages_count')->default(0)->after('shipments');
            $table->unsignedInteger('consolidations_count')->default(0)->after('packages_count');
        });
    }

    public function down(): void
    {
        Schema::table('usage_statements', function (Blueprint $table) {
            $table->dropColumn(['packages_count', 'consolidations_count']);
        });

        Schema::table('credit_topups', function (Blueprint $table) {
            $table->dropColumn('is_annual');
        });
    }
};
