<?php

use App\Models\Clinic;
use App\Models\InventoryItem;
use App\Models\Scopes\ClinicScope;
use App\Support\Rbac\Role;

function itemPayload(array $overrides = []): array
{
    return [
        'item_code' => 'BR-TEST-'.uniqid(),
        'category' => 'Medicine',
        'name' => 'Test Item',
        'unit' => 'pcs',
        'beginning_balance' => 0,
        'critical_threshold' => 5,
        ...$overrides,
    ];
}

it('requires a director to choose a branch when creating an item', function () {
    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)
        ->post(route('inventory.items.store'), itemPayload())
        ->assertSessionHasErrors('clinic_id');

    expect(InventoryItem::withoutGlobalScope(ClinicScope::class)->count())->toBe(0);
});

it('requires a super admin to choose a branch when creating an item', function () {
    $superAdmin = staffUser(Role::SUPER_ADMIN);

    $this->actingAs($superAdmin)
        ->post(route('inventory.items.store'), itemPayload())
        ->assertSessionHasErrors('clinic_id');
});

it('lets a director create an item once a branch is chosen', function () {
    $director = staffUser(Role::DIRECTOR);
    $sv = Clinic::where('name', 'SV Clinic')->first();

    $this->actingAs($director)
        ->post(route('inventory.items.store'), itemPayload(['clinic_id' => $sv->id]))
        ->assertRedirect();

    $item = InventoryItem::withoutGlobalScope(ClinicScope::class)
        ->where('item_code', 'like', 'BR-TEST-%')
        ->first();

    expect($item)->not->toBeNull();
    expect($item->clinic_id)->toBe($sv->id);
});

it('forces a branch staff member into their own branch and ignores a spoofed clinic_id', function () {
    $nurse = staffUser(Role::NURSE);
    $nurse->clinicStaff->update(['clinic_branch' => 'ST Clinic']);
    $other = Clinic::where('name', 'SV Clinic')->first();

    $this->actingAs($nurse)
        ->post(route('inventory.items.store'), itemPayload(['clinic_id' => $other->id]))
        ->assertRedirect();

    $item = InventoryItem::withoutGlobalScope(ClinicScope::class)
        ->where('item_code', 'like', 'BR-TEST-%')
        ->first();

    $st = Clinic::where('name', 'ST Clinic')->first();

    expect($item)->not->toBeNull();
    expect($item->clinic_id)->toBe($st->id);
    expect($item->clinic_id)->not->toBe($other->id);
});

it('requires a branch when a director edits an item and forces a branch nurse to their own', function () {
    $director = staffUser(Role::DIRECTOR);
    $st = Clinic::where('name', 'ST Clinic')->first();
    $sv = Clinic::where('name', 'SV Clinic')->first();

    $item = InventoryItem::create([
        'item_code' => 'BR-EDIT-1',
        'name' => 'Edit Me',
        'category' => 'Medicine',
        'clinic_branch' => 'ST Clinic',
        'clinic_id' => $st->id,
        'quantity' => 0,
        'beginning_balance' => 0,
        'critical_threshold' => 5,
    ]);

    $this->actingAs($director)
        ->patch(route('inventory.items.update', $item), itemPayload(['item_code' => 'BR-EDIT-1']))
        ->assertSessionHasErrors('clinic_id');

    $this->actingAs($director)
        ->patch(route('inventory.items.update', $item), itemPayload(['item_code' => 'BR-EDIT-1', 'clinic_id' => $sv->id]))
        ->assertRedirect();

    expect($item->refresh()->clinic_id)->toBe($sv->id);
});
