<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The append-only delivery log of the outbound webhook dispatcher (slice 4).
 *
 * One row per delivery attempt. A replay writes NEW rows with the next
 * attempt number — history is never rewritten. credential_id is nullable
 * (nullOnDelete) so deleting a credential does not destroy the record of
 * what was sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('credential_id')->nullable()->constrained('api_credentials')->nullOnDelete();
            $table->unsignedTinyInteger('attempt');
            $table->string('status', 20); // pending | delivered | failed | exhausted
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('error', 500)->nullable();
            $table->text('response_body')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            // The dispatcher may never attempt the same (event, endpoint, attempt) twice.
            $table->unique(['integration_event_id', 'credential_id', 'attempt'], 'webhook_deliveries_once');
            $table->index(['status', 'next_retry_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
    }
};
