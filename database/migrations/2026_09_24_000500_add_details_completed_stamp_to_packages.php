<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who recorded a carton's weight and measurements, and when.
 *
 * A company that measures on arrival has two desks handling the same carton —
 * China logs what came in, Ghana weighs and measures it — and the numbers on it
 * are what the importer is billed from. This records the moment the weight and
 * all three measurements were complete, which desk finished them, and which
 * person did it, so a disputed weight can be answered with a name and a date
 * instead of a guess.
 *
 * Nothing here changes an existing figure, and the columns are nullable, so the
 * previous release keeps running against this schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table): void {
            if (! Schema::hasColumn('packages', 'details_completed_at')) {
                $table->timestamp('details_completed_at')->nullable()->after('warehouse_location');
            }

            if (! Schema::hasColumn('packages', 'details_source')) {
                // 'china' or 'ghana' — the desk, not the person.
                $table->string('details_source', 8)->nullable()->after('details_completed_at');
            }

            if (! Schema::hasColumn('packages', 'details_completed_by')) {
                $table->foreignId('details_completed_by')->nullable()->after('details_source')->constrained('users')->nullOnDelete();
            }
        });

        // Cartons that already carry weight and all three measurements were
        // measured by someone. The date is the best evidence on record; the desk
        // and the person are left empty rather than invented.
        DB::table('packages')
            ->whereNotNull('actual_weight')
            ->whereNotNull('length_cm')
            ->whereNotNull('width_cm')
            ->whereNotNull('height_cm')
            ->whereNull('details_completed_at')
            ->update(['details_completed_at' => DB::raw('coalesce(received_at, updated_at)')]);
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('details_completed_by');
            $table->dropColumn(['details_completed_at', 'details_source']);
        });
    }
};
