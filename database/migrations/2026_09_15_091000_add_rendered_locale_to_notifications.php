<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Records which language each customer-facing message actually went out in.
 * With a per-importer language the copy is no longer predictable from the
 * company, and "did my customers get the Chinese version?" needs an answer
 * from data, not from memory. Nullable: rows written before the switch keep
 * null, meaning "sent while the platform was English-only".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('notifications', 'rendered_locale')) {
            Schema::table('notifications', function (Blueprint $table): void {
                $table->string('rendered_locale', 5)->nullable()->after('rendered_message');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('notifications', 'rendered_locale')) {
            Schema::table('notifications', function (Blueprint $table): void {
                $table->dropColumn('rendered_locale');
            });
        }
    }
};
