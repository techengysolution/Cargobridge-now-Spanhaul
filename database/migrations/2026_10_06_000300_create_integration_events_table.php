<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The outbound integration event outbox (docs/INTEGRATION-PLAN.md, slice 3).
 *
 * One row per integration-relevant state change, written IN THE SAME
 * transaction as the change that caused it — if the state change rolls
 * back, its event disappears with it. A dispatcher (slice 4) polls rows
 * whose dispatched_at is still null, delivers them to the company's
 * registered webhook endpoints, and stamps dispatched_at.
 *
 * idempotency_key makes capture replay-safe, mirroring the inbound
 * WebhookEvent pattern: the same state change can never produce two rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 60);
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('shipment_batch_id')->nullable()->constrained('shipment_batches')->nullOnDelete();
            $table->foreignId('consolidation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('idempotency_key', 191)->unique();
            $table->json('payload');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();

            // The dispatcher polls undispatched events per company; consumers
            // filter by type.
            $table->index(['company_id', 'dispatched_at']);
            $table->index(['company_id', 'event_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_events');
    }
};
