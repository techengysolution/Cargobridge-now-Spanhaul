<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A per-person interface language for the two audiences that genuinely work
 * in different languages: the China receiving team (Simplified Chinese) and
 * the Ghana-side staff plus importers (English).
 *
 * Nullable on purpose: null means "no stated preference", which lets the
 * browser's Accept-Language header decide. Nobody is forced into a language
 * they never chose, and existing rows keep behaving exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'customers'] as $table) {
            if (! Schema::hasColumn($table, 'preferred_locale')) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->string('preferred_locale', 5)->nullable()->after('is_active');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['users', 'customers'] as $table) {
            if (Schema::hasColumn($table, 'preferred_locale')) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->dropColumn('preferred_locale');
                });
            }
        }
    }
};
