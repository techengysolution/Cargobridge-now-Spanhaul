<?php
// One-off demo-data tweak: assign 4 of Naomi's packages to consolidation 1
// and move them along the journey so the Ghana inbound views have content.
$c = App\Models\Customer::withoutGlobalScopes()->where('name', 'Naomi Mensah')->first();
$pkgs = App\Models\Package::withoutGlobalScopes()->where('customer_id', $c->id)->limit(4)->get();
$statuses = ['arrived_ghana', 'customs_clearance', 'ready_for_collection', 'customs_clearance'];
$i = 0;
foreach ($pkgs as $p) {
    $p->update(['current_status' => $statuses[$i], 'consolidation_id' => 1]);
    $i++;
}
echo 'assigned='.$pkgs->count();
