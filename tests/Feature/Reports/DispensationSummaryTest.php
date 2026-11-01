<?php

use App\Models\Clinic;
use App\Models\DispensingRecord;
use App\Models\InventoryItem;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('tolerates an undecryptable dispensing record and still counts the rest', function () {
    $item = InventoryItem::create([
        'name' => 'Paracetamol',
        'category' => 'medicine',
        'clinic_branch' => 'ST Clinic',
        'clinic_id' => Clinic::where('name', 'ST Clinic')->value('id'),
    ]);

    DispensingRecord::create([
        'dispensed_by' => 'Nurse Joy',
        'dispensed_items' => [['id' => $item->id, 'name' => $item->name, 'quantity' => 5]],
    ]);

    // Simulate a record encrypted under a different APP_KEY: the raw column is not valid ciphertext for this key.
    DB::table('dispensing_records')->insert([
        'dispensed_by' => 'Nurse Joy',
        'dispensed_items' => 'not-valid-ciphertext',
        'notes' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $user = staffUser(Role::DIRECTOR);

    $this->actingAs($user)->get(route('reports.dispensation-summary', [
        'start_date' => now()->toDateString(),
        'end_date' => now()->toDateString(),
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('warnings', 1)
            ->where('warnings.0', '1 dispensing record(s) could not be read and are not counted.')
            ->has('rows', 1)
            ->where('rows.0.total_quantity', 5));
});
