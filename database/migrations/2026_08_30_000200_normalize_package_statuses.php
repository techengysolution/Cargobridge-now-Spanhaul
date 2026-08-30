<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Two early status names survived in old data although the workflow
     * moved on. Map them onto the canonical vocabulary so every screen
     * shows the same words for the same situation.
     */
    public function up(): void
    {
        // Waiting at the warehouse for grouping is simply "received &
        // verified" now; grouping is tracked by consolidations instead.
        DB::table('packages')
            ->where('current_status', 'awaiting_consolidation')
            ->update(['current_status' => 'received_verified_china']);

        // Assigned to a shipment became "loaded for shipment".
        DB::table('packages')
            ->where('current_status', 'assigned_to_shipment')
            ->update(['current_status' => 'loaded_for_shipment']);

        // Status history keeps its original wording on purpose — it is a
        // diary of what the screen said at the time.
    }

    public function down(): void
    {
        // Deliberately one-way: splitting the merged statuses back out
        // would be a guess.
    }
};
