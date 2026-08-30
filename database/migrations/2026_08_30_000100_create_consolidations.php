<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A consolidation groups several of one importer's packages into a
        // single chargeable unit, priced by total volume (CBM). The shipping
        // company decides whether to consolidate; a package is in at most one
        // consolidation at a time.
        Schema::create('consolidations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 30);
            // Volume in cubic metres. Recomputed from member packages unless
            // the operator overrides it with a measured figure.
            $table->decimal('total_cbm', 10, 3)->default(0);
            $table->boolean('cbm_overridden')->default(false);
            $table->decimal('rate_per_cbm', 10, 2)->nullable();
            $table->string('currency', 3)->default('GHS');
            // The single charge for the whole group. Normally total_cbm *
            // rate_per_cbm, but overridable for agreed prices.
            $table->decimal('charge_amount', 12, 2)->nullable();
            $table->string('status', 20)->default('draft');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'reference']);
        });

        Schema::table('packages', function (Blueprint $table): void {
            $table->foreignId('consolidation_id')->nullable()
                ->after('shipment_batch_id')
                ->constrained('consolidations')->nullOnDelete();

            $table->index('consolidation_id');
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table): void {
            $table->dropIndex(['consolidation_id']);
            $table->dropConstrainedForeignId('consolidation_id');
        });

        Schema::dropIfExists('consolidations');
    }
};
