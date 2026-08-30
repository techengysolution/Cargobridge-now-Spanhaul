<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            // The importer's personal PIN. With the app carrying login codes,
            // a code on screen would be visible to anyone who knows the phone
            // number — so once an importer has a PIN, the PIN (not the code)
            // is what signs them in. Same person, same PIN at every company;
            // the accounts stay per company.
            $table->string('pin_hash')->nullable()->after('shipping_mark');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('pin_hash');
        });
    }
};
