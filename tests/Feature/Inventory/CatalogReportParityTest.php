<?php

use App\Models\Clinic;
use App\Models\InventoryItem;
use App\Models\Student;
use App\Services\Reports\Definitions\DispensationSummary;
use App\Services\Reports\Definitions\ExpiringMedicines;
use App\Services\Reports\Definitions\InventoryStatus;
use App\Support\Rbac\Role;

/**
 * The back-fill only ever adds catalog_id to existing rows; it never
 * changes any other column. Every report that reads those unchanged
 * columns must produce byte-identical output before and after.
 */
it('produces identical report and dashboard rows before and after the catalog back-fill', function () {
    $st = Clinic::where('name', 'ST Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    $item = InventoryItem::create([
        'item_code' => 'PARITY-1', 'name' => 'Parity Item', 'category' => 'Medicine', 'unit' => 'box',
        'clinic_branch' => 'ST Clinic', 'clinic_id' => $st->id,
        'quantity' => 0, 'beginning_balance' => 0, 'critical_threshold' => 2,
    ]);

    $this->actingAs($director)->post(route('inventory.receive.store'), [
        'inventory_item_id' => $item->id,
        'supplier_name' => 'Acme Pharma',
        'occurred_on' => now()->toDateString(),
        'quantity' => 10,
        'expiry_date' => now()->addDays(5)->toDateString(),
    ])->assertRedirect();

    $student = Student::create([
        'student_number' => 9101, 'first_name' => 'Pat', 'last_name' => 'Ient', 'password' => 'password',
    ]);

    $this->actingAs($director)->postJson(route('clinical.dispense'), [
        'student_number' => $student->student_number,
        'items' => [['id' => $item->id, 'quantity' => 2]],
    ])->assertCreated();

    $this->actingAs($director)->get(route('inventory.dashboard'))->assertOk();

    $snapshot = function () use ($st, $director) {
        $this->actingAs($director);

        $statusRows = app(InventoryStatus::class)->rows(['clinic_id' => $st->id], null, $st->id)->toArray();
        $expiringRows = app(ExpiringMedicines::class)->rows(['expiry_to' => now()->addDays(30)->toDateString()], null, $st->id)->toArray();
        $dispensationRows = app(DispensationSummary::class)->rows([], null, $st->id)->toArray();
        $dashboard = $this->get(route('inventory.dashboard'));

        return [
            'status' => $statusRows,
            'expiring' => $expiringRows,
            'dispensation' => $dispensationRows,
            'dashboard' => $dashboard->viewData('page')['props']['summary'],
        ];
    };

    $before = $snapshot();

    $this->artisan('inventory:backfill-catalog', ['--apply' => true])->assertExitCode(0);
    expect($item->refresh()->catalog_id)->not->toBeNull();

    $after = $snapshot();

    expect($after)->toBe($before);
});
