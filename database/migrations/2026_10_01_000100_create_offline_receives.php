<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The server's memory of what a warehouse phone captured with no signal.
 *
 * One row per capture, keyed by the identifier the phone made up before it ever
 * reached the network. That key is what makes a re-sent batch harmless: a
 * capture that has already been decided is answered from this table instead of
 * being applied twice, so a dropped connection cannot receive one carton twice
 * or send its importer two messages.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_receives', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('client_id', 64);
            $table->string('kind', 20);            // receive | unidentified
            $table->foreignId('package_id')->nullable()->constrained('packages')->nullOnDelete();
            $table->string('result', 20);          // applied | conflict | unknown
            $table->string('reason', 300)->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            // The idempotency key. A phone's identifier is unique inside its own
            // company and nowhere else, so the pair is the right width.
            $table->unique(['company_id', 'client_id']);
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_receives');
    }
};
