<?php

use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\InventoryCatalog;
use App\Models\InventoryItem;
use App\Models\InventoryTransfer;
use App\Services\InventoryStockService;
use App\Support\Rbac\Role;

function receiveFixture($test): array
{
    $catalog = InventoryCatalog::create([
        'name' => 'Receive Test Item', 'category' => 'Medicine', 'unit' => 'box',
        'match_key' => InventoryCatalog::matchKey('Receive Test Item', 'Medicine', 'box'),
    ]);
    $st = Clinic::where('name', 'ST Clinic')->first();
    $sv = Clinic::where('name', 'SV Clinic')->first();

    $source = InventoryItem::create([
        'item_code' => 'RECV-SRC-'.uniqid(), 'catalog_id' => $catalog->id, 'name' => $catalog->name,
        'category' => $catalog->category, 'unit' => $catalog->unit,
        'clinic_branch' => 'ST Clinic', 'clinic_id' => $st->id,
        'quantity' => 0, 'beginning_balance' => 0, 'critical_threshold' => 1,
    ]);

    $director = staffUser(Role::DIRECTOR);

    $test->actingAs($director)->post(route('inventory.receive.store'), [
        'inventory_item_id' => $source->id,
        'supplier_name' => 'Acme Pharma',
        'occurred_on' => now()->toDateString(),
        'quantity' => 10,
    ])->assertRedirect();

    return compact('catalog', 'st', 'sv', 'source', 'director');
}

it('creates the receiving branch row from the catalog when none exists yet', function () {
    ['catalog' => $catalog, 'sv' => $sv, 'source' => $source, 'director' => $director] = receiveFixture($this);

    $this->actingAs($director)->post(route('inventory.distribute.store'), [
        'inventory_item_id' => $source->id,
        'destination_clinic_id' => $sv->id,
        'occurred_on' => now()->toDateString(),
        'quantity' => 4,
    ])->assertRedirect();

    $transfer = InventoryTransfer::where('source_item_id', $source->id)->firstOrFail();
    expect($transfer->destination_item_id)->toBeNull();

    expect(InventoryItem::where('catalog_id', $catalog->id)->where('clinic_id', $sv->id)->exists())->toBeFalse();

    $svNurse = staffUser(Role::NURSE);
    $svNurse->clinicStaff->update(['clinic_branch' => 'SV Clinic']);

    $this->actingAs($svNurse)->patch(route('inventory.transfers.confirm', $transfer))->assertRedirect();

    $transfer->refresh();
    expect($transfer->status)->toBe(InventoryTransfer::RECEIVED);
    expect($transfer->destination_item_id)->not->toBeNull();

    $destination = InventoryItem::find($transfer->destination_item_id);
    expect($destination->catalog_id)->toBe($catalog->id);
    expect($destination->clinic_id)->toBe($sv->id);
    expect($destination->name)->toBe($catalog->name);
    expect($destination->quantity)->toBe(4);

    $created = AuditLog::where('action', AuditLog::INVENTORY_ITEM_CREATED)
        ->where('subject_id', (string) $destination->id)->first();
    expect($created)->not->toBeNull();
    expect($created->changes['created_by_transfer_id'])->toBe($transfer->id);

    $received = AuditLog::where('action', AuditLog::INVENTORY_TRANSFER_RECEIVED)
        ->where('subject_id', (string) $destination->id)->first();
    expect($received)->not->toBeNull();
    expect($received->changes['transfer_id'])->toBe($transfer->id);
});

it('adds to the existing branch row instead of creating a duplicate', function () {
    ['catalog' => $catalog, 'sv' => $sv, 'source' => $source, 'director' => $director] = receiveFixture($this);

    $existingDestination = InventoryItem::create([
        'item_code' => 'RECV-DEST-EXISTING', 'catalog_id' => $catalog->id, 'name' => $catalog->name,
        'category' => $catalog->category, 'unit' => $catalog->unit,
        'clinic_branch' => 'SV Clinic', 'clinic_id' => $sv->id,
        'quantity' => 2, 'beginning_balance' => 2, 'critical_threshold' => 1,
    ]);
    $existingDestination->batches()->create([
        'batch_number' => 'EXISTING-1', 'quantity_received' => 2, 'quantity_remaining' => 2,
        'received_on' => now()->toDateString(),
    ]);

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

    expect($transfer->refresh()->destination_item_id)->toBe($existingDestination->id);
    expect($existingDestination->refresh()->quantity)->toBe(6);
    expect(InventoryItem::where('catalog_id', $catalog->id)->where('clinic_id', $sv->id)->count())->toBe(1);
});

it('blocks double receive', function () {
    ['sv' => $sv, 'source' => $source, 'director' => $director] = receiveFixture($this);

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
    $destinationId = $transfer->refresh()->destination_item_id;
    $quantityAfterFirst = InventoryItem::find($destinationId)->quantity;

    $this->actingAs($svNurse)->patch(route('inventory.transfers.confirm', $transfer))
        ->assertSessionHasErrors('transfer');

    expect(InventoryItem::find($destinationId)->quantity)->toBe($quantityAfterFirst);
});

it('fails safe with no writes when the source item has no catalog_id', function () {
    $st = Clinic::where('name', 'ST Clinic')->first();
    $sv = Clinic::where('name', 'SV Clinic')->first();

    $source = InventoryItem::create([
        'item_code' => 'NO-CATALOG-SRC', 'name' => 'No Catalog Item',
        'category' => 'Medicine', 'unit' => 'box', 'clinic_branch' => 'ST Clinic', 'clinic_id' => $st->id,
        'quantity' => 0, 'beginning_balance' => 0, 'critical_threshold' => 1,
    ]);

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
    ])->assertSessionHasErrors('inventory_item_id');

    expect(InventoryTransfer::where('source_item_id', $source->id)->exists())->toBeFalse();
    expect($source->refresh()->quantity)->toBe(10);
});

it('receives a transfer created before this fix (destination_item_id already set)', function () {
    ['catalog' => $catalog, 'sv' => $sv, 'source' => $source, 'director' => $director] = receiveFixture($this);

    // Simulates a transfer created by the old eager firstOrCreate flow.
    $legacyDestination = InventoryItem::create([
        'item_code' => 'LEGACY-DEST', 'catalog_id' => $catalog->id, 'name' => $catalog->name,
        'category' => $catalog->category, 'unit' => $catalog->unit,
        'clinic_branch' => 'SV Clinic', 'clinic_id' => $sv->id,
        'quantity' => 0, 'beginning_balance' => 0, 'critical_threshold' => 1,
    ]);

    $before = $source->quantity;
    $breakdown = app(InventoryStockService::class)->distribute($source, 4);

    $transfer = InventoryTransfer::create([
        'source_item_id' => $source->id,
        'destination_item_id' => $legacyDestination->id,
        'source_clinic_id' => $source->clinic_id,
        'destination_clinic_id' => $sv->id,
        'quantity' => 4,
        'batch_breakdown' => $breakdown,
        'authorized_by' => 'Legacy Flow',
        'occurred_on' => now()->toDateString(),
        'status' => InventoryTransfer::PENDING,
    ]);

    $svNurse = staffUser(Role::NURSE);
    $svNurse->clinicStaff->update(['clinic_branch' => 'SV Clinic']);

    $this->actingAs($svNurse)->patch(route('inventory.transfers.confirm', $transfer))->assertRedirect();

    expect($transfer->refresh()->status)->toBe(InventoryTransfer::RECEIVED);
    expect($transfer->destination_item_id)->toBe($legacyDestination->id);
    expect($legacyDestination->refresh()->quantity)->toBe(4);
});
