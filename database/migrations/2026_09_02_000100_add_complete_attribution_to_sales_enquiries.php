<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_enquiries', function (Blueprint $table): void {
            $table->string('utm_content', 100)->nullable()->after('utm_campaign');
            $table->string('landing_page', 500)->nullable()->after('utm_content');
            $table->string('referrer', 500)->nullable()->after('landing_page');
            $table->index('utm_campaign');
        });
    }

    public function down(): void
    {
        Schema::table('sales_enquiries', function (Blueprint $table): void {
            $table->dropIndex(['utm_campaign']);
            $table->dropColumn(['utm_content', 'landing_page', 'referrer']);
        });
    }
};
