<?php

use App\Models\AnalyticsAuditLog;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Support\Rbac\Role;
use Carbon\CarbonImmutable;

function printStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Student',
        'last_name' => (string) $number,
        'password' => 'password',
    ]);
}

function printBranchStaffUser(string $branch): User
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

function seedPrintFootTrafficDay(): void
{
    $clinic = Clinic::firstOrCreate(['name' => 'Print Clinic']);
    $day = CarbonImmutable::parse('2026-08-01');
    printStudent(5001);
    StudentAppointment::create([
        'student_number' => 5001,
        'status' => 'completed',
        'scheduled_at' => $day->setTime(9, 0),
        'clinic_id' => $clinic->id,
    ]);
}

it('prints a report as an inline pdf', function () {
    seedPrintFootTrafficDay();

    $response = $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.export', [
            'report' => 'foot-traffic', 'format' => 'pdf', 'print' => '1',
            'start_date' => '2026-08-01', 'end_date' => '2026-08-01',
        ]));

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->headers->get('content-disposition'))->toContain('inline');
});

it('refuses a print request without the reports permission', function () {
    $nurse = staffUser(Role::NURSE);
    $nurse->clinicStaff->permissionOverrides()->create(['permission_key' => 'reports', 'granted' => false]);

    $this->actingAs($nurse->fresh())
        ->get(route('reports.export', ['report' => 'foot-traffic', 'format' => 'pdf', 'print' => '1']))
        ->assertForbidden();
});

it('scopes a branch user print request to their own clinic', function () {
    $own = Clinic::firstOrCreate(['name' => 'Print Own Clinic']);
    $other = Clinic::firstOrCreate(['name' => 'Print Other Clinic']);
    $staffUser = printBranchStaffUser('Print Own');

    $day = CarbonImmutable::parse('2026-08-02');
    printStudent(5002);
    StudentAppointment::create(['student_number' => 5002, 'status' => 'completed', 'scheduled_at' => $day->setTime(9, 0), 'clinic_id' => $own->id]);

    $this->actingAs($staffUser)
        ->get(route('reports.export', [
            'report' => 'foot-traffic', 'format' => 'pdf', 'print' => '1',
            'start_date' => '2026-08-02', 'end_date' => '2026-08-02',
            'clinic_id' => $other->id,
        ]))
        ->assertOk();

    $log = AuditLog::where('action', AuditLog::REPORT_EXPORTED)->first();
    expect($log->clinic_id)->toBe($own->id)
        ->and($log->changes['format'])->toBe('print');
});

it('records a print as format print in the audit row, with no report contents', function () {
    seedPrintFootTrafficDay();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.export', [
            'report' => 'foot-traffic', 'format' => 'pdf', 'print' => '1',
            'start_date' => '2026-08-01', 'end_date' => '2026-08-01',
        ]))
        ->assertOk();

    $log = AuditLog::where('action', AuditLog::REPORT_EXPORTED)->first();

    expect($log->changes['format'])->toBe('print')
        ->and(json_encode($log->changes))->not->toContain('5001');
});

it('still exports a normal pdf download when print is not set', function () {
    seedPrintFootTrafficDay();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.export', [
            'report' => 'foot-traffic', 'format' => 'pdf',
            'start_date' => '2026-08-01', 'end_date' => '2026-08-01',
        ]))
        ->assertOk();

    $log = AuditLog::where('action', AuditLog::REPORT_EXPORTED)->first();
    expect($log->changes['format'])->toBe('pdf');
});

it('prints the drill-through export as an inline pdf and records format print', function () {
    $this->actingAs(staffUser(Role::NURSE))
        ->get('/dashboard/drill-through/export?format=pdf&print=1')
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $log = AnalyticsAuditLog::where('action', AnalyticsAuditLog::ACTION_DRILL_EXPORTED)->first();
    expect($log->filters['format'])->toBe('print');
});
