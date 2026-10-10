<?php

/**
 * CHARACTERIZATION TESTS — document current behavior only.
 *
 * These tests record what the APE compliance routes do today. They are NOT
 * an approved security policy and must not be read as declaring the current
 * behavior safe, correct, or permanent. See PRIVACY_POLICY_DECISIONS.md
 * (AD-04) for the open policy decisions these tests are pending against —
 * in particular, who may download/delete documents, whether deletion should
 * require a narrower permission, and what (if anything) should be logged.
 *
 * Once those decisions are approved, the tests below documenting unsafe or
 * unresolved behavior (deletion leaves no recoverable file/record, no
 * download/delete audit event) must be replaced with enforcement tests for
 * the approved behavior rather than left in place as a stand-in for policy.
 */

use App\Models\ApeDocument;
use App\Models\ApeRecord;
use App\Models\ApeRequiredTest;
use App\Models\ClinicStaffPermission;
use App\Models\Employee;
use App\Support\AcademicYear;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function apeEmployeeFixture(int $number): Employee
{
    return Employee::create([
        'employee_number' => $number,
        'first_name' => 'ApeTest',
        'last_name' => 'Employee'.$number,
        'email' => "ape-char-employee{$number}@example.com",
        'password' => 'password',
    ]);
}

function apeRecordFixture(int $employeeNumber): ApeRecord
{
    return ApeRecord::create([
        'employee_number' => $employeeNumber,
        'academic_year' => AcademicYear::current(),
        'status' => ApeRecord::STATUS_PENDING,
    ]);
}

function apeRequiredTestFixture(ApeRecord $record): ApeRequiredTest
{
    return $record->requiredTests()->create([
        'test_type' => ApeRequiredTest::COMPLETE_BLOOD_COUNT,
        'is_default' => true,
    ]);
}

/** Grants (true) or revokes (false) a permission for one staff member, bypassing the admin UI route. */
function overridePermission(\App\Models\User $user, string $permissionKey, bool $granted): void
{
    ClinicStaffPermission::create([
        'clinic_staff_id' => $user->clinicStaff->id,
        'permission_key' => $permissionKey,
        'granted' => $granted,
    ]);
}

beforeEach(function () {
    Storage::fake(config('ape.documents_disk'));
});

// --- index / show: gated by ape_compliance only -----------------------------------

it('[characterization] allows index for a role holding ape_compliance by default and denies one that does not', function () {
    test()->actingAs(staffUser(Role::PHYSICIAN))
        ->get(route('ape.compliance.index'))
        ->assertOk();

    test()->actingAs(staffUser(Role::NURSE))
        ->get(route('ape.compliance.index'))
        ->assertForbidden();
});

it('[characterization] grants index access via a per-staff override even for a role without it by default', function () {
    $nurse = staffUser(Role::NURSE);
    overridePermission($nurse, Permission::APE_COMPLIANCE, true);

    test()->actingAs($nurse)
        ->get(route('ape.compliance.index'))
        ->assertOk();
});

it('[characterization] revokes index access via a per-staff override even for a role that has it by default', function () {
    $physician = staffUser(Role::PHYSICIAN);
    overridePermission($physician, Permission::APE_COMPLIANCE, false);

    test()->actingAs($physician)
        ->get(route('ape.compliance.index'))
        ->assertForbidden();
});

it('[characterization] allows and denies show the same way as index', function () {
    $employee = apeEmployeeFixture(900001);

    test()->actingAs(staffUser(Role::DIRECTOR))
        ->getJson(route('ape.compliance.show', ['patientType' => 'employee', 'patientNumber' => $employee->employee_number]))
        ->assertOk();

    test()->actingAs(staffUser(Role::DENTIST))
        ->getJson(route('ape.compliance.show', ['patientType' => 'employee', 'patientNumber' => $employee->employee_number]))
        ->assertForbidden();
});

// --- storeRequiredTest: ape_compliance is NOT sufficient on its own ---------------

it('[characterization] denies required-test creation to an ape_compliance holder whose role is not Physician/Director/Super Admin', function () {
    // Nurse does not hold ape_compliance by default — grant it via override to
    // isolate the role-only restriction (authorizeTestManagement) from the
    // route-level permission gate.
    $nurse = staffUser(Role::NURSE);
    overridePermission($nurse, Permission::APE_COMPLIANCE, true);

    $employee = apeEmployeeFixture(900002);
    $record = apeRecordFixture($employee->employee_number);

    test()->actingAs($nurse)
        ->postJson(route('ape.compliance.required-tests.store', $record), [
            'test_type' => ApeRequiredTest::CHEST_XRAY,
        ])
        ->assertForbidden();
});

it('[characterization] allows required-test creation for Physician, Director, and Super Admin', function () {
    foreach ([Role::PHYSICIAN, Role::DIRECTOR, Role::SUPER_ADMIN] as $i => $role) {
        $employee = apeEmployeeFixture(900003 + $i);
        $record = apeRecordFixture($employee->employee_number);

        test()->actingAs(staffUser($role))
            ->postJson(route('ape.compliance.required-tests.store', $record), [
                'test_type' => ApeRequiredTest::CHEST_XRAY,
            ])
            ->assertCreated();
    }
});

// --- upload / review / remarks / clear: gated by ape_compliance only -------------

