<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-share importer invite links. A shipping company generates a fresh
     * link (one per share) with its own token and a 24-hour lifetime, so they
     * control exactly which link goes to which customer or group. Because the
     * link carries an unguessable token (not just the company id), it is not a
     * permanently-public "join this company" URL.
     */
    public function up(): void
    {
        Schema::create('customer_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // Which staff member created this share (helpful audit trail).
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // URL-safe random token, unique so a link can never hit a company.
            $table->string('token', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('last_used_at')->nullable();
            $table->integer('uses_count')->default(0);
            $table->timestamps();

            $table->index(['company_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_invites');
    }
};
