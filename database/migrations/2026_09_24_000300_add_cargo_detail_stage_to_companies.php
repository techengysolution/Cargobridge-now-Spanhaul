<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a company's team records cargo details.
 *
 * Some offices weigh and measure a carton in China the day it arrives at the
 * warehouse. Others only do it when the cargo reaches Ghana, and the warehouse
 * in China just logs what came in. Both are normal ways to run the business, so
 * the company says which one it is and the screens follow: china (the default,
 * and what every company has always had), ghana, or both.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('companies', 'cargo_detail_stage')) {
            return;
        }

        Schema::table('companies', function (Blueprint $table): void {
            $table->string('cargo_detail_stage', 20)->default('china')->after('warehouse_receiver_prefix');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn('cargo_detail_stage');
        });
    }
};
