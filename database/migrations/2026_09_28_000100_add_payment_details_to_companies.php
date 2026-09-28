<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where the money goes, printed on every bill.
 *
 * The owner asked that a bill carry its payment instructions, and that until
 * Paystack is switched on those instructions are Mobile Money or cash. A
 * shipping company types its MoMo number and account name once, in settings,
 * and every bill prints them from then on — the alternative was hard-coding
 * somebody's phone number into a template.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('momo_number', 40)->nullable()->after('support_phone');
            $table->string('momo_account_name', 120)->nullable()->after('momo_number');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['momo_number', 'momo_account_name']);
        });
    }
};
