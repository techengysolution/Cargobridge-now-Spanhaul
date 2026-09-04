<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedInteger('shipments')->default(0);
            $table->unsignedInteger('sms_count')->default(0);
            $table->unsignedInteger('whatsapp_count')->default(0);
            $table->decimal('shipment_rate', 8, 2)->default(0);
            $table->decimal('sms_rate', 8, 2)->default(0);
            $table->decimal('whatsapp_rate', 8, 2)->default(0);
            $table->unsignedTinyInteger('rebate_percent')->default(0);
            $table->decimal('shipments_amount', 10, 2)->default(0);
            $table->decimal('sms_amount', 10, 2)->default(0);
            $table->decimal('whatsapp_amount', 10, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->decimal('credits_applied', 10, 2)->default(0);
            $table->string('status', 20)->default('issued'); // issued | paid
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'period_start']);
        });

        Schema::create('credit_topups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->decimal('bonus', 10, 2)->default(0);
            $table->string('reference', 100)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_statements');
        Schema::dropIfExists('credit_topups');
    }
};
