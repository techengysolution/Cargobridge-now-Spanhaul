<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipment_batches', function (Blueprint $table): void {
            // The number of days the admin expects the shipment to take to reach
            // its destination. Used to auto-compute estimated_arrival_at from the
            // departure date and to tell the receiving warehouse when to prepare.
            $table->unsignedInteger('transit_days')->nullable()->after('estimated_departure_at');
        });
    }

    public function down(): void
    {
        Schema::table('shipment_batches', function (Blueprint $table): void {
            $table->dropColumn('transit_days');
        });
    }
};
