<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loading_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 50);
            $table->string('shipping_method', 10);
            $table->string('origin');
            $table->string('destination');
            $table->timestamp('cargo_cutoff_at');
            $table->timestamp('loading_at');
            $table->timestamp('estimated_departure_at')->nullable();
            $table->timestamp('estimated_arrival_at')->nullable();
            $table->string('status', 30)->default('draft')->index();
            $table->unsignedInteger('notification_version')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->text('customer_note')->nullable();
            $table->text('internal_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'reference']);
            $table->index(['company_id', 'status', 'loading_at']);
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->foreignId('loading_schedule_id')->nullable()->after('shipment_batch_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('loading_schedule_id');
        });
        Schema::dropIfExists('loading_schedules');
    }
};
