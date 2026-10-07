<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The customer system's webhook endpoint (slice 4), held on the credential.
 *
 * webhook_secret is the shared HMAC secret the dispatcher signs deliveries
 * with. Unlike the API token — which is only ever checked and is therefore
 * stored as a hash — the secret must stay usable for signing, so it is
 * stored plain and shown exactly once when the endpoint is registered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_credentials', function (Blueprint $table) {
            $table->string('webhook_url')->nullable()->after('scopes');
            $table->string('webhook_secret', 64)->nullable()->after('webhook_url');
        });
    }

    public function down(): void
    {
        Schema::table('api_credentials', function (Blueprint $table) {
            $table->dropColumn(['webhook_url', 'webhook_secret']);
        });
    }
};
