<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every customs stage a consignment passed through, who recorded it, and when.
 *
 * The clearance row holds the current stage; this table holds the story. It is
 * what the importer's timeline is drawn from and what a dispute is settled
 * with, so it is append-only: a correction is a new row with a note, never an
 * edit to an old one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customs_clearance_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customs_clearance_id')->constrained()->cascadeOnDelete();
            $table->string('stage', 40);
            $table->string('from_stage', 40)->nullable();
            $table->text('note')->nullable();

            // Who recorded it. 'staff' and 'owner' cover the internal portals;
            // 'agent' is reserved for the clearing agent's own scoped login so
            // that piece needs no further migration.
            $table->string('source', 20)->default('staff');
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 190)->nullable();

            // Whether the importer was told, and how. Recorded because "who
            // was told what" is a question that gets asked after a complaint.
            $table->json('notified_channels')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['customs_clearance_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customs_clearance_events');
    }
};
