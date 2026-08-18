<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('contact_name')->nullable()->after('name');
            $table->string('contact_email', 191)->nullable()->after('contact_name');
            $table->string('contact_phone', 40)->nullable()->after('contact_email');
            $table->string('plan', 40)->default('pilot')->after('status');
            $table->unsignedInteger('staff_limit')->default(10)->after('plan');
            $table->timestamp('activated_at')->nullable()->after('staff_limit');
            $table->timestamp('suspended_at')->nullable()->after('activated_at');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable()->after('consent_recorded_at');
        });

        Schema::create('customer_access_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 40);
            $table->string('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['phone', 'expires_at']);
            $table->index(['customer_id', 'used_at']);
        });

        Schema::create('customer_problem_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject');
            $table->text('message');
            $table->string('status', 40)->default('open')->index();
            $table->text('resolution_note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        // This first production account belongs to the CargoBridge platform owner.
        // New company administrators are always created under a specific company.
        if (! DB::table('users')->where('role', 'system_admin')->exists()) {
            $firstUser = DB::table('users')->orderBy('id')->first();
            if ($firstUser) {
                DB::table('users')->where('id', $firstUser->id)->update([
                    'company_id' => null,
                    'role' => 'system_admin',
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_problem_reports');
        Schema::dropIfExists('customer_access_codes');

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('last_login_at');
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['contact_name', 'contact_email', 'contact_phone', 'plan', 'staff_limit', 'activated_at', 'suspended_at']);
        });
    }
};
