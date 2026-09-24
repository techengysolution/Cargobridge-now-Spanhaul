<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A code can be issued before the person exists.
 *
 * Signing up now proves the phone number first: the code is texted, and the
 * importer's account is only written once they type it back. So a code row, and
 * the message it produced, can exist while there is still no customer to attach
 * them to — both columns have to allow that.
 *
 * This is a widening change only: every existing row keeps its customer, nothing
 * that reads either table behaves differently, and the moment the account is
 * created both records are attached to it, so they end up complete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_id')->nullable()->change();
        });

        Schema::table('customer_access_codes', function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        $db = \Illuminate\Support\Facades\DB::class;

        // Reverting has to clear the pending-signup codes first: they belong to
        // an account that was never created, so there is nothing to point them
        // at and no other column they could live in. They are one-time messages
        // with a ten-minute life, so nothing of value is lost.
        $db::table('customer_access_codes')->whereNull('customer_id')->delete();
        $db::table('notifications')->whereNull('customer_id')->delete();

        Schema::table('notifications', function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_id')->nullable(false)->change();
        });

        Schema::table('customer_access_codes', function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_id')->nullable(false)->change();
        });
    }
};
