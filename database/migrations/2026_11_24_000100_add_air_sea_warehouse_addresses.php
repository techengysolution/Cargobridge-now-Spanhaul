<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (! Schema::hasColumn('companies', 'has_separate_sea_warehouse')) {
                $table->boolean('has_separate_sea_warehouse')->default(false)->after('china_warehouse_contact');
            }
            if (! Schema::hasColumn('companies', 'china_sea_warehouse_address')) {
                $table->text('china_sea_warehouse_address')->nullable()->after('has_separate_sea_warehouse');
            }
            if (! Schema::hasColumn('companies', 'china_sea_warehouse_contact')) {
                $table->string('china_sea_warehouse_contact', 40)->nullable()->after('china_sea_warehouse_address');
            }
        });

        Schema::table('warehouses', function (Blueprint $table): void {
            if (! Schema::hasColumn('warehouses', 'shipping_method')) {
                $table->string('shipping_method', 10)->default('both')->after('address');
            }
        });
    }

    public function down(): void
    {
        Schema::table('warehouses', function (Blueprint $table): void {
            if (Schema::hasColumn('warehouses', 'shipping_method')) {
                $table->dropColumn('shipping_method');
            }
        });

        Schema::table('companies', function (Blueprint $table): void {
            $drop = array_values(array_filter([
                Schema::hasColumn('companies', 'china_sea_warehouse_contact') ? 'china_sea_warehouse_contact' : null,
                Schema::hasColumn('companies', 'china_sea_warehouse_address') ? 'china_sea_warehouse_address' : null,
                Schema::hasColumn('companies', 'has_separate_sea_warehouse') ? 'has_separate_sea_warehouse' : null,
            ]));
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
