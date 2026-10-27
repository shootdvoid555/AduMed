<?php

/**
 * CHARACTERIZATION TESTS — document current behavior only.
 *
 * These tests use entirely synthetic/fictional identifiers and record what
 * ReportController::outbreakMonitoring and ::patientDemographics actually
 * return today for small populations, narrow date ranges, and different
 * clinic/role combinations. They do NOT assert that this behavior is safe,
 * correct, or an approved policy. See PRIVACY_POLICY_DECISIONS.md (AD-05)
 * for the open decisions on access control, query restrictions, and
 * disclosure controls these tests are pending against.
 *
 * Once those decisions are approved, the tests below must be replaced with
 * enforcement tests asserting the approved restriction (e.g., branch
 * scoping, a minimum date range, or suppression of small counts) — not left
 * in place as a stand-in for policy.
 *
 * Updated in reporting PR 1: branch scoping for non-university-wide reports
 * (patient-demographics, outbreak-monitoring and others) is now enforced
 * server-side via App\Support\Reports\ReportScope, closing part of the gap
 * AD-05 described. Small-count suppression and a minimum date range remain
 * open. Disease Trend is an intentional exception: it is university-wide by
 * design and is not covered by this scoping.
 */

use App\Models\Clinic;
use App\Models\ClinicStaffPermission;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

function reportStudent(int $number, string $college, string $department): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'ReportChar',
        'last_name' => 'Student'.$number,
        'password' => 'password',
        'college_id' => collegeId($college),
        'department' => $department,
        'is_enrolled' => true,
    ]);
}

function reportAppointment(int $studentNumber, Carbon $when, ?int $clinicId, array $symptoms = [], string $status = 'completed'): StudentAppointment
{
    return StudentAppointment::create([
        'student_number' => $studentNumber,
        'scheduled_at' => $when,
        'clinic_id' => $clinicId,
        'status' => $status,
        'chief_complaint' => $symptoms ? implode(', ', $symptoms) : 'Follow-up Visit',
        'consultation_symptoms' => $symptoms ? [['body_region' => 'General', 'symptoms' => $symptoms]] : null,
    ]);
}

// --- small population, single case, single day -------------------------------------

