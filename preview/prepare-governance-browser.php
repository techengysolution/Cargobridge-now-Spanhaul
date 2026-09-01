<?php

use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\ShipmentBatch;
use App\Models\StatusHistory;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment(['local', 'testing']) || config('database.default') !== 'sqlite') {
    throw new RuntimeException('Browser fixtures may only be prepared in the local SQLite environment.');
}

$admin = User::query()->where('email', 'admin@techengysolutions.com')->firstOrFail();
$company = $admin->company;
$customer = Customer::query()->where('phone', '+233 20 1000000')->firstOrFail();
$customer->update(['pin_hash' => Hash::make('123456')]);

foreach ([
    ['name' => 'Browser China Officer', 'email' => 'browser-china@example.com', 'role' => 'china_warehouse'],
    ['name' => 'Browser Ghana Officer', 'email' => 'browser-ghana@example.com', 'role' => 'ghana_operations'],
] as $staff) {
    User::query()->updateOrCreate(
        ['email' => $staff['email']],
        $staff + [
            'company_id' => $company->id,
            'phone' => '+233 20 000 0099',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => Hash::make('ChangeMe!2026'),
        ],
    );
}

Consolidation::query()->updateOrCreate(
    ['company_id' => $company->id, 'reference' => 'BROWSER-FINANCE'],
    [
        'customer_id' => $customer->id,
        'total_cbm' => 1,
        'rate_per_cbm' => 1000,
        'currency' => 'GHS',
        'charge_amount' => 1000,
        'amount_paid' => 350,
        'payment_note' => 'Private receipt detail — browser privacy fixture',
        'confirmed_at' => now()->subDay(),
        'bill_due_at' => now()->addDays(6)->toDateString(),
        'status' => 'confirmed',
        'created_by' => $admin->id,
    ],
);

$batch = ShipmentBatch::query()->updateOrCreate(
    ['company_id' => $company->id, 'reference' => 'BROWSER-CORRECTION'],
    [
        'shipping_method' => 'air',
        'origin' => 'Guangzhou, China',
        'destination' => 'Accra, Ghana',
        'status' => 'loaded',
        'created_by' => $admin->id,
    ],
);
StatusHistory::query()->where('shipment_batch_id', $batch->id)->delete();
StatusHistory::query()->create([
    'company_id' => $company->id,
    'shipment_batch_id' => $batch->id,
    'previous_status' => 'in_transit',
    'new_status' => 'loaded',
    'location' => 'Staff portal correction',
    'note' => 'Wrong flight manifest selected during dispatch.',
    'source' => 'backward_correction',
    'changed_by' => $admin->id,
    'created_at' => now()->subHour(),
]);

echo "Local governance browser fixtures are ready.\n";
