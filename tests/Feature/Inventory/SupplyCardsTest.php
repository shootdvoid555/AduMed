<?php

use App\Models\Clinic;
use App\Models\InventoryCatalog;
use App\Models\InventoryItem;
use App\Support\Rbac\Role;
use Inertia\Testing\AssertableInertia as Assert;

function supplyCardsSource(string $suffix): InventoryItem
{
    $catalog = InventoryCatalog::create([
        'name' => 'Supply Cards Item '.$suffix, 'category' => 'Medicine', 'unit' => 'box',
        'match_key' => InventoryCatalog::matchKey('Supply Cards Item '.$suffix, 'Medicine', 'box'),
    ]);
    $st = Clinic::where('name', 'ST Clinic')->first();

    return InventoryItem::create([
        'item_code' => 'CARD-SRC-'.$suffix, 'catalog_id' => $catalog->id, 'name' => $catalog->name,
        'category' => $catalog->category, 'unit' => $catalog->unit,
        'clinic_branch' => 'ST Clinic', 'clinic_id' => $st->id,
        'quantity' => 0, 'beginning_balance' => 0, 'critical_threshold' => 1,
    ]);
}

it('shows at most 2 pending transfers and 5 history rows on the compact page, with the real totals', function () {
    $sv = Clinic::where('name', 'SV Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    for ($i = 1; $i <= 4; $i++) {
        $source = supplyCardsSource((string) $i);
        $this->actingAs($director)->post(route('inventory.receive.store'), [
            'inventory_item_id' => $source->id, 'supplier_name' => 'Acme', 'occurred_on' => now()->toDateString(), 'quantity' => 10,
        ])->assertRedirect();
        $this->actingAs($director)->post(route('inventory.distribute.store'), [
            'inventory_item_id' => $source->id, 'destination_clinic_id' => $sv->id, 'occurred_on' => now()->toDateString(), 'quantity' => 4,
        ])->assertRedirect();
    }

    $this->actingAs($director)->get(route('inventory.distribute.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('transfers', 2)
            ->where('transfersTotal', 4)
            ->has('history', 4)
            ->where('historyTotal', 4));
});

it('returns the next page of pending transfers as JSON, respecting branch scope', function () {
    $sv = Clinic::where('name', 'SV Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    for ($i = 1; $i <= 32; $i++) {
        $source = supplyCardsSource('P'.$i);
        $this->actingAs($director)->post(route('inventory.receive.store'), [
            'inventory_item_id' => $source->id, 'supplier_name' => 'Acme', 'occurred_on' => now()->toDateString(), 'quantity' => 10,
        ])->assertRedirect();
        $this->actingAs($director)->post(route('inventory.distribute.store'), [
            'inventory_item_id' => $source->id, 'destination_clinic_id' => $sv->id, 'occurred_on' => now()->toDateString(), 'quantity' => 1,
        ])->assertRedirect();
    }

    $page1 = $this->actingAs($director)->getJson(route('inventory.distribute.index', ['list' => 'pending', 'page' => 1]))
        ->assertOk()->json();
    expect($page1['total'])->toBe(32);
    expect($page1['data'])->toHaveCount(30);

    $page2 = $this->actingAs($director)->getJson(route('inventory.distribute.index', ['list' => 'pending', 'page' => 2]))
        ->assertOk()->json();
    expect($page2['data'])->toHaveCount(2);
    expect($page2['current_page'])->toBe(2);
});

it('never includes another branch\'s pending transfers or history in the JSON response', function () {
    $sv = Clinic::where('name', 'SV Clinic')->first();
    $cs = Clinic::where('name', 'CS Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    $source = supplyCardsSource('SCOPE-1');
    $this->actingAs($director)->post(route('inventory.receive.store'), [
        'inventory_item_id' => $source->id, 'supplier_name' => 'Acme', 'occurred_on' => now()->toDateString(), 'quantity' => 10,
    ])->assertRedirect();
    $this->actingAs($director)->post(route('inventory.distribute.store'), [
        'inventory_item_id' => $source->id, 'destination_clinic_id' => $sv->id, 'occurred_on' => now()->toDateString(), 'quantity' => 4,
    ])->assertRedirect();

    $csNurse = staffUser(Role::NURSE);
    $csNurse->clinicStaff->update(['clinic_branch' => 'CS Clinic']);

    $response = $this->actingAs($csNurse)->getJson(route('inventory.distribute.index', ['list' => 'pending', 'page' => 1]))
        ->assertOk()->json();

    expect($response['total'])->toBe(0);
    expect($cs)->not->toBeNull();
});

it('reports how many items are low stock on the dashboard summary', function () {
    $st = Clinic::where('name', 'ST Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    // threshold 10: quantity 15 is low (<= 20), 5 is critical, 50 is in stock.
    foreach (['15' => 15, '5' => 5, '50' => 50] as $code => $quantity) {
        InventoryItem::create([
            'item_code' => 'LOW-'.$code, 'name' => 'Low Test '.$code, 'category' => 'Medicine', 'unit' => 'box',
            'clinic_branch' => 'ST Clinic', 'clinic_id' => $st->id,
            'quantity' => $quantity, 'beginning_balance' => 100, 'critical_threshold' => 10,
        ]);
    }

    $this->actingAs($director)->get(route('inventory.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.lowStockItemsCount', 1)
            ->where('summary.criticalItemsCount', 1));
});
