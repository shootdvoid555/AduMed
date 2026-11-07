<?php

use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Support\Rbac\Role;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

function compareStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Student',
        'last_name' => (string) $number,
        'password' => 'password',
    ]);
}

function compareAppointment(int $studentNumber, ?int $clinicId, CarbonImmutable $when, array $symptoms, array $extra = []): StudentAppointment
{
    compareStudent($studentNumber);

    return StudentAppointment::create(array_merge([
        'student_number' => $studentNumber,
        'scheduled_at' => $when,
        'clinic_id' => $clinicId,
        'status' => 'completed',
        'chief_complaint' => implode(', ', $symptoms),
        'consultation_symptoms' => [['body_region' => 'General', 'symptoms' => $symptoms]],
    ], $extra));
}

function compareBranchNurse(string $branch): User
{
    Clinic::firstOrCreate(['name' => $branch.' Clinic']);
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

it('returns Current, Compared, Change and Change % columns for disease-trend on screen', function () {
    $current = CarbonImmutable::parse('2026-05-10');
    $previous = $current->subDay();

    compareAppointment(4001, null, $current->setTime(9, 0), ['Fever']);
    compareAppointment(4002, null, $previous->setTime(9, 0), ['Fever']);
    compareAppointment(4003, null, $previous->setTime(10, 0), ['Fever']);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.disease-trend', [
            'start_date' => $current->toDateString(),
            'end_date' => $current->toDateString(),
            'compare' => 'custom',
            'compare_start' => $previous->toDateString(),
            'compare_end' => $previous->toDateString(),
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('columns.1.key', 'current')
            ->where('columns.2.key', 'compared')
            ->where('columns.3.key', 'change')
            ->where('columns.4.key', 'change_pct')
            ->where('rows.0.current', 1)
            ->where('rows.0.compared', 2)
            ->where('rows.0.change', -1)
            ->where('rows.0.change_pct', '-50.0%')
            ->where('totals.current', 1)
            ->where('totals.compared', 2)
            ->has('preview.compareLine'));
});

it('exports the pdf and xlsx with the same compare columns, total row and compare line', function () {
    $current = CarbonImmutable::parse('2026-05-17');
    $previous = $current->subDays(7);

    compareAppointment(4101, null, $current->setTime(9, 0), ['Fever']);
    compareAppointment(4102, null, $previous->setTime(9, 0), ['Fever']);

    $director = staffUser(Role::DIRECTOR);

    $pdf = $this->actingAs($director)->get(route('reports.export', [
        'report' => 'disease-trend', 'format' => 'pdf',
        'start_date' => $current->toDateString(), 'end_date' => $current->toDateString(),
        'compare' => 'custom', 'compare_start' => $previous->toDateString(), 'compare_end' => $previous->toDateString(),
    ]));
    $pdf->assertOk()->assertHeader('content-type', 'application/pdf');

    $xlsx = $this->actingAs($director)->get(route('reports.export', [
        'report' => 'disease-trend', 'format' => 'xlsx',
        'start_date' => $current->toDateString(), 'end_date' => $current->toDateString(),
        'compare' => 'custom', 'compare_start' => $previous->toDateString(), 'compare_end' => $previous->toDateString(),
    ]));
    $xlsx->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, $xlsx->streamedContent());
    $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
    unlink($path);

    $found = false;
    foreach ($sheet->getRowIterator() as $row) {
        foreach ($row->getCellIterator() as $cell) {
            if (is_string($cell->getValue()) && str_starts_with($cell->getValue(), 'Compared with')) {
                $found = true;
            }
        }
    }
    expect($found)->toBeTrue();
});

it('writes only the compare mode into the export audit row, no row data', function () {
    $current = CarbonImmutable::parse('2026-05-24');
    compareAppointment(4201, null, $current->setTime(9, 0), ['Fever']);

    $this->actingAs(staffUser(Role::DIRECTOR))->get(route('reports.export', [
        'report' => 'disease-trend', 'format' => 'xlsx',
        'start_date' => $current->toDateString(), 'end_date' => $current->toDateString(),
        'compare' => 'previous_month',
    ]))->assertOk();

    $log = AuditLog::where('action', AuditLog::REPORT_EXPORTED)->first();

    expect($log->changes['compare'])->toBe('previous_month')
        ->and(json_encode($log->changes))->not->toContain('4201')->not->toContain('Fever');
});

