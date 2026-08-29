<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One subscription per company. Kept separate from the companies table
        // so plan history and pricing can evolve without touching tenant rows.
        Schema::create('company_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('plan', 30);
            $table->string('currency', 3)->default('GHS');
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('billing_cycle', 10)->default('monthly');
            $table->date('billing_start')->nullable();
            $table->date('renews_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Manual payment records. Spanhaul collects by mobile money / bank
        // transfer and an operator records it here — there is no payment
        // gateway in this phase.
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('GHS');
            $table->date('paid_on');
            $table->string('method', 30)->default('mobile_money');
            $table->string('reference', 100)->nullable();
            // A period the payment covers, so renewals can be judged against it.
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->boolean('is_void')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'paid_on']);
        });

        // Who did what in the control panel. Owner actions only for now;
        // nothing here is customer-facing.
        Schema::create('activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 60)->index();
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description')->nullable();
            $table->json('context')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('company_subscriptions');
    }
};
