<?php

/**
 * Enforcement tests for the three APE document-download endpoints:
 *   - staff:    ape.compliance.documents.download      (auth + ape_compliance)
 *   - student:  student.ape.compliance.document.download (auth:student + ownership)
 *   - employee: employee.ape.compliance.document.download (auth:employee + ownership)
 *
 * Staff access is global by design (no branch scoping). Nurses do not hold
 * ape_compliance by default, also by design. All fixtures are synthetic and
 * files live on a faked disk.
 */

use App\Models\ApeDocument;
use App\Models\ApeRecord;
use App\Models\ApeRequiredTest;
use App\Models\ClinicStaffPermission;
use App\Models\Employee;
use App\Models\Student;
use App\Support\AcademicYear;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

const DL_CONTENTS = 'synthetic-ape-document';

beforeEach(function () {
    Storage::fake(config('ape.documents_disk'));
});

function dlStudent(int $number): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Dl',
        'last_name' => 'Student'.$number,
        'email' => "dl-student{$number}@example.com",
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);
}

function dlEmployee(int $number): Employee
{
    return Employee::query()->create([
        'employee_number' => $number,
        'first_name' => 'Dl',
        'last_name' => 'Employee'.$number,
        'email' => "dl-employee{$number}@example.com",
        'password' => Hash::make('password'),
        'birthdate' => '1990-01-01',
    ]);
}

/** A stored synthetic document attached to a record owned by the given patient. */
function dlDocumentFor(Student|Employee $patient): ApeDocument
{
    $record = ApeRecord::create([
        ($patient instanceof Employee ? 'employee_number' : 'student_number') => $patient->getKey(),
        'academic_year' => AcademicYear::current(),
        'status' => ApeRecord::STATUS_PENDING,
    ]);

    $test = $record->requiredTests()->create([
        'test_type' => ApeRequiredTest::COMPLETE_BLOOD_COUNT,
        'is_default' => true,
    ]);

    $path = 'ape/'.$record->id.'/result.pdf';
    Storage::disk(config('ape.documents_disk'))->put($path, DL_CONTENTS);

    return ApeDocument::create([
        'ape_required_test_id' => $test->id,
        'file_path' => $path,
        'original_filename' => 'result.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => strlen(DL_CONTENTS),
        'uploaded_by_type' => 'clinic_staff',
        'uploaded_by_id' => 0,
        'uploaded_at' => now(),
    ]);
}

/** Staff user pinned to a clinic branch ('ST', 'SV') or global when null. */
function dlStaff(string $role, ?string $branch = null)
{
    $user = staffUser($role);
    $user->clinicStaff->update(['clinic_branch' => $branch]);

    return $user;
}

// --- unauthenticated ---------------------------------------------------------------

it('denies unauthenticated requests to every download route', function () {
    $student = dlStudent(202600901);
    $employee = dlEmployee(2026009101);
    $studentDoc = dlDocumentFor($student);
    $employeeDoc = dlDocumentFor($employee);

    foreach ([
        route('ape.compliance.documents.download', $studentDoc),
        route('student.ape.compliance.document.download', $studentDoc),
        route('employee.ape.compliance.document.download', $employeeDoc),
    ] as $url) {
        test()->get($url)->assertRedirect();
        test()->getJson($url)->assertUnauthorized();
    }
});

// --- staff -------------------------------------------------------------------------

it('lets super admins and directors download any patient document regardless of branch', function () {
    $studentDoc = dlDocumentFor(dlStudent(202600902));
    $employeeDoc = dlDocumentFor(dlEmployee(2026009102));

    foreach ([Role::SUPER_ADMIN, Role::DIRECTOR] as $role) {
        foreach ([null, 'ST', 'SV'] as $branch) {
            foreach ([$studentDoc, $employeeDoc] as $document) {
                $response = test()->actingAs(dlStaff($role, $branch))
                    ->get(route('ape.compliance.documents.download', $document));

                $response->assertOk();
                expect($response->getContent())->toBe(DL_CONTENTS);
            }
        }
    }
});

it('lets a physician download through the existing ape_compliance default', function () {
    test()->actingAs(dlStaff(Role::PHYSICIAN, 'ST'))
        ->get(route('ape.compliance.documents.download', dlDocumentFor(dlStudent(202600903))))
        ->assertOk();
});

