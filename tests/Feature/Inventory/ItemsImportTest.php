<?php

use App\Models\Clinic;
use App\Models\InventoryCatalog;
use App\Models\InventoryItem;
use App\Support\Rbac\Role;
use Illuminate\Http\UploadedFile;

function importCsv(string ...$lines): UploadedFile
{
    $header = 'item_code,category,name,unit,beginning_balance,critical_threshold,description';

    return UploadedFile::fake()->createWithContent('items.csv', implode("\n", [$header, ...$lines])."\n");
}

it('shows a validation error instead of silently doing nothing when a director picks no branch', function () {
    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(route('inventory.items.import'), ['file' => importCsv('IMP-1,Medicine,Import Test,tablet,10,2,x')])
        ->assertSessionHasErrors('clinic_id');

    expect(InventoryItem::where('item_code', 'IMP-1')->exists())->toBeFalse();
});

it('imports into the chosen branch and links each row to a catalog product', function () {
    $sv = Clinic::where('name', 'SV Clinic')->first();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(route('inventory.items.import'), [
            'clinic_id' => $sv->id,
            'file' => importCsv('IMP-2,Medicine,Import Product,tablet,200,50,Pain reliever'),
        ])
        ->assertRedirect()
        ->assertSessionHas('importResult', fn ($r) => $r['created'] === 1 && $r['skipped'] === 0);

    $item = InventoryItem::where('item_code', 'IMP-2')->first();
    expect($item->clinic_id)->toBe($sv->id)
        ->and($item->catalog_id)->not->toBeNull()
        ->and(InventoryCatalog::find($item->catalog_id)->item_code)->toBe('IMP-2');
});

it('reuses an existing catalog product and its shared item code for another branch', function () {
    $st = Clinic::where('name', 'ST Clinic')->first();
    $sv = Clinic::where('name', 'SV Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->post(route('inventory.items.import'), [
        'clinic_id' => $st->id,
        'file' => importCsv('SHARE-1,Medicine,Shared Product,tablet,5,1,'),
    ])->assertRedirect();

    $this->actingAs($director)->post(route('inventory.items.import'), [
        'clinic_id' => $sv->id,
        'file' => importCsv('DIFFERENT,Medicine,Shared Product,tablet,5,1,'),
    ])->assertRedirect();

    expect(InventoryCatalog::where('name', 'Shared Product')->count())->toBe(1);
    expect(InventoryItem::where('name', 'Shared Product')->where('clinic_id', $sv->id)->value('item_code'))->toBe('SHARE-1');
});

it('skips a product the branch already stocks and a code the branch already uses, with messages', function () {
    $st = Clinic::where('name', 'ST Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->post(route('inventory.items.import'), [
        'clinic_id' => $st->id,
        'file' => importCsv('DUP-1,Medicine,Dup Product,tablet,5,1,'),
    ])->assertRedirect();

    $this->actingAs($director)->post(route('inventory.items.import'), [
        'clinic_id' => $st->id,
        'file' => importCsv(
            'DUP-9,Medicine,Dup Product,tablet,5,1,',
            'DUP-1,Medicine,Another Product,tablet,5,1,',
        ),
    ])->assertSessionHas('importResult', fn ($r) => $r['created'] === 0
        && $r['skipped'] === 2
        && str_contains($r['errors'][0]['errors'][0], 'already in this branch')
        && str_contains($r['errors'][1]['errors'][0], 'already used'));
});
