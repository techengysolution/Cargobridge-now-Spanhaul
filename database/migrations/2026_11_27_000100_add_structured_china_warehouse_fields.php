<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (! Schema::hasColumn('companies', 'china_warehouse_receiver')) {
                $table->string('china_warehouse_receiver', 120)->nullable()->after('china_warehouse_contact');
            }
            if (! Schema::hasColumn('companies', 'china_warehouse_region')) {
                $table->string('china_warehouse_region', 160)->nullable()->after('china_warehouse_receiver');
            }
            if (! Schema::hasColumn('companies', 'china_warehouse_zip')) {
                $table->string('china_warehouse_zip', 20)->nullable()->after('china_warehouse_region');
            }
            if (! Schema::hasColumn('companies', 'china_sea_warehouse_receiver')) {
                $table->string('china_sea_warehouse_receiver', 120)->nullable()->after('china_sea_warehouse_contact');
            }
            if (! Schema::hasColumn('companies', 'china_sea_warehouse_region')) {
                $table->string('china_sea_warehouse_region', 160)->nullable()->after('china_sea_warehouse_receiver');
            }
            if (! Schema::hasColumn('companies', 'china_sea_warehouse_zip')) {
                $table->string('china_sea_warehouse_zip', 20)->nullable()->after('china_sea_warehouse_region');
            }
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $drop = array_values(array_filter([
                Schema::hasColumn('companies', 'china_sea_warehouse_zip') ? 'china_sea_warehouse_zip' : null,
                Schema::hasColumn('companies', 'china_sea_warehouse_region') ? 'china_sea_warehouse_region' : null,
                Schema::hasColumn('companies', 'china_sea_warehouse_receiver') ? 'china_sea_warehouse_receiver' : null,
                Schema::hasColumn('companies', 'china_warehouse_zip') ? 'china_warehouse_zip' : null,
                Schema::hasColumn('companies', 'china_warehouse_region') ? 'china_warehouse_region' : null,
                Schema::hasColumn('companies', 'china_warehouse_receiver') ? 'china_warehouse_receiver' : null,
            ]));
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