it('denies staff roles that do not hold ape_compliance, nurses included', function () {
    $document = dlDocumentFor(dlStudent(202600904));

    foreach ([Role::NURSE, Role::DENTIST] as $role) {
        test()->actingAs(dlStaff($role))
            ->get(route('ape.compliance.documents.download', $document))
            ->assertForbidden();
    }
});

it('denies a director whose ape_compliance permission is revoked by override', function () {
    $director = dlStaff(Role::DIRECTOR);
    ClinicStaffPermission::create([
        'clinic_staff_id' => $director->clinicStaff->id,
        'permission_key' => Permission::APE_COMPLIANCE,
        'granted' => false,
    ]);

    test()->actingAs($director)
        ->get(route('ape.compliance.documents.download', dlDocumentFor(dlStudent(202600905))))
        ->assertForbidden();
});

it('lets a nurse download only after an explicit ape_compliance grant', function () {
    $document = dlDocumentFor(dlStudent(202600906));
    $nurse = dlStaff(Role::NURSE);

    test()->actingAs($nurse)
        ->get(route('ape.compliance.documents.download', $document))
        ->assertForbidden();

    ClinicStaffPermission::create([
        'clinic_staff_id' => $nurse->clinicStaff->id,
        'permission_key' => Permission::APE_COMPLIANCE,
        'granted' => true,
    ]);

    // Fresh instance: the first request cached an empty permissionOverrides relation.
    test()->actingAs($nurse->fresh())
        ->get(route('ape.compliance.documents.download', $document))
        ->assertOk();
});

// --- patients: ownership -----------------------------------------------------------

it('lets a student download their own document and no one else’s', function () {
    $mine = dlStudent(202600910);
    $other = dlStudent(202600911);
    $myDoc = dlDocumentFor($mine);
    $otherDoc = dlDocumentFor($other);

    $response = test()->actingAs($mine, 'student')
        ->get(route('student.ape.compliance.document.download', $myDoc));
    $response->assertOk();
    expect($response->getContent())->toBe(DL_CONTENTS);

    test()->actingAs($mine, 'student')
        ->get(route('student.ape.compliance.document.download', $otherDoc))
        ->assertForbidden();
});

it('lets an employee download their own document and no one else’s', function () {
    $mine = dlEmployee(2026009110);
    $other = dlEmployee(2026009111);
    $myDoc = dlDocumentFor($mine);
    $otherDoc = dlDocumentFor($other);

    $response = test()->actingAs($mine, 'employee')
        ->get(route('employee.ape.compliance.document.download', $myDoc));
    $response->assertOk();
    expect($response->getContent())->toBe(DL_CONTENTS);

    test()->actingAs($mine, 'employee')
        ->get(route('employee.ape.compliance.document.download', $otherDoc))
        ->assertForbidden();
});

// --- guard interchange -------------------------------------------------------------
// One session per test: actingAs() leaves its user on that guard for the rest of
// the test, so mixing guards in a single test would hide the bypass being checked.

it('does not let a student session reach the employee download route', function () {
    $student = dlStudent(202600920);
    $employeeDoc = dlDocumentFor(dlEmployee(2026009120));

    test()->actingAs($student, 'student')
        ->get(route('employee.ape.compliance.document.download', $employeeDoc))
        ->assertRedirect();
});

it('does not let an employee session reach the student download route', function () {
    $employee = dlEmployee(2026009121);
    $studentDoc = dlDocumentFor(dlStudent(202600921));

    test()->actingAs($employee, 'employee')
        ->get(route('student.ape.compliance.document.download', $studentDoc))
        ->assertRedirect();
});

it('does not match a student to an employee record that shares the same number', function () {
    $student = dlStudent(2026009122);
    $employeeDoc = dlDocumentFor(dlEmployee(2026009122));

    test()->actingAs($student, 'student')
        ->get(route('employee.ape.compliance.document.download', $employeeDoc))
        ->assertRedirect();
});

it('does not let a patient session reach the staff download route', function () {
    $student = dlStudent(202600923);
    $document = dlDocumentFor($student);

    // Default guard reset to web, as in production (actingAs switches it).
    test()->actingAs($student, 'student');
    Auth::shouldUse('web');

    test()->get(route('ape.compliance.documents.download', $document))->assertRedirect();
});

