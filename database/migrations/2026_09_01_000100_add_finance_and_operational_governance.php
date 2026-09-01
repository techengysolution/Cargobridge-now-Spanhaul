<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consolidations', function (Blueprint $table): void {
            $table->decimal('amount_paid', 12, 2)->default(0)->after('charge_amount');
            $table->text('payment_note')->nullable()->after('amount_paid');
            $table->timestamp('paid_at')->nullable()->after('payment_note');
        });

        Schema::create('whatsapp_readiness', function (Blueprint $table): void {
            $table->id();
            $table->timestamp('basic_test_accepted_at')->nullable();
            $table->timestamp('launch_test_accepted_at')->nullable();
            $table->timestamp('last_webhook_at')->nullable();
            $table->timestamp('login_template_approved_at')->nullable();
            $table->timestamp('shipment_template_approved_at')->nullable();
            $table->string('test_recipient_masked', 40)->nullable();
            $table->json('test_message_ids')->nullable();
            $table->string('token_owner')->nullable();
            $table->string('webhook_owner')->nullable();
            $table->string('template_owner')->nullable();
            $table->timestamp('token_rotated_at')->nullable();
            $table->timestamp('next_token_rotation_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('monitor_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled')->default(true);
            $table->string('alert_email')->nullable();
            $table->string('backup_path')->nullable();
            $table->unsignedSmallInteger('alert_cooldown_minutes')->default(60);
            $table->timestamp('device_tested_at')->nullable();
            $table->string('device_tester')->nullable();
            $table->string('device_details')->nullable();
            $table->string('device_result', 20)->nullable();
            $table->text('device_notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('system_monitor_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('status', 20)->index();
            $table->json('checks');
            $table->unsignedSmallInteger('failure_count')->default(0);
            $table->timestamp('alert_sent_at')->nullable();
            $table->text('alert_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_monitor_runs');
        Schema::dropIfExists('monitor_settings');
        Schema::dropIfExists('whatsapp_readiness');

        Schema::table('consolidations', function (Blueprint $table): void {
            $table->dropColumn(['amount_paid', 'payment_note', 'paid_at']);
        });
    }
};
