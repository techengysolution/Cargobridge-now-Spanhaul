<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            // The mark written on a carton (often the importer's own code).
            // Lets receiving staff match cargo to its owner even when the
            // importer never registered a tracking number in advance.
            $table->string('shipping_mark', 100)->nullable()->after('courier_tracking_number');
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropColumn('shipping_mark');
        });
    }
};
