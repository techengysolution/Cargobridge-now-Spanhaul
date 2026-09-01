<?php

use App\Models\Company;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('warehouse_receiver_prefix', 10)->nullable()->after('china_warehouse_address');
            $table->string('china_warehouse_contact', 40)->nullable()->after('warehouse_receiver_prefix');
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->string('location', 80)->nullable()->after('name');
            $table->unique(['company_id', 'shipping_mark']);
        });

        DB::table('companies')->select(['id', 'name', 'china_warehouse_address'])->orderBy('id')->each(function ($company): void {
            $address = trim((string) $company->china_warehouse_address);
            $updates = [
                'warehouse_receiver_prefix' => Company::defaultWarehousePrefix((string) $company->name),
            ];
            if (preg_match('/^Mark:\s*([A-Z0-9]{2,10})\s*\(/mi', $address, $legacyPrefix)) {
                $updates['warehouse_receiver_prefix'] = strtoupper($legacyPrefix[1]);
            }

            // Preserve useful data from the old one-field examples while
            // moving companies to dedicated contact and physical-address fields.
            if (preg_match('/^Contact:\s*(.+)$/mi', $address, $contact)) {
                $updates['china_warehouse_contact'] = trim($contact[1]);
            }
            if (preg_match('/^Address:\s*(.+?)(?:\R\s*\R|\z)/mis', $address, $physicalAddress)) {
                $updates['china_warehouse_address'] = trim($physicalAddress[1]);
            }

            DB::table('companies')->where('id', $company->id)->update($updates);
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropUnique(['company_id', 'shipping_mark']);
            $table->dropColumn('location');
        });

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['warehouse_receiver_prefix', 'china_warehouse_contact']);
        });
    }
};
