<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class CreateAdminCommand extends Command
{
    protected $signature = 'cargobridge:create-admin {--company=} {--name=} {--email=}';
    protected $description = 'Create the first CargoBridge company administrator securely';

    public function handle(): int
    {
        $companyName = $this->option('company') ?: $this->ask('Shipping company name');
        $name = $this->option('name') ?: $this->ask('Administrator full name');
        $email = $this->option('email') ?: $this->ask('Administrator email');

        if (User::where('email', $email)->exists()) {
            $this->error('A user with that email already exists.');
            return self::FAILURE;
        }

        $password = $this->secret('Choose a strong password (at least 12 characters)');
        $confirmation = $this->secret('Confirm the password');
        if ($password !== $confirmation || strlen((string) $password) < 12) {
            $this->error('Passwords do not match or are shorter than 12 characters.');
            return self::FAILURE;
        }

        $company = Company::firstOrCreate(
            ['slug' => Str::slug($companyName)],
            ['name' => $companyName, 'support_email' => $email, 'status' => 'active']
        );

        User::create([
            'company_id' => $company->id,
            'name' => $name,
            'email' => $email,
            'role' => 'company_admin',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => Hash::make($password),
        ]);

        $this->info("Administrator created for {$company->name}.");
        return self::SUCCESS;
    }
}
