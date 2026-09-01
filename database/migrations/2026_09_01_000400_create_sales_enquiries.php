<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_enquiries', function (Blueprint $table): void {
            $table->id();
            $table->string('company_name', 191);
            $table->string('contact_name', 191);
            $table->string('work_email', 191);
            $table->string('phone', 40);
            $table->string('role', 80)->nullable();
            $table->string('monthly_shipments', 40);
            $table->string('current_process', 80)->nullable();
            $table->text('message')->nullable();
            $table->string('status', 30)->default('new')->index();
            $table->text('owner_notes')->nullable();
            $table->string('source', 80)->default('website');
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 100)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('consent_recorded_at');
            $table->timestamp('contacted_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['work_email', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_enquiries');
    }
};
