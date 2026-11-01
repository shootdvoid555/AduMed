<?php

use App\Models\Clinic;
use App\Models\InventoryItem;
use App\Models\InventoryTransfer;
use App\Models\Scopes\ClinicScope;
use App\Support\Rbac\Role;

it('fails safely when the receiving branch has no matching item row, without touching stock or the transfer', function () {
    $st = Clinic::where('name', 'ST Clinic')->first();
    $sv = Clinic::where('name', 'SV Clinic')->first();

    $source = InventoryItem::create([
        'item_code' => 'SAFE-RECV-1',
        'name' => 'Safety Test Item',
        'category' => 'Medicine',
        'clinic_branch' => 'ST Clinic',
        'clinic_id' => $st->id,
        'quantity' => 0,
        'beginning_balance' => 0,
        'critical_threshold' => 1,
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
    ])->assertRedirect();

    $transfer = InventoryTransfer::where('source_item_id', $source->id)->firstOrFail();

    // Simulate the destination item having been removed after the transfer
    // was created (the exact scenario Task 4 describes).
    InventoryItem::withoutGlobalScope(ClinicScope::class)
        ->whereKey($transfer->destination_item_id)
        ->delete();

    $svNurse = staffUser(Role::NURSE);
    $svNurse->clinicStaff->update(['clinic_branch' => 'SV Clinic']);

    $response = $this->actingAs($svNurse)->patch(route('inventory.transfers.confirm', $transfer));

    $response->assertSessionHasErrors('transfer');
    expect($response->status())->not->toBe(503);
    expect($response->status())->not->toBe(404);

    expect($transfer->refresh()->status)->toBe(InventoryTransfer::PENDING);
});

it('rejects confirming a transfer that was already received', function () {
    $st = Clinic::where('name', 'ST Clinic')->first();
    $sv = Clinic::where('name', 'SV Clinic')->first();

    $source = InventoryItem::create([
        'item_code' => 'SAFE-DOUBLE-1',
        'name' => 'Double Confirm Item',
        'category' => 'Medicine',
        'clinic_branch' => 'ST Clinic',
        'clinic_id' => $st->id,
        'quantity' => 0,
        'beginning_balance' => 0,
        'critical_threshold' => 1,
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
    $st = Clinic::where('name', 'ST Clinic')->first();
    $sv = Clinic::where('name', 'SV Clinic')->first();

    $source = InventoryItem::create([
        'item_code' => 'SAFE-BYWHO-1',
        'name' => 'By Who Item',
        'category' => 'Medicine',
        'clinic_branch' => 'ST Clinic',
        'clinic_id' => $st->id,
        'quantity' => 0,
        'beginning_balance' => 0,
        'critical_threshold' => 1,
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
