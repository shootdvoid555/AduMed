<?php

use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\InventoryCatalog;
use App\Models\InventoryItem;
use App\Support\Rbac\Role;

function catalogProduct(string $name = 'Paracetamol 500mg', string $category = 'Medicine', ?string $unit = 'box'): InventoryCatalog
{
    return InventoryCatalog::create([
        'name' => $name,
        'category' => $category,
        'unit' => $unit,
        'match_key' => InventoryCatalog::matchKey($name, $category, $unit),
    ]);
}

it('creates an item from an existing catalog product, using the catalog values', function () {
    $product = catalogProduct();
    $st = Clinic::where('name', 'ST Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->post(route('inventory.items.store'), [
        'catalog_id' => $product->id,
        'clinic_id' => $st->id,
        'item_code' => 'NEW-FROM-CATALOG',
        'category' => 'Something Else', // ignored: the catalog is authoritative
        'name' => 'Should Be Ignored',
        'unit' => 'ignored',
        'beginning_balance' => 0,
        'critical_threshold' => 2,
    ])->assertRedirect();

    $item = InventoryItem::where('item_code', 'NEW-FROM-CATALOG')->first();
    expect($item)->not->toBeNull();
    expect($item->catalog_id)->toBe($product->id);
    expect($item->name)->toBe($product->name);
    expect($item->category)->toBe($product->category);
});

it('creates a new catalog product and item together when no catalog_id is posted', function () {
    $st = Clinic::where('name', 'ST Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->post(route('inventory.items.store'), [
        'clinic_id' => $st->id,
        'item_code' => 'NEW-PRODUCT-1',
        'category' => 'Medicine',
        'name' => 'Brand New Product',
        'unit' => 'box',
        'beginning_balance' => 0,
        'critical_threshold' => 2,
    ])->assertRedirect();

    $catalog = InventoryCatalog::where('name', 'Brand New Product')->first();
    expect($catalog)->not->toBeNull();

    $item = InventoryItem::where('item_code', 'NEW-PRODUCT-1')->first();
    expect($item->catalog_id)->toBe($catalog->id);
});

it('lets a director rename a catalog product and cascades it to every branch sharing it', function () {
    $product = catalogProduct('Old Name');
    $st = Clinic::where('name', 'ST Clinic')->first();
    $sv = Clinic::where('name', 'SV Clinic')->first();

    $stItem = InventoryItem::create([
        'item_code' => 'CASCADE-ST', 'catalog_id' => $product->id, 'name' => 'Old Name',
        'category' => 'Medicine', 'unit' => 'box', 'clinic_branch' => 'ST Clinic', 'clinic_id' => $st->id,
        'quantity' => 0, 'beginning_balance' => 0, 'critical_threshold' => 1,
    ]);
    $svItem = InventoryItem::create([
        'item_code' => 'CASCADE-SV', 'catalog_id' => $product->id, 'name' => 'Old Name',
        'category' => 'Medicine', 'unit' => 'box', 'clinic_branch' => 'SV Clinic', 'clinic_id' => $sv->id,
        'quantity' => 0, 'beginning_balance' => 0, 'critical_threshold' => 1,
    ]);

    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->patch(route('inventory.items.update', $stItem), [
        'clinic_id' => $st->id,
        'item_code' => $stItem->item_code,
        'category' => 'Medicine',
        'name' => 'New Name',
        'unit' => 'box',
        'beginning_balance' => 0,
        'critical_threshold' => 1,
    ])->assertRedirect();

    expect($stItem->refresh()->name)->toBe('New Name');
    expect($svItem->refresh()->name)->toBe('New Name');
    expect($product->refresh()->name)->toBe('New Name');

    $audit = AuditLog::where('action', AuditLog::INVENTORY_CATALOG_UPDATED)->first();
    expect($audit)->not->toBeNull();
    expect($audit->changes['rows_updated'])->toBe(2);
});

