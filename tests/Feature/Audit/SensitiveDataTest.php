<?php

use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\InventoryItem;
use App\Models\Student;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;

it('records a staff permissions change with granted/revoked keys only, never a password', function () {
    $director = staffUser(Role::DIRECTOR);
    $nurse = staffUser(Role::NURSE);

    $this->actingAs($director)->patch(route('staff.management.permissions.update', $nurse->clinicStaff), [
        'overrides' => [Permission::AUDIT_LOG => 'grant'],
    ])->assertRedirect();

    $row = AuditLog::where('action', AuditLog::STAFF_PERMISSIONS_CHANGED)->where('subject_id', (string) $nurse->clinicStaff->id)->first();

    expect($row)->not->toBeNull();
    expect($row->changes['granted'])->toBe([Permission::AUDIT_LOG]);
    expect($row->changes['revoked'])->toBe([]);
    expect(json_encode($row->changes))->not->toContain('password');
});

it('records a stock in with no supplier contact text beyond the supplier name field already asked for', function () {
    $clinic = Clinic::where('name', 'ST Clinic')->first();
    $item = InventoryItem::create([
        'item_code' => 'SENSITIVE-STOCK-1',
        'name' => 'Gauze',
        'category' => 'supply',
        'clinic_branch' => 'ST Clinic',
        'clinic_id' => $clinic->id,
        'quantity' => 0,
        'beginning_balance' => 0,
        'critical_threshold' => 5,
    ]);

    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->post(route('inventory.receive.store'), [
        'inventory_item_id' => $item->id,
        'supplier_name' => 'Acme Pharma',
        'occurred_on' => now()->toDateString(),
        'quantity' => 3,
    ])->assertRedirect();

    $row = AuditLog::where('action', AuditLog::INVENTORY_STOCK_IN)->where('subject_id', (string) $item->id)->first();

    expect($row)->not->toBeNull();
    expect(array_keys($row->changes))->toBe(['quantity', 'batch_number', 'expiry_date', 'supplier', 'transaction_id', 'balance']);
});

it('records a dispense with no patient name or number anywhere in changes', function () {
    $clinic = Clinic::where('name', 'ST Clinic')->first();
    $item = InventoryItem::create([
        'item_code' => 'SENSITIVE-DISPENSE-1',
        'name' => 'Ibuprofen',
        'category' => 'medicine',
        'clinic_branch' => 'ST Clinic',
        'clinic_id' => $clinic->id,
        'quantity' => 5,
        'beginning_balance' => 5,
        'critical_threshold' => 2,
    ]);
    $item->batches()->create([
        'quantity_received' => 5,
        'quantity_remaining' => 5,
        'received_on' => now()->toDateString(),
    ]);

    $student = Student::create([
        'student_number' => 9099,
        'first_name' => 'Secret',
        'last_name' => 'Patient',
        'password' => 'password',
    ]);

    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->postJson(route('clinical.dispense'), [
        'student_number' => $student->student_number,
        'items' => [['id' => $item->id, 'quantity' => 1]],
    ])->assertCreated();

    $row = AuditLog::where('action', AuditLog::INVENTORY_DISPENSED)->where('subject_id', (string) $item->id)->first();

    expect($row)->not->toBeNull();
    $encoded = json_encode($row->changes);
    expect($encoded)->not->toContain('9099');
    expect($encoded)->not->toContain('Secret');
    expect($encoded)->not->toContain('Patient');
});
