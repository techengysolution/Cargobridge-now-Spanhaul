<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Base64 logos are larger than their source image. The original TEXT
     * column tops out at about 64 KiB, while the settings validator has always
     * allowed a small compressed logo above that size. MEDIUMTEXT keeps the
     * database and application limits aligned without discarding any logo.
     */
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->mediumText('logo_data')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->text('logo_data')->nullable()->change();
        });
    }
};