it('does not let a staff session reach the patient download routes', function () {
    $student = dlStudent(202600924);
    $employee = dlEmployee(2026009124);
    $staff = dlStaff(Role::SUPER_ADMIN);

    test()->actingAs($staff)
        ->get(route('student.ape.compliance.document.download', dlDocumentFor($student)))
        ->assertRedirect();

    test()->actingAs($staff)
        ->get(route('employee.ape.compliance.document.download', dlDocumentFor($employee)))
        ->assertRedirect();
});

// --- invalid ids -------------------------------------------------------------------

it('returns 404 for an unknown document id on every download route', function () {
    $student = dlStudent(202600930);
    $employee = dlEmployee(2026009130);

    test()->actingAs(dlStaff(Role::DIRECTOR))
        ->get(route('ape.compliance.documents.download', 999999))
        ->assertNotFound();

    test()->actingAs($student, 'student')
        ->get(route('student.ape.compliance.document.download', 999999))
        ->assertNotFound();

    test()->actingAs($employee, 'employee')
        ->get(route('employee.ape.compliance.document.download', 999999))
        ->assertNotFound();
});

// --- framing: the preview modal loads these downloads in a same-origin iframe ----

function dlAssertFraming(Illuminate\Testing\TestResponse $response, string $xFrameOptions, string $frameAncestors): void
{
    expect($response->headers->all('X-Frame-Options'))->toBe([$xFrameOptions])
        ->and($response->headers->all('Content-Security-Policy-Report-Only'))->toHaveCount(1)
        ->and($response->headers->has('Content-Security-Policy'))->toBeFalse();

    preg_match_all('/frame-ancestors [^;]+/', (string) $response->headers->get('Content-Security-Policy-Report-Only'), $matches);
    expect($matches[0])->toBe(["frame-ancestors {$frameAncestors}"]);
}

it('allows same-origin framing on every APE download route', function () {
    $student = dlStudent(202600960);
    $employee = dlEmployee(2026009600);
    $studentDoc = dlDocumentFor($student);

    dlAssertFraming(
        test()->actingAs(dlStaff(Role::DIRECTOR))->get(route('ape.compliance.documents.download', $studentDoc))->assertOk(),
        'SAMEORIGIN', "'self'",
    );
    Auth::forgetGuards();

    dlAssertFraming(
        test()->actingAs($student, 'student')->get(route('student.ape.compliance.document.download', $studentDoc))->assertOk(),
        'SAMEORIGIN', "'self'",
    );
    Auth::forgetGuards();

    dlAssertFraming(
        test()->actingAs($employee, 'employee')->get(route('employee.ape.compliance.document.download', dlDocumentFor($employee)))->assertOk(),
        'SAMEORIGIN', "'self'",
    );
});

it('keeps denying framing on the APE pages that host the preview', function () {
    dlAssertFraming(
        test()->actingAs(dlStaff(Role::DIRECTOR))->get(route('ape.compliance.index'))->assertOk(),
        'DENY', "'none'",
    );
});

it('still refuses another patient’s document on a frameable route', function () {
    $mine = dlStudent(202600961);
    $other = dlStudent(202600962);

    test()->actingAs($mine, 'student')
        ->get(route('student.ape.compliance.document.download', dlDocumentFor($other)))
        ->assertForbidden();
});

it('keeps the APE framing exception under the enforced production CSP', function () {
    app()->detectEnvironment(fn () => 'production');
    $student = dlStudent(202600963);
    $document = dlDocumentFor($student);

    $download = test()->withHeaders(['X-Forwarded-Proto' => 'https'])->actingAs($student, 'student')
        ->get(route('student.ape.compliance.document.download', $document))
        ->assertOk()
        ->assertHeaderMissing('Content-Security-Policy-Report-Only');

    expect($download->headers->all('X-Frame-Options'))->toBe(['SAMEORIGIN'])
        ->and($download->headers->all('Content-Security-Policy'))->toHaveCount(1)
        ->and((string) $download->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'");

    $page = test()->withHeaders(['X-Forwarded-Proto' => 'https'])->actingAs($student, 'student')
        ->get(route('student.appointments.index'));

    expect($page->headers->all('X-Frame-Options'))->toBe(['DENY'])
        ->and((string) $page->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'none'");
});