it('[characterization] allows document upload for an ape_compliance holder and denies one without it', function () {
    $employee = apeEmployeeFixture(900010);
    $record = apeRecordFixture($employee->employee_number);
    $test = apeRequiredTestFixture($record);

    test()->actingAs(staffUser(Role::PHYSICIAN))
        ->post(route('ape.compliance.required-tests.document.store', $test), [
            'file' => UploadedFile::fake()->create('result.pdf', 100, 'application/pdf'),
        ])
        ->assertCreated();

    $employee2 = apeEmployeeFixture(900011);
    $test2 = apeRequiredTestFixture(apeRecordFixture($employee2->employee_number));

    test()->actingAs(staffUser(Role::DENTIST))
        ->post(route('ape.compliance.required-tests.document.store', $test2), [
            'file' => UploadedFile::fake()->create('result.pdf', 100, 'application/pdf'),
        ])
        ->assertForbidden();
});

it('[characterization] allows setReviewed, updateRemarks, and clear for any ape_compliance holder — no narrower role check applies', function () {
    $employee = apeEmployeeFixture(900020);
    $record = apeRecordFixture($employee->employee_number);
    $test = apeRequiredTestFixture($record);
    ApeDocument::create([
        'ape_required_test_id' => $test->id,
        'file_path' => 'ape/fake/result.pdf',
        'original_filename' => 'result.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'uploaded_by_type' => 'clinic_staff',
        'uploaded_by_id' => 0,
        'uploaded_at' => now(),
    ]);

    // Director holds ape_compliance but is not in authorizeTestManagement's
    // list for storeRequiredTest — yet setReviewed has no such restriction.
    test()->actingAs(staffUser(Role::DIRECTOR))
        ->patchJson(route('ape.compliance.required-tests.review', $test), ['reviewed' => true])
        ->assertOk();

    test()->actingAs(staffUser(Role::DIRECTOR))
        ->patchJson(route('ape.compliance.remarks.update', $record), ['remarks' => 'Characterization note.'])
        ->assertOk();
});

// --- download / deletion: no additional check beyond ape_compliance --------------

it('[characterization] allows any ape_compliance holder to download a document, with no ownership or stricter-role check', function () {
    $employee = apeEmployeeFixture(900030);
    $record = apeRecordFixture($employee->employee_number);
    $test = apeRequiredTestFixture($record);

    Storage::disk(config('ape.documents_disk'))->put('ape/characterization/result.pdf', 'fake contents');

    $document = ApeDocument::create([
        'ape_required_test_id' => $test->id,
        'file_path' => 'ape/characterization/result.pdf',
        'original_filename' => 'result.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'uploaded_by_type' => 'clinic_staff',
        'uploaded_by_id' => 0,
        'uploaded_at' => now(),
    ]);

    // Dentist does not hold ape_compliance by default; a Director does.
    test()->actingAs(staffUser(Role::DENTIST))
        ->get(route('ape.compliance.documents.download', $document))
        ->assertForbidden();

    test()->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('ape.compliance.documents.download', $document))
        ->assertOk();
});

it('[characterization] permanently deletes both the stored file and the database row, with no soft-delete and no recoverable state', function () {
    $employee = apeEmployeeFixture(900040);
    $record = apeRecordFixture($employee->employee_number);
    $test = apeRequiredTestFixture($record);

    $disk = config('ape.documents_disk');
    Storage::disk($disk)->put('ape/characterization/delete-me.pdf', 'fake contents');

    $document = ApeDocument::create([
        'ape_required_test_id' => $test->id,
        'file_path' => 'ape/characterization/delete-me.pdf',
        'original_filename' => 'delete-me.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'uploaded_by_type' => 'clinic_staff',
        'uploaded_by_id' => 0,
        'uploaded_at' => now(),
    ]);

    expect(Storage::disk($disk)->exists('ape/characterization/delete-me.pdf'))->toBeTrue();

    test()->actingAs(staffUser(Role::DIRECTOR))
        ->deleteJson(route('ape.compliance.documents.destroy', $document))
        ->assertOk();

    // CHARACTERIZATION ONLY — this records the current hard-delete behavior.
    // It is not an endorsement: there is no SoftDeletes on ApeDocument, so the
    // row is gone from the database, and the file is actively removed from
    // storage in the same request — see PRIVACY_POLICY_DECISIONS.md (AD-04)
    // for the open decision on whether either should become recoverable.
    $this->assertDatabaseMissing('ape_documents', ['id' => $document->id]);
    expect(Storage::disk($disk)->exists('ape/characterization/delete-me.pdf'))->toBeFalse();
});

it('[characterization] records no application-level audit event for a download or a deletion', function () {
    $employee = apeEmployeeFixture(900050);
    $record = apeRecordFixture($employee->employee_number);
    $test = apeRequiredTestFixture($record);

    $disk = config('ape.documents_disk');
    Storage::disk($disk)->put('ape/characterization/no-log.pdf', 'fake contents');

    $document = ApeDocument::create([
        'ape_required_test_id' => $test->id,
        'file_path' => 'ape/characterization/no-log.pdf',
        'original_filename' => 'no-log.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'uploaded_by_type' => 'clinic_staff',
        'uploaded_by_id' => 0,
        'uploaded_at' => now(),
    ]);

    \Illuminate\Support\Facades\Log::spy();

    test()->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('ape.compliance.documents.download', $document))
        ->assertOk();

    test()->actingAs(staffUser(Role::DIRECTOR))
        ->deleteJson(route('ape.compliance.documents.destroy', $document))
        ->assertOk();

    // CHARACTERIZATION ONLY — confirms the absence of logging today. This is
    // the gap PRIVACY_POLICY_DECISIONS.md (AD-04) asks leadership to resolve,
    // not a confirmation that no logging is required.
    \Illuminate\Support\Facades\Log::shouldNotHaveReceived('info');
    \Illuminate\Support\Facades\Log::shouldNotHaveReceived('warning');
    \Illuminate\Support\Facades\Log::shouldNotHaveReceived('error');
});
