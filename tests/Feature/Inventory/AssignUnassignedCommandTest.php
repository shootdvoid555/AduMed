<?php

use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\Scopes\ClinicScope;
use Illuminate\Support\Facades\Schema;

// A fresh test database has zero inventory_items at migration time, so the
// guarded NOT NULL migration applies the constraint immediately. These tests
// simulate the real-world case this command exists for (a database upgraded
// before every row had a clinic_id) by relaxing the constraint first.
beforeEach(function () {
    Schema::table('inventory_items', function ($table) {
        $table->unsignedBigInteger('clinic_id')->nullable()->change();
    });
});

function unassignedItem(string $code): InventoryItem
{
    return InventoryItem::withoutGlobalScope(ClinicScope::class)->create([
        'item_code' => $code,
        'name' => 'Unassigned Item '.$code,
        'category' => 'Medicine',
        'clinic_branch' => null,
        'clinic_id' => null,
        'quantity' => 3,
        'beginning_balance' => 3,
        'critical_threshold' => 1,
    ]);
}

it('dry run changes nothing', function () {
    $item = unassignedItem('ASSIGN-DRY-1');

    $this->artisan('inventory:assign-unassigned', ['--clinic' => 'ST'])
        ->assertExitCode(0);

    expect($item->refresh()->clinic_id)->toBeNull();
});

it('apply fills only null rows and leaves assigned rows and counts untouched', function () {
    $st = Clinic::where('name', 'ST Clinic')->first();
    $sv = Clinic::where('name', 'SV Clinic')->first();

    $unassigned = unassignedItem('ASSIGN-APPLY-1');
    $assigned = InventoryItem::create([
        'item_code' => 'ASSIGN-APPLY-2',
        'name' => 'Already Assigned',
        'category' => 'Medicine',
        'clinic_branch' => 'SV Clinic',
        'clinic_id' => $sv->id,
        'quantity' => 0,
        'beginning_balance' => 0,
        'critical_threshold' => 1,
    ]);

    $beforeItemCount = InventoryItem::withoutGlobalScope(ClinicScope::class)->count();
    $beforeBatchCount = InventoryBatch::count();
    $beforeQuantitySum = (int) InventoryBatch::sum('quantity_remaining');

    $this->artisan('inventory:assign-unassigned', ['--clinic' => (string) $st->id, '--apply' => true])
        ->assertExitCode(0);

    expect($unassigned->refresh()->clinic_id)->toBe($st->id);
    expect($assigned->refresh()->clinic_id)->toBe($sv->id); // untouched

    expect(InventoryItem::withoutGlobalScope(ClinicScope::class)->count())->toBe($beforeItemCount);
    expect(InventoryBatch::count())->toBe($beforeBatchCount);
    expect((int) InventoryBatch::sum('quantity_remaining'))->toBe($beforeQuantitySum);

    $audit = AuditLog::where('action', AuditLog::INVENTORY_CLINIC_BACKFILL)->first();
    expect($audit)->not->toBeNull();
    expect($audit->changes['clinic_id'])->toBe($st->id);
});

it('is idempotent: a second apply run changes nothing further', function () {
    $st = Clinic::where('name', 'ST Clinic')->first();
    unassignedItem('ASSIGN-IDEMPOTENT-1');

    $this->artisan('inventory:assign-unassigned', ['--clinic' => 'ST', '--apply' => true])->assertExitCode(0);

    $countAfterFirst = InventoryItem::withoutGlobalScope(ClinicScope::class)->whereNull('clinic_id')->count();
    expect($countAfterFirst)->toBe(0);

    $this->artisan('inventory:assign-unassigned', ['--clinic' => 'ST', '--apply' => true])
        ->expectsOutputToContain('Nothing to do')
        ->assertExitCode(0);
});

it('fails to resolve an unknown clinic', function () {
    unassignedItem('ASSIGN-UNKNOWN-1');

    $this->artisan('inventory:assign-unassigned', ['--clinic' => 'NOT-A-CLINIC', '--apply' => true])
        ->assertExitCode(1);
});
