<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_enquiries', function (Blueprint $table): void {
            $table->timestamp('notification_sent_at')->nullable()->after('consent_recorded_at');
            $table->timestamp('notification_failed_at')->nullable()->after('notification_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('sales_enquiries', function (Blueprint $table): void {
            $table->dropColumn(['notification_sent_at', 'notification_failed_at']);
        });
    }
};
