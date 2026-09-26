<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Importer portal, batches 2 and 3 (owner's D–F and G–I, 26 September 2026).
 *
 * Two changes, both additive:
 *
 *   · `customers.notification_preferences` — how this importer wants to be
 *     reached, per kind of event. It sits *above* `preferred_channels` (which
 *     the office sets on the customer screen): an event the importer has an
 *     opinion about follows their choice, everything else follows the office.
 *     Nullable, so every existing row means "no opinion yet" and behaviour for
 *     every importer in the system is unchanged until they choose.
 *
 *   · `customer_problem_replies` — the missing other half of a problem report.
 *     Reports were written and never read back, so the owner's "a report goes
 *     out and the importer never sees the reply" was literally true: there was
 *     no reply table. One row per message, staff or customer, in order.
 *
 * No column is dropped and no default changes, so this migration is safe to run
 * on the live database while the previous version of the app is still serving.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (! Schema::hasColumn('customers', 'notification_preferences')) {
                $table->json('notification_preferences')->nullable()->after('preferred_channels');
            }
        });

        Schema::table('customer_problem_reports', function (Blueprint $table) {
            if (! Schema::hasColumn('customer_problem_reports', 'answered_at')) {
                // When the office first answered. The customer reply that
                // re-opens a report clears it, so it always means "an answer
                // exists that the importer has not followed up on".
                $table->timestamp('answered_at')->nullable()->after('status');
            }
        });

        if (! Schema::hasTable('customer_problem_replies')) {
            Schema::create('customer_problem_replies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('report_id')->constrained('customer_problem_reports')->cascadeOnDelete();
                // 'customer' or 'staff' — who wrote it. Deliberately a string,
                // not a boolean: a third author (an agent, a robot) must not
                // need a migration.
                $table->string('author_type', 20);
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('body');
                $table->timestamps();

                $table->index(['report_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_problem_replies');

        Schema::table('customer_problem_reports', function (Blueprint $table) {
            $table->dropColumn('answered_at');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('notification_preferences');
        });
    }
};
