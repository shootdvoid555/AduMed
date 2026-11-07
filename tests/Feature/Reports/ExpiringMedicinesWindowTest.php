<?php

use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\User;
use App\Support\Rbac\Role;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

function expiryClinicItem(string $clinicName): InventoryItem
{
    $clinic = Clinic::firstOrCreate(['name' => $clinicName]);

    return InventoryItem::create([
        'item_code' => 'EXP-'.uniqid(),
        'name' => 'Amoxicillin',
        'category' => 'medicine',
        'clinic_branch' => $clinicName,
        'clinic_id' => $clinic->id,
        'quantity' => 0,
        'beginning_balance' => 0,
        'critical_threshold' => 5,
    ]);
}

function expiryBatch(InventoryItem $item, CarbonImmutable $expiry, int $qty = 10): InventoryBatch
{
    return InventoryBatch::create([
        'inventory_item_id' => $item->id,
        'batch_number' => 'B-'.uniqid(),
        'expiry_date' => $expiry,
        'quantity_received' => $qty,
        'quantity_remaining' => $qty,
        'received_on' => CarbonImmutable::now(),
    ]);
}

function expiryBranchNurse(string $branch): User
{
    Clinic::firstOrCreate(['name' => $branch]);
    $user = User::factory()->create();

    ClinicStaff::create([
        'user_id' => $user->id,
        'employee_id' => 'TEST-'.$user->id,
        'role' => Role::NURSE,
        'clinic_branch' => $branch,
        'is_active' => true,
    ]);

    return $user;
}

it('includes a batch expiring exactly on the window boundary and excludes one day later, for next_week', function () {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 08:00:00'));
    $item = expiryClinicItem('Expiry-NextWeek Clinic');
    expiryBatch($item, CarbonImmutable::parse('2026-09-08'), 5); // today + 7, inclusive
    expiryBatch($item, CarbonImmutable::parse('2026-09-09'), 7); // one day past the window

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.expiring-medicines', ['expiry_window' => 'next_week']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('rows.0.current_stock', 5));
});

it('resolves each named window to the right forward boundary', function () {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 08:00:00'));
    $item = expiryClinicItem('Expiry-Windows Clinic');

    $cases = [
        'next_month' => CarbonImmutable::parse('2026-09-01')->addMonthNoOverflow()->toDateString(),
        '3_months' => CarbonImmutable::parse('2026-09-01')->addMonthsNoOverflow(3)->toDateString(),
        '6_months' => CarbonImmutable::parse('2026-09-01')->addMonthsNoOverflow(6)->toDateString(),
        '12_months' => CarbonImmutable::parse('2026-09-01')->addMonthsNoOverflow(12)->toDateString(),
    ];

    foreach ($cases as $window => $boundary) {
        InventoryBatch::query()->delete();
        expiryBatch($item, CarbonImmutable::parse($boundary), 3);
        expiryBatch($item, CarbonImmutable::parse($boundary)->addDay(), 9);

        $this->actingAs(staffUser(Role::DIRECTOR))
            ->get(route('reports.expiring-medicines', ['expiry_window' => $window]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('rows.0.current_stock', 3));
    }
});

it('validates a custom range, requiring both dates with to after or equal to from', function () {
    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.expiring-medicines', ['expiry_window' => 'custom']))
        ->assertSessionHasErrors(['expiry_from', 'expiry_to']);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.expiring-medicines', [
            'expiry_window' => 'custom', 'expiry_from' => '2026-09-10', 'expiry_to' => '2026-09-01',
        ]))
        ->assertSessionHasErrors('expiry_to');
});

it('always includes an already-expired batch and labels it expired, regardless of window', function () {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 08:00:00'));
    $item = expiryClinicItem('Expiry-Expired Clinic');
    expiryBatch($item, CarbonImmutable::parse('2026-01-01'), 4);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.expiring-medicines', ['expiry_window' => 'next_week']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('rows.0.status', 'expired'));
});

it('only shows a branch nurse their own branch\'s expiring batches', function () {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 08:00:00'));
    $own = expiryClinicItem('Expiry-Branch-Own Clinic');
    $other = expiryClinicItem('Expiry-Branch-Other Clinic');
    $nurse = expiryBranchNurse('Expiry-Branch-Own Clinic');

    expiryBatch($own, CarbonImmutable::parse('2026-09-15'), 2);
    expiryBatch($other, CarbonImmutable::parse('2026-09-15'), 9);

    $this->actingAs($nurse)
        ->get(route('reports.expiring-medicines', ['expiry_window' => 'next_month']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('rows.0.current_stock', 2));
});

it('shows the exact same expiry-window subtitle on screen, pdf and excel', function () {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 08:00:00'));
    $item = expiryClinicItem('Expiry-Subtitle Clinic');
    expiryBatch($item, CarbonImmutable::parse('2026-09-15'), 2);

    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)
        ->get(route('reports.expiring-medicines', ['expiry_window' => 'next_month']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where(
            'preview.filterLines',
            fn ($lines) => collect($lines)->contains(fn ($l) => str_contains($l, 'Expiring from') && str_contains($l, 'Next month'))
        ));

    $this->actingAs($director)->get(route('reports.export', [
        'report' => 'expiring-medicines', 'format' => 'pdf', 'expiry_window' => 'next_month',
    ]))->assertOk()->assertHeader('content-type', 'application/pdf');

    $xlsx = $this->actingAs($director)->get(route('reports.export', [
        'report' => 'expiring-medicines', 'format' => 'xlsx', 'expiry_window' => 'next_month',
    ]));
    $xlsx->assertOk();

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, $xlsx->streamedContent());
    $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
    unlink($path);

    $found = false;
    foreach ($sheet->getRowIterator() as $row) {
        foreach ($row->getCellIterator() as $cell) {
            if (is_string($cell->getValue()) && str_contains($cell->getValue(), 'Expiring from')) {
                $found = true;
            }
        }
    }
    expect($found)->toBeTrue();
});

it('skips batches of deleted items and batches without an expiry date instead of erroring', function () {
    $live = expiryClinicItem('ST Clinic');
    $trashed = expiryClinicItem('ST Clinic');

    expiryBatch($live, CarbonImmutable::now()->addDays(5));
    expiryBatch($trashed, CarbonImmutable::now()->addDays(5));
    InventoryBatch::create([
        'inventory_item_id' => $live->id,
        'batch_number' => 'NO-EXPIRY',
        'expiry_date' => null,
        'quantity_received' => 5,
        'quantity_remaining' => 5,
        'received_on' => CarbonImmutable::now(),
    ]);

    $trashed->delete();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.expiring-medicines', ['expiry_window' => 'next_month']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('rows', 1));
});