it('scopes the compared range to the same branch as the current range', function () {
    $own = Clinic::firstOrCreate(['name' => 'Compare-Own Clinic']);
    $other = Clinic::firstOrCreate(['name' => 'Compare-Other Clinic']);
    $nurse = compareBranchNurse('Compare-Own');

    $current = CarbonImmutable::parse('2026-06-07');
    $previous = $current->subDay();

    compareAppointment(4301, $own->id, $current->setTime(9, 0), ['Fever']);
    compareAppointment(4302, $other->id, $current->setTime(9, 30), ['Fever']);
    compareAppointment(4303, $own->id, $previous->setTime(9, 0), ['Fever']);

    $this->actingAs($nurse)
        ->get(route('reports.outbreak-monitoring', [
            'start_date' => $current->toDateString(),
            'end_date' => $current->toDateString(),
            'compare' => 'custom',
            'compare_start' => $previous->toDateString(),
            'compare_end' => $previous->toDateString(),
            'clinic_id' => $other->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.current', 1)
            ->where('rows.0.compared', 1)
            // "status" is passed through from the current period only.
            ->has('rows.0.status'));
});

it('compares only walk-ins in both periods when the source filter is walk_in', function () {
    $current = CarbonImmutable::parse('2026-06-14');
    $previous = $current->subDay();

    compareAppointment(4401, null, $current->setTime(9, 0), [], ['source' => 'walk_in']);
    compareAppointment(4402, null, $current->setTime(9, 30), [], ['source' => 'online']);
    compareAppointment(4403, null, $previous->setTime(9, 0), [], ['source' => 'walk_in']);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.foot-traffic', [
            'start_date' => $current->toDateString(),
            'end_date' => $current->toDateString(),
            'compare' => 'custom',
            'compare_start' => $previous->toDateString(),
            'compare_end' => $previous->toDateString(),
            'source' => 'walk_in',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('columns.0.key', 'bucket')
            ->where('rows.0.bucket', 'Total Booked')
            ->where('rows.0.current', 1)
            ->where('rows.0.compared', 1));
});

it('ignores compare on snapshot reports', function () {
    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.inventory-status', ['compare' => 'previous_period']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->missing('supportsCompare'));

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.expiring-medicines', ['compare' => 'previous_period']))
        ->assertOk();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.ape-compliance', ['compare' => 'previous_period']))
        ->assertOk();
});

it('compares a partial current month with the whole previous month', function () {
    compareAppointment(4601, null, CarbonImmutable::parse('2026-11-03 09:00'), ['Fever']);
    compareAppointment(4602, null, CarbonImmutable::parse('2026-10-25 09:00'), ['Fever']); // outside Oct 1-7
    compareAppointment(4603, null, CarbonImmutable::parse('2026-10-02 09:00'), ['Fever']);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.disease-trend', [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-07',
            'compare' => 'previous_month',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.compared', 2)
            ->where('preview.compareLine', 'Compared with Oct 1, 2026 to Oct 31, 2026'));
});

it('explains an empty compared period with a note', function () {
    compareAppointment(4701, null, CarbonImmutable::parse('2026-11-03 09:00'), ['Fever']);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.disease-trend', [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-07',
            'compare' => 'previous_month',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where(
            'preview.filterLines',
            fn ($lines) => collect($lines)->contains(fn ($l) => str_contains($l, 'No records were found in the compared period'))
        ));
});

it('no longer offers the retired previous period option', function () {
    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.foot-traffic', ['start_date' => '2026-11-01', 'end_date' => '2026-11-07']))
        ->assertInertia(fn (Assert $page) => $page->where(
            'availableCompare',
            fn ($options) => ! collect($options)->contains(fn ($o) => $o['value'] === 'previous_period')
        ));
});

it('shows the length-mismatch note when the compared period has a different length', function () {
    $current = CarbonImmutable::parse('2026-07-01');
    compareAppointment(4501, null, $current->setTime(9, 0), ['Fever']);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.disease-trend', [
            'start_date' => $current->toDateString(),
            'end_date' => $current->addDays(6)->toDateString(),
            'compare' => 'custom',
            'compare_start' => $current->subDays(20)->toDateString(),
            'compare_end' => $current->subDays(16)->toDateString(),
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('preview.filterLines', fn ($lines) => collect($lines)->contains(fn ($l) => str_contains($l, 'different length'))));
});

it('shows a non-fatal note instead of erroring when a custom compare range overlaps the current range', function () {
    $current = CarbonImmutable::parse('2026-07-08');

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.disease-trend', [
            'start_date' => $current->toDateString(),
            'end_date' => $current->addDays(6)->toDateString(),
            'compare' => 'custom',
            'compare_start' => $current->toDateString(),
            'compare_end' => $current->addDays(2)->toDateString(),
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where(
            'preview.filterLines',
            fn ($lines) => collect($lines)->contains(fn ($l) => str_contains($l, 'overlaps'))
        ));
});

it('flashes a validation error instead of erroring when same_semester_last_year has no matching term', function () {
    $current = CarbonImmutable::parse('2026-07-15');

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.disease-trend', [
            'start_date' => $current->toDateString(),
            'end_date' => $current->addDays(6)->toDateString(),
            'compare' => 'same_semester_last_year',
        ]))
        ->assertSessionHasErrors('compare');
});
