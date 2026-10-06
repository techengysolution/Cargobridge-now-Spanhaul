<?php

namespace Database\Seeders;

use App\Models\ApiCredential;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\StatusHistory;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::create([
            'name' => 'TechEngy Cargo & Logistics',
            'slug' => 'techengy-cargo',
            'support_email' => 'support@techengysolutions.com',
            'support_phone' => '+233 30 255 0194',
            'ghana_office_address' => 'Accra, Ghana',
            'china_warehouse_address' => 'Room 402, Baiyun District, Guangzhou, Guangdong, China',
            'warehouse_receiver_prefix' => 'TCL',
            'china_warehouse_contact' => '+86 138 0000 0000',
        ]);

        User::create([
            'company_id' => null,
            'name' => 'Platform Owner',
            'email' => 'owner@techengysolutions.com',
            'phone' => '+233 20 000 0000',
            'role' => 'system_admin',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => Hash::make('ChangeMe!2026'),
        ]);

        $admin = User::create([
            'company_id' => $company->id,
            'name' => 'Company Administrator',
            'email' => 'admin@techengysolutions.com',
            'phone' => '+233 20 000 0001',
            'role' => 'company_admin',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => Hash::make('ChangeMe!2026'),
        ]);

        $china = Warehouse::create(['company_id' => $company->id, 'name' => 'Guangzhou Warehouse', 'code' => 'CAN-01', 'country_code' => 'CN', 'city' => 'Guangzhou', 'timezone' => 'Asia/Shanghai']);
        Warehouse::create(['company_id' => $company->id, 'name' => 'Accra Office', 'code' => 'ACC-01', 'country_code' => 'GH', 'city' => 'Accra', 'timezone' => 'Africa/Accra']);

        $names = ['Adjoa Mensah', 'Kwame Nkrumah Jnr.', 'Elsie Owusu', 'Richmond Boateng', 'Nana Yaa Appiah', 'Kofi Addo', 'Akosua Frempong', 'Yaw Danso', 'Mavis Asare', 'Josephine Tagoe', 'Kojo Bediako', 'Linda Ansah', 'Samuel Ofori', 'Abena Sarpong', 'Emmanuel Tetteh', 'Patricia Lartey', 'Daniel Quaye', 'Grace Amoah', 'Michael Antwi', 'Esi Nyarko'];
        $customers = collect($names)->map(function ($name, $index) use ($company) {
            return Customer::create([
                'company_id' => $company->id,
                'customer_code' => 'C-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                'name' => $name,
                'location' => ['Accra', 'Tema', 'Kumasi', 'Takoradi'][$index % 4],
                'phone' => '+233 2'.(($index % 8) + 0).' '.str_pad((string) (1000000 + ($index * 34817)), 7, '0', STR_PAD_LEFT),
                'whatsapp_number' => '+233 2'.(($index % 8) + 0).' '.str_pad((string) (1000000 + ($index * 34817)), 7, '0', STR_PAD_LEFT),
                'email' => Str::slug($name, '.').'@example.com',
                'preferred_channels' => $index % 3 === 0 ? ['whatsapp', 'email'] : ['whatsapp'],
                'communication_consent' => true,
                'consent_recorded_at' => now()->subDays(30 - $index),
            ]);
        });

        $airBatch = ShipmentBatch::create(['company_id' => $company->id, 'reference' => 'AIR-2608-12', 'shipping_method' => 'air', 'origin' => 'Guangzhou, China', 'destination' => 'Accra, Ghana', 'status' => 'in_transit', 'actual_departure_at' => now()->subDay(), 'estimated_arrival_at' => now()->addDays(2), 'flight_reference' => 'TK 6492', 'created_by' => $admin->id]);
        $seaBatch = ShipmentBatch::create(['company_id' => $company->id, 'reference' => 'SEA-2608-04', 'shipping_method' => 'sea', 'origin' => 'Shenzhen, China', 'destination' => 'Tema, Ghana', 'status' => 'loading', 'estimated_departure_at' => now()->addDays(3), 'estimated_arrival_at' => now()->addDays(45), 'container_reference' => 'MSKU 442018-6', 'created_by' => $admin->id]);

        $statuses = ['package_expected', 'received_verified_china', 'loaded_for_shipment', 'departed_china', 'in_transit', 'arrived_ghana', 'customs_clearance', 'ready_for_collection', 'delivered', 'unidentified_package', 'discrepancy_reported', 'damaged_package'];
        $descriptions = ['Beauty supplies', 'Mobile accessories', 'Kitchen appliances', 'LED light fittings', 'Garment samples', 'Motor spare parts', 'Handbags', 'Hair products', 'Office furniture parts', 'Footwear', 'Phone cases', 'Restaurant equipment'];

        for ($i = 1; $i <= 40; $i++) {
            $status = $statuses[($i - 1) % count($statuses)];
            $customer = $status === 'unidentified_package' ? null : $customers[($i - 1) % $customers->count()];
            $received = $status !== 'package_expected';
            $batch = in_array($status, ['loaded_for_shipment', 'departed_china', 'in_transit'], true) ? ($i % 2 ? $airBatch : $seaBatch) : null;
            $package = Package::create([
                'company_id' => $company->id,
                'customer_id' => $customer?->id,
                'warehouse_id' => $received ? $china->id : null,
                'shipment_batch_id' => $batch?->id,
                'secure_token' => (string) Str::uuid(),
                'internal_package_id' => 'CGH-2608'.str_pad((string) (10 + ($i % 8)), 2, '0', STR_PAD_LEFT).'-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'courier_tracking_number' => $i === 1 ? 'YT893472501CN' : 'CN'.str_pad((string) (893472500 + $i), 12, '0', STR_PAD_LEFT),
                'supplier' => 'Guangzhou Supplier '.(($i % 5) + 1),
                'description' => $descriptions[($i - 1) % count($descriptions)],
                'expected_quantity' => ($i % 5) + 1,
                'received_quantity' => $received ? (($i % 5) + 1) : null,
                'shipping_method' => $i % 3 === 0 ? 'sea' : 'air',
                'actual_weight' => $received ? (($i * 3.17) + 2.5) : null,
                'length_cm' => $received ? 40 + ($i % 25) : null,
                'width_cm' => $received ? 30 + ($i % 15) : null,
                'height_cm' => $received ? 25 + ($i % 18) : null,
                'condition' => in_array($status, ['damaged_package', 'discrepancy_reported'], true) ? 'damaged' : ($received ? 'good' : null),
                'current_status' => $status,
                'warehouse_location' => $received ? ($status === 'unidentified_package' ? 'UNK-07' : 'A-'.str_pad((string) (($i % 20) + 1), 2, '0', STR_PAD_LEFT)) : null,
                'expected_at' => now()->subDays(($i % 20) + 1),
                'received_at' => $received ? now()->subDays($i % 8)->subMinutes($i * 7) : null,
                'received_by' => $received ? $admin->id : null,
            ]);
            StatusHistory::create(['company_id' => $company->id, 'package_id' => $package->id, 'previous_status' => null, 'new_status' => 'package_expected', 'location' => 'Customer registration', 'changed_by' => $admin->id, 'created_at' => $package->expected_at]);
            if ($received) {
                StatusHistory::create(['company_id' => $company->id, 'package_id' => $package->id, 'previous_status' => 'package_expected', 'new_status' => $status, 'location' => 'Guangzhou Warehouse', 'changed_by' => $admin->id, 'created_at' => $package->received_at]);
            }
            if ($customer && $i <= 12) {
                Notification::create(['company_id' => $company->id, 'customer_id' => $customer->id, 'package_id' => $package->id, 'event_type' => $received ? 'warehouse_receipt' : 'package_registered', 'channel' => 'whatsapp', 'recipient' => $customer->whatsapp_number, 'rendered_message' => "Hello {$customer->name}, your package {$package->courier_tracking_number} status is now ".str_replace('_', ' ', $status).'.', 'idempotency_key' => hash('sha256', "seed:{$i}:whatsapp"), 'delivery_status' => $i % 7 === 0 ? 'failed' : 'delivered', 'attempt_count' => 1, 'sent_at' => now()->subHours($i), 'delivered_at' => $i % 7 === 0 ? null : now()->subHours($i)->addMinutes(1)]);
            }
        }

        // Demo credential for the API test bed (docs/INTEGRATION-PLAN.md).
        // Printed once here; only the hash is stored. Guarded because the
        // seeder also runs inside tests, where there is no command to print to.
        if ($this->command !== null) {
            [, $demoToken] = ApiCredential::issue($company, 'Demo integration', [
                'read:packages', 'read:statuses', 'read:batches', 'read:invoices',
            ]);
            $this->command->info('Demo API credential created (scopes: read:packages, read:statuses, read:batches, read:invoices). Token, shown once:');
            $this->command->info($demoToken);
        }
    }
}