it('ignores a branch nurse attempt to rename a catalogued product', function () {
    $product = catalogProduct('Protected Name');
    $st = Clinic::where('name', 'ST Clinic')->first();

    $item = InventoryItem::create([
        'item_code' => 'NURSE-EDIT-1', 'catalog_id' => $product->id, 'name' => 'Protected Name',
        'category' => 'Medicine', 'unit' => 'box', 'clinic_branch' => 'ST Clinic', 'clinic_id' => $st->id,
        'quantity' => 0, 'beginning_balance' => 0, 'critical_threshold' => 1,
    ]);

    $nurse = staffUser(Role::NURSE);
    $nurse->clinicStaff->update(['clinic_branch' => 'ST Clinic']);

    $this->actingAs($nurse)->patch(route('inventory.items.update', $item), [
        'item_code' => 'NURSE-EDIT-1-RENAMED',
        'category' => 'Equipment',
        'name' => 'Hacked Name',
        'unit' => 'pcs',
        'beginning_balance' => 0,
        'critical_threshold' => 5,
    ])->assertRedirect();

    expect($item->refresh()->name)->toBe('Protected Name');
    expect($item->category)->toBe('Medicine');
    expect($item->unit)->toBe('box');
    // Branch-level fields the nurse is allowed to change still go through.
    expect($item->item_code)->toBe('NURSE-EDIT-1-RENAMED');
    expect($item->critical_threshold)->toBe(5);

    expect(InventoryCatalog::find($product->id)->name)->toBe('Protected Name');
});

it('lets anyone edit product fields on an item that has no catalog_id yet', function () {
    $st = Clinic::where('name', 'ST Clinic')->first();
    $item = InventoryItem::create([
        'item_code' => 'NO-CATALOG-1', 'name' => 'Legacy Item',
        'category' => 'Medicine', 'unit' => 'box', 'clinic_branch' => 'ST Clinic', 'clinic_id' => $st->id,
        'quantity' => 0, 'beginning_balance' => 0, 'critical_threshold' => 1,
    ]);

    $nurse = staffUser(Role::NURSE);
    $nurse->clinicStaff->update(['clinic_branch' => 'ST Clinic']);

    $this->actingAs($nurse)->patch(route('inventory.items.update', $item), [
        'item_code' => 'NO-CATALOG-1',
        'category' => 'Equipment',
        'name' => 'Renamed Legacy Item',
        'unit' => 'pcs',
        'beginning_balance' => 0,
        'critical_threshold' => 1,
    ])->assertRedirect();

    expect($item->refresh()->name)->toBe('Renamed Legacy Item');
    expect($item->category)->toBe('Equipment');
});

it('persists the selected measurement unit on the catalog product and item', function () {
    $st = Clinic::where('name', 'ST Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->post(route('inventory.items.store'), [
        'clinic_id' => $st->id,
        'item_code' => 'UNIT-SACHET',
        'category' => 'Medicine',
        'name' => 'Oral Rehydration Salts',
        'unit' => 'sachet',
        'beginning_balance' => 0,
        'critical_threshold' => 2,
    ])->assertRedirect();

    expect(InventoryCatalog::where('name', 'Oral Rehydration Salts')->value('unit'))->toBe('sachet');
    expect(InventoryItem::where('item_code', 'UNIT-SACHET')->value('unit'))->toBe('sachet');
});

