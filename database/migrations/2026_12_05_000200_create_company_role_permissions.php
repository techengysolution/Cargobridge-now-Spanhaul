<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only exceptions live here. A role's reach is defined in code (the
        // staff.role route gates); a row with allowed = false tightens it for
        // one company without touching anyone else. Company admins can never
        // be tightened — they are the ones holding the pen.
        Schema::create('company_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('role', 40);
            $table->string('capability', 40);
            $table->boolean('allowed')->default(false);
            $table->timestamps();
            $table->unique(['company_id', 'role', 'capability']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_role_permissions');
    }
};
