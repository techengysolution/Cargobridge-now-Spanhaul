<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SharedCompanyPropsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_shared_company_carries_no_billing_or_paystack_fields(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('role', 'company_admin')->firstOrFail();
        $company = Company::findOrFail($admin->company_id);
        $company->forceFill([
            'paystack_subaccount_code' => 'ACCT_secret_probe',
            'paystack_account_last4' => '4321',
            'momo_number' => '0550000000',
        ])->save();

        $this->actingAs($admin)->get(route('batches.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.company.name', $company->name)
                ->where('auth.company.id', $company->id)
                ->missing('auth.company.paystack_subaccount_code')
                ->missing('auth.company.paystack_account_last4')
                ->missing('auth.company.momo_number')
                ->missing('auth.company.settings')
                ->missing('auth.company.logo_data'));
    }
}
