<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('companies', 'has_separate_sea_warehouse')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->boolean('has_separate_sea_warehouse')->default(true)->change();
            });

            DB::table('companies')
                ->where('has_separate_sea_warehouse', false)
                ->update(['has_separate_sea_warehouse' => true]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('companies', 'has_separate_sea_warehouse')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->boolean('has_separate_sea_warehouse')->default(false)->change();
            });
        }
    }
};