it('still accepts a legacy free-text unit', function () {
    $st = Clinic::where('name', 'ST Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->post(route('inventory.items.store'), [
        'clinic_id' => $st->id,
        'item_code' => 'UNIT-LEGACY',
        'category' => 'Medicine',
        'name' => 'Legacy Unit Product',
        'unit' => 'pcs',
        'beginning_balance' => 0,
        'critical_threshold' => 2,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(InventoryItem::where('item_code', 'UNIT-LEGACY')->value('unit'))->toBe('pcs');
});

it('rejects adding a catalog product a branch already stocks, with a readable error', function () {
    $product = catalogProduct('Duplicate Guard Product');
    $st = Clinic::where('name', 'ST Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    $payload = fn (string $code) => [
        'catalog_id' => $product->id,
        'clinic_id' => $st->id,
        'item_code' => $code,
        'beginning_balance' => 0,
        'critical_threshold' => 1,
        'category' => 'Medicine',
        'name' => 'x',
    ];

    $this->actingAs($director)->post(route('inventory.items.store'), $payload('DUP-1'))->assertRedirect();

    $this->actingAs($director)->post(route('inventory.items.store'), $payload('DUP-2'))
        ->assertSessionHasErrors('catalog_id');

    expect(InventoryItem::where('catalog_id', $product->id)->where('clinic_id', $st->id)->count())->toBe(1);
});

it('tells the items page which branches already stock each catalog product', function () {
    $product = catalogProduct('Availability Product');
    $st = Clinic::where('name', 'ST Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    InventoryItem::create([
        'item_code' => 'AVAIL-ST', 'catalog_id' => $product->id, 'name' => $product->name,
        'category' => 'Medicine', 'unit' => 'box', 'clinic_branch' => 'ST Clinic', 'clinic_id' => $st->id,
        'beginning_balance' => 0, 'quantity' => 0, 'critical_threshold' => 1,
    ]);

    $this->actingAs($director)->get(route('inventory.items.index'))
        ->assertInertia(fn ($page) => $page
            ->where('catalog', fn ($catalog) => collect($catalog)
                ->firstWhere('id', $product->id)['stocked_clinic_ids'] === [$st->id]));
});

it('uses the catalog product item code when a branch adds it, ignoring the posted code', function () {
    $product = catalogProduct('Shared Code Product');
    $product->update(['item_code' => 'SHARED-001']);
    $sv = Clinic::where('name', 'SV Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->post(route('inventory.items.store'), [
        'catalog_id' => $product->id,
        'clinic_id' => $sv->id,
        'item_code' => 'SOMETHING-ELSE',
        'beginning_balance' => 0,
        'critical_threshold' => 1,
        'category' => 'Medicine',
        'name' => 'x',
    ])->assertRedirect();

    expect(InventoryItem::where('catalog_id', $product->id)->where('clinic_id', $sv->id)->value('item_code'))
        ->toBe('SHARED-001');
});

it('cascades an item code change on a catalog product to every branch and blocks clashes', function () {
    $product = catalogProduct('Cascade Code Product');
    $product->update(['item_code' => 'OLD-CODE']);
    $st = Clinic::where('name', 'ST Clinic')->first();
    $sv = Clinic::where('name', 'SV Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    $make = fn ($clinic, $code, $catalogId) => InventoryItem::create([
        'item_code' => $code, 'catalog_id' => $catalogId, 'name' => $catalogId ? $product->name : 'Other',
        'category' => 'Medicine', 'unit' => 'box', 'clinic_branch' => $clinic->name, 'clinic_id' => $clinic->id,
        'beginning_balance' => 0, 'quantity' => 0, 'critical_threshold' => 1,
    ]);

    $stItem = $make($st, 'OLD-CODE', $product->id);
    $svItem = $make($sv, 'OLD-CODE', $product->id);
    $make($sv, 'TAKEN', null);

    $payload = fn (string $code) => [
        'clinic_id' => $st->id, 'item_code' => $code, 'category' => 'Medicine', 'name' => $product->name,
        'unit' => 'box', 'beginning_balance' => 0, 'critical_threshold' => 1,
    ];

    $this->actingAs($director)->put(route('inventory.items.update', $stItem), $payload('TAKEN'))
        ->assertSessionHasErrors('item_code');

    $this->actingAs($director)->put(route('inventory.items.update', $stItem), $payload('NEW-CODE'))
        ->assertSessionHasNoErrors();

    expect($svItem->fresh()->item_code)->toBe('NEW-CODE');
    expect($product->fresh()->item_code)->toBe('NEW-CODE');
});
