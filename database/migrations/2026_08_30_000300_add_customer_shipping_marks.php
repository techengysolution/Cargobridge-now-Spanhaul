<?php

use App\Models\Customer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            // The importer's own mark at THIS company: their name plus a
            // unique number, the way carton marks work traditionally. A
            // different company gives the same person a different mark.
            $table->string('shipping_mark', 120)->nullable()->after('customer_code');
        });

        // Importers who already exist get their mark now, so nobody has an
        // empty one when they copy their warehouse address.
        Customer::withoutGlobalScopes()
            ->whereNull('shipping_mark')
            ->orWhere('shipping_mark', '')
            ->orderBy('id')
            ->get()
            ->each(function (Customer $customer): void {
                $customer->shipping_mark = Customer::generateShippingMark((string) $customer->name, (int) $customer->company_id);
                $customer->save();
            });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('shipping_mark');
        });
    }
};
