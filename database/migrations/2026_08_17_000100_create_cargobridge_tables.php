<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 30);
            $table->string('country_code', 2);
            $table->string('city');
            $table->text('address')->nullable();
            $table->string('timezone')->default('Asia/Shanghai');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('customer_code', 30);
            $table->string('name');
            $table->string('phone', 40);
            $table->string('whatsapp_number', 40)->nullable();
            $table->string('email')->nullable();
            $table->json('preferred_channels')->nullable();
            $table->boolean('communication_consent')->default(false);
            $table->timestamp('consent_recorded_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'customer_code']);
            $table->index(['company_id', 'phone']);
        });

        Schema::create('shipment_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 50);
            $table->string('shipping_method', 10);
            $table->string('origin');
            $table->string('destination');
            $table->string('status')->default('draft')->index();
            $table->dateTime('estimated_loading_at')->nullable();
            $table->dateTime('actual_loading_at')->nullable();
            $table->dateTime('estimated_departure_at')->nullable();
            $table->dateTime('actual_departure_at')->nullable();
            $table->dateTime('estimated_arrival_at')->nullable();
            $table->dateTime('actual_arrival_at')->nullable();
            $table->string('flight_reference')->nullable();
            $table->string('vessel_reference')->nullable();
            $table->string('container_reference')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'reference']);
        });

        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('shipment_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('secure_token')->unique();
            $table->string('internal_package_id', 50);
            $table->string('courier_tracking_number', 100);
            $table->string('supplier')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('expected_quantity')->nullable();
            $table->unsignedInteger('received_quantity')->nullable();
            $table->string('quantity_unit', 30)->default('cartons');
            $table->string('shipping_method', 10)->nullable();
            $table->decimal('declared_value', 14, 2)->nullable();
            $table->string('declared_currency', 3)->default('CNY');
            $table->decimal('actual_weight', 10, 2)->nullable();
            $table->decimal('length_cm', 10, 2)->nullable();
            $table->decimal('width_cm', 10, 2)->nullable();
            $table->decimal('height_cm', 10, 2)->nullable();
            $table->string('condition')->nullable();
            $table->string('current_status')->default('package_expected')->index();
            $table->string('warehouse_location')->nullable();
            $table->text('customer_notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->dateTime('expected_at')->nullable();
            $table->dateTime('received_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'internal_package_id']);
            $table->unique(['company_id', 'courier_tracking_number']);
            $table->index(['company_id', 'shipping_method', 'current_status']);
        });

        Schema::create('package_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained()->cascadeOnDelete();
            $table->string('disk')->default('public');
            $table->string('path');
            $table->string('type')->default('photo');
            $table->string('original_name')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->boolean('customer_visible')->default(false);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('shipment_batch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('previous_status')->nullable();
            $table->string('new_status');
            $table->string('location')->nullable();
            $table->text('note')->nullable();
            $table->string('source')->default('staff');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['package_id', 'created_at']);
            $table->index(['shipment_batch_id', 'created_at']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('shipment_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_type');
            $table->string('channel', 20);
            $table->string('recipient');
            $table->text('rendered_message');
            $table->string('idempotency_key')->unique();
            $table->string('provider_reference')->nullable();
            $table->string('delivery_status')->default('queued')->index();
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'action', 'created_at']);
            $table->index(['auditable_type', 'auditable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('status_histories');
        Schema::dropIfExists('package_attachments');
        Schema::dropIfExists('packages');
        Schema::dropIfExists('shipment_batches');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('warehouses');
    }
};