it('[characterization] patientDemographics reveals a single student as 100% of a narrow college/day/clinic filter', function () {
    reportStudent(900101, 'College of Fiction', 'Narrative Studies');
    $day = Carbon::parse('2026-03-10');
    $svClinic = Clinic::where('name', 'SV Clinic')->value('id');

    reportAppointment(900101, $day->copy()->setTime(9, 0), $svClinic);

    // Updated in reporting PR 1: replaces the behavior pinned for AD-05.
    // CHARACTERIZATION ONLY — records that a single matching visit is
    // reported as a named college at 100%, with no suppression of small
    // counts. This is the exact disclosure path flagged in the audit; it is
    // not asserted here to be acceptable. The row's total count is now
    // reported under "total" (renamed from "total_patients").
    test()->actingAs(staffUser(Role::NURSE))
        ->get(route('reports.patient-demographics', [
            'start_date' => $day->toDateString(),
            'end_date' => $day->toDateString(),
            'clinic_id' => $svClinic,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('rows', 1)
            ->where('rows.0.college', 'College of Fiction')
            ->where('rows.0.total', 1)
            ->where('rows.0.percentage', 100));
});

// Updated in reporting PR 1: replaces the behavior pinned for AD-05.
// outbreakMonitoring now reads the analytics tables (same source as the
// dashboard) instead of raw appointment symptom text, so the appointment
// below relies on StudentAppointmentAnalyticsObserver to populate them
// on save, the same way the dashboard's own tests do.
it('[characterization] outbreakMonitoring reveals a single symptom count for the same narrow filter', function () {
    reportStudent(900102, 'College of Fiction', 'Narrative Studies');
    $day = Carbon::parse('2026-03-11');
    $svClinic = Clinic::where('name', 'SV Clinic')->value('id');

    reportAppointment(900102, $day->copy()->setTime(9, 0), $svClinic, ['Fever']);

    test()->actingAs(staffUser(Role::NURSE))
        ->get(route('reports.outbreak-monitoring', [
            'start_date' => $day->toDateString(),
            'end_date' => $day->toDateString(),
            'clinic_id' => $svClinic,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('rows', 1)
            ->where('rows.0.disease', 'Fever')
            ->where('rows.0.total', 1));
});

// --- different clinic identifiers, no branch restriction ---------------------------

// Updated in reporting PR 1: replaces the behavior pinned for AD-05.
// Branch staff are now locked to their own clinic on reports that are not
// university-wide (patient-demographics among them); only Disease Trend
// stays university-wide and lets a branch account see its own branch or
// all satellites, never another single branch.
it('[characterization] a non-global staff account is now locked to its own clinic branch, not one it requests', function () {
    reportStudent(900103, 'College of Fiction', 'Narrative Studies');
    $day = Carbon::parse('2026-03-12');
    $svClinic = Clinic::where('name', 'SV Clinic')->value('id');
    $stClinic = Clinic::where('name', 'ST Clinic')->value('id');

    reportAppointment(900103, $day->copy()->setTime(9, 0), $svClinic);

    // A Nurse pinned to ST Clinic (non-global: clinic_branch is set) requests
    // SV Clinic's data by clinic_id instead of their own branch.
    $nurse = staffUser(Role::NURSE);
    $nurse->clinicStaff->update(['clinic_branch' => 'ST']);

    expect($stClinic)->not->toBe($svClinic);

    // The server now ignores the requested clinic_id and scopes to the
    // nurse's own clinic (ST), which has no appointments in this test, so no
    // other branch's data is disclosed.
    test()->actingAs($nurse)
        ->get(route('reports.patient-demographics', [
            'start_date' => $day->toDateString(),
            'end_date' => $day->toDateString(),
            'clinic_id' => $svClinic,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('rows', 0));
});

// --- all five roles, by default, reach both endpoints ------------------------------

it('[characterization] all five roles reach both report endpoints via the single reports permission by default', function () {
    foreach ([Role::SUPER_ADMIN, Role::DIRECTOR, Role::NURSE, Role::PHYSICIAN, Role::DENTIST] as $role) {
        $staff = staffUser($role);

        test()->actingAs($staff)->get(route('reports.outbreak-monitoring'))->assertOk();
        test()->actingAs($staff)->get(route('reports.patient-demographics'))->assertOk();
    }
});

it('[characterization] a per-staff override can revoke reports access from a role that has it by default', function () {
    $physician = staffUser(Role::PHYSICIAN);
    ClinicStaffPermission::create([
        'clinic_staff_id' => $physician->clinicStaff->id,
        'permission_key' => Permission::REPORTS,
        'granted' => false,
    ]);

    test()->actingAs($physician)
        ->get(route('reports.outbreak-monitoring'))
        ->assertForbidden();
});

// --- repeated queries: no caching layer sits in front of these two endpoints -------

it('[characterization] repeated identical queries reflect newly added data immediately — no caching masks a changing result', function () {
    reportStudent(900104, 'College of Fiction', 'Narrative Studies');
    $day = Carbon::parse('2026-03-13');

    test()->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.patient-demographics', [
            'start_date' => $day->toDateString(),
            'end_date' => $day->toDateString(),
        ]))
        ->assertInertia(fn (Assert $page) => $page->has('rows', 0));

    reportAppointment(900104, $day->copy()->setTime(9, 0), null);

    // CHARACTERIZATION ONLY — confirms outbreakMonitoring/patientDemographics
    // are not fronted by OutbreakAnalyticsService's 30-minute cache (that
    // cache only backs the dashboard's summary/condition/severity endpoints,
    // not these two Reports-module methods). This means a future suppression
    // rule applied only at query time would take effect immediately here,
    // with no stale-cache window to additionally account for — a narrower
    // conclusion than claiming caching is irrelevant to the whole feature.
    test()->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('reports.patient-demographics', [
            'start_date' => $day->toDateString(),
            'end_date' => $day->toDateString(),
        ]))
        ->assertInertia(fn (Assert $page) => $page->has('rows', 1));
});
