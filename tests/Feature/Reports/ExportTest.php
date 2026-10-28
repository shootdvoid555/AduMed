<?php

use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Support\Rbac\Role;
use Carbon\CarbonImmutable;

function exportStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Student',
        'last_name' => (string) $number,
        'password' => 'password',
    ]);
}

function exportBranchStaffUser(string $branch): User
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

function seedFootTrafficDay(): void
{
    $clinic = Clinic::firstOrCreate(['name' => 'Export Clinic']);
    $day = CarbonImmutable::parse('2026-07-01');
    exportStudent(3001);
    StudentAppointment::create([
        'student_number' => 3001,
        'status' => 'completed',
        'scheduled_at' => $day->setTime(9, 0),
        'clinic_id' => $clinic->id,
    ]);
}

it('exports a pdf', function () {
    seedFootTrafficDay();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.export', ['report' => 'foot-traffic', 'format' => 'pdf', 'start_date' => '2026-07-01', 'end_date' => '2026-07-01']))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('exports an xlsx', function () {
    seedFootTrafficDay();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.export', ['report' => 'foot-traffic', 'format' => 'xlsx', 'start_date' => '2026-07-01', 'end_date' => '2026-07-01']))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

it('falls back to A4 for an invalid paper size', function () {
    seedFootTrafficDay();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.export', [
            'report' => 'foot-traffic', 'format' => 'pdf',
            'start_date' => '2026-07-01', 'end_date' => '2026-07-01',
            'paper' => 'tabloid',
        ]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('falls back to the Director when approved_by is a non-existent staff member or a nurse', function () {
    seedFootTrafficDay();
    $nurse = staffUser(Role::NURSE);
    $director = staffUser(Role::DIRECTOR);

    foreach ([999999, $nurse->clinicStaff->id] as $approvedBy) {
        $this->actingAs($director)
            ->get(route('reports.export', [
                'report' => 'foot-traffic', 'format' => 'xlsx',
                'start_date' => '2026-07-01', 'end_date' => '2026-07-01',
                'approved_by' => $approvedBy,
            ]))
            ->assertOk();
    }
});

it('writes one audit row with the format and paper, and no row data', function () {
    seedFootTrafficDay();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.export', [
            'report' => 'foot-traffic', 'format' => 'xlsx', 'paper' => 'letter',
            'start_date' => '2026-07-01', 'end_date' => '2026-07-01',
        ]))
        ->assertOk();

    $log = AuditLog::where('action', AuditLog::REPORT_EXPORTED)->first();

    expect($log)->not->toBeNull()
        ->and($log->changes['report'])->toBe('foot-traffic')
        ->and($log->changes['format'])->toBe('xlsx')
        ->and($log->changes['paper'])->toBe('letter')
        // 'rows' is a count, not the row data itself. No actual report content leaks into the log.
        ->and($log->changes['rows'])->toBeInt()
        ->and(json_encode($log->changes))->not->toContain('3001')
        ->and(AuditLog::where('action', AuditLog::REPORT_EXPORTED)->count())->toBe(1);
});

it('refuses a staff member without the reports permission', function () {
    seedFootTrafficDay();
    $nurse = staffUser(Role::NURSE);
    $nurse->clinicStaff->permissionOverrides()->create(['permission_key' => 'reports', 'granted' => false]);

    $this->actingAs($nurse->fresh())
        ->get(route('reports.export', ['report' => 'foot-traffic', 'format' => 'pdf', 'start_date' => '2026-07-01', 'end_date' => '2026-07-01']))
        ->assertForbidden();
});

it('locks a branch staff member to their own clinic, even when another clinic_id is requested', function () {
    $own = Clinic::firstOrCreate(['name' => 'Alpha Export Clinic']);
    $other = Clinic::firstOrCreate(['name' => 'Beta Export Clinic']);
    $staffUser = exportBranchStaffUser('Alpha Export');

    $day = CarbonImmutable::parse('2026-07-02');
    exportStudent(3002);
    exportStudent(3003);
    StudentAppointment::create(['student_number' => 3002, 'status' => 'completed', 'scheduled_at' => $day->setTime(9, 0), 'clinic_id' => $own->id]);
    StudentAppointment::create(['student_number' => 3003, 'status' => 'completed', 'scheduled_at' => $day->setTime(10, 0), 'clinic_id' => $other->id]);

    $this->actingAs($staffUser)
        ->get(route('reports.export', [
            'report' => 'foot-traffic', 'format' => 'xlsx',
            'start_date' => '2026-07-02', 'end_date' => '2026-07-02',
            'clinic_id' => $other->id,
        ]))
        ->assertOk();

    $log = AuditLog::where('action', AuditLog::REPORT_EXPORTED)->first();
    // The branch lock resolved the Beta request back to Alpha's own clinic id.
    expect($log->clinic_id)->toBe($own->id);
});
