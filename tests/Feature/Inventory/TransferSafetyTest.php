<?php

use App\Models\Clinic;
use App\Models\InventoryCatalog;
use App\Models\InventoryItem;
use App\Models\InventoryTransfer;
use App\Models\Scopes\ClinicScope;
use App\Services\InventoryStockService;
use App\Support\Rbac\Role;

function transferSafetySource(string $itemCode, string $name): InventoryItem
{
    $catalog = InventoryCatalog::create([
        'name' => $name, 'category' => 'Medicine', 'unit' => 'box',
        'match_key' => InventoryCatalog::matchKey($name, 'Medicine', 'box'),
    ]);
    $st = Clinic::where('name', 'ST Clinic')->first();

    return InventoryItem::create([
        'item_code' => $itemCode,
        'catalog_id' => $catalog->id,
        'name' => $name,
        'category' => 'Medicine',
        'unit' => 'box',
        'clinic_branch' => 'ST Clinic',
        'clinic_id' => $st->id,
        'quantity' => 0,
        'beginning_balance' => 0,
        'critical_threshold' => 1,
    ]);
}

it('recovers by catalog_id, not a bare 404, when a transfer\'s already-set destination item has since been removed', function () {
    $sv = Clinic::where('name', 'SV Clinic')->first();
    $source = transferSafetySource('SAFE-RECV-1', 'Safety Test Item');

    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->post(route('inventory.receive.store'), [
        'inventory_item_id' => $source->id,
        'supplier_name' => 'Acme Pharma',
        'occurred_on' => now()->toDateString(),
        'quantity' => 10,
    ])->assertRedirect();

    // Simulates a transfer whose destination_item_id was already resolved
    // (e.g. a legacy pre-catalog transfer, or a prior partial run) before
    // that destination row was later removed.
    $destination = InventoryItem::create([
        'item_code' => 'SAFE-RECV-DEST', 'catalog_id' => $source->catalog_id, 'name' => $source->name,
        'category' => $source->category, 'unit' => $source->unit,
        'clinic_branch' => 'SV Clinic', 'clinic_id' => $sv->id,
        'quantity' => 0, 'beginning_balance' => 0, 'critical_threshold' => 1,
    ]);

    $breakdown = app(InventoryStockService::class)->distribute($source, 4);
    $transfer = InventoryTransfer::create([
        'source_item_id' => $source->id,
        'destination_item_id' => $destination->id,
        'source_clinic_id' => $source->clinic_id,
        'destination_clinic_id' => $sv->id,
        'quantity' => 4,
        'batch_breakdown' => $breakdown,
        'authorized_by' => 'Test',
        'occurred_on' => now()->toDateString(),
        'status' => InventoryTransfer::PENDING,
    ]);

    InventoryItem::withoutGlobalScope(ClinicScope::class)->whereKey($destination->id)->delete();

    $svNurse = staffUser(Role::NURSE);
    $svNurse->clinicStaff->update(['clinic_branch' => 'SV Clinic']);

    $response = $this->actingAs($svNurse)->patch(route('inventory.transfers.confirm', $transfer));

    expect($response->status())->not->toBe(503);
    expect($response->status())->not->toBe(404);
    $response->assertRedirect();

    // A stale destination_item_id falls back to the catalog-based lookup
    // rather than hard-failing: a new branch row is created from the
    // catalog instead of a dangling 404.
    $transfer->refresh();
    expect($transfer->status)->toBe(InventoryTransfer::RECEIVED);
    expect($transfer->destination_item_id)->not->toBe($destination->id);
    expect(InventoryItem::find($transfer->destination_item_id)->catalog_id)->toBe($source->catalog_id);
});

it('rejects confirming a transfer that was already received', function () {
    $sv = Clinic::where('name', 'SV Clinic')->first();
    $source = transferSafetySource('SAFE-DOUBLE-1', 'Double Confirm Item');

    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->post(route('inventory.receive.store'), [
        'inventory_item_id' => $source->id,
        'supplier_name' => 'Acme Pharma',
        'occurred_on' => now()->toDateString(),
        'quantity' => 10,
    ])->assertRedirect();

    $this->actingAs($director)->post(route('inventory.distribute.store'), [
        'inventory_item_id' => $source->id,
        'destination_clinic_id' => $sv->id,
        'occurred_on' => now()->toDateString(),
        'quantity' => 4,
    ])->assertRedirect();

    $transfer = InventoryTransfer::where('source_item_id', $source->id)->firstOrFail();

    $svNurse = staffUser(Role::NURSE);
    $svNurse->clinicStaff->update(['clinic_branch' => 'SV Clinic']);

    $this->actingAs($svNurse)->patch(route('inventory.transfers.confirm', $transfer))->assertRedirect();
    expect($transfer->refresh()->status)->toBe(InventoryTransfer::RECEIVED);

    $destination = InventoryItem::withoutGlobalScope(ClinicScope::class)->find($transfer->destination_item_id);
    $quantityAfterFirstConfirm = $destination->refresh()->quantity;

    $this->actingAs($svNurse)->patch(route('inventory.transfers.confirm', $transfer))
        ->assertSessionHasErrors('transfer');

    expect($destination->refresh()->quantity)->toBe($quantityAfterFirstConfirm);
});

it('records distributed_by and received_by from the session user, not a spoofed value', function () {
    $sv = Clinic::where('name', 'SV Clinic')->first();
    $source = transferSafetySource('SAFE-BYWHO-1', 'By Who Item');

    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->post(route('inventory.receive.store'), [
        'inventory_item_id' => $source->id,
        'supplier_name' => 'Acme Pharma',
        'occurred_on' => now()->toDateString(),
        'quantity' => 10,
    ])->assertRedirect();

    $this->actingAs($director)->post(route('inventory.distribute.store'), [
        'inventory_item_id' => $source->id,
        'destination_clinic_id' => $sv->id,
        'authorized_by' => 'Spoofed Name',
        'distributed_by_name' => 'Spoofed Name',
        'occurred_on' => now()->toDateString(),
        'quantity' => 4,
    ])->assertRedirect();

    $transfer = InventoryTransfer::where('source_item_id', $source->id)->firstOrFail();
    expect($transfer->distributed_by_name)->toBe($director->name);
    expect($transfer->distributed_by_id)->toBe($director->clinicStaff->id);
    expect($transfer->authorized_by)->toBe($director->name);

    $svNurse = staffUser(Role::NURSE);
    $svNurse->clinicStaff->update(['clinic_branch' => 'SV Clinic']);

    $this->actingAs($svNurse)->patch(route('inventory.transfers.confirm', $transfer))->assertRedirect();

    expect($transfer->refresh()->received_by)->toBe($svNurse->name);
    expect($transfer->received_by_id)->toBe($svNurse->clinicStaff->id);
});
