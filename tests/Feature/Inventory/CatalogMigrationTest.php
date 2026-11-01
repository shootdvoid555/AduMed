<?php

use App\Models\Clinic;
use App\Models\InventoryCatalog;
use App\Models\InventoryItem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

/**
 * The Stage 2 catalog migrations (2026_11_02_*), as absolute paths.
 *
 * @param  list<string>|null  $only  filename suffixes to keep
 * @return list<string>
 */
function catalogMigrations(?array $only = null): array
{
    return collect(glob(database_path('migrations/2026_11_02_*.php')))
        ->filter(fn (string $path) => $only === null || collect($only)->contains(fn ($suffix) => str_contains($path, $suffix)))
        ->values()
        ->all();
}

it('rolls back the Stage 2 migrations without losing any existing inventory_items data', function () {
    $st = Clinic::where('name', 'ST Clinic')->first();

    $item = InventoryItem::create([
        'item_code' => 'MIGRATE-TEST-1', 'name' => 'Migration Test Item', 'category' => 'Medicine', 'unit' => 'box',
        'clinic_branch' => 'ST Clinic', 'clinic_id' => $st->id,
        'quantity' => 0, 'beginning_balance' => 0, 'critical_threshold' => 1,
    ]);

    // By path, not --step: a later, unrelated migration must not shift what
    // gets rolled back here.
    Artisan::call('migrate:rollback', ['--path' => catalogMigrations(), '--realpath' => true]);

    expect(Schema::hasTable('inventory_catalog'))->toBeFalse();
    expect(Schema::hasColumn('inventory_items', 'catalog_id'))->toBeFalse();
    expect(InventoryItem::find($item->id))->not->toBeNull();
    expect(InventoryItem::find($item->id)->name)->toBe('Migration Test Item');

    Artisan::call('migrate');

    expect(Schema::hasTable('inventory_catalog'))->toBeTrue();
    expect(Schema::hasColumn('inventory_items', 'catalog_id'))->toBeTrue();
    expect(InventoryItem::find($item->id)->name)->toBe('Migration Test Item');
    expect(InventoryItem::find($item->id)->catalog_id)->toBeNull();
});

it('skips the partial unique index when duplicate (catalog_id, clinic_id) pairs already exist', function () {
    // Roll back just the guarded index migration so the duplicate pair below
    // can be inserted at all (this simulates data that already had
    // duplicates before the index migration first ran).
    Artisan::call('migrate:rollback', ['--path' => catalogMigrations(['000003_guard_unique_catalog_clinic_on_inventory_items']), '--realpath' => true]);

    $catalog = InventoryCatalog::create([
        'name' => 'Dup Test', 'category' => 'Medicine', 'unit' => 'box',
        'match_key' => InventoryCatalog::matchKey('Dup Test', 'Medicine', 'box'),
    ]);
    $st = Clinic::where('name', 'ST Clinic')->first();

    InventoryItem::create([
        'item_code' => 'DUP-A', 'catalog_id' => $catalog->id, 'name' => 'Dup Test',
        'category' => 'Medicine', 'unit' => 'box', 'clinic_branch' => 'ST Clinic', 'clinic_id' => $st->id,
        'quantity' => 0, 'beginning_balance' => 0, 'critical_threshold' => 1,
    ]);
    InventoryItem::create([
        'item_code' => 'DUP-B', 'catalog_id' => $catalog->id, 'name' => 'Dup Test',
        'category' => 'Medicine', 'unit' => 'box', 'clinic_branch' => 'ST Clinic', 'clinic_id' => $st->id,
        'quantity' => 0, 'beginning_balance' => 0, 'critical_threshold' => 1,
    ]);

    // Re-running the guarded index migration must skip (duplicates exist)
    // rather than fail the whole migrate run.
    Artisan::call('migrate');

    expect(Schema::hasTable('inventory_items'))->toBeTrue();
    expect(InventoryItem::where('item_code', 'DUP-A')->exists())->toBeTrue();
    expect(InventoryItem::where('item_code', 'DUP-B')->exists())->toBeTrue();
});
