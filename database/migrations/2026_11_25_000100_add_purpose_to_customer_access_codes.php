<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Login and sign-up codes record what they were issued for. The portal has
 * written this column since the sign-up change, but no migration ever added it,
 * so code requests failed on production. Additive only: existing rows get the
 * sign-in default.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('customer_access_codes', 'purpose')) {
            return;
        }

        Schema::table('customer_access_codes', function (Blueprint $table): void {
            $table->string('purpose', 20)->default('sign-in')->after('phone');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('customer_access_codes', 'purpose')) {
            Schema::table('customer_access_codes', function (Blueprint $table): void {
                $table->dropColumn('purpose');
            });
        }
    }
};
