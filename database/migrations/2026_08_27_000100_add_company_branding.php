<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // Simple per-company branding shown to that company's importers.
            // logo_data stores a small base64 image so it works across all
            // portal subdomains without shared-disk symlinks.
            $table->string('brand_color', 20)->nullable()->after('logo_path');
            $table->text('logo_data')->nullable()->after('brand_color');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['brand_color', 'logo_data']);
        });
    }
};
