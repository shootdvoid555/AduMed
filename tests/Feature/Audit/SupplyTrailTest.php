<?php

use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\InventoryCatalog;
use App\Models\InventoryItem;
use App\Models\InventoryTransfer;
use App\Models\Student;
use App\Support\Rbac\Role;

it('tracks a stock in, a transfer sent and received, and a dispense, each with a correct before/after balance', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $svClinic = Clinic::where('name', 'SV Clinic')->first();

    $catalog = InventoryCatalog::create([
        'name' => 'Paracetamol', 'category' => 'medicine', 'unit' => null,
        'match_key' => InventoryCatalog::matchKey('Paracetamol', 'medicine', null),
    ]);

    $item = InventoryItem::create([
        'item_code' => 'SUPPLY-TRAIL-1',
        'catalog_id' => $catalog->id,
        'name' => 'Paracetamol',
        'category' => 'medicine',
        'clinic_branch' => 'ST Clinic',
        'clinic_id' => $stClinic->id,
        'quantity' => 0,
        'beginning_balance' => 0,
        'critical_threshold' => 5,
    ]);

    $director = staffUser(Role::DIRECTOR); // global, so can act on the main branch

    // 1. Stock in.
    $this->actingAs($director)->post(route('inventory.receive.store'), [
        'inventory_item_id' => $item->id,
        'supplier_name' => 'Acme Pharma',
        'occurred_on' => now()->toDateString(),
        'quantity' => 10,
        'batch_number' => 'B-1',
    ])->assertRedirect();

    $stockIn = AuditLog::where('action', AuditLog::INVENTORY_STOCK_IN)->where('subject_id', (string) $item->id)->first();
    expect($stockIn)->not->toBeNull();
    expect($stockIn->changes['balance'])->toBe([0, 10]);
    expect($stockIn->changes['quantity'])->toBe(10);

    // 2. Transfer sent. "Distributed by" is never trusted from the client;
    // it always comes from the authenticated staff member.
    $this->actingAs($director)->post(route('inventory.distribute.store'), [
        'inventory_item_id' => $item->id,
        'destination_clinic_id' => $svClinic->id,
        'authorized_by' => 'Someone Else', // ignored by the server
        'occurred_on' => now()->toDateString(),
        'quantity' => 4,
    ])->assertRedirect();

    $sent = AuditLog::where('action', AuditLog::INVENTORY_TRANSFER_SENT)->where('subject_id', (string) $item->id)->first();
    expect($sent)->not->toBeNull();
    expect($sent->changes['balance'])->toBe([10, 6]);
    expect($sent->changes['distributed_by']['name'])->toBe($director->name);
    expect($sent->changes['distributed_by']['user_id'])->toBe($director->id);
    $transferId = $sent->changes['transfer_id'];

    $transfer = InventoryTransfer::findOrFail($transferId);

    // 3. Transfer received, at the destination branch (the destination item
    // is created here, not at distribution time).
    $svNurse = staffUser(Role::NURSE);
    $svNurse->clinicStaff->update(['clinic_branch' => 'SV Clinic']);

    $this->actingAs($svNurse)->patch(route('inventory.transfers.confirm', $transfer))->assertRedirect();

    $destinationItemId = $transfer->refresh()->destination_item_id;

    $received = AuditLog::where('action', AuditLog::INVENTORY_TRANSFER_RECEIVED)->where('subject_id', (string) $destinationItemId)->first();
    expect($received)->not->toBeNull();
    expect($received->changes['transfer_id'])->toBe($transferId);
    expect($received->changes['balance'])->toBe([0, 4]);

    // 4. Dispense from the source item, to a patient.
    $student = Student::create([
        'student_number' => 9001,
        'first_name' => 'Pat',
        'last_name' => 'Ient',
        'password' => 'password',
    ]);

    $this->actingAs($director)->postJson(route('clinical.dispense'), [
        'student_number' => $student->student_number,
        'items' => [['id' => $item->id, 'quantity' => 2]],
    ])->assertCreated();

    $dispensed = AuditLog::where('action', AuditLog::INVENTORY_DISPENSED)->where('subject_id', (string) $item->id)->first();
    expect($dispensed)->not->toBeNull();
    expect($dispensed->changes['balance'])->toBe([6, 4]);
    expect($dispensed->changes['patient_type'])->toBe('student');
    expect($dispensed->changes)->not->toHaveKey('student_number');

    $recordLevel = AuditLog::where('action', AuditLog::DISPENSED)->first();
    expect($recordLevel)->not->toBeNull();
    expect($recordLevel->changes['item_count'])->toBe(1);
});

it('lists an item\'s history in time order with matching balances', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();

    $item = InventoryItem::create([
        'item_code' => 'SUPPLY-TRAIL-2',
        'name' => 'Bandage',
        'category' => 'supply',
        'clinic_branch' => 'ST Clinic',
        'clinic_id' => $stClinic->id,
        'quantity' => 0,
        'beginning_balance' => 0,
        'critical_threshold' => 5,
    ]);

    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->post(route('inventory.receive.store'), [
        'inventory_item_id' => $item->id,
        'supplier_name' => 'Acme Pharma',
        'occurred_on' => now()->toDateString(),
        'quantity' => 5,
    ])->assertRedirect();

    $student = Student::create([
        'student_number' => 9002,
        'first_name' => 'Pat',
        'last_name' => 'Ient',
        'password' => 'password',
    ]);

    $this->actingAs($director)->postJson(route('clinical.dispense'), [
        'student_number' => $student->student_number,
        'items' => [['id' => $item->id, 'quantity' => 1]],
    ])->assertCreated();

    $response = $this->actingAs($director)->get(route('inventory.items.history', $item))->assertOk();
    $rows = $response->viewData('page')['props']['rows'];

    expect($rows)->toHaveCount(2);
    expect($rows[0]['action'])->toBe(AuditLog::INVENTORY_STOCK_IN);
    expect($rows[1]['action'])->toBe(AuditLog::INVENTORY_DISPENSED);
    expect($rows[0]['changes']['balance'])->toBe([0, 5]);
    expect($rows[1]['changes']['balance'])->toBe([5, 4]);
});
