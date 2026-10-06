<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only log of every /api/v1 call, including rejected ones.
 *
 * Rejections are logged on purpose: a customer asking "why did my call
 * fail at 02:14?" should be answerable from the log without archaeology.
 * The credential column is nullable because unauthenticated calls have
 * no credential to point at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_audit_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credential_id')->nullable()->constrained('api_credentials')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 10);
            $table->string('path', 255);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->unsignedSmallInteger('status');
            $table->string('outcome', 40);
            $table->unsignedSmallInteger('duration_ms');
            $table->timestamp('created_at')->nullable();

            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_audit_log');
    }
};
