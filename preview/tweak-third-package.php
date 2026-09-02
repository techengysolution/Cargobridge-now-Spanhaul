<?php
// One-off demo-data tweak: give Naomi a third package, in transit on batch 1.
$c = App\Models\Customer::withoutGlobalScopes()->where('name', 'Naomi Mensah')->first();
$p = App\Models\Package::create([
    'company_id' => 1,
    'customer_id' => $c->id,
    'warehouse_id' => 1,
    'shipment_batch_id' => 1,
    'secure_token' => (string) Illuminate\Support\Str::uuid(),
    'internal_package_id' => 'CGH-260827-041',
    'courier_tracking_number' => 'YT7939342259138',
    'shipping_mark' => $c->shipping_mark,
    'supplier' => '1688 — Guangzhou Baiyun Trading',
    'description' => 'Hair bundles (3 packs) + phone accessories',
    'shipping_method' => 'air',
    'actual_weight' => 4.6,
    'current_status' => 'in_transit',
    'expected_at' => now()->subDays(9),
    'received_at' => now()->subDays(6),
]);
App\Models\StatusHistory::create([
    'package_id' => $p->id,
    'status' => 'in_transit',
    'location' => 'Guangzhou Warehouse',
    'note' => 'Departed China on batch GZ-ACC-118',
    'created_by' => 3,
]);
echo 'pkg='.$p->id.' internal='.$p->internal_package_id;
