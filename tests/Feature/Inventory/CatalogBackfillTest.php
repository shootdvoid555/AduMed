<?php

use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\InventoryBatch;
use App\Models\InventoryCatalog;
use App\Models\InventoryItem;
use App\Models\Scopes\ClinicScope;

function catalogCandidate(string $code, string $name, string $clinicName, string $category = 'Medicine', ?string $unit = 'box'): InventoryItem
{
    $clinic = Clinic::where('name', $clinicName)->first();

    return InventoryItem::create([
        'item_code' => $code,
        'name' => $name,
        'category' => $category,
        'unit' => $unit,
        'clinic_branch' => $clinicName,
        'clinic_id' => $clinic->id,
        'quantity' => 5,
        'beginning_balance' => 5,
        'critical_threshold' => 1,
    ]);
}

it('dry run groups matching items without writing anything', function () {
    catalogCandidate('CAT-DRY-1', 'Paracetamol 500mg', 'ST Clinic');
    catalogCandidate('CAT-DRY-2', 'Paracetamol 500mg', 'SV Clinic');

    $this->artisan('inventory:backfill-catalog')->assertExitCode(0);

    expect(InventoryCatalog::count())->toBe(0);
    expect(InventoryItem::whereNull('catalog_id')->count())->toBe(2);
});

it('apply creates one catalog row per distinct product and assigns catalog_id', function () {
    $st = catalogCandidate('CAT-APPLY-1', 'Paracetamol 500mg', 'ST Clinic');
    $sv = catalogCandidate('CAT-APPLY-2', 'Paracetamol 500mg', 'SV Clinic');
    $bandage = catalogCandidate('CAT-APPLY-3', 'Elastic Bandage', 'ST Clinic', 'Supply', 'pcs');

    $this->artisan('inventory:backfill-catalog', ['--apply' => true])->assertExitCode(0);

    expect(InventoryCatalog::count())->toBe(2);
    expect($st->refresh()->catalog_id)->not->toBeNull();
    expect($st->catalog_id)->toBe($sv->refresh()->catalog_id);
    expect($bandage->refresh()->catalog_id)->not->toBe($st->catalog_id);

    $audit = AuditLog::where('action', AuditLog::INVENTORY_CATALOG_BACKFILL)->first();
    expect($audit)->not->toBeNull();
    expect($audit->changes['groups_created'])->toBe(2);
    expect($audit->changes['items_assigned'])->toBe(3);
});

it('never merges ambiguous groups: different unit stays a separate catalog row', function () {
    catalogCandidate('CAT-AMBIG-1', 'Gauze', 'ST Clinic', 'Supply', 'box');
    catalogCandidate('CAT-AMBIG-2', 'Gauze', 'SV Clinic', 'Supply', 'roll');

    $this->artisan('inventory:backfill-catalog', ['--apply' => true])->assertExitCode(0);

    expect(InventoryCatalog::count())->toBe(2);
});

it('counts and quantity sums are unchanged by apply', function () {
    catalogCandidate('CAT-COUNT-1', 'Ibuprofen 200mg', 'ST Clinic');
    $item = InventoryItem::where('item_code', 'CAT-COUNT-1')->first();
    $item->batches()->create([
        'batch_number' => 'B1',
        'quantity_received' => 5,
        'quantity_remaining' => 5,
        'received_on' => now()->toDateString(),
    ]);

    $beforeItems = InventoryItem::withoutGlobalScope(ClinicScope::class)->count();
    $beforeBatches = InventoryBatch::count();
    $beforeSum = (int) InventoryBatch::sum('quantity_remaining');

    $this->artisan('inventory:backfill-catalog', ['--apply' => true])->assertExitCode(0);

    expect(InventoryItem::withoutGlobalScope(ClinicScope::class)->count())->toBe($beforeItems);
    expect(InventoryBatch::count())->toBe($beforeBatches);
    expect((int) InventoryBatch::sum('quantity_remaining'))->toBe($beforeSum);
});

it('is idempotent: a second apply run only handles items still missing a catalog_id', function () {
    catalogCandidate('CAT-IDEM-1', 'Amoxicillin 500mg', 'ST Clinic');

    $this->artisan('inventory:backfill-catalog', ['--apply' => true])->assertExitCode(0);
    $catalogCountAfterFirst = InventoryCatalog::count();

    catalogCandidate('CAT-IDEM-2', 'Amoxicillin 500mg', 'SV Clinic');

    $this->artisan('inventory:backfill-catalog', ['--apply' => true])->assertExitCode(0);

    // The second item joins the catalog row already created for the first
    // run's match, rather than creating a duplicate catalog row.
    expect(InventoryCatalog::count())->toBe($catalogCountAfterFirst);
    expect(InventoryItem::where('item_code', 'CAT-IDEM-2')->first()->catalog_id)
        ->toBe(InventoryItem::where('item_code', 'CAT-IDEM-1')->first()->catalog_id);
});
