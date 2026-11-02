<?php

/**
 * Staff-side APE document deletion (OWASP assessment F-01):
 *
 *   record / document          staff delete
 *   pending, unreviewed        allowed, audit-logged
 *   pending, reviewed          blocked (un-mark the review first)
 *   cleared                    blocked
 *
 * A storage delete that fails rolls the row back and logs no deletion, on
 * both the staff and patient routes. All fixtures are synthetic on a faked disk.
 */

use App\Models\ApeDocument;
use App\Models\ApeRecord;
use App\Models\ApeRequiredTest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Support\AcademicYear;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(config('ape.documents_disk'));
});

function asdEmployee(): Employee
{
    return Employee::create([
        'employee_number' => 2026080001,
        'first_name' => 'Asd',
        'last_name' => 'Employee',
        'email' => 'asd-employee@example.com',
        'password' => Hash::make('password'),
        'birthdate' => '1990-01-01',
    ]);
}

function asdDocument(Employee $employee, string $status = ApeRecord::STATUS_PENDING, bool $reviewed = false): ApeDocument
{
    $record = ApeRecord::create([
        'employee_number' => $employee->employee_number,
        'academic_year' => AcademicYear::current(),
        'status' => $status,
    ]);

    $test = $record->requiredTests()->create(['test_type' => ApeRequiredTest::COMPLETE_BLOOD_COUNT, 'is_default' => true]);

    $path = "ape/{$record->id}/original.pdf";
    Storage::disk(config('ape.documents_disk'))->put($path, 'original-contents');

    return ApeDocument::create([
        'ape_required_test_id' => $test->id,
        'file_path' => $path,
        'original_filename' => 'private-lab-result.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 17,
        'uploaded_by_type' => 'employee',
        'uploaded_by_id' => $employee->employee_number,
        'uploaded_at' => now(),
        'reviewed_at' => $reviewed ? now() : null,
    ]);
}

function asdStaffDelete($test, ApeDocument $document, string $role = Role::DIRECTOR)
{
    return $test->actingAs(staffUser($role))
        ->deleteJson(route('ape.compliance.documents.destroy', $document));
}

function asdAssertKept(ApeDocument $document): void
{
    expect(ApeDocument::find($document->id))->not->toBeNull();
    Storage::disk(config('ape.documents_disk'))->assertExists($document->file_path);
}

function asdDeletionEvents()
{
    return AuditLog::where('action', AuditLog::APE_DOCUMENT_DELETED)->get();
}

/** Swaps the APE disk for one whose delete() reports failure, as throw=false disks do. */
function asdFailStorageDeletes(): void
{
    $name = config('ape.documents_disk');
    $disk = Mockery::mock(Storage::disk($name))->makePartial();
    $disk->shouldReceive('delete')->andReturn(false);
    Storage::set($name, $disk);
}

it('lets authorized staff delete a pending, unreviewed document, and audits it', function () {
    $document = asdDocument(asdEmployee());

    asdStaffDelete($this, $document)->assertOk();

    expect(ApeDocument::find($document->id))->toBeNull();
    Storage::disk(config('ape.documents_disk'))->assertMissing($document->file_path);

    $event = asdDeletionEvents()->sole();
    expect($event->subject_type)->toBe('ApeDocument')
        ->and($event->subject_id)->toBe((string) $document->id)
        ->and($event->role)->toBe(Role::DIRECTOR)
        ->and($event->changes)->toBe([
            'by' => 'clinic_staff',
            'ape_record_id' => $document->requiredTest->ape_record_id,
        ]);

    $json = json_encode($event->toArray());
    expect($json)->not->toContain('private-lab-result')
        ->and($json)->not->toContain($document->file_path)
        ->and($json)->not->toContain('2026080001');
});

it('refuses to delete a document on a cleared record', function () {
    $document = asdDocument(asdEmployee(), ApeRecord::STATUS_CLEARED, reviewed: true);

    asdStaffDelete($this, $document)->assertStatus(422)->assertJsonValidationErrors('document');

    asdAssertKept($document);
    expect(asdDeletionEvents())->toBeEmpty();
});

it('refuses to delete a reviewed document', function () {
    $document = asdDocument(asdEmployee(), reviewed: true);

    asdStaffDelete($this, $document)->assertStatus(422)->assertJsonValidationErrors('document');

    asdAssertKept($document);
    expect(asdDeletionEvents())->toBeEmpty();
});

it('allows the delete once staff un-mark the review', function () {
    $document = asdDocument(asdEmployee(), reviewed: true);
    $staff = staffUser(Role::DIRECTOR);

    $this->actingAs($staff)
        ->patchJson(route('ape.compliance.required-tests.review', $document->ape_required_test_id), ['reviewed' => false])
        ->assertOk();

    $this->actingAs($staff)
        ->deleteJson(route('ape.compliance.documents.destroy', $document))
        ->assertOk();

    expect(ApeDocument::find($document->id))->toBeNull();
    expect(asdDeletionEvents())->toHaveCount(1);
});

it('forbids staff without the APE compliance permission', function () {
    $document = asdDocument(asdEmployee());

    asdStaffDelete($this, $document, Role::DENTIST)->assertForbidden();

    asdAssertKept($document);
    expect(asdDeletionEvents())->toBeEmpty();
});

it('does not let a patient reach the staff route', function () {
    $employee = asdEmployee();
    $document = asdDocument($employee);

    $this->actingAs($employee, 'employee')
        ->deleteJson(route('ape.compliance.documents.destroy', $document))
        ->assertForbidden();

    asdAssertKept($document);
});

it('keeps the row and logs no deletion when storage fails on the staff route', function () {
    $document = asdDocument(asdEmployee());
    asdFailStorageDeletes();

    $response = asdStaffDelete($this, $document)->assertStatus(500);

    expect($response->json('message'))->toBe('This document could not be deleted. Please try again.');
    asdAssertKept($document);
    expect(asdDeletionEvents())->toBeEmpty();
});

it('keeps the row and logs no deletion when storage fails on the patient route', function () {
    $employee = asdEmployee();
    $document = asdDocument($employee);
    asdFailStorageDeletes();

    $response = $this->actingAs($employee, 'employee')
        ->deleteJson(route('employee.ape.compliance.document.destroy', $document))
        ->assertStatus(500);

    expect($response->json('message'))->toBe('This document could not be deleted. Please try again.');
    asdAssertKept($document);
    expect(asdDeletionEvents())->toBeEmpty();
});
