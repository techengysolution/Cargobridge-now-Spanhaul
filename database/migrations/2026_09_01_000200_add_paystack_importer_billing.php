<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('paystack_subaccount_code')->nullable()->unique()->after('logo_data');
            $table->string('paystack_business_name')->nullable()->after('paystack_subaccount_code');
            $table->string('paystack_bank_code', 20)->nullable()->after('paystack_business_name');
            $table->string('paystack_bank_name')->nullable()->after('paystack_bank_code');
            $table->string('paystack_account_name')->nullable()->after('paystack_bank_name');
            $table->string('paystack_account_last4', 4)->nullable()->after('paystack_account_name');
            $table->string('paystack_connection_status', 20)->default('not_connected')->after('paystack_account_last4');
            $table->string('paystack_mode', 10)->nullable()->after('paystack_connection_status');
            $table->timestamp('paystack_connected_at')->nullable()->after('paystack_mode');
        });

        Schema::table('consolidations', function (Blueprint $table): void {
            $table->timestamp('confirmed_at')->nullable()->after('paid_at');
            $table->date('bill_due_at')->nullable()->after('confirmed_at');
            $table->timestamp('bill_sent_at')->nullable()->after('bill_due_at');
            $table->foreignId('bill_sent_by')->nullable()->after('bill_sent_at')->constrained('users')->nullOnDelete();
            $table->timestamp('last_payment_reminder_at')->nullable()->after('bill_sent_by');
        });

        Schema::table('whatsapp_readiness', function (Blueprint $table): void {
            $table->timestamp('billing_template_approved_at')->nullable()->after('shipment_template_approved_at');
        });

        Schema::table('notifications', function (Blueprint $table): void {
            $table->foreignId('consolidation_id')->nullable()->after('loading_schedule_id')->constrained()->nullOnDelete();
        });

        Schema::create('importer_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('consolidation_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 20)->default('paystack');
            $table->string('reference')->unique();
            $table->string('checkout_key')->nullable()->unique();
            $table->string('provider_reference')->nullable()->index();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('GHS');
            $table->string('status', 20)->default('pending')->index();
            $table->string('payer_email')->nullable();
            $table->string('authorization_url', 1000)->nullable();
            $table->string('access_code')->nullable();
            $table->string('channel')->nullable();
            $table->text('failure_reason')->nullable();
            $table->json('provider_payload')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->decimal('refunded_amount', 12, 2)->default(0);
            $table->string('refund_reference')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
            $table->index(['consolidation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('importer_payments');

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('consolidation_id');
        });

        Schema::table('whatsapp_readiness', function (Blueprint $table): void {
            $table->dropColumn('billing_template_approved_at');
        });

        Schema::table('consolidations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('bill_sent_by');
            $table->dropColumn(['confirmed_at', 'bill_due_at', 'bill_sent_at', 'last_payment_reminder_at']);
        });

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropUnique(['paystack_subaccount_code']);
            $table->dropColumn([
                'paystack_subaccount_code',
                'paystack_business_name',
                'paystack_bank_code',
                'paystack_bank_name',
                'paystack_account_name',
                'paystack_account_last4',
                'paystack_connection_status',
                'paystack_mode',
                'paystack_connected_at',
            ]);
        });
    }
};
