<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The SMS account's balance, as the provider itself reported it.
        //
        // Two ways a figure lands here: asked of the provider (`check-balance`),
        // or read from the reply to a normal send, which carries the remaining
        // balance at no extra cost. History is kept rather than one mutable row,
        // so "when did this start running low" has an answer.
        Schema::create('sms_gateway_balances', function (Blueprint $table): void {
            $table->id();
            // Message credits, not money: the provider charges one credit per
            // message to a local number, so this is the number of updates the
            // account can still send.
            $table->decimal('balance', 12, 2);
            $table->string('source', 24)->default('check-balance');
            $table->string('account')->nullable();
            // The message id when the figure came from a send.
            $table->string('reference')->nullable();
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->index('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_gateway_balances');
    }
};
