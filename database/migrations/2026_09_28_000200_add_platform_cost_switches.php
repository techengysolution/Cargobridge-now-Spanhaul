<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The two platform costs a company may pass to its importers, the record of
 * which packages a single message covered, and the figures fixed on a bill.
 *
 * The owner's commercial rule (28 September 2026): the SMS cost a message
 * incurs is the company's to pass on or absorb, and the per-package platform
 * fee (GHS 1.00, or 0.75 / 0.50 on volume) is the company's own cost unless it
 * chooses otherwise. Both are therefore switches, owned by the company's admin
 * and OFF until that company decides — nobody's customer sees a new line
 * because we shipped a feature.
 *
 * `covered_package_ids` is the groundwork the SMS half needs: a message about
 * three cartons is ONE message and one charge, so the packages it covered have
 * to be recorded, or a per-package cost can only be guessed at. Until now a
 * bulk message recorded a package only when it happened to cover exactly one.
 *
 * The consolidation columns are the figures a bill carries beyond freight,
 * FIXED when the bill is issued. A bill a customer has seen must never change:
 * a message sent next week belongs to the next bill, and so does a rate change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // Print the SMS cost on this company's importer bills. Off: the
            // company absorbs it, folded into its own rates.
            $table->boolean('importer_bill_show_sms')->default(false)->after('momo_account_name');
            // Print the platform fee (the shipment unit) on importer bills.
            $table->boolean('importer_bill_show_platform_fee')->default(false)->after('importer_bill_show_sms');
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->json('covered_package_ids')->nullable()->after('consolidation_id');
        });

        Schema::table('consolidations', function (Blueprint $table) {
            $table->decimal('passthrough_sms_amount', 10, 2)->default(0)->after('amount_paid');
            $table->unsignedInteger('passthrough_sms_messages')->default(0)->after('passthrough_sms_amount');
            $table->decimal('passthrough_platform_amount', 10, 2)->default(0)->after('passthrough_sms_messages');
            $table->decimal('passthrough_platform_units', 8, 3)->default(0)->after('passthrough_platform_amount');
        });

        Schema::table('usage_statements', function (Blueprint $table) {
            // Messages sent inside the free pilot allowance: shown on the
            // statement, never charged for.
            $table->unsignedInteger('sms_free_count')->default(0)->after('sms_count');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['importer_bill_show_sms', 'importer_bill_show_platform_fee']);
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->dropColumn('covered_package_ids');
        });

        Schema::table('consolidations', function (Blueprint $table) {
            $table->dropColumn([
                'passthrough_sms_amount', 'passthrough_sms_messages',
                'passthrough_platform_amount', 'passthrough_platform_units',
            ]);
        });

        Schema::table('usage_statements', function (Blueprint $table) {
            $table->dropColumn('sms_free_count');
        });
    }
};
