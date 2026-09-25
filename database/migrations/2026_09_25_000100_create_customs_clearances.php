<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One customs clearance per importer per shipment.
 *
 * The unit is the importer's consignment — their cargo on one vessel — because
 * that is what a customs declaration covers and what a clearing agent handles.
 * Each importer uses their own agent, so the agent is named on the record and
 * two importers sharing a vessel get two records, each with its own agent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customs_clearances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shipment_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('consolidation_id')->nullable()->constrained()->nullOnDelete();

            // The declaration number. This is the key that unlocks everything:
            // the timeline here, and the official ICUMS page beside it. It is
            // asked for at lodgement, which is the first stage, so a record
            // cannot exist without one.
            $table->string('boe_number', 64);
            $table->string('ucr_number', 64)->nullable();
            $table->string('manifest_number', 64)->nullable();
            $table->string('bl_number', 64)->nullable();

            // Each importer uses their own clearing agent; the agent's name is
            // recorded now, and the scoped agent login (a later piece) will
            // hang off this column.
            $table->foreignId('clearing_agent_id')->nullable();
            $table->string('clearing_agent_name', 190)->nullable();
            $table->string('clearing_agent_phone', 40)->nullable();

            $table->string('stage', 40)->default('lodged');
            $table->string('risk_channel', 20)->nullable();

            $table->string('currency', 8)->default('GHS');
            $table->decimal('duty_assessed', 14, 2)->nullable();
            $table->decimal('duty_paid', 14, 2)->nullable();

            // Set when the stage is recorded, so the timeline is the events
            // table and these are just the two moments the portal sorts by.
            $table->timestamp('released_at')->nullable();
            $table->timestamp('ready_for_collection_at')->nullable();

            // What the importer is told to bring and where to go. Filled in
            // when the consignment reaches ready-for-collection.
            $table->string('collection_code', 32)->nullable();
            $table->string('collection_point', 190)->nullable();
            $table->string('collection_hours', 120)->nullable();
            $table->text('collection_instructions')->nullable();

            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // One declaration per importer per shipment. A database-level
            // guarantee, not a controller convention.
            $table->unique(['company_id', 'customer_id', 'shipment_batch_id'], 'customs_one_per_consignment');
            $table->unique(['company_id', 'boe_number'], 'customs_boe_unique');
            $table->index(['company_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customs_clearances');
    }
};
