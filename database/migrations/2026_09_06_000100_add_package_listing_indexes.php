<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The two most-frequent ordered reads on packages are the staff list
        // (scoped by company, ordered newest-first) and the importer dashboard
        // (scoped by customer, ordered newest-first). These composite indexes let
        // both order + count from index-only scans instead of touching the table.
        Schema::table('packages', function (Blueprint $table) {
            $table->index(['company_id', 'created_at'], 'packages_company_created_index');
            $table->index(['customer_id', 'created_at'], 'packages_customer_created_index');
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropIndex('packages_company_created_index');
            $table->dropIndex('packages_customer_created_index');
        });
    }
};
