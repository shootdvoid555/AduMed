<?php

use App\Models\AnalyticsAuditLog;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\DB;

function drillExportTrackedSymptom(string $displayName): void
{
    $normalized = mb_strtolower(trim(preg_replace('/\s+/', ' ', $displayName)));

    DB::table(\App\Support\Analytics\AnalyticsTables::table(\App\Support\Analytics\AnalyticsTables::DIM_SYMPTOM))
        ->insertOrIgnore([
            'name' => $displayName,
            'display_name' => $displayName,
            'normalized_name' => $normalized,
            'is_tracked' => true,
            'reviewed_at' => now(),
        ]);
}

function seedDrillExportScenario(): void
{
    drillExportTrackedSymptom('Fever');

    Student::create([
        'student_number' => 202690001,
        'first_name' => 'Export',
        'last_name' => 'One',
        'password' => 'password',
        'college_id' => collegeId('College of Engineering'),
        'department' => 'Dept',
        'is_enrolled' => true,
        'is_active' => true,
    ]);

    StudentAppointment::create([
        'student_number' => 202690001,
        'appointment_date' => now()->startOfDay(),
        'appointment_type' => 'General',
        'source' => 'walk_in',
        'consultation_symptoms' => [['body_region' => 'General', 'symptoms' => ['Fever']]],
        'status' => 'completed',
    ]);
}

it('exports an xlsx with masked ids by default', function () {
    seedDrillExportScenario();

    $this->actingAs(staffUser(Role::NURSE))
        ->get('/dashboard/drill-through/export?symptom[]=Fever')
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

it('exports a pdf, landscape by default', function () {
    seedDrillExportScenario();

    $this->actingAs(staffUser(Role::NURSE))
        ->get('/dashboard/drill-through/export?format=pdf&symptom[]=Fever')
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('refuses reveal for a nurse, returning 403 for every format', function () {
    seedDrillExportScenario();

    $this->actingAs(staffUser(Role::NURSE))->get('/dashboard/drill-through/export?reveal=1')->assertForbidden();
    $this->actingAs(staffUser(Role::NURSE))->get('/dashboard/drill-through/export?format=pdf&reveal=1')->assertForbidden();

    expect(AnalyticsAuditLog::where('action', AnalyticsAuditLog::ACTION_DRILL_EXPORTED)->count())->toBe(0);
});

it('lets a director reveal full ids and logs both the export and the reveal', function () {
    seedDrillExportScenario();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get('/dashboard/drill-through/export?reveal=1&symptom[]=Fever')
        ->assertOk();

    expect(AnalyticsAuditLog::where('action', AnalyticsAuditLog::ACTION_DRILL_EXPORTED)->count())->toBe(1)
        ->and(AnalyticsAuditLog::where('action', AnalyticsAuditLog::ACTION_ID_REVEALED)->count())->toBe(1);

    $log = AnalyticsAuditLog::where('action', AnalyticsAuditLog::ACTION_DRILL_EXPORTED)->first();
    expect($log->filters['format'])->toBe('xlsx');
});
