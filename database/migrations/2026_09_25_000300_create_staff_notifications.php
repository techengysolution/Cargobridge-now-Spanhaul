<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The staff inbox.
 *
 * The product already has a notifications table, but that one is the outbound
 * log — messages sent to an importer, with a delivery status to retry. This is
 * the other direction: something happened and the company's own staff should
 * know about it in their portal.
 *
 * One row per event, not one row per staff member: a company with thirty staff
 * does not need thirty copies of "SEA-260924-01 was released by customs". Who
 * has read it is a separate table, so the inbox stays cheap as a company grows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 60);
            $table->string('title', 190);
            $table->text('body')->nullable();
            $table->string('link', 255)->nullable();
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('severity', 20)->default('info');
            $table->timestamp('created_at')->nullable();

            $table->index(['company_id', 'created_at']);
            $table->index(['company_id', 'subject_type', 'subject_id']);
        });

        Schema::create('staff_notification_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_notification_id')->constrained('staff_notifications')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');

            $table->unique(['staff_notification_id', 'user_id'], 'staff_notification_read_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_notification_reads');
        Schema::dropIfExists('staff_notifications');
    }
};
